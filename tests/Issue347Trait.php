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

namespace Phalcon\Migrations\Tests;

use Phalcon\Migrations\Console\Color;
use Phalcon\Migrations\Exception\DatabaseTableNotFound;
use Phalcon\Migrations\Exception\FailedToAddForeignKey;
use Phalcon\Migrations\Exception\MissedVersionSharesTables;
use Phalcon\Migrations\Exception\RollbackDropsTablesWithData;
use Phalcon\Migrations\Exception\TablePrefixNoMatch;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Version\ItemCollection;
use Throwable;

use function file_get_contents;
use function file_put_contents;
use function glob;
use function is_dir;
use function mkdir;
use function ob_get_clean;
use function ob_start;
use function substr_count;

/**
 * Table drops: a drop file (a table file whose morph() calls $this->dropTable()) drops its table,
 * generate writes the drops, and a rollback drops an empty table that the version created.
 *
 * @see https://github.com/phalcon/migrations/issues/347
 */
trait Issue347Trait
{
    use VersionFilesTrait;

    /**
     * A direct migrate() rollback reads the rows of a table that it drops first, as run does
     */
    public function testDirectMigrateRollbackOfACreatedTableWithRowsStops(): void
    {
        $this->writeCreatedTable();
        $this->runVersions();
        Migration::getAdapter()->execute('INSERT INTO issue_347_b (id) VALUES (1)');

        $error = $this->rollBackDirectly('issue_347_b');

        $this->assertInstanceOf(RollbackDropsTablesWithData::class, $error);
        $this->assertSame($this->rowsMessage('1.1.0', 'issue_347_b'), $error->getMessage());
        $this->assertSame([1], $this->ids('issue_347_b'));
    }

    /**
     * The rows check of a direct migrate() rollback stops only a drop: a table that the earlier
     * file defines keeps its rows
     */
    public function testDirectMigrateRollbackOfAKeptTableWithRowsRuns(): void
    {
        $this->writeCreatedTable();
        $this->runVersions();
        Migration::getAdapter()->execute('INSERT INTO issue_347_a (id) VALUES (1)');

        $error = $this->rollBackDirectly('issue_347_a');

        $this->assertNull($error);
        $this->assertSame([1], $this->ids('issue_347_a'));
    }

    /**
     * PostgreSQL and SQLite keep one name space for the indexes of a schema: the drop runs first
     */
    public function testDropAndCreateWithTheSameIndexNameRuns(): void
    {
        $this->writeTable('1.0.0', 'issue_347_old', ['id', 'x'], [], [], ['x']);
        $this->writeDrop('1.1.0', 'issue_347_old');
        $this->writeTable('1.1.0', 'issue_347_a', ['id', 'x'], [], [], ['x']);
        $this->replaceInFile('1.1.0', 'issue_347_a', "'issue_347_a_x'", "'issue_347_old_x'");

        [$output, $error] = $this->runVersions();

        $this->assertNull($error, $output);
        $this->assertNotContains('issue_347_old', $this->tables());
        $this->assertContains('issue_347_old_x', $this->indexNames('issue_347_a'));
    }

    /**
     * Each version step reads its own files: the step of 1.2.0 reads the drop file of 1.2.0, not
     * the definition of 1.1.0, and runs the drop first. The read and the drop run the morph() of
     * the drop file two times, also on MySQL, where the index names are for each table.
     */
    public function testDropInTheSecondVersionOfARunRunsFirst(): void
    {
        $this->writeTable('1.0.0', 'issue_347_b', ['id', 'x'], [], [], ['x']);
        $this->writeTable('1.1.0', 'issue_347_b', ['id', 'x'], [], [], ['x']);
        $this->writeDrop('1.2.0', 'issue_347_b', "echo 'morph of issue_347_b'; \$this->dropTable('issue_347_b');");
        $this->writeTable('1.2.0', 'issue_347_a', ['id', 'x'], [], [], ['x']);
        $this->replaceInFile('1.2.0', 'issue_347_a', "'issue_347_a_x'", "'issue_347_b_x'");

        [$output, $error] = $this->runVersions();

        $this->assertNull($error, $output);
        $this->assertNotContains('issue_347_b', $this->tables());
        $this->assertSame(['1.0.0', '1.1.0', '1.2.0'], $this->logged());
        $this->assertSame(2, substr_count($output, 'morph of issue_347_b'));
    }

