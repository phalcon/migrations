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

use PDOException;
use Phalcon\Migrations\Exception\ReferencedColumnNotInTable;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Version\IncrementalItem;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function array_keys;
use function array_slice;
use function count;
use function file_put_contents;
use function implode;
use function is_dir;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function sprintf;

/**
 * SQLite does not examine the columns of the other table when it makes a foreign key: a run made a
 * foreign key to a column that the other table does not have, with no error.
 *
 * @see https://github.com/phalcon/migrations/issues/606
 */
final class Issue606Test extends AbstractSqliteTestCase
{
    private const LATER   = 'issue_606_z';
    private const MESSAGE = "The foreign key of the column '%s' of the table 'issue_606' refers to the column 'nope', "
        . "which the table '%s' does not have.";
    private const OTHER   = 'issue_606_other';
    private const TABLE   = 'issue_606';

    /**
     * @return array<string, array{0: array<string, bool>}>
     */
    public static function optionsProvider(): array
    {
        return [
            'the log in the database' => [[]],
            'the log in a file'       => [['migrationsInDb' => false]],
            'skip-foreign-checks'     => [['skip-foreign-checks' => true]],
        ];
    }

    /**
     * @return array<string, array{0: list<string>, 1: string, 2: list<string>, 3: string}>
     */
    public static function wrongReferenceProvider(): array
    {
        return [
            'one wrong column of two' => [['1.0.0'], self::OTHER, ['id', 'nope'], 'a'],
            'the other table is new'  => [['1.0.1'], self::OTHER, ['nope'], 'id'],
            'the other table is live' => [['1.0.0'], self::OTHER, ['nope'], 'id'],
            'the table itself'        => [[], self::TABLE, ['nope'], 'id'],
        ];
    }

