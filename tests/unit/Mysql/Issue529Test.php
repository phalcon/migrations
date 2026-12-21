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
use function sprintf;
use function str_replace;

/**
 * The default of a FLOAT or DOUBLE column: the read keeps each digit
 *
 * @see https://github.com/phalcon/migrations/issues/529
 */
final class Issue529Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_529';

    public function testCreateTableSqlKeepsEachDigit(): void
    {
        $this->createTable();
        $schema  = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $columns = $this->getPhalconDb()->listColumns($schema, self::TABLE);

        $sql = $this->getPhalconDb()->getCreateTableSql(
            'issue_529_copy',
            $schema,
            ['columns' => array_values($columns)]
        )['tables'][0];

        $this->assertStringContainsString("DEFAULT '0.30000000000000004'", $sql);
        $this->assertStringContainsString("DEFAULT '123456789012.3456'", $sql);
    }

    public function testListColumnsKeepsEachDigit(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $expected = [
            'd' => '0.30000000000000004',
            'e' => '123456789012.3456',
            'f' => '1.1',
            'g' => '1e20',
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
     * A file of an earlier version has the rounded default: the run makes the
     * default the rounded value, as before (upgrade step 52)
     */
    public function testRunOfAnOlderFileSetsTheRoundedValue(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(__FUNCTION__, '"0.30000000000000004"', '"0.3"');

        $this->runMigration(__FUNCTION__);

        $this->assertSame('0.3', $this->describeTable()[1]['def']);
    }

    /**
     * A file of an earlier version has the PHP form of a float, and a person can
     * write a zero after the last digit: the same value is no change
     */
    public function testRunOfAnOlderFileWithThePhpFormChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(__FUNCTION__, '"1e20"', '"1.0E+20"');
        $this->writeOlderFile(__FUNCTION__, '"123456789012.3456"', '"123456789012.34560"');

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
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
                    id INT NOT NULL PRIMARY KEY,
                    d  DOUBLE DEFAULT 0.30000000000000004,
                    e  DOUBLE DEFAULT 123456789012.3456,
                    f  FLOAT DEFAULT 1.1,
                    g  DOUBLE DEFAULT 1e20
                )
                SQL,
                self::TABLE
            )
        );
    }

    /**
     * The default of each column, from the server
     */
    private function describeTable(): array
    {
        return $this->getPhalconDb()->fetchAll(
            "SELECT column_name AS name, column_default AS def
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

    /**
     * The default of one column in the form of an earlier version
     */
    private function writeOlderFile(string $name, string $default, string $older): void
    {
        $file = $this->getOutputPath($name) . '/1.0.0/' . self::TABLE . '.php';
        $code = (string) file_get_contents($file);
        $this->assertStringContainsString("'default' => " . $default, $code);
        file_put_contents($file, str_replace("'default' => " . $default, "'default' => " . $older, $code));
    }
}