    /**
     * The usual output of generate for a drop with a foreign key: in 1.1.0, issue_347_b keeps its
     * rows and has no key to issue_347_a, and issue_347_a drops. On SQLite, the morph does not drop
     * a foreign key (a known limit), and the database does not check it.
     */
    public function testDropOfATableThatAnotherTableOfTheVersionReferredToRuns(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->writeTable('1.0.0', 'issue_347_b', ['id', 'a_id'], ['a_id' => ['issue_347_a', 'id']]);
        $this->runVersions();
        Migration::getAdapter()->execute('INSERT INTO issue_347_a (id) VALUES (1)');
        Migration::getAdapter()->execute('INSERT INTO issue_347_b (id, a_id) VALUES (1, 1)');
        $this->writeDrop('1.1.0', 'issue_347_a');
        $this->writeTable('1.1.0', 'issue_347_b', ['id', 'a_id']);

        [$output, $error] = $this->runVersions();

        $this->assertNull($error, $output);
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
        $this->assertNotContains('issue_347_a', $this->tables());
        $this->assertSame([1], $this->ids('issue_347_b'));
        if ($this->changesKeys()) {
            $this->assertSame([], $this->referencedTables('issue_347_b'));
        }
    }

    /**
     * The table that refers to the other table drops first
     */
    public function testDropOfTwoTablesWithAForeignKeyBetweenThemRuns(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->writeTable('1.0.0', 'issue_347_b', ['id', 'a_id'], ['a_id' => ['issue_347_a', 'id']]);
        $this->writeDrop('1.1.0', 'issue_347_a');
        $this->writeDrop('1.1.0', 'issue_347_b');

        [$output, $error] = $this->runVersions();

        $this->assertNull($error, $output);
        $this->assertNotContains('issue_347_a', $this->tables());
        $this->assertNotContains('issue_347_b', $this->tables());

        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error, $output);
        $this->assertSame(['issue_347_a'], $this->referencedTables('issue_347_b'));
    }

    /**
     * dropTable() is public: code outside a migration file can call it
     */
    public function testDropTableOfAMigrationObjectDropsTheTable(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->runVersions();

        (new class extends Migration {
        })->dropTable('issue_347_a');

        $this->assertNotContains('issue_347_a', $this->tables());
    }

    /**
     * The package finds a drop by the morph() of the file, not by its text: a drop with no
     * dropTable text in the file runs first
     */
    public function testDropWithNoDropTableTextRunsFirst(): void
    {
        $this->writeTable('1.0.0', 'issue_347_old', ['id', 'x'], [], [], ['x']);
        $this->writeDrop('1.1.0', 'issue_347_old', "\$this->{'drop' . 'Table'}('issue_347_old');");
        $this->writeTable('1.1.0', 'issue_347_a', ['id', 'x'], [], [], ['x']);
        $this->replaceInFile('1.1.0', 'issue_347_a', "'issue_347_a_x'", "'issue_347_old_x'");

        [$output, $error] = $this->runVersions();

        $this->assertNull($error, $output);
        $this->assertNotContains('issue_347_old', $this->tables());
        $this->assertContains('issue_347_old_x', $this->indexNames('issue_347_a'));
    }

    public function testDryGenerateAfterADropPrintsTheLineAndWritesNoFile(): void
    {
        $this->runAndDropTables(['issue_347_a', 'issue_347_b'], ['issue_347_b']);

        [$output, $error] = $this->generateVersion('1.1.0', ['dry' => true]);

        $this->assertNull($error, $output);
        $this->assertStringContainsString(Color::info('Version 1.1.0 drops the table issue_347_b'), $output);
        $this->assertDirectoryDoesNotExist($this->dir . '/1.1.0');
    }

    /**
     * A dry run reads the rows too, and changes nothing
     */
    public function testDryRollbackOfACreatedTableWithRowsStops(): void
    {
        $this->writeCreatedTable();
        $this->runVersions();
        Migration::getAdapter()->execute('INSERT INTO issue_347_b (id) VALUES (1)');

        [, $error] = $this->runVersions(['dry' => true, 'version' => '1.0.0']);

        $this->assertInstanceOf(RollbackDropsTablesWithData::class, $error);
        $this->assertSame($this->rowsMessage('1.1.0', 'issue_347_b'), $error->getMessage());
        $this->assertSame([1], $this->ids('issue_347_b'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * The collect mode of export sends no SQL: the table stays
     */
    public function testExportAfterADropHasNoTableAndChangesNothing(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->writeTable('1.0.0', 'issue_347_b', ['id']);
        $this->runVersions();
        $this->writeDrop('1.1.0', 'issue_347_b');

        $sql = $this->exportSql();

        $this->assertStringContainsString('issue_347_a', $sql);
        $this->assertStringNotContainsString('issue_347_b', $sql);
        $this->assertContains('issue_347_b', $this->tables());
    }

    /**
     * The name of a table file of only digits stays a string
     */
    public function testExportWithATableFileOfOnlyDigitsWritesItsTable(): void
    {
        $this->writeTable('1.0.0', '2024', ['id']);

        $sql = $this->exportSql();

        $this->assertStringContainsString('CREATE TABLE', $sql);
        $this->assertStringContainsString('2024', $sql);
    }

    public function testGenerateAfterADropWritesTheDropFile(): void
    {
        $this->runAndDropTables(['issue_347_a', 'issue_347_b'], ['issue_347_b']);

        [$output, $error] = $this->generateVersion('1.1.0');

        $this->assertNull($error, $output);
        $this->assertStringStartsWith(Color::info('Version 1.1.0 drops the table issue_347_b') . PHP_EOL, $output);
        $this->assertFileExists($this->dir . '/1.1.0/issue_347_a.php');
        $this->assertDropFile('1.1.0', 'issue_347_b');

        [$output, $error] = $this->runVersions();

        $this->assertNull($error, $output);
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * The newest file of the dropped table is its drop file: no table is alive and missing
     */
    public function testGenerateAfterAGeneratedDropFindsNoChange(): void
    {
        $this->runAndDropTables(['issue_347_a', 'issue_347_b'], ['issue_347_b']);
        $this->generateVersion('1.1.0');
        $this->assertDropFile('1.1.0', 'issue_347_b');

        [$output, $error] = $this->generateVersion('1.2.0');

        $this->assertNull($error, $output);
        $this->assertStringContainsString('Nothing to generate: no table changed since the last version', $output);
        $this->assertDirectoryDoesNotExist($this->dir . '/1.2.0');
    }

    /**
     * A guard: a database with no table is not a drop of all the tables
     */
    public function testGenerateOnADatabaseWithOnlyTheLogTableWritesNoDrop(): void
    {
        $this->runAndDropTables(['issue_347_a'], ['issue_347_a']);

        [$output, $error] = $this->generateVersion('1.1.0');

        $this->assertNull($error, $output);
        $this->assertStringContainsString('Nothing to generate. You should create tables first.', $output);
        $this->assertStringNotContainsString('drops the table', $output);
        $this->assertFileDoesNotExist($this->dir . '/1.1.0/issue_347_a.php');
    }

    public function testGenerateWithAListOfADroppedTableWritesOnlyTheDrop(): void
    {
        $this->runAndDropTables(['issue_347_a', 'issue_347_b'], ['issue_347_b']);

        [$output, $error] = $this->generateVersion('1.1.0', ['tableName' => 'issue_347_b']);

        $this->assertNull($error, $output);
        $this->assertSame([$this->dir . '/1.1.0/issue_347_b.php'], glob($this->dir . '/1.1.0/*'));
        $this->assertDropFile('1.1.0', 'issue_347_b');
    }

    /**
     * The same guard for a list: a database with no table is probably not the correct database (#782)
     */
    public function testGenerateWithAListOnADatabaseWithOnlyTheLogTableStops(): void
    {
        $this->runAndDropTables(['issue_347_a'], ['issue_347_a']);

        [$output, $error] = $this->generateVersion('1.1.0', ['tableName' => 'issue_347_a']);

        $this->assertInstanceOf(DatabaseTableNotFound::class, $error);
        $this->assertStringNotContainsString('drops the table', $output);
        $this->assertDirectoryDoesNotExist($this->dir . '/1.1.0');
    }

    public function testGenerateWithAListWritesTheDropOfAListedTable(): void
    {
        $this->runAndDropTables(['issue_347_a', 'issue_347_b', 'issue_347_c'], ['issue_347_b', 'issue_347_c']);

        [$output, $error] = $this->generateVersion('1.1.0', ['tableName' => 'issue_347_a,issue_347_b']);

        $this->assertNull($error, $output);
        $this->assertFileExists($this->dir . '/1.1.0/issue_347_a.php');
        $this->assertDropFile('1.1.0', 'issue_347_b');
        $this->assertFileDoesNotExist($this->dir . '/1.1.0/issue_347_c.php');
    }

    /**
     * A guard: a prefix with no table in the database keeps its error
     */
    public function testGenerateWithAPrefixWithNoTableInTheDatabaseStops(): void
    {
        $this->runAndDropTables(['issue_347_a', 'other_347_c'], ['issue_347_a']);

        [, $error] = $this->generateVersion('1.1.0', ['tableName' => 'issue_347_*']);

        $this->assertInstanceOf(TablePrefixNoMatch::class, $error);
        $this->assertFileDoesNotExist($this->dir . '/1.1.0/issue_347_a.php');
    }

    public function testGenerateWithAPrefixWritesOnlyTheDropsOfThePrefix(): void
    {
        $this->runAndDropTables(['issue_347_a', 'issue_347_b', 'other_347_c'], ['issue_347_b', 'other_347_c']);

        [$output, $error] = $this->generateVersion('1.1.0', ['tableName' => 'issue_347_*']);

        $this->assertNull($error, $output);
        $this->assertFileExists($this->dir . '/1.1.0/issue_347_a.php');
        $this->assertDropFile('1.1.0', 'issue_347_b');
        $this->assertFileDoesNotExist($this->dir . '/1.1.0/other_347_c.php');
    }

    /**
     * The name of a table file of only digits stays a string: the table that the database does
     * not have gets its drop file
     */
    public function testGenerateWithATableFileOfOnlyDigitsWritesItsDrop(): void
    {
        $this->runAndDropTables(['issue_347_a'], []);
        $this->writeTable('1.0.0', '2024', ['id']);

        [$output, $error] = $this->generateVersion('1.1.0');

        $this->assertNull($error, $output);
        $this->assertDropFile('1.1.0', '2024');
    }

    /**
     * A guard: the #346 stop reads the text of the files, so it passes before the change
     */
    public function testMissedDropOfATableOfAHigherLoggedVersionStops(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->writeTable('1.1.0', 'issue_347_a', ['id', 'x']);
        $this->runVersions();
        $this->writeDrop('1.0.5', 'issue_347_a');

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(MissedVersionSharesTables::class, $error);
        $this->assertSame(['id', 'x'], $this->columnNames('issue_347_a'));
    }

    /**
     * The morph() of a drop file runs two times in its version on all the databases: the read of
     * the definitions, then the drop
     */
    public function testMorphOfADropFileRunsTwoTimesInAVersion(): void
    {
        $this->writeTable('1.0.0', 'issue_347_b', ['id']);
        $this->writeDrop('1.1.0', 'issue_347_b', "echo 'morph of issue_347_b'; \$this->dropTable('issue_347_b');");

        [$output, $error] = $this->runVersions();

        $this->assertNull($error, $output);
        $this->assertSame(2, substr_count($output, 'morph of issue_347_b'));
    }

    /**
     * With no transaction, a version drops the key of issue_347_orders to issue_347_old and drops
     * issue_347_old, then fails: the key does not come back, with an info line (MySQL, PostgreSQL)
     */
    public function testPutBackOfAKeyToADroppedTablePrintsAnInfoLine(): void
    {
        $this->writeTable('1.0.0', 'issue_347_old', ['id']);
        $this->writeTable('1.0.0', 'issue_347_orders', ['id', 'old_id'], ['old_id' => ['issue_347_old', 'id']]);
        $this->runVersions();
        $this->writeDrop('1.1.0', 'issue_347_old');
        $this->writeTable('1.1.0', 'issue_347_orders', ['id', 'old_id']);
        $this->writeTable('1.1.0', 'issue_347_z', ['id'], [], ['up' => "throw new \\RuntimeException('No up');"]);

        [$output, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertSame('No up', $error?->getMessage());
        $this->assertNotContains('issue_347_old', $this->tables());
        $this->assertStringNotContainsString('did not come back', $output);
        $line = "The foreign key 'fk_issue_347_orders_old_id' of the table 'issue_347_orders' does not "
            . "come back: the table 'issue_347_old' that it refers to does not exist";
        if ($this->changesKeys()) {
            $this->assertStringContainsString($line, $output);
        } else {
            $this->assertStringNotContainsString($line, $output);
        }
    }

    /**
     * The rollback stops before it changes the version; after a delete of the rows, it runs
     */
    public function testRollbackOfACreatedTableWithRowsStops(): void
    {
        $this->writeCreatedTable();
        $this->runVersions();
        Migration::getAdapter()->execute('INSERT INTO issue_347_b (id) VALUES (1)');

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertInstanceOf(RollbackDropsTablesWithData::class, $error);
        $this->assertSame(
            "The rollback of the version '1.1.0' drops the table 'issue_347_b', which has data. "
            . 'To roll back, delete its rows or drop the table, then run again.',
            $error->getMessage()
        );
        $this->assertSame([1], $this->ids('issue_347_b'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());

        Migration::getAdapter()->execute('DELETE FROM issue_347_b');
        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error, $output);
        $this->assertNotContains('issue_347_b', $this->tables());
    }

    /**
     * The rows that the version loaded from its data file count: the rows check comes before
     * down() and its batchDelete() (owner, "b": a rollback drops only an empty table)
     */
    public function testRollbackOfACreatedTableWithTheRowsOfItsDataFileStops(): void
    {
        $this->writeTable('1.0.0', 'issue_347_c', ['id']);
        $this->runVersions();
        Migration::getAdapter()->execute('CREATE TABLE issue_347_a (id INTEGER NOT NULL PRIMARY KEY)');
        Migration::getAdapter()->execute('INSERT INTO issue_347_a (id) VALUES (1)');
        $this->generateVersion('1.1.0', ['exportData' => 'always']);
        Migration::getAdapter()->dropTable('issue_347_a', (string) Migration::getSchema());
        $this->runVersions();
        $this->assertSame([1], $this->ids('issue_347_a'));

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertInstanceOf(RollbackDropsTablesWithData::class, $error);
        $this->assertSame($this->rowsMessage('1.1.0', 'issue_347_a'), $error->getMessage());
        $this->assertSame([1], $this->ids('issue_347_a'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    public function testRollbackOfADropCreatesTheTableAgainWithNoRows(): void
    {
        $this->writeTable('1.0.0', 'issue_347_b', ['id', 'x']);
        $this->writeDrop('1.1.0', 'issue_347_b');
        $this->runVersions(['version' => '1.0.0']);
        Migration::getAdapter()->execute('INSERT INTO issue_347_b (id, x) VALUES (1, 1)');
        $this->runVersions();

        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error, $output);
        $this->assertSame(['id', 'x'], $this->columnNames('issue_347_b'));
        $this->assertSame([], $this->ids('issue_347_b'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The rollback of the drop creates issue_347_a again, and adds the key of issue_347_b to it
     * again (MySQL, PostgreSQL)
     */
    public function testRollbackOfADropThatAnotherTableReferredToAddsTheKeyBack(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->writeTable('1.0.0', 'issue_347_b', ['id', 'a_id'], ['a_id' => ['issue_347_a', 'id']]);
        $this->writeDrop('1.1.0', 'issue_347_a');
        $this->writeTable('1.1.0', 'issue_347_b', ['id', 'a_id']);
        $this->runVersions();

        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error, $output);
        $this->assertSame(['1.0.0'], $this->logged());
        $this->assertContains('issue_347_a', $this->tables());
        if ($this->changesKeys()) {
            $this->assertSame(['issue_347_a'], $this->referencedTables('issue_347_b'));
        }
    }

    /**
     * A known limit: the rollback of the drop creates issue_347_a again with no rows, so the key
     * of issue_347_b cannot come back while issue_347_b has rows that refer to it. MySQL and
     * PostgreSQL stop the rollback; SQLite does not change the keys of a table that exists.
     */
    public function testRollbackOfADropThatRowsOfAnotherTableReferToStopsOnTheForeignKey(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->writeTable('1.0.0', 'issue_347_b', ['id', 'a_id'], ['a_id' => ['issue_347_a', 'id']]);
        $this->writeDrop('1.1.0', 'issue_347_a');
        $this->writeTable('1.1.0', 'issue_347_b', ['id', 'a_id']);
        $this->runVersions(['version' => '1.0.0']);
        Migration::getAdapter()->execute('INSERT INTO issue_347_a (id) VALUES (1)');
        Migration::getAdapter()->execute('INSERT INTO issue_347_b (id, a_id) VALUES (1, 1)');
        $this->runVersions();

        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertSame([1], $this->ids('issue_347_b'));
        if ($this->changesKeys()) {
            $this->assertInstanceOf(FailedToAddForeignKey::class, $error, $output);
            $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
        } else {
            $this->assertNull($error, $output);
            $this->assertSame(['1.0.0'], $this->logged());
        }
    }

    /**
     * A guard: a file with no morph() does not define its table, so the rollback keeps it (#66)
     */
    public function testRollbackOfAFileWithNoMorphKeepsTheTable(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        mkdir($this->dir . '/1.1.0');
        file_put_contents(
            $this->dir . '/1.1.0/issue_347_b.php',
            "<?php\n\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function up(): void\n    {\n"
            . "        \$this->getConnection()->execute('CREATE TABLE issue_347_b (id INTEGER PRIMARY KEY)');\n"
            . "    }\n};\n"
        );
        $this->runVersions();

        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error, $output);
        $this->assertContains('issue_347_b', $this->tables());
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * A guard: the newest earlier file of the table is a drop file, and its morph() drops the table
     */
    public function testRollbackOfARecreatedTableDropsIt(): void
    {
        $this->writeTable('1.0.0', 'issue_347_b', ['id']);
        $this->writeDrop('1.1.0', 'issue_347_b');
        $this->writeTable('1.2.0', 'issue_347_b', ['id']);
        $this->runVersions();

        [$output, $error] = $this->runVersions(['version' => '1.1.0']);

        $this->assertNull($error, $output);
        $this->assertNotContains('issue_347_b', $this->tables());
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    public function testRollbackOfAVersionThatCreatedATableDropsIt(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->writeTable('1.1.0', 'issue_347_a', ['id']);
        $this->writeTable('1.1.0', 'issue_347_b', ['id']);
        $this->runVersions();

        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error, $output);
        $this->assertContains('issue_347_a', $this->tables());
        $this->assertNotContains('issue_347_b', $this->tables());
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The rows check comes before down(): a down() of the old docs does not drop the rows
     */
    public function testRollbackOfAVersionWhoseDownDropsATableWithRowsStops(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->writeTable('1.1.0', 'issue_347_a', ['id']);
        $this->writeTable(
            '1.1.0',
            'issue_347_b',
            ['id'],
            [],
            ['down' => "\$this->getConnection()->dropTable('issue_347_b');"]
        );
        $this->runVersions();
        Migration::getAdapter()->execute('INSERT INTO issue_347_b (id) VALUES (1)');

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertInstanceOf(RollbackDropsTablesWithData::class, $error);
        $this->assertSame([1], $this->ids('issue_347_b'));
    }

    /**
     * A guard: a down() of the old docs drops the table first, and the rollback drop finds no table
     */
    public function testRollbackOfAVersionWhoseDownDropsTheTableRuns(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->writeTable('1.1.0', 'issue_347_a', ['id']);
        $this->writeTable(
            '1.1.0',
            'issue_347_b',
            ['id'],
            [],
            ['down' => "\$this->getConnection()->dropTable('issue_347_b');"]
        );
        $this->runVersions();

        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error, $output);
        $this->assertNotContains('issue_347_b', $this->tables());
    }

    /**
     * issue_347_b refers to issue_347_a, so it drops first; the message names the tables in the
     * order of their names
     */
    public function testRollbackOfTwoCreatedTablesWithAForeignKeyAndRowsNamesThemInTheOrderOfTheirNames(): void
    {
        $this->writeTable('1.0.0', 'issue_347_c', ['id']);
        $this->writeTable('1.1.0', 'issue_347_c', ['id']);
        $this->writeTable('1.1.0', 'issue_347_a', ['id']);
        $this->writeTable('1.1.0', 'issue_347_b', ['id', 'a_id'], ['a_id' => ['issue_347_a', 'id']]);
        $this->runVersions();
        Migration::getAdapter()->execute('INSERT INTO issue_347_a (id) VALUES (1)');
        Migration::getAdapter()->execute('INSERT INTO issue_347_b (id, a_id) VALUES (1, 1)');

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertInstanceOf(RollbackDropsTablesWithData::class, $error);
        $this->assertSame(
            "The rollback of the version '1.1.0' drops the tables 'issue_347_a', 'issue_347_b', which have "
            . 'data. To roll back, delete their rows or drop the tables, then run again.',
            $error->getMessage()
        );
    }

    public function testRollbackOfTwoCreatedTablesWithAForeignKeyDropsBoth(): void
    {
        $this->writeTable('1.0.0', 'issue_347_c', ['id']);
        $this->writeTable('1.1.0', 'issue_347_c', ['id']);
        $this->writeTable('1.1.0', 'issue_347_a', ['id']);
        $this->writeTable('1.1.0', 'issue_347_b', ['id', 'a_id'], ['a_id' => ['issue_347_a', 'id']]);
        $this->runVersions();

        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error, $output);
        $this->assertNotContains('issue_347_a', $this->tables());
        $this->assertNotContains('issue_347_b', $this->tables());
    }

    /**
     * With no foreign key between them, the drops of a step run in the order of their names
     */
    public function testRollbackOfTwoCreatedTablesWithNoForeignKeyDropsThemInTheOrderOfTheirNames(): void
    {
        $this->writeTable('1.0.0', 'issue_347_c', ['id']);
        $this->writeTable('1.1.0', 'issue_347_c', ['id']);
        $this->writeTable('1.1.0', 'issue_347_a', ['id'], [], ['down' => "echo 'down of issue_347_a';"]);
        $this->writeTable('1.1.0', 'issue_347_b', ['id'], [], ['down' => "echo 'down of issue_347_b';"]);
        $this->runVersions();

        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error, $output);
        $this->assertMatchesRegularExpression('/down of issue_347_a.*down of issue_347_b/s', $output);
        $this->assertNotContains('issue_347_a', $this->tables());
        $this->assertNotContains('issue_347_b', $this->tables());
    }

    /**
     * The step of 1.2.0 runs; the step of 1.1.0 stops, and the log keeps 1.1.0
     */
    public function testRollbackOverTwoVersionsStopsAtTheStepWithRows(): void
    {
        $this->writeCreatedTable();
        $this->writeTable('1.2.0', 'issue_347_a', ['id']);
        $this->writeTable('1.2.0', 'issue_347_b', ['id']);
        $this->writeTable('1.2.0', 'issue_347_c', ['id']);
        $this->runVersions();
        Migration::getAdapter()->execute('INSERT INTO issue_347_b (id) VALUES (1)');

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertInstanceOf(RollbackDropsTablesWithData::class, $error);
        $this->assertSame($this->rowsMessage('1.1.0', 'issue_347_b'), $error->getMessage());
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
        $this->assertNotContains('issue_347_c', $this->tables());
        $this->assertSame([1], $this->ids('issue_347_b'));
    }

    /**
     * A rollback runs the morph() of the earlier file three times on all the databases: the rows
     * check, the read of the definitions of the step, then the change
     */
    public function testRollbackRunsTheMorphOfTheEarlierFileThreeTimes(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->wrapMorphTable('1.0.0', 'issue_347_a', "echo 'morph of issue_347_a'; ", '');
        $this->writeTable('1.1.0', 'issue_347_a', ['id', 'x']);
        $this->runVersions();

        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error, $output);
        $this->assertSame(3, substr_count($output, 'morph of issue_347_a'));
    }

    /**
     * The step stops before it drops the empty table
     */
    public function testRollbackThatDropsTwoTablesStopsBeforeAnyDrop(): void
    {
        $this->writeCreatedTable();
        $this->writeTable('1.1.0', 'issue_347_c', ['id']);
        $this->runVersions();
        Migration::getAdapter()->execute('INSERT INTO issue_347_c (id) VALUES (1)');

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertInstanceOf(RollbackDropsTablesWithData::class, $error);
        $this->assertSame($this->rowsMessage('1.1.0', 'issue_347_c'), $error->getMessage());
        $this->assertContains('issue_347_b', $this->tables());
        $this->assertSame([1], $this->ids('issue_347_c'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * The earlier file defines the table, and its text has "dropTable" (in down()): the rollback
     * to it is not a drop, and the table keeps its rows
     */
    public function testRollbackToADefinitionWithDropTableInItsTextKeepsTheRows(): void
    {
        $this->writeTable(
            '1.0.0',
            'issue_347_a',
            ['id'],
            [],
            ['down' => "\$this->getConnection()->dropTable('issue_347_a');"]
        );
        $this->writeTable('1.1.0', 'issue_347_a', ['id']);
        $this->runVersions();
        Migration::getAdapter()->execute('INSERT INTO issue_347_a (id) VALUES (1)');

        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error, $output);
        $this->assertSame([1], $this->ids('issue_347_a'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The newest earlier file of the table is a drop file: the rows check covers its drop too
     */
    public function testRollbackToADropFileOfATableWithRowsStops(): void
    {
        $this->writeTable('1.0.0', 'issue_347_b', ['id']);
        $this->writeDrop('1.1.0', 'issue_347_b');
        $this->writeTable('1.2.0', 'issue_347_b', ['id']);
        $this->runVersions();
        Migration::getAdapter()->execute('INSERT INTO issue_347_b (id) VALUES (1)');

        [, $error] = $this->runVersions(['version' => '1.1.0']);

        $this->assertInstanceOf(RollbackDropsTablesWithData::class, $error);
        $this->assertSame($this->rowsMessage('1.2.0', 'issue_347_b'), $error->getMessage());
        $this->assertSame([1], $this->ids('issue_347_b'));
        $this->assertSame(['1.0.0', '1.1.0', '1.2.0'], $this->logged());
    }

    /**
     * The package finds a drop by the morph() of the file, not by its text: the rollback to a drop
     * with no dropTable text in the file reads the rows first
     */
    public function testRollbackToADropWithNoDropTableTextOfATableWithRowsStops(): void
    {
        $this->writeTable('1.0.0', 'issue_347_b', ['id']);
        $this->writeDrop('1.1.0', 'issue_347_b', "\$this->{'drop' . 'Table'}('issue_347_b');");
        $this->writeTable('1.2.0', 'issue_347_b', ['id']);
        $this->runVersions();
        Migration::getAdapter()->execute('INSERT INTO issue_347_b (id) VALUES (1)');

        [, $error] = $this->runVersions(['version' => '1.1.0']);

        $this->assertInstanceOf(RollbackDropsTablesWithData::class, $error);
        $this->assertSame($this->rowsMessage('1.2.0', 'issue_347_b'), $error->getMessage());
        $this->assertSame([1], $this->ids('issue_347_b'));
        $this->assertSame(['1.0.0', '1.1.0', '1.2.0'], $this->logged());
    }

    /**
     * The rows message names the tables in the order of their names, also with a list in another
     * order
     */
    public function testRollbackWithAListInAnotherOrderNamesTheTablesInTheOrderOfTheirNames(): void
    {
        $this->writeCreatedTable();
        $this->writeTable('1.1.0', 'issue_347_c', ['id']);
        $this->runVersions();
        Migration::getAdapter()->execute('INSERT INTO issue_347_b (id) VALUES (1)');
        Migration::getAdapter()->execute('INSERT INTO issue_347_c (id) VALUES (1)');

        [, $error] = $this->runVersions(['version' => '1.0.0', 'tableName' => 'issue_347_c,issue_347_b']);

        $this->assertInstanceOf(RollbackDropsTablesWithData::class, $error);
        $this->assertSame(
            "The rollback of the version '1.1.0' drops the tables 'issue_347_b', 'issue_347_c', which have "
            . 'data. To roll back, delete their rows or drop the tables, then run again.',
            $error->getMessage()
        );
    }

    public function testRunOfADropFileDropsTheTable(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->writeTable('1.0.0', 'issue_347_b', ['id']);
        $this->writeDrop('1.1.0', 'issue_347_b');

        [$output, $error] = $this->runVersions();

        $this->assertNull($error, $output);
        $this->assertContains('issue_347_a', $this->tables());
        $this->assertNotContains('issue_347_b', $this->tables());
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    public function testRunOfADropFileOfATableThatDoesNotExistRuns(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->writeDrop('1.1.0', 'issue_347_b');

        [$output, $error] = $this->runVersions();

        $this->assertNull($error, $output);
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * A listed table with no file in the version: a forward step does not run the morph() of an
     * earlier file of the table, and keeps the table. The morph() of 1.0.0 runs only in the step
     * of 1.0.0: the read of the definitions, then the morph.
     */
    public function testRunWithAListOfATableWithNoFileInTheVersionRunsNoEarlierMorph(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->writeTable('1.0.0', 'issue_347_b', ['id']);
        $this->wrapMorphTable('1.0.0', 'issue_347_b', "echo 'morph of issue_347_b'; ", '');
        $this->writeTable('1.1.0', 'issue_347_a', ['id', 'x']);

        [$output, $error] = $this->runVersions(['tableName' => 'issue_347_a,issue_347_b']);

        $this->assertNull($error, $output);
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
        $this->assertSame(2, substr_count($output, 'morph of issue_347_b'));
        $this->assertContains('issue_347_b', $this->tables());
    }

    /**
     * The file of the table in the version is a drop file
     */
    private function assertDropFile(string $version, string $table): void
    {
        $file = $this->dir . '/' . $version . '/' . $table . '.php';
        $this->assertFileExists($file);
        $this->assertStringContainsString('$this->dropTable(self::TABLE_NAME);', (string) file_get_contents($file));
    }

    /**
     * The SQL of export, from the versions of the folder
     */
    private function exportSql(): string
    {
        ob_start();
        try {
            Migrations::export([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$this->dir],
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * Generates the version from the database into the folder
     *
     * @return array{0: string, 1: Throwable|null} The output and the error of the generate
     */
    private function generateVersion(string $version, array $options = []): array
    {
        $error = null;
        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$this->dir],
                'tableName'     => '@',
                'version'       => $version,
            ]);
        } catch (Throwable $exception) {
            $error = $exception;
        } finally {
            $output = (string) ob_get_clean();
        }

        return [$output, $error];
    }

    /**
     * Rolls back the table from 1.1.0 to 1.0.0 with a direct call of Migration::migrate()
     */
    private function rollBackDirectly(string $table): ?Throwable
    {
        Migration::setup(static::getMigrationsConfig());
        Migration::setMigrationPath($this->dir);
        try {
            Migration::migrate($table, ItemCollection::createItem('1.1.0'), ItemCollection::createItem('1.0.0'));
        } catch (Throwable $error) {
            return $error;
        }

        return null;
    }

    /**
     * The message of a rollback that drops one table with rows
     */
    private function rowsMessage(string $version, string $table): string
    {
        return "The rollback of the version '" . $version . "' drops the table '" . $table
            . "', which has data. To roll back, delete its rows or drop the table, then run again.";
    }

    /**
     * Runs 1.0.0 with the tables, then drops some of them in the database, with no version
     *
     * @param string[] $tables
     * @param string[] $dropped
     */
    private function runAndDropTables(array $tables, array $dropped): void
    {
        foreach ($tables as $table) {
            $this->writeTable('1.0.0', $table, ['id']);
        }

        $this->runVersions();
        foreach ($dropped as $table) {
            Migration::getAdapter()->dropTable($table, (string) Migration::getSchema());
        }
    }

    /**
     * 1.0.0 has issue_347_a; 1.1.0 has issue_347_a and creates issue_347_b
     */
    private function writeCreatedTable(): void
    {
        $this->writeTable('1.0.0', 'issue_347_a', ['id']);
        $this->writeTable('1.1.0', 'issue_347_a', ['id']);
        $this->writeTable('1.1.0', 'issue_347_b', ['id']);
    }

    /**
     * Writes the drop file of the table: its morph() drops the table, with the call, or else with
     * dropTable()
     */
    private function writeDrop(string $version, string $table, ?string $call = null): void
    {
        $folder = $this->dir . '/' . $version;
        if (!is_dir($folder)) {
            mkdir($folder, 0755, true);
        }

        file_put_contents(
            $folder . '/' . $table . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . '        ' . ($call ?? "\$this->dropTable('" . $table . "');") . "\n    }\n};\n"
        );
    }
}