    /**
     * A direct call of migrate() has no transaction: the new table does not stay
     */
    public function testMigrateStops(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::OTHER . ' (id INTEGER)');
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::TABLE, ['id'], self::OTHER, ['nope']);
        Migration::setup(static::getMigrationsConfig());
        Migration::setMigrationPath($dir);

        try {
            Migration::migrate(self::TABLE, new IncrementalItem('0.0.0'), new IncrementalItem('1.0.0'));
            $this->fail('migrate() did not stop');
        } catch (ReferencedColumnNotInTable $exception) {
            $this->assertSame(sprintf(self::MESSAGE, 'id', self::OTHER), $exception->getMessage());
        }

        $this->assertFalse($this->getPhalconDb()->tableExists(self::TABLE));
    }

    /**
     * The version 1.0.1 dropped the table: the rollback makes it again from the file of 1.0.0
     */
    public function testRollbackThatMakesTheTableAgainStops(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::OTHER, ['id']);
        $this->writeTable($dir, '1.0.0', self::TABLE, ['id'], self::OTHER, ['id']);
        $this->writeFile($dir, '1.0.1', self::TABLE, "\$this->dropTable('" . self::TABLE . "');");
        $this->runMigration($dir);
        $this->writeTable($dir, '1.0.0', self::TABLE, ['id'], self::OTHER, ['nope']);

        try {
            $this->runMigration($dir, ['version' => '1.0.0']);
            $this->fail('The rollback did not stop');
        } catch (ReferencedColumnNotInTable) {
            $this->assertFalse($this->getPhalconDb()->tableExists(self::TABLE));
        }
    }

    /**
     * The file of the other table comes later in the version and adds the column
     */
    public function testRunOfAColumnThatALaterFileAddsMakesTheForeignKey(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::OTHER, ['id']);
        $this->writeTable($dir, '1.0.1', self::OTHER, ['id', 'code']);
        $this->writeTable($dir, '1.0.1', self::TABLE, ['id'], self::OTHER, ['code']);

        $this->runMigration($dir);

        $this->assertSame(['code'], $this->referencedColumns());
    }

    /**
     * The file of the other table comes later in the version and renames the column: SQLite
     * changes the foreign key of the new table
     */
    public function testRunOfAColumnThatALaterFileRenamesMakesTheForeignKey(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::OTHER, ['id', 'code']);
        $this->writeTable($dir, '1.0.1', self::OTHER, ['id', 'number']);
        $this->writeTable($dir, '1.0.1', self::TABLE, ['id'], self::OTHER, ['code']);

        $this->runMigration($dir);

        $this->assertSame(['number'], $this->referencedColumns());
    }

    /**
     * SQLite compares the names of the tables and of the columns in any case
     */
    public function testRunOfAnotherLetterCaseMakesTheForeignKey(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::OTHER, ['id']);
        $this->writeTable($dir, '1.0.0', self::TABLE, ['id'], 'Issue_606_Other', ['ID']);

        $this->runMigration($dir);

        $this->assertSame(['ID'], $this->referencedColumns());
    }

    /**
     * A later file of the version drops the table, and makes it with a foreign key that has no
     * columns: SQLite takes the primary key of the other table
     */
    public function testRunOfATableThatALaterFileMakesAgainDoesNotStop(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::OTHER, ['id']);
        $this->writeTable($dir, '1.0.1', self::TABLE, ['id'], self::OTHER, ['nope']);
        $this->writeFile($dir, '1.0.1', self::LATER, '', 'DROP TABLE ' . self::TABLE, sprintf(
            'CREATE TABLE %s (id INTEGER REFERENCES %s)',
            self::TABLE,
            self::OTHER
        ));

        $this->runMigration($dir);

        $this->assertSame([null], $this->referencedColumns());
    }

    /**
     * @param list<string> $versions The versions with a file of the other table
     * @param list<string> $columns
     */
    #[DataProvider('wrongReferenceProvider')]
    public function testRunStops(array $versions, string $referencedTable, array $columns, string $column): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        foreach ($versions as $version) {
            $this->writeTable($dir, $version, self::OTHER, ['id']);
        }
        $this->writeTable($dir, '1.0.1', self::TABLE, ['id', 'a'], $referencedTable, $columns);

        try {
            $this->runMigration($dir);
            $this->fail('The run did not stop');
        } catch (ReferencedColumnNotInTable $exception) {
            $this->assertSame(sprintf(self::MESSAGE, $column, $referencedTable), $exception->getMessage());
        }

        $this->assertFalse($this->getPhalconDb()->tableExists(self::TABLE));
    }

    /**
     * The other changes of the version go back, and the corrected version runs
     *
     * @param array<string, bool> $options
     */
    #[DataProvider('optionsProvider')]
    public function testRunThatStopsLeavesNoChange(array $options): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::OTHER, ['id']);
        $this->writeTable($dir, '1.0.1', self::OTHER, ['id', 'code']);
        $this->writeTable($dir, '1.0.1', self::TABLE, ['id'], self::OTHER, ['nope']);
        $this->writeFile($dir, '1.0.1', self::LATER, '', 'INSERT INTO ' . self::OTHER . ' (id) VALUES (1)');

        $this->assertStops($dir, $options);

        $db = $this->getPhalconDb();
        $this->assertSame(['id'], array_keys($db->listColumns('', self::OTHER)));
        $this->assertFalse($db->tableExists(self::TABLE));

        $this->writeTable($dir, '1.0.1', self::TABLE, ['id'], self::OTHER, ['code']);
        $this->runMigration($dir, $options);

        $this->assertSame(['code'], $this->referencedColumns());
        $this->assertCount(1, $db->fetchAll('SELECT id FROM ' . self::OTHER));
    }

    /**
     * SQL of a method ends the transaction of the version: no rollback removes the table
     */
    public function testRunWithACommitDropsTheTable(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::OTHER, ['id']);
        $this->writeTable($dir, '1.0.1', self::TABLE, ['id'], self::OTHER, ['nope']);
        $this->writeFile($dir, '1.0.1', self::LATER, '', 'COMMIT');

        $this->assertStops($dir);

        $this->assertSame([self::OTHER], $this->tables());
    }

    public function testRunWithNoOtherTableMakesTheForeignKey(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::TABLE, ['id'], self::OTHER, ['nope']);

        $this->runMigration($dir);

        $this->assertSame(['nope'], $this->referencedColumns());
    }

    /**
     * The next run makes no check of a table that exists: each new table with a wrong foreign key
     * goes, also when the version stops for another cause
     */
    public function testRunWithNoTransactionDropsTheTables(): void
    {
        $dir     = $this->getOutputDir(__FUNCTION__);
        $options = ['skip-transaction' => true];
        $this->writeTable($dir, '1.0.0', self::OTHER, ['id']);
        $this->writeTable($dir, '1.0.1', self::TABLE, ['id'], self::OTHER, ['nope']);
        $this->writeTable($dir, '1.0.1', 'issue_606_good', ['id'], self::OTHER, ['id']);
        $this->writeTable($dir, '1.0.1', 'issue_606_two', ['id'], self::OTHER, ['nope']);

        $this->assertStops($dir, $options);
        $this->assertSame([self::OTHER, 'issue_606_good'], $this->tables());

        $this->assertStops($dir, $options);

        $this->writeFile($dir, '1.0.1', self::LATER, '', 'SELECT nope');
        try {
            $this->runMigration($dir, $options);
            $this->fail('The run did not stop');
        } catch (PDOException) {
            $this->assertSame([self::OTHER, 'issue_606_good'], $this->tables());
        }
    }

    /**
     * @param array<string, bool|string> $options
     */
    private function assertStops(string $dir, array $options = []): void
    {
        try {
            $this->runMigration($dir, $options);
            $this->fail('The run did not stop');
        } catch (ReferencedColumnNotInTable $exception) {
            $this->assertSame(sprintf(self::MESSAGE, 'id', self::OTHER), $exception->getMessage());
        }
    }

    /**
     * The columns that the foreign key of the table refers to. The run has its own connection: the
     * PRAGMA alone gives the old schema, a SELECT reads the schema again.
     *
     * @return array<int, string|null>
     */
    private function referencedColumns(): array
    {
        $db = $this->getPhalconDb();
        $db->fetchAll('SELECT * FROM ' . self::TABLE);

        return array_column($db->fetchAll('PRAGMA foreign_key_list(' . self::TABLE . ')'), 'to');
    }

    /**
     * @param array<string, bool|string> $options
     */
    private function runMigration(string $dir, array $options = []): void
    {
        ob_start();
        try {
            Migrations::run($options + [
                'config'         => static::getMigrationsConfig(),
                'directory'      => $dir,
                'migrationsDir'  => $dir,
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The tables of the test
     *
     * @return string[]
     */
    private function tables(): array
    {
        return array_column(
            $this->getPhalconDb()->fetchAll(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'issue_606%' ORDER BY name DESC"
            ),
            'name'
        );
    }

    /**
     * A file with the code of morph(), and the SQL statements of up()
     */
    private function writeFile(
        string $dir,
        string $version,
        string $table,
        string $morph,
        string ...$statements
    ): void {
        $up = '';
        foreach ($statements as $statement) {
            $up .= '        $this->getConnection()->execute(\'' . $statement . "');\n";
        }
        if (!is_dir($dir . '/' . $version)) {
            mkdir($dir . '/' . $version);
        }
        file_put_contents(
            $dir . '/' . $version . '/' . $table . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Reference;\n"
            . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . '        ' . $morph . "\n    }\n\n    public function up(): void\n    {\n" . $up . "    }\n};\n"
        );
    }

    /**
     * A file with integer columns, and a foreign key of its first columns
     *
     * @param list<string> $columns
     * @param list<string> $referencedColumns
     */
    private function writeTable(
        string $dir,
        string $version,
        string $table,
        array $columns,
        string $referencedTable = '',
        array $referencedColumns = []
    ): void {
        $code = [];
        foreach ($columns as $column) {
            $code[] = "new Column('" . $column . "', ['type' => Column::TYPE_INTEGER, 'notNull' => false])";
        }
        $references = $referencedTable === '' ? '' : sprintf(
            "new Reference('issue_606_fk', ['referencedTable' => '%s', 'columns' => ['%s'],"
            . " 'referencedColumns' => ['%s']])",
            $referencedTable,
            implode("', '", array_slice($columns, 0, count($referencedColumns))),
            implode("', '", $referencedColumns)
        );

        $this->writeFile(
            $dir,
            $version,
            $table,
            "\$this->morphTable('" . $table . "', ['columns' => [" . implode(', ', $code)
            . "], 'references' => [" . $references . ']]);'
        );
    }
}
