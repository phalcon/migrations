<?php

/**
 * This file is part of the Phalcon Migrations.
 *
 * (c) Phalcon Team <team@phalcon.io>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Phalcon\Migrations\Tests\Unit\Mysql;

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use PHPUnit\Framework\Attributes\TestWith;

use function array_map;
use function file_get_contents;
use function glob;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;

use const PHP_INT_MAX;
use const PHP_INT_MIN;

/**
 * The default of a BIGINT UNSIGNED column can be larger than an integer of PHP: the file keeps each digit.
 *
 * @see https://github.com/phalcon/migrations/issues/751
 */
final class Issue751Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_751';

    #[TestWith(['9223372036854775808'])]
    #[TestWith(['18446744073709551615'])]
    public function testFileKeepsALargeNumber(string $default): void
    {
        $dir = $this->getOutputDir('issue-751');
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INT, c BIGINT UNSIGNED DEFAULT {$default})"
        );
        $this->generate($dir);

        $file = (string) file_get_contents($dir . '/1.0.0/' . self::TABLE . '.php');
        $this->assertStringContainsString("'default' => \"{$default}\"", $file);
        $this->assertStringNotContainsString('defaultExpression', $file);

        // The live table does not change, and a second generate makes no version
        $this->assertStringNotContainsString('ALTER TABLE', $this->runFile($dir));
        $this->generate($dir);
        $this->assertSame(['1.0.0'], array_map('basename', (array) glob($dir . '/*')));

        // The new table gives the same value
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE . ', phalcon_migrations');
        $this->runFile($dir);
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');
        $this->assertSame([$default], array_map('strval', $this->grabColumnFromDatabase(self::TABLE, 'c')));
    }

    /**
     * The server shows the default of a ZEROFILL column with its zeros
     */
    #[TestWith(['BIGINT', '-9223372036854775808', PHP_INT_MIN])]
    #[TestWith(['BIGINT UNSIGNED', '9223372036854775807', PHP_INT_MAX])]
    #[TestWith(['BIGINT(20) ZEROFILL', '9223372036854775808', '9223372036854775808'])]
    #[TestWith(['INT', '5.6', 6])]
    #[TestWith(['INT(5) ZEROFILL', '5', 5])]
    #[TestWith(['TINYINT', '-7', -7])]
    public function testReadGivesTheNumber(string $type, string $default, int|string $expected): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (c {$type} DEFAULT {$default})");

        $this->assertSame($expected, $this->describeColumns(self::TABLE)[0]->getDefault());
    }

    public function testReadGivesNoDefault(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (c INT NULL)');

        $this->assertNull($this->describeColumns(self::TABLE)[0]->getDefault());
    }

    private function generate(string $dir): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
                'tableName'     => self::TABLE,
            ]);
        } finally {
            ob_end_clean();
            Migrations::resetStorage();
        }
    }

    /**
     * @return string The output of the run, with the SQL
     */
    private function runFile(string $dir): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $dir,
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
            Migrations::resetStorage();
        }

        return $output;
    }
}
