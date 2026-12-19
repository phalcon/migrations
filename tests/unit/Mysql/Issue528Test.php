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
use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_replace_callback;
use function sprintf;
use function str_repeat;

/**
 * The default of a DECIMAL column: the read keeps each digit
 *
 * @see https://github.com/phalcon/migrations/issues/528
 */
final class Issue528Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_528';

    public function testCreateTableSqlKeepsEachDigit(): void
    {
        $this->createTable();
        $schema  = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $columns = $this->getPhalconDb()->listColumns($schema, self::TABLE);

        $sql = $this->getPhalconDb()->getCreateTableSql(
            'issue_528_copy',
            $schema,
            ['columns' => array_values($columns)]
        )['tables'][0];

        $this->assertStringContainsString("DEFAULT '12345678901234567890.123456789'", $sql);
        $this->assertStringContainsString("DEFAULT '" . $this->huge() . "'", $sql);
    }

    public function testListColumnsKeepsEachDigit(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $expected = [
            'scaled' => '1.50',
            'neg'    => '-1.50',
            'zero'   => '0.00',
            'wide'   => '123456789012.3456',
            'prec'   => '12345678901234567890.123456789',
            'huge'   => $this->huge(),
        ];
        foreach ($expected as $name => $default) {
            $this->assertSame($default, $columns[$name]->getDefault(), $name);
            $this->assertFalse($columns[$name]->isDefaultExpression(), $name);
        }
    }

    public function testRunCreatesTableWithTheSameDefaults(): void
    {
        $this->createTable();
        $expected = $this->describeTable();
        $this->generate(__FUNCTION__);

        $this->getPhalconDb()->dropTable(self::TABLE, $_ENV['MYSQL_TEST_DB_DATABASE']);
        $this->runMigration(__FUNCTION__);

        $this->assertSame($expected, $this->describeTable());
    }

    /**
     * A file of an earlier version has the default as a float: the run makes
     * the default the rounded value (upgrade step 38)
     */
    public function testRunOfAnOlderFileSetsTheRoundedValue(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(
            __FUNCTION__,
            '/\'default\' => "12345678901234567890\.123456789",/',
            '\'default\' => "1.2345678901235E+19",'
        );

        $this->runMigration(__FUNCTION__);

        $this->getPhalconDb()->execute(sprintf('INSERT INTO %s (id) VALUES (1)', self::TABLE));
        $row = $this->getPhalconDb()->fetchOne(sprintf('SELECT prec FROM %s', self::TABLE));
        $this->assertSame('12345678901235000000.000000000', $row['prec']);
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
                    id     INT NOT NULL PRIMARY KEY,
                    scaled DECIMAL(5,2) DEFAULT 1.5,
                    neg    DECIMAL(5,2) DEFAULT -1.5,
                    zero   DECIMAL(5,2) DEFAULT -0.0,
                    wide   DECIMAL(20,4) DEFAULT 123456789012.3456,
                    prec   DECIMAL(30,9) DEFAULT 12345678901234567890.123456789,
                    huge   DECIMAL(65,5) DEFAULT %s
                )
                SQL,
                self::TABLE,
                $this->huge()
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
     * The largest value of DECIMAL(65,5). As a float it is 1.0E+60, which the column cannot hold.
     * The scale is not 0: a column with the scale 0 changes at each run (#530).
     */
    private function huge(): string
    {
        return str_repeat('9', 60) . '.' . str_repeat('9', 5);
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

    /**
     * The default of one column in the form of an earlier version
     */
    private function writeOlderFile(string $name, string $pattern, string $older): void
    {
        $file = $this->getOutputPath($name) . '/1.0.0/' . self::TABLE . '.php';
        file_put_contents(
            $file,
            (string) preg_replace_callback($pattern, static fn(): string => $older, (string) file_get_contents($file))
        );
    }
}
