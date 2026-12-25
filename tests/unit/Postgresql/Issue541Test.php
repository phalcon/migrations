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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Exception\GeneratedColumnChangeNotSupported;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function array_keys;
use function array_map;
use function array_values;
use function file_get_contents;
use function file_put_contents;
use function ob_get_clean;
use function ob_start;
use function preg_replace;
use function sprintf;
use function str_replace;

/**
 * A generated column (GENERATED ALWAYS AS (...) STORED, and VIRTUAL on PostgreSQL 18): the read
 * gives its expression as PostgreSQL shows it and its kind, and the run makes it.
 *
 * @see https://github.com/phalcon/migrations/issues/541
 */
final class Issue541Test extends AbstractPostgresqlTestCase
{
    private const DIR = 'pg-541';

    private const TABLE = 'issue_541';

    public function testCreateTableMakesTheGeneratedColumns(): void
    {
        $this->createTable();
        $db      = $this->getPhalconDb();
        $schema  = $this->getDefaultSchema();
        $columns = array_values($db->listColumns($schema, self::TABLE));

        $sql = $db->getCreateTableSql('issue_541_new', $schema, ['columns' => $columns])['tables'][0];

        $this->assertStringContainsString('"b" INTEGER GENERATED ALWAYS AS ((a * 2)) STORED', $sql);
        $this->assertStringContainsString('"v" INTEGER GENERATED ALWAYS AS ((a + 1)) VIRTUAL', $sql);
        $this->assertStringContainsString('"n" INTEGER NOT NULL GENERATED ALWAYS AS ((a + 2)) STORED', $sql);

        // A line comment at the end of the expression must not hide the ")"
        $comment = new Column('d', ['type' => Column::TYPE_INTEGER, 'notNull' => false, 'generated' => 'a + 1 -- x']);
        $sql     = $db->getCreateTableSql('issue_541_new', $schema, ['columns' => [$comment]])['tables'][0];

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
     * The expression as PostgreSQL shows it: a cast, a doubled quote, a name in quotes, a CASE
     * over more lines
     */
    public function testListColumnsReadsTheForms(): void
    {
        $this->createFormsTable();

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), 'issue_541_forms');

