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

use function array_values;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;

/**
 * A text default that is the name of the time function stays a text. MySQL has the function
 * default only on a DATETIME or TIMESTAMP column.
 *
 * @see https://github.com/phalcon/migrations/issues/526
 */
final class Issue526Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_526';

    public function testCreateTableSqlKeepsTheText(): void
    {
        $this->createTable();
        $schema  = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $columns = $this->getPhalconDb()->listColumns($schema, self::TABLE);

        $sql = $this->getPhalconDb()->getCreateTableSql(
            'issue_526_copy',
            $schema,
            ['columns' => array_values($columns)]
        )['tables'][0];

        $this->assertStringContainsString("`txt` VARCHAR(30) NULL DEFAULT 'CURRENT_TIMESTAMP'", $sql);
        $this->assertStringContainsString("`low` VARCHAR(30) NULL DEFAULT 'current_timestamp'", $sql);
        $this->assertStringContainsString("`fn` VARCHAR(30) NULL DEFAULT 'now()'", $sql);
        $this->assertStringContainsString("`prec` VARCHAR(30) NULL DEFAULT 'CURRENT_TIMESTAMP(3)'", $sql);
        $this->assertStringContainsString("`chr` CHAR(30) NULL DEFAULT 'NOW()'", $sql);
        $this->assertStringContainsString("`en` ENUM('a', 'now()') NULL DEFAULT 'now()'", $sql);
        $this->assertStringContainsString('`ts` TIMESTAMP(0) NULL DEFAULT CURRENT_TIMESTAMP', $sql);
        $this->assertStringContainsString('`dt3` DATETIME(3) NULL DEFAULT CURRENT_TIMESTAMP(3)', $sql);
        $this->assertStringContainsString('`expr` VARCHAR(30) NULL DEFAULT (now())', $sql);
    }

    public function testRunCreatesTableWithTheSameDefaults(): void
    {
        $this->createTable();
        $expected = $this->describeTable();
        $this->generate(__FUNCTION__);

        $this->getPhalconDb()->dropTable(self::TABLE, $_ENV['MYSQL_TEST_DB_DATABASE']);
        $this->runMigration(__FUNCTION__);

        $this->assertSame($expected, $this->describeTable());
        $this->getPhalconDb()->execute(sprintf('INSERT INTO %s (id) VALUES (1)', self::TABLE));
        $row = $this->getPhalconDb()->fetchOne(sprintf('SELECT txt, fn FROM %s', self::TABLE));
        $this->assertSame(['txt' => 'CURRENT_TIMESTAMP', 'fn' => 'now()'], $row);
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            sprintf(
                <<<'SQL'
                CREATE TABLE %s (
                    id   INT NOT NULL PRIMARY KEY,
                    txt  VARCHAR(30) DEFAULT 'CURRENT_TIMESTAMP',
                    low  VARCHAR(30) DEFAULT 'current_timestamp',
                    fn   VARCHAR(30) DEFAULT 'now()',
                    prec VARCHAR(30) DEFAULT 'CURRENT_TIMESTAMP(3)',
                    chr  CHAR(30) DEFAULT 'NOW()',
                    en   ENUM('a', 'now()') DEFAULT 'now()',
                    ts   TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                    dt3  DATETIME(3) NULL DEFAULT CURRENT_TIMESTAMP(3),
                    expr VARCHAR(30) DEFAULT (now())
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
