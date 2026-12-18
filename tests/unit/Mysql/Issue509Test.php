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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Exception\FailedToModifyColumn;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use ReflectionMethod;

use function array_column;
use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;
use function str_replace;

/**
 * The escapes of the ENUM and SET values in column_type: \0, \n, \r and \\
 *
 * @see https://github.com/phalcon/migrations/issues/509
 */
final class Issue509Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_509';

    public function testBuildColumnDecodesEachEscapeOfTheValues(): void
    {
        $method = new ReflectionMethod($this->getPhalconDb(), 'buildColumn');

        /** @var Column $column */
        $column = $method->invoke(
            $this->getPhalconDb(),
            [
                'name'     => 'kind',
                'type'     => 'enum',
                'extended' => <<<'TXT'
                    enum('a\0b','c\nd','e\rf','g\\h','i\\nj','k''l')
                    TXT,
            ],
            true,
            null
        );

        // 'i\\nj' is a backslash and the letter n, not a new line
        $this->assertSame(["a\0b", "c\nd", "e\rf", 'g\\h', 'i\\nj', "k'l"], $column->getOptions());
    }

    public function testListColumnsDecodesTheEscapesOfTheValues(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        // MySQL gives a tab with no escape
        $this->assertSame(["a\nb", 'c\\d', "it's", "e\rf", "g\0h", "i\tj"], $columns['kind']->getOptions());
        $this->assertSame(["x\ny", 'z'], $columns['tags']->getOptions());
    }

    public function testRunCreatesTableWithTheSameValues(): void
    {
        $this->createTable();
        $expected = $this->describeTable();
        $this->generate(__FUNCTION__);

        $this->getPhalconDb()->dropTable(self::TABLE, $_ENV['MYSQL_TEST_DB_DATABASE']);
        $this->runMigration(__FUNCTION__);

        $this->assertSame($expected, $this->describeTable());

        $this->insertRow();
        $row = $this->getPhalconDb()->fetchOne('SELECT kind FROM ' . self::TABLE);
        $this->assertSame("a\nb", $row['kind']);
    }

    /**
     * A file of an earlier version has a backslash and the letter n in place of
     * the new line: the file wins (upgrade step 32)
     */
    public function testRunOfAnOlderFileChangesTheValues(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(__FUNCTION__);

        $this->runMigration(__FUNCTION__);

        $types = array_column($this->describeTable(), 'type', 'name');
        $this->assertStringContainsString("'a\\\\nb'", $types['kind']);
    }

    public function testRunOfAnOlderFileStopsOnARowWithTheValue(): void
    {
        $this->createTable();
        $this->insertRow();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(__FUNCTION__);

        $this->expectException(FailedToModifyColumn::class);

        $this->runMigration(__FUNCTION__);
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
                    kind ENUM('a\nb', 'c\\d', 'it''s', 'e\rf', 'g\0h', 'i\tj') NOT NULL,
                    tags SET('x\ny', 'z') NULL
                )
                SQL,
                self::TABLE
            )
        );
    }

    /**
     * The type, the default and the null flag of each column, from the server
     */
    private function describeTable(): array
    {
        return $this->getPhalconDb()->fetchAll(
            "SELECT column_name AS name, column_type AS type, column_default AS def, is_nullable AS nullable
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

    private function insertRow(): void
    {
        $this->getPhalconDb()->execute(
            'INSERT INTO ' . self::TABLE . ' (id, kind) VALUES (1, :kind)',
            ['kind' => "a\nb"]
        );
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
     * The value with the new line in the form of an earlier version: 'a\\nb'
     * in place of "a\nb"
     */
    private function writeOlderFile(string $name): void
    {
        $file = $this->getOutputPath($name) . '/1.0.0/' . self::TABLE . '.php';
        file_put_contents(
            $file,
            str_replace('"a\nb"', "'a\\\\nb'", (string) file_get_contents($file))
        );
    }
}
