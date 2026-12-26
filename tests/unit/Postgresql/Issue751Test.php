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

namespace Phalcon\Migrations\Tests\Unit\Postgresql;

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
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
 * The default of an integer column can be a number of another type. PostgreSQL rounds it at each insert: the file
 * keeps the number and its type.
 *
 * @see https://github.com/phalcon/migrations/issues/751
 */
final class Issue751Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_751';

    /**
     * @return array<string, array{0: string, 1: string, 2: int}> The type of the column, the default as PostgreSQL
     *                                                         shows it, and the value of an insert
     */
    public static function anotherNumberProvider(): array
    {
        return [
            'BIGINT, 5.6'            => ['BIGINT', '5.6', 6],
            'INTEGER, -0.6'          => ['INTEGER', "'-0.6'::numeric", -1],
            'INTEGER, 2.5'           => ['INTEGER', '2.5', 3],
            'INTEGER, 2.5 as a real' => ['INTEGER', "'2.5'::real", 2],
            'INTEGER, a precision'   => ['INTEGER', '5.46::numeric(3,1)', 6],
            'SMALLINT, a double'     => ['SMALLINT', "'5.5'::double precision", 6],
        ];
    }

    #[DataProvider('anotherNumberProvider')]
    public function testFileKeepsTheNumber(string $type, string $default, int $value): void
    {
        $dir = $this->getOutputDir('issue-751');
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (id INTEGER, c {$type} DEFAULT {$default})");
        $this->generate($dir);

        $file = (string) file_get_contents($dir . '/1.0.0/' . self::TABLE . '.php');
        $this->assertStringContainsString("'default' => \"{$default}\"", $file);
        $this->assertStringContainsString("'defaultExpression' => true", $file);

        // The live table does not change, and a second generate makes no version
        $this->assertStringNotContainsString('ALTER TABLE', $this->runFile($dir));
        $this->generate($dir);
        $this->assertSame(['1.0.0'], array_map('basename', (array) glob($dir . '/*')));

        // The new table gives the same value
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE . ', phalcon_migrations');
        $this->runFile($dir);
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');
        $this->assertSame($value, (int) $this->getPhalconDb()->fetchOne('SELECT c FROM ' . self::TABLE)['c']);
    }

    #[TestWith(['BIGINT', '-9223372036854775808', PHP_INT_MIN])]
    #[TestWith(['BIGINT', '9223372036854775807', PHP_INT_MAX])]
    #[TestWith(['BIGINT', "'5'::smallint", 5])]
    #[TestWith(['INTEGER', "'-0'::double precision", 0])]
    #[TestWith(['INTEGER', '-7', -7])]
    #[TestWith(['INTEGER', '0.0', 0])]
    #[TestWith(['INTEGER', '100.00', 100])]
    #[TestWith(['INTEGER', '1e2', 100])]
    #[TestWith(['SMALLINT', '-7.0', -7])]
    public function testReadGivesAnInteger(string $type, string $default, int $expected): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (c {$type} DEFAULT {$default})");

        $read = $this->describeColumns(self::TABLE)[0];

        $this->assertSame($expected, $read->getDefault());
        $this->assertFalse($read->isDefaultExpression());
    }

    /**
     * generate of an earlier version wrote 5 for 5.6. The run sets the default of the file, as in a new database.
     */
    public function testRunSetsTheIntegerOfTheFile(): void
    {
        $dir = $this->getOutputDir('issue-751');
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (c INTEGER DEFAULT 5)');
        $this->generate($dir);
        $this->getPhalconDb()->execute('ALTER TABLE ' . self::TABLE . ' ALTER COLUMN c SET DEFAULT 5.6');

        $this->assertStringContainsString("SET DEFAULT '5'", $this->runFile($dir));
        $this->assertSame(5, $this->describeColumns(self::TABLE)[0]->getDefault());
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
