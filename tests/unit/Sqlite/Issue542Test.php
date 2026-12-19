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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;

use function array_keys;
use function array_values;
use function ob_get_clean;
use function ob_start;

/**
 * A generated column: PRAGMA table_info does not give it, PRAGMA table_xinfo gives it (hidden 2
 * for VIRTUAL, 3 for STORED). The expression is in the CREATE TABLE.
 *
 * @see https://github.com/phalcon/migrations/issues/542
 */
final class Issue542Test extends AbstractSqliteTestCase
{
    private const DIR = 'sqlite-test/issue-542';

    private const TABLE = 'issue_542';

    public function testCreateTableMakesTheGeneratedColumns(): void
    {
        $this->createTable();
        $db      = $this->getPhalconDb();
        $columns = array_values($db->listColumns('', self::TABLE));

        $sql = $db->getCreateTableSql('issue_542_new', '', ['columns' => $columns])['tables'][0];

        $this->assertStringContainsString('"b" INTEGER GENERATED ALWAYS AS (a * 2) VIRTUAL', $sql);
        $this->assertStringContainsString('"c" INTEGER NOT NULL GENERATED ALWAYS AS (a + 1) STORED', $sql);

        // A line comment at the end of the expression must not hide the ")"
        $comment = new Column('d', ['type' => Column::TYPE_INTEGER, 'notNull' => false, 'generated' => 'a + 1 -- x']);
        $sql     = $db->getCreateTableSql('issue_542_new', '', ['columns' => [$comment]])['tables'][0];

        $this->assertStringContainsString("\"d\" INTEGER GENERATED ALWAYS AS (a + 1 -- x\n) VIRTUAL", $sql);
    }

    /**
     * A second generate compares the read with the file of the first: no change
     */
    public function testGenerateAgainFindsNoChange(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $output = $this->generate(__FUNCTION__, self::TABLE, '1.0.1');

        $this->assertStringContainsString('Nothing to generate', $output);
    }

    /**
     * The hidden columns of a virtual table stay out, as with PRAGMA table_info
     */
    public function testListColumnsOfAVirtualTableHasNoHiddenColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE VIRTUAL TABLE issue_542_f USING fts5(body)');

