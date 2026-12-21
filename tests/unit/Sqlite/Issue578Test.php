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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Exception\IndexColumnNotInTable;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;

use function array_column;
use function array_keys;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;

/**
 * SQLite takes a name in double quotes that is not a column as a text: an index on a column that
 * the table does not have is made on the text, with no error. The morph stops before it changes
 * the table.
 *
 * @see https://github.com/phalcon/migrations/issues/578
 */
final class Issue578Test extends AbstractSqliteTestCase
{
    private const DIR     = 'sqlite-test/issue-578';
    private const MESSAGE = "The index 'idx_b' of the table 'issue_578' has the column 'b', which the table "
        . 'does not have.';
    private const TABLE   = 'issue_578';

    /**
     * A file with no columns key changes only the keys of a table that exists (#438): with no
     * table, the morph does nothing and does not stop
     */
    public function testRunOfAFileWithNoColumnsForNoTableChangesNothing(): void
    {
        $this->writeFile("['indexes' => [new Index('idx_b', ['b'])]]");

        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertFalse($this->getPhalconDb()->tableExists(self::TABLE, ''));
    }

    public function testRunOfAFileWithNoColumnsStops(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (a INTEGER)');
        $this->writeFile("['indexes' => [new Index('idx_b', ['b'])]]");

        $this->assertStop();

        $this->assertSame([], $this->indexNames());
    }

    /**
     * The file adds the column c: the morph stops before the add
     */
    public function testRunOfALiveTableStops(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (a INTEGER)');
        $this->writeFile(
            "['columns' => [new Column('a', ['type' => Column::TYPE_INTEGER]), "
            . "new Column('c', ['type' => Column::TYPE_INTEGER])], "
            . "'indexes' => [new Index('idx_b', ['b'])]]"
        );

        $this->assertStop();

        $this->assertSame(
            ['a'],
            array_keys($this->getPhalconDb()->listColumns('', self::TABLE))
        );
        $this->assertSame([], $this->indexNames());
    }

    public function testRunOfANewTableStops(): void
    {
        $this->writeFile(
            "['columns' => [new Column('a', ['type' => Column::TYPE_INTEGER])], "
            . "'indexes' => [new Index('idx_b', ['b'])]]"
        );

        $this->assertStop();

        $this->assertFalse($this->getPhalconDb()->tableExists(self::TABLE, ''));
    }

    /**
     * SQLite compares the names in any case: the index is on the column a
     */
    public function testRunOfAnIndexInAnotherCaseMakesTheIndex(): void
    {
        $this->writeFile(
            "['columns' => [new Column('a', ['type' => Column::TYPE_INTEGER])], "
            . "'indexes' => [new Index('idx_a', ['A'])]]"
        );

        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertSame(
            ['a'],
            array_column($this->getPhalconDb()->fetchAll("PRAGMA index_info('idx_a')"), 'name')
        );
    }

    public function testRunOfAnIndexOnAnExpressionMakesTheIndex(): void
    {
        $this->writeFile(
            "['columns' => [new Column('a', ['type' => Column::TYPE_INTEGER])], "
            . "'indexes' => [new Index('idx_e', [new IndexExpression('abs(a)')])]]"
        );

        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertSame(['idx_e'], $this->indexNames());
    }

    /**
     * The table has an index on the text 'b', which an earlier run made: generate writes the part
     * as an expression, so a run of the file does not stop
     */
    public function testRunOfTheGeneratedFileMakesTheIndexOnTheText(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (a INTEGER)');
        $this->getPhalconDb()->execute('CREATE INDEX idx_b ON ' . self::TABLE . ' ("b")');
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir(self::DIR),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertSame(['idx_b'], $this->indexNames());
    }

    private function assertStop(): void
    {
        try {
            $this->runMigration();
            $this->fail('The run did not stop');
        } catch (IndexColumnNotInTable $exception) {
            $this->assertSame(self::MESSAGE, $exception->getMessage());
        }
    }

    /**
     * The names of the indexes of the table, other than the indexes of SQLite
     *
     * @return string[]
     */
    private function indexNames(): array
    {
        return array_column(
            $this->getPhalconDb()->fetchAll(
                "SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = '" . self::TABLE
                . "' AND sql IS NOT NULL ORDER BY name"
            ),
            'name'
        );
    }

    /**
     * The output of the run, with the SQL that it sends
     */
    private function runMigration(): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath(self::DIR),
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * The file of the version 1.0.0, with the definition of the table
     */
    private function writeFile(string $definition): void
    {
        $dir = $this->getOutputDir(self::DIR) . '/1.0.0';
        mkdir($dir);
        file_put_contents(
            $dir . '/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Db\\IndexExpression;\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', " . $definition . ");\n    }\n};\n"
        );
    }
}
