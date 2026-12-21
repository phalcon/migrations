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

use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_quote;
use function preg_replace;
use function sprintf;

/**
 * MySQL shows the time function as CURRENT_TIMESTAMP, MariaDB as current_timestamp(). A file
 * with another form of the same function changes no column.
 *
 * @see https://github.com/phalcon/migrations/issues/537
 */
final class Issue537Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_537';

    /**
     * Another precision is a change: MySQL refuses a precision that is not the precision of the
     * column, so the run stops with the error of the server
     */
    public function testRunOfAFileWithAnotherPrecisionSendsTheChange(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->replace(__FUNCTION__, [['d3', 'default', 'CURRENT_TIMESTAMP(3)', 'CURRENT_TIMESTAMP']]);

        $this->expectExceptionMessage("Invalid default value for 'd3'");

        $this->runMigration(__FUNCTION__);
    }

    /**
     * On a VARCHAR column, the name of the function is a text (#526): another text is a change
     */
    public function testRunOfAFileWithAnotherTextChangesTheColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->replace(__FUNCTION__, [['v', 'default', 'current_timestamp()', 'CURRENT_TIMESTAMP']]);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringContainsString('CHANGE COLUMN `v`', $output);
        $this->assertSame('CURRENT_TIMESTAMP', $this->describeTable()[4]['def']);
    }

    public function testRunOfAFileWithTheOtherFormChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->replace(__FUNCTION__, [
            ['d', 'default', 'CURRENT_TIMESTAMP', 'current_timestamp()'],
            ['d', 'onUpdate', 'CURRENT_TIMESTAMP', 'LOCALTIMESTAMP'],
            ['d3', 'default', 'CURRENT_TIMESTAMP(3)', 'current_timestamp(3)'],
            ['d3', 'onUpdate', 'CURRENT_TIMESTAMP(3)', 'NOW(3)'],
            ['n', 'default', 'CURRENT_TIMESTAMP', 'NOW()'],
        ]);
        $expected = $this->describeTable();

        $first = $this->runMigration(__FUNCTION__);
        $this->getPhalconDb()->execute('DELETE FROM phalcon_migrations');
        $second = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('CHANGE COLUMN', $first);
        $this->assertStringNotContainsString('CHANGE COLUMN', $second);
        $this->assertSame($expected, $this->describeTable());
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            sprintf(
                <<<'SQL'
                CREATE TABLE %s (
                    id INT NOT NULL PRIMARY KEY,
                    d  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    d3 DATETIME(3) NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
                    n  DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                    v  VARCHAR(30) DEFAULT 'current_timestamp()'
                )
                SQL,
                self::TABLE
            )
        );
    }

    /**
     * The default and the extra of each column, from the server
     */
    private function describeTable(): array
    {
        return $this->getPhalconDb()->fetchAll(
            "SELECT column_name AS name, column_default AS def, extra AS extra
             FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = '" . self::TABLE . "'
             ORDER BY ordinal_position"
        );
    }

    private function generate(string $name): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($name),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * Puts another text in an option of a column of the file
     *
     * @param list<array{string, string, string, string}> $changes The column, the option, the
     *                                                              text and the new text
     */
    private function replace(string $name, array $changes): void
    {
        $file = $this->getOutputPath($name) . '/1.0.0/' . self::TABLE . '.php';
        $code = (string) file_get_contents($file);
        foreach ($changes as [$column, $option, $text, $new]) {
            $count = 0;
            $code  = (string) preg_replace(
                sprintf('/(\'%s\',\s*\[[^\]]*?\'%s\' => )"%s"/s', $column, $option, preg_quote($text, '/')),
                '${1}"' . $new . '"',
                $code,
                -1,
                $count
            );
            $this->assertSame(1, $count, $column . ' ' . $option);
        }

        file_put_contents($file, $code);
    }

    /**
     * The output of the run, with the SQL that it sends
     */
    private function runMigration(string $name): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath($name),
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }
}