        $this->assertSame(['body'], array_keys($db->listColumns('', 'issue_542_f')));
    }

    /**
     * ADD COLUMN puts the column before the table constraints, and RENAME COLUMN changes the
     * expressions: the part of a column is at the place of its cid
     */
    public function testListColumnsReadsAnAddedColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE issue_542 (id INTEGER PRIMARY KEY, a INT, b INT AS (a * 2) VIRTUAL, CHECK (a > 0))'
        );
        $db->execute('ALTER TABLE issue_542 ADD COLUMN d INT AS (a * 3) VIRTUAL');
        $db->execute('ALTER TABLE issue_542 RENAME COLUMN a TO a2');

        $columns = $db->listColumns('', self::TABLE);

        $this->assertSame(['id', 'a2', 'b', 'd'], array_keys($columns));
        $this->assertSame('a2 * 2', $columns['b']->getGenerated());
        $this->assertSame('a2 * 3', $columns['d']->getGenerated());
        $this->assertFalse($columns['d']->isStored());
    }

    public function testListColumnsReadsTheForms(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            "CREATE TABLE issue_542_forms (id INTEGER PRIMARY KEY, a INT,\n"
            . " p INT GENERATED ALWAYS AS (coalesce(a, 0) + (a * (a + 1))) STORED,\n"
            . " q TEXT AS ('x AS (y), z' || \"a\") VIRTUAL,\n"
            . " \"r s\" INT as (a /* AS (no) */ + 1),\n"
            . " t INT AS (a + 2) -- AS (no)\n"
            . " , CHECK (a > 0))"
        );

        $columns = $db->listColumns('', 'issue_542_forms');

        $this->assertSame('coalesce(a, 0) + (a * (a + 1))', $columns['p']->getGenerated());
        $this->assertTrue($columns['p']->isStored());
        $this->assertSame('\'x AS (y), z\' || "a"', $columns['q']->getGenerated());
        $this->assertFalse($columns['q']->isStored());
        // No kind word is VIRTUAL; a comment is one space
        $this->assertSame('a   + 1', $columns['r s']->getGenerated());
        $this->assertFalse($columns['r s']->isStored());
        $this->assertSame('a + 2', $columns['t']->getGenerated());
        $this->assertFalse($columns['t']->isStored());
    }

    public function testListColumnsReadsTheGeneratedColumns(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns('', self::TABLE);

        $this->assertSame(['id', 'a', 'b', 'c'], array_keys($columns));
        $this->assertSame('a * 2', $columns['b']->getGenerated());
        $this->assertFalse($columns['b']->isStored());
        $this->assertSame('a + 1', $columns['c']->getGenerated());
        $this->assertTrue($columns['c']->isStored());
        $this->assertTrue($columns['c']->isNotNull());
        $this->assertSame('b', $columns['c']->getAfterPosition());

        foreach (['id', 'a'] as $name) {
            $this->assertNull($columns[$name]->getGenerated());
            $this->assertFalse($columns[$name]->isStored());
        }
    }

    public function testRunAddsAVirtualColumnToATableWithRows(): void
    {
        $table = 'issue_542_add';
        $db    = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_542_add (id INTEGER PRIMARY KEY, a INT, v INT AS (a * 4) VIRTUAL)');
        $this->generate(__FUNCTION__, $table);
        $db->execute('ALTER TABLE issue_542_add DROP COLUMN v');
        $db->execute('INSERT INTO issue_542_add (id, a) VALUES (1, 5)');

        $this->runMigration(__FUNCTION__);

        $this->assertSame(['id' => 0, 'a' => 0, 'v' => 2], $this->xinfo($table));
        $this->assertEquals(['v' => 20], $db->fetchOne('SELECT v FROM issue_542_add'));
    }

    public function testRunCreatesTableWithTheSameGeneratedColumns(): void
    {
        $this->createTable();
        $before = $this->xinfo(self::TABLE);
        $this->generate(__FUNCTION__);

        $db = $this->getPhalconDb();
        $db->execute('DROP TABLE issue_542');
        $this->runMigration(__FUNCTION__);

        $this->assertSame($before, $this->xinfo(self::TABLE));
        $columns = $db->listColumns('', self::TABLE);
        $this->assertSame('a * 2', $columns['b']->getGenerated());
        $this->assertSame('a + 1', $columns['c']->getGenerated());
        $this->assertTrue($columns['c']->isNotNull());

        $db->execute('INSERT INTO issue_542 (id, a) VALUES (1, 5)');
        $this->assertEquals(['b' => 10, 'c' => 6], $db->fetchOne('SELECT b, c FROM issue_542'));
    }

    /**
     * The file has no generated column and no column that it uses: the morph drops the generated
     * columns first (SQLite stops the drop of a column that a generated column uses)
     */
    public function testRunDropsAGeneratedColumnBeforeTheColumnsThatItUses(): void
    {
        $table = 'issue_542_drop';
        $db    = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_542_drop (id INTEGER PRIMARY KEY, z INT)');
        $this->generate(__FUNCTION__, $table);
        $db->execute('DROP TABLE issue_542_drop');
        $db->execute(
            'CREATE TABLE issue_542_drop (id INTEGER PRIMARY KEY, a INT, b INT AS (a * 2) VIRTUAL,'
            . ' c INT AS (b + 1) VIRTUAL, z INT)'
        );

        $this->runMigration(__FUNCTION__);

        $this->assertSame(['id' => 0, 'z' => 0], $this->xinfo($table));
    }

    /**
     * A file of an earlier version has no generated column: the run drops the generated columns
     * (UPGRADE.md, step 46). The data of the other columns stays.
     */
    public function testRunOfAnOlderFileDropsTheGeneratedColumns(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_542 (id INTEGER PRIMARY KEY, a INT)');
        $this->generate(__FUNCTION__);
        $db->execute('DROP TABLE issue_542');
        $this->createTable();
        $db->execute('INSERT INTO issue_542 (id, a) VALUES (1, 5)');

        $this->runMigration(__FUNCTION__);

        $this->assertSame(['id' => 0, 'a' => 0], $this->xinfo(self::TABLE));
        $this->assertEquals(['id' => 1, 'a' => 5], $db->fetchOne('SELECT * FROM issue_542'));
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER TABLE', $output);
    }

    /**
     * SQLite cannot add a STORED column to a table with rows: the run stops
     */
    public function testRunStopsOnTheAddOfAStoredColumnToATableWithRows(): void
    {
        $table = 'issue_542_stored';
        $db    = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_542_stored (id INTEGER PRIMARY KEY, a INT, w INT AS (a * 5) STORED)');
        $this->generate(__FUNCTION__, $table);
        $db->execute('ALTER TABLE issue_542_stored DROP COLUMN w');
        $db->execute('INSERT INTO issue_542_stored (id, a) VALUES (1, 5)');

        $this->expectExceptionMessage('cannot add a STORED column');

        $this->runMigration(__FUNCTION__);
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_542 (id INTEGER PRIMARY KEY, a INT, b INT AS (a * 2) VIRTUAL,'
            . ' c INT NOT NULL AS (a + 1) STORED)'
        );
    }

    /**
     * Generate a version of the table; the output of generate
     */
    private function generate(string $name, string $table = self::TABLE, string $version = '1.0.0'): string
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$this->getOutputPath(self::DIR . '/' . $name)],
                'tableName'     => $table,
                'version'       => $version,
            ]);
        } finally {
            $output = (string) ob_get_clean();
            Migrations::resetStorage();
        }

        return $output;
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
                'migrationsDir'  => [$this->getOutputPath(self::DIR . '/' . $name)],
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * The hidden value of each column of the table: 0 for a plain column, 2 for VIRTUAL, 3 for
     * STORED
     *
     * @return array<string, int>
     */
    private function xinfo(string $table): array
    {
        $columns = [];
        foreach ($this->getPhalconDb()->fetchAll('PRAGMA table_xinfo(' . $table . ')') as $row) {
            $columns[$row['name']] = (int) $row['hidden'];
        }

        return $columns;
    }
}