        $this->assertSame("(lower(s) || 'x'::text)", $columns['t']->getGenerated());
        $this->assertTrue($columns['t']->isStored());
        $this->assertSame("('it''s'::text || s)", $columns['q']->getGenerated());
        $this->assertFalse($columns['q']->isStored());
        $this->assertSame('("A b" * 2)', $columns['M x']->getGenerated());
        $this->assertSame('((a)::numeric / (3)::numeric)', $columns['c']->getGenerated());
        $this->assertSame(
            "\nCASE\n    WHEN (a > 0) THEN 'p'::text\n    ELSE 'n'::text\nEND",
            $columns['k']->getGenerated()
        );
    }

    public function testListColumnsReadsTheGeneratedColumns(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::TABLE);

        $this->assertSame(['id', 'a', 'b', 'v', 'n'], array_keys($columns));
        $this->assertSame('(a * 2)', $columns['b']->getGenerated());
        $this->assertTrue($columns['b']->isStored());
        $this->assertSame('(a + 1)', $columns['v']->getGenerated());
        $this->assertFalse($columns['v']->isStored());
        $this->assertSame('(a + 2)', $columns['n']->getGenerated());
        $this->assertTrue($columns['n']->isStored());
        $this->assertTrue($columns['n']->isNotNull());

        foreach (['id', 'a'] as $name) {
            $this->assertNull($columns[$name]->getGenerated());
            $this->assertFalse($columns[$name]->isStored());
        }
    }

    /**
     * A table of the same name in another schema, with another kind: the read uses the schema
     * of the table
     */
    public function testListColumnsReadsTheKindOfTheSchemaOfTheTable(): void
    {
        $this->createTable();
        $db = $this->getPhalconDb();
        $db->execute('CREATE SCHEMA other541');
        try {
            $db->execute(
                'CREATE TABLE other541.issue_541 (id INT PRIMARY KEY, a INT,'
                . ' b INT GENERATED ALWAYS AS (a * 2) VIRTUAL)'
            );

            $this->assertTrue($db->listColumns($this->getDefaultSchema(), self::TABLE)['b']->isStored());
            $this->assertFalse($db->listColumns('other541', self::TABLE)['b']->isStored());
        } finally {
            $db->execute('DROP SCHEMA other541 CASCADE');
        }
    }

    /**
     * A direct call of the adapter also stops before the first statement
     *
     * @see https://github.com/phalcon/migrations/issues/691
     */
    public function testModifyColumnStopsOnAPlainColumnToAGeneratedColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, b INT)');

        try {
            $db->modifyColumn(
                self::TABLE,
                $this->getDefaultSchema(),
                new Column('c', ['type' => Column::TYPE_BIGINTEGER, 'generated' => '(a * 2)', 'stored' => true]),
                $db->listColumns($this->getDefaultSchema(), self::TABLE)['b']
            );
            $this->fail('The change must stop');
        } catch (GeneratedColumnChangeNotSupported $exception) {
            $this->assertStringContainsString("the column 'b' of the table 'issue_541'", $exception->getMessage());
        }

        $this->assertSame(['id' => '', 'a' => '', 'b' => ''], $this->kinds());
        $this->assertSame('integer', $this->typeOf('b'));
    }

    public function testRunAddsGeneratedColumnsToATableWithRows(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $db = $this->getPhalconDb();
        $db->execute('DROP TABLE issue_541');
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT)');
        $db->execute('INSERT INTO issue_541 (id, a) VALUES (1, 5)');

        $this->runMigration(__FUNCTION__);

        $this->assertSame(['id' => '', 'a' => '', 'b' => 's', 'v' => 'v', 'n' => 's'], $this->kinds());
        $this->assertEquals(['b' => 10, 'v' => 6, 'n' => 7], $db->fetchOne('SELECT b, v, n FROM issue_541'));
    }

    /**
     * A change of the comment and of NOT NULL of a generated column sends no SET EXPRESSION
     */
    public function testRunChangesTheCommentAndNotNullOfAGeneratedColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, b INT NOT NULL GENERATED ALWAYS AS (a * 2) STORED)'
        );
        $db->execute("COMMENT ON COLUMN issue_541.b IS 'twice'");
        $this->generate(__FUNCTION__);
        $db->execute('DROP TABLE issue_541');
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, b INT GENERATED ALWAYS AS (a * 2) STORED)');

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('SET EXPRESSION', $output);
        $column = $db->listColumns($this->getDefaultSchema(), self::TABLE)['b'];
        $this->assertTrue($column->isNotNull());
        $this->assertSame('twice', $column->getComment());
        $this->assertSame('(a * 2)', $column->getGenerated());
    }

    /**
     * PostgreSQL refuses ALTER COLUMN TYPE on a column that a generated column uses. The file has
     * the time column with no size, and the read gives the size 6: the type is the same.
     */
    public function testRunChangesTheCommentOfAUsedTimeColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE issue_541 (id INT PRIMARY KEY, ts TIMESTAMP, d DATE GENERATED ALWAYS AS (ts::date) STORED)'
        );
        $db->execute("COMMENT ON COLUMN issue_541.ts IS 'when'");
        $this->generate(__FUNCTION__);
        $db->execute('COMMENT ON COLUMN issue_541.ts IS NULL');

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString(' TYPE ', $output);
        $this->assertSame('when', $db->listColumns($this->getDefaultSchema(), self::TABLE)['ts']->getComment());
    }

    /**
     * The same kind and another expression: SET EXPRESSION (PostgreSQL 17 and later)
     */
    public function testRunChangesTheExpression(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, b INT GENERATED ALWAYS AS (a * 3) STORED,'
            . ' v INT GENERATED ALWAYS AS (a + 4) VIRTUAL)'
        );
        $this->generate(__FUNCTION__);
        $db->execute('DROP TABLE issue_541');
        $db->execute(
            'CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, b INT GENERATED ALWAYS AS (a * 2) STORED,'
            . ' v INT GENERATED ALWAYS AS (a + 1) VIRTUAL)'
        );
        $db->execute('INSERT INTO issue_541 (id, a) VALUES (1, 5)');

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringContainsString('SET EXPRESSION', $output);
        $columns = $db->listColumns($this->getDefaultSchema(), self::TABLE);
        $this->assertSame('(a * 3)', $columns['b']->getGenerated());
        $this->assertSame('(a + 4)', $columns['v']->getGenerated());
        $this->assertSame(['id' => '', 'a' => '', 'b' => 's', 'v' => 'v'], $this->kinds());
        $this->assertEquals(['b' => 15, 'v' => 9], $db->fetchOne('SELECT b, v FROM issue_541'));
    }

    /**
     * A line comment at the end of the new expression must not hide the ")" of SET EXPRESSION
     */
    public function testRunChangesTheExpressionWithALineComment(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, b INT GENERATED ALWAYS AS (a * 2) STORED)');
        $this->generate(__FUNCTION__);
        $file = $this->getOutputPath(self::DIR . '/' . __FUNCTION__) . '/1.0.0/' . self::TABLE . '.php';
        $code = (string) file_get_contents($file);
        $this->assertStringContainsString('"(a * 2)"', $code);
        file_put_contents($file, str_replace('"(a * 2)"', '"a * 3 -- x"', $code));

        $this->runMigration(__FUNCTION__);

        $this->assertSame('(a * 3)', $db->listColumns($this->getDefaultSchema(), self::TABLE)['b']->getGenerated());
    }

    public function testRunCreatesTableWithTheSameGeneratedColumns(): void
    {
        $this->createTable();
        $before = $this->kinds();
        $this->generate(__FUNCTION__);
        $db = $this->getPhalconDb();
        $db->execute('DROP TABLE issue_541');

        $this->runMigration(__FUNCTION__);

        $this->assertSame($before, $this->kinds());
        $columns = $db->listColumns($this->getDefaultSchema(), self::TABLE);
        $this->assertSame('(a * 2)', $columns['b']->getGenerated());
        $this->assertSame('(a + 1)', $columns['v']->getGenerated());
        $this->assertSame('(a + 2)', $columns['n']->getGenerated());
        $this->assertTrue($columns['n']->isNotNull());

        $db->execute('INSERT INTO issue_541 (id, a) VALUES (1, 5)');
        $this->assertEquals(['b' => 10, 'v' => 6, 'n' => 7], $db->fetchOne('SELECT b, v, n FROM issue_541'));
    }

    /**
     * The file has no generated column and no column that it uses: the morph drops the generated
     * columns first (PostgreSQL stops the drop of a column that a generated column uses)
     */
    public function testRunDropsAGeneratedColumnBeforeTheColumnsThatItUses(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, z INT)');
        $this->generate(__FUNCTION__);
        $db->execute('DROP TABLE issue_541');
        $db->execute(
            'CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, b INT GENERATED ALWAYS AS (a * 2) STORED,'
            . ' c INT GENERATED ALWAYS AS (a + 1) VIRTUAL, z INT)'
        );

        $this->runMigration(__FUNCTION__);

        $this->assertSame(['id' => '', 'z' => ''], $this->kinds());
    }

    /**
     * Each form gives the same expression after generate, drop and run, and a second generate
     * finds no change
     */
    public function testRunKeepsTheForms(): void
    {
        $this->createFormsTable();
        $db      = $this->getPhalconDb();
        $schema  = $this->getDefaultSchema();
        $read    = static fn (array $columns): array => array_map(
            static fn (Column $column): ?string => $column->getGenerated(),
            $columns
        );
        $before = $read($db->listColumns($schema, 'issue_541_forms'));
        $this->generate(__FUNCTION__, 'issue_541_forms');
        $db->execute('DROP TABLE issue_541_forms');

        $this->runMigration(__FUNCTION__);

        $this->assertSame($before, $read($db->listColumns($schema, 'issue_541_forms')));
        $this->assertSame($this->kinds('issue_541_forms'), [
            'id'  => '',
            'a'   => '',
            's'   => '',
            'A b' => '',
            't'   => 's',
            'q'   => 'v',
            'M x' => 's',
            'c'   => 's',
            'k'   => 's',
        ]);
        $this->assertStringContainsString(
            'Nothing to generate',
            $this->generate(__FUNCTION__, 'issue_541_forms', '1.0.1')
        );
    }

    /**
     * The data file has no field for a generated column (#545): the run makes the table and
     * loads the data
     */
    public function testRunLoadsTheDataOfATableWithAGeneratedColumn(): void
    {
        $this->createTable();
        $db = $this->getPhalconDb();
        $db->execute('INSERT INTO issue_541 (id, a) VALUES (1, 5), (2, 7)');
        $this->generate(__FUNCTION__, self::TABLE, '1.0.0', true);
        $db->execute('DROP TABLE issue_541');

        $this->runMigration(__FUNCTION__);

        $this->assertSame(
            "1,5\n2,7\n",
            file_get_contents($this->getOutputPath(self::DIR . '/' . __FUNCTION__ . '/1.0.0/issue_541.dat'))
        );
        $this->assertEquals(
            [
                ['id' => 1, 'a' => 5, 'b' => 10, 'v' => 6, 'n' => 7],
                ['id' => 2, 'a' => 7, 'b' => 14, 'v' => 8, 'n' => 9],
            ],
            $db->fetchAll('SELECT id, a, b, v, n FROM issue_541 ORDER BY id')
        );
    }

    /**
     * A partition is a table of its own with the generated columns, then the attach: PostgreSQL
     * accepts the columns of the read
     */
    public function testRunMakesAPartitionWithGeneratedColumns(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE issue_541_parts (id INT NOT NULL, a INT, b INT GENERATED ALWAYS AS (a * 2) STORED,'
            . ' v INT GENERATED ALWAYS AS (a + 1) VIRTUAL) PARTITION BY RANGE (id)'
        );
        $db->execute('CREATE TABLE issue_541_parts_p1 PARTITION OF issue_541_parts FOR VALUES FROM (0) TO (100)');
        $this->generate(__FUNCTION__, '@');
        $db->execute('DROP TABLE issue_541_parts');

        $this->runMigration(__FUNCTION__);

        $this->assertSame(['id' => '', 'a' => '', 'b' => 's', 'v' => 'v'], $this->kinds('issue_541_parts_p1'));
        $db->execute('INSERT INTO issue_541_parts (id, a) VALUES (1, 5)');
        $this->assertEquals(['b' => 10, 'v' => 6], $db->fetchOne('SELECT b, v FROM issue_541_parts_p1'));
    }

    /**
     * A file of an earlier version has a plain column: DROP EXPRESSION changes a STORED column to
     * a plain column, and the column keeps its values
     */
    public function testRunOfAnOlderFileChangesAStoredColumnToAPlainColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, b INT GENERATED ALWAYS AS (a * 2) STORED)');
        $db->execute('INSERT INTO issue_541 (id, a) VALUES (1, 5)');
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(__FUNCTION__);

        $this->runMigration(__FUNCTION__);

        $this->assertSame(['id' => '', 'a' => '', 'b' => ''], $this->kinds());
        $this->assertEquals(['b' => 10], $db->fetchOne('SELECT b FROM issue_541'));
    }

    /**
     * A file of an earlier version has a plain column: PostgreSQL cannot change a VIRTUAL column
     * to a plain column, so the run stops before it changes the column
     */
    public function testRunOfAnOlderFileStopsOnAVirtualColumn(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, v INT GENERATED ALWAYS AS (a + 1) VIRTUAL)'
        );
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(__FUNCTION__);

        try {
            $this->runMigration(__FUNCTION__);
            $this->fail('The run must stop');
        } catch (GeneratedColumnChangeNotSupported $exception) {
            $this->assertSame(
                "PostgreSQL cannot change the column 'v' of the table 'issue_541' from a plain column to a "
                . 'generated column, from VIRTUAL to a plain column, or from STORED to VIRTUAL or back, '
                . 'with ALTER TABLE. Drop the column and add it again.',
                $exception->getMessage()
            );
        }
        $this->assertSame(['id' => '', 'a' => '', 'v' => 'v'], $this->kinds());
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER TABLE', $output);
    }

    /**
     * A rename of a column changes the expressions that use it: PostgreSQL shows the new name
     */
    public function testRunRenamesTheColumnInTheExpression(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, a2 INT, b INT GENERATED ALWAYS AS (a2 * 2) STORED)');
        $this->generate(__FUNCTION__);
        $db->execute('DROP TABLE issue_541');
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, b INT GENERATED ALWAYS AS (a * 2) STORED)');

        $output = $this->runMigration(__FUNCTION__);

        // PostgreSQL changes the expression with the rename: SET EXPRESSION is not necessary
        $this->assertStringNotContainsString('SET EXPRESSION', $output);
        $this->assertSame('(a2 * 2)', $db->listColumns($this->getDefaultSchema(), self::TABLE)['b']->getGenerated());
        $this->assertStringContainsString('Nothing to generate', $this->generate(__FUNCTION__, self::TABLE, '1.0.1'));
    }

    /**
     * The generated column is before the column that it uses, and the morph renames that column:
     * the expression gets the new name before the morph compares the generated column
     */
    public function testRunRenamesTheColumnInTheExpressionOfAnEarlierColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, b INT GENERATED ALWAYS AS (a2 * 2) STORED, a2 INT)');
        $this->generate(__FUNCTION__);
        $db->execute('DROP TABLE issue_541');
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, b INT GENERATED ALWAYS AS (a * 2) STORED, a INT)');

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('SET EXPRESSION', $output);
        $this->assertSame('(a2 * 2)', $db->listColumns($this->getDefaultSchema(), self::TABLE)['b']->getGenerated());
    }

    public function testRunRenamesTheGeneratedColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, b2 INT GENERATED ALWAYS AS (a * 2) STORED)');
        $this->generate(__FUNCTION__);
        $db->execute('DROP TABLE issue_541');
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, b INT GENERATED ALWAYS AS (a * 2) STORED)');
        $db->execute('INSERT INTO issue_541 (id, a) VALUES (1, 5)');

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringContainsString('RENAME COLUMN', $output);
        $this->assertStringNotContainsString('SET EXPRESSION', $output);
        $this->assertSame(['id' => '', 'a' => '', 'b2' => 's'], $this->kinds());
        $this->assertEquals(['b2' => 10], $db->fetchOne('SELECT b2 FROM issue_541'));
    }

    /**
     * The file also changes the type of a, which is before b: the stop comes before the first
     * change of the table, also with no transaction of the version
     *
     * @see https://github.com/phalcon/migrations/issues/691
     */
    public function testRunStopsBeforeTheChangesOfTheOtherColumns(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, a BIGINT, b INT GENERATED ALWAYS AS (a * 2) STORED)');
        $this->generate(__FUNCTION__);
        $db->execute('DROP TABLE issue_541');
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, b INT)');

        try {
            $this->runMigration(__FUNCTION__, ['skip-transaction' => true]);
            $this->fail('The run must stop');
        } catch (GeneratedColumnChangeNotSupported) {
        }

        $this->assertSame('integer', $this->typeOf('a'));
        $this->assertSame(['id' => '', 'a' => '', 'b' => ''], $this->kinds());
    }

    /**
     * PostgreSQL cannot change the kind of a column with ALTER TABLE: the run stops before the
     * first statement of the column
     */
    public function testRunStopsOnAChangeOfTheKind(): void
    {
        $this->assertRunStopsOnTheChange(
            __FUNCTION__,
            'b INT GENERATED ALWAYS AS (a * 2) STORED',
            'b INT GENERATED ALWAYS AS (a * 2) VIRTUAL',
            'v'
        );
    }

    public function testRunStopsOnAPlainColumnToAGeneratedColumn(): void
    {
        $this->assertRunStopsOnTheChange(__FUNCTION__, 'b INT GENERATED ALWAYS AS (a * 2) STORED', 'b INT', '');
    }

    /**
     * The file renames the VIRTUAL column b to b2 and makes it plain: the rename does not run
     */
    public function testRunStopsOnARenameOfAVirtualColumnToAPlainColumn(): void
    {
        $this->assertRunStopsOnTheChange(__FUNCTION__, 'b2 INT', 'b INT GENERATED ALWAYS AS (a * 2) VIRTUAL', 'v');
    }

    /**
     * The file renames the plain column b to b2 and makes it generated: the message names b, the
     * column of the table
     */
    public function testRunStopsOnARenameToAGeneratedColumn(): void
    {
        $this->assertRunStopsOnTheChange(__FUNCTION__, 'b2 INT GENERATED ALWAYS AS (a * 2) STORED', 'b INT', '');
    }

    /**
     * The file makes the VIRTUAL column b a plain column of a new type: the type does not change
     */
    public function testRunStopsOnAVirtualColumnToAPlainColumnOfANewType(): void
    {
        $this->assertRunStopsOnTheChange(__FUNCTION__, 'b BIGINT', 'b INT GENERATED ALWAYS AS (a * 2) VIRTUAL', 'v');

        $this->assertSame('integer', $this->typeOf('b'));
    }

    /**
     * The file has the column $file, the table has the column $table: the run stops with the stop
     * of the package (no wrap) before the first statement of the column (also with no transaction
     * of the version), and the column keeps its name and its kind $kind
     */
    private function assertRunStopsOnTheChange(string $name, string $file, string $table, string $kind): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, ' . $file . ')');
        $this->generate($name);
        $db->execute('DROP TABLE issue_541');
        $db->execute('CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT, ' . $table . ')');

        try {
            $this->runMigration($name, ['skip-transaction' => true]);
            $this->fail('The run must stop');
        } catch (GeneratedColumnChangeNotSupported $exception) {
            $this->assertSame(
                "PostgreSQL cannot change the column 'b' of the table 'issue_541' from a plain column to a "
                . 'generated column, from VIRTUAL to a plain column, or from STORED to VIRTUAL or back, '
                . 'with ALTER TABLE. Drop the column and add it again.',
                $exception->getMessage()
            );
        }
        $this->assertSame(['id' => '', 'a' => '', 'b' => $kind], $this->kinds());
    }

    private function createFormsTable(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_541_forms (id INT PRIMARY KEY, a INT, s TEXT, "A b" INT,'
            . " t TEXT GENERATED ALWAYS AS (lower(s) || 'x') STORED,"
            . " q TEXT GENERATED ALWAYS AS ('it''s' || s) VIRTUAL,"
            . ' "M x" INT GENERATED ALWAYS AS ("A b" * 2) STORED,'
            . ' c NUMERIC(10,2) GENERATED ALWAYS AS (a::numeric / 3) STORED,'
            . " k TEXT GENERATED ALWAYS AS (CASE WHEN a > 0 THEN 'p' ELSE 'n' END) STORED)"
        );
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_541 (id INT PRIMARY KEY, a INT,'
            . ' b INT GENERATED ALWAYS AS (a * 2) STORED,'
            . ' v INT GENERATED ALWAYS AS (a + 1) VIRTUAL,'
            . ' n INT NOT NULL GENERATED ALWAYS AS (a + 2) STORED)'
        );
    }

    /**
     * Generate a version of the table; the output of generate. The first version empties the
     * folder.
     */
    private function generate(
        string $name,
        string $table = self::TABLE,
        string $version = '1.0.0',
        bool $data = false
    ): string {
        $path = self::DIR . '/' . $name;
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$version === '1.0.0' ? $this->getOutputDir($path) : $this->getOutputPath($path)],
                'tableName'     => $table,
                'version'       => $version,
                'exportData'    => $data ? 'always' : null,
            ]);
        } finally {
            $output = (string) ob_get_clean();
            Migrations::resetStorage();
        }

        return $output;
    }

    /**
     * The kind of each column of the table: s for STORED, v for VIRTUAL, an empty text for a
     * plain column
     *
     * @return array<string, string>
     */
    private function kinds(string $table = self::TABLE): array
    {
        $kinds = [];
        $rows  = $this->getPhalconDb()->fetchAll(
            sprintf(
                'SELECT attname, attgenerated FROM pg_catalog.pg_attribute'
                . ' WHERE attrelid = CAST(\'"%s"."%s"\' AS regclass) AND attnum > 0 AND NOT attisdropped'
                . ' ORDER BY attnum',
                $this->getDefaultSchema(),
                $table
            )
        );
        foreach ($rows as $row) {
            $kinds[$row['attname']] = $row['attgenerated'];
        }

        return $kinds;
    }

    /**
     * The output of the run, with the SQL that it sends
     *
     * @param array<string, bool> $options
     */
    private function runMigration(string $name, array $options = []): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => [$this->getOutputPath(self::DIR . '/' . $name)],
                'migrationsInDb' => true,
                'verbose'        => true,
            ] + $options);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * The type of the column of the table issue_541, for example integer
     */
    private function typeOf(string $column): string
    {
        $row = $this->getPhalconDb()->fetchOne(
            'SELECT data_type FROM information_schema.columns WHERE table_schema = :schema'
            . ' AND table_name = :table AND column_name = :column',
            ['schema' => $this->getDefaultSchema(), 'table' => self::TABLE, 'column' => $column]
        );

        return (string) ($row['data_type'] ?? '');
    }

    /**
     * The file in the form of an earlier version: no generated and no stored option
     */
    private function writeOlderFile(string $name): void
    {
        $file = $this->getOutputPath(self::DIR . '/' . $name) . '/1.0.0/' . self::TABLE . '.php';
        $code = (string) file_get_contents($file);
        $this->assertStringContainsString("'generated' => ", $code);

        file_put_contents($file, (string) preg_replace("/^\s*'(?:generated|stored)' => .*\n/m", '', $code));
    }
}
