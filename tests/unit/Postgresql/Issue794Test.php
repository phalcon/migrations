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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Throwable;

use function array_column;
use function copy;
use function explode;
use function file_get_contents;
use function implode;
use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * The COLLATE of an index part: generate writes it, a run makes the same index, and the morph compares it
 *
 * @see https://github.com/phalcon/migrations/issues/794
 */
final class Issue794Test extends AbstractPostgresqlTestCase
{
    use VersionFilesTrait;

    /**
     * The parts of the index, and the end of its SQL as the server gives it after the run
     *
     * @return array<string, array{string, string}>
     */
    public static function indexProvider(): array
    {
        return [
            'a column'                 => ['(note COLLATE "C")', '(note COLLATE "C")'],
            'an expression'            => ['(lower(note) COLLATE "C")', '(lower(note::text) COLLATE "C")'],
            // With no parentheses, the COLLATE is a part of the last operand
            'an operator'              => ['((note || note) COLLATE "C")', '((note::text || note::text) COLLATE "C")'],
            'inside an expression'     => [
                '((note COLLATE "C" || \', ( COLLATE "\'), id)',
                '(((note::text COLLATE "C") || \', ( COLLATE "\'::text), id)',
            ],
            'one column two times'     => [
                '(note, id, note COLLATE "C", note COLLATE "POSIX")',
                '(note, id, note COLLATE "C", note COLLATE "POSIX")',
            ],
            'one expression two times' => [
                '(lower(note), lower(note) COLLATE "C")',
                '(lower(note::text), lower(note::text) COLLATE "C")',
            ],
            'names with special signs' => [
                '("q""x, (COLLATE" COLLATE "My ""ci, (", id)',
                '("q""x, (COLLATE" COLLATE "My ""ci, (", id)',
            ],
            'also an included column'  => [
                '(note COLLATE "C") INCLUDE (note, code)',
                '(note COLLATE "C") INCLUDE (note, code)',
            ],
            // The package does not keep the operator class, the order and the method
            'with the other parts'     => [
                '(note COLLATE "C" varchar_pattern_ops DESC NULLS LAST, id DESC) INCLUDE (state) WHERE note <> \')\'',
                '(note COLLATE "C", id) INCLUDE (state) WHERE note::text <> \')\'::text',
            ],
        ];
    }

    /**
     * The file has the COLLATE, a run on a new database makes the same index, and the next version with the same file
     * changes no index
     */
    #[DataProvider('indexProvider')]
    public function testGenerateAndRunKeepTheCollation(string $parts, string $expected): void
    {
        $this->createIndex('CREATE INDEX issue_794_ix ON issue_794 ' . $parts);
        $this->generate();

        $second = $this->runTheFileAgain();

        $this->assertStringEndsWith(' btree ' . $expected, $this->indexSql());
        $this->assertStringNotContainsString(' INDEX "issue_794_ix"', $second);
    }

    /**
     * With no transaction, the old index comes back when the new index fails
     */
    public function testIndexThatComesBackHasItsCollation(): void
    {
        $this->createIndex('CREATE UNIQUE INDEX issue_794_ix ON issue_794 (note COLLATE "C")');
        $this->generate();
        $adapter = Migration::getAdapter();
        $adapter->execute('ALTER TABLE issue_794 RENAME note TO title');
        $adapter->execute('DROP INDEX issue_794_ix');
        $adapter->execute('CREATE UNIQUE INDEX issue_794_ix ON issue_794 (state)');
        $this->generate('1.0.1');
        $adapter->execute('DROP TABLE issue_794');
        [, $error] = $this->runVersions(['version' => '1.0.0']);
        $this->assertNull($error);
        Migration::getAdapter()->execute("INSERT INTO issue_794 (id, note, state) VALUES (1, 'a', 7), (2, 'b', 7)");

        [$output, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertInstanceOf(Throwable::class, $error);
        $this->assertStringContainsString("The index 'issue_794_ix' of the table 'issue_794' came back", $output);
        $this->assertStringEndsWith(' (title COLLATE "C")', $this->indexSql());
    }

    /**
     * PostgreSQL 11 accepts an index with a COLLATE for a primary key, but no server reads it in PRIMARY KEY
     */
    public function testPrimaryKeyHasNoCollation(): void
    {
        $adapter = Migration::getAdapter();
        $adapter->execute('CREATE TABLE issue_794 (note TEXT NOT NULL PRIMARY KEY)');
        $adapter->execute(
            'UPDATE pg_index SET indcollation ='
            . " (SELECT min(oid)::text FROM pg_collation WHERE collname = 'C')::oidvector"
            . " WHERE indrelid = '" . Migration::getSchema() . ".issue_794'::regclass"
        );

        $index = $adapter->listIndexes((string) Migration::getSchema(), 'issue_794')['issue_794_pkey'];

        $this->assertSame(['note'], $index->getColumns());
        $this->assertSame([], $index->getCollations());
    }

    /**
     * Each change of a collation makes the index again, also in a rollback to the file of an earlier version
     */
    public function testRunChangesTheCollation(): void
    {
        $this->createIndex('CREATE INDEX issue_794_ix ON issue_794 (note COLLATE "C")');
        $this->generate();
        $this->copyVersion('1.0.1');
        $this->copyVersion('1.0.2');
        $this->replaceInFile('1.0.0', 'issue_794', ", collations: ['note' => '\"C\"']", '');
        $this->replaceInFile('1.0.2', 'issue_794', '"C"', '"POSIX"');
        Migration::getAdapter()->execute('DROP TABLE issue_794');
        $parts = [];
        foreach (['1.0.0', '1.0.1', '1.0.2', '1.0.1', '1.0.0'] as $version) {
            [, $error] = $this->runVersions(['version' => $version]);
            $this->assertNull($error);
            $parts[] = explode(' USING btree ', $this->indexSql())[1];
        }

        $this->assertSame(
            ['(note)', '(note COLLATE "C")', '(note COLLATE "POSIX")', '(note COLLATE "C")', '(note)'],
            $parts
        );
    }

    /**
     * PostgreSQL refuses the type INTEGER for a column that has a collation in an index: the index goes first
     */
    #[TestWith(['CREATE INDEX issue_794_ix ON issue_794 (note)', '(note)'])]
    #[TestWith(['CREATE INDEX issue_794_iy ON issue_794 (state)', ''])]
    public function testRunChangesTheTypeOfTheColumnOfTheIndex(string $index, string $expected): void
    {
        $this->createIndex('CREATE INDEX issue_794_ix ON issue_794 (note COLLATE "C")');
        $this->generate();
        $adapter = Migration::getAdapter();
        $adapter->execute('DROP INDEX issue_794_ix');
        $adapter->execute('ALTER TABLE issue_794 ALTER note TYPE INTEGER USING note::INTEGER');
        $adapter->execute($index);
        $this->generate('1.0.1');
        $adapter->execute('DROP TABLE issue_794');

        [$output, $error] = $this->runVersions();
        $this->assertNull($error);
        $this->assertSame($expected, explode(' btree ', $this->indexSql())[1] ?? '');
        $this->assertStringNotContainsString('and is not in the migration file', $output);

        [, $error] = $this->runVersions(['version' => '1.0.0']);
        $this->assertNull($error);
        $this->assertStringEndsWith('(note COLLATE "C")', $this->indexSql());
    }

    /**
     * The column has a collation, and its index has the default collation of the database. The column of the new table
     * has no collation of its own: the database then does not show the COLLATE of the index.
     */
    #[TestWith(['(code COLLATE "default")', "['code'], '', collations: ['code' => '\"default\"']", '(code)'])]
    #[TestWith([
        '(lower(code) COLLATE "default")',
        "[new IndexExpression('lower(code) COLLATE \"default\"')], ''",
        '(lower(code))',
    ])]
    #[TestWith(['(code, code COLLATE "default")', "['code', 'code'], ''", '(code, code)'])]
    public function testRunKeepsTheDefaultCollation(string $parts, string $file, string $expected): void
    {
        $this->createIndex('CREATE INDEX issue_794_ix ON issue_794 ' . $parts);
        $this->generate();
        $this->assertStringContainsString(
            $file,
            (string) file_get_contents($this->dir . '/1.0.0/issue_794.php')
        );

        $second = $this->runTheFileAgain();

        $this->assertStringEndsWith(' btree ' . $expected, $this->indexSql());
        $this->assertStringNotContainsString('else each run makes the index again', $second);
        $this->assertStringNotContainsString(' INDEX "issue_794_ix"', $second);
    }

    /**
     * The table of a new database refuses the rows that the table of the developer refuses
     */
    public function testRunKeepsTheRuleOfAUniqueIndex(): void
    {
        $this->createIndex('CREATE UNIQUE INDEX issue_794_ix ON issue_794 (note COLLATE issue_794_ci)');
        $this->generate();
        Migration::getAdapter()->execute('DROP TABLE issue_794');
        [, $error] = $this->runVersions();
        $this->assertNull($error);
        $adapter = Migration::getAdapter();
        $adapter->execute("INSERT INTO issue_794 (id, note) VALUES (1, 'a')");

        $this->expectExceptionMessageMatches('/issue_794_ix/');
        $adapter->execute("INSERT INTO issue_794 (id, note) VALUES (2, 'A')");
    }

    /**
     * The database gives the index the new name of its column. The morph does not make the index again, so it keeps
     * its method.
     */
    public function testRunRenamesTheColumnOfTheIndex(): void
    {
        $this->createIndex('CREATE INDEX issue_794_ix ON issue_794 USING hash (note COLLATE "C")');
        $this->generateARename();

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertStringEndsWith(' USING hash (title COLLATE "C")', $this->indexSql());
    }

    /**
     * PostgreSQL refuses the drop of an index that the foreign key of another table needs
     */
    public function testRunRenamesTheColumnOfTheIndexOfAForeignKey(): void
    {
        $this->createIndex('CREATE UNIQUE INDEX issue_794_ix ON issue_794 (note COLLATE "C")');
        Migration::getAdapter()->execute('CREATE TABLE issue_794_b (note TEXT REFERENCES issue_794 (note))');
        $this->generateARename();

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertStringEndsWith(' (title COLLATE "C")', $this->indexSql());
    }

    /**
     * A new index of the partitioned table gives the index of the partition another name than the name in the file
     */
    public function testRunRenamesTheColumnOfTheIndexOfAPartition(): void
    {
        $adapter = Migration::getAdapter();
        $adapter->execute('CREATE TABLE issue_794 (id INTEGER, note TEXT) PARTITION BY RANGE (id)');
        $adapter->execute('CREATE INDEX issue_794_ix ON issue_794 (note COLLATE "C")');
        $adapter->execute('CREATE TABLE issue_794_p PARTITION OF issue_794 FOR VALUES FROM (1) TO (10)');
        $this->generateARename('@');

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertStringEndsWith(' (title COLLATE "C")', $this->indexSql());
        $this->assertSame(['issue_794_p_note_idx'], $this->indexNames('issue_794_p'));
    }

    /**
     * Another expression, another place, another collation or an index without the column is a change of the file,
     * and not a lost part
     *
     * @param array<string, string> $changes
     */
    #[TestWith([['lower(note::text) COLLATE "C"' => 'upper(note::text)']])]
    #[TestWith([[
        "'note', new IndexExpression('lower(note::text) COLLATE \"C\"')" =>
            "new IndexExpression('lower(note::text) COLLATE \"C\"'), 'note'",
    ]])]
    #[TestWith([['=> \'"C"\'' => '=> \'"POSIX"\'']])]
    #[TestWith([["['note', new" => '[new', ", collations: ['note' => '\"C\"']" => '']])]
    public function testRunReportsNoLostCollation(array $changes): void
    {
        $this->createIndex('CREATE INDEX issue_794_ix ON issue_794 (note COLLATE "C", lower(note) COLLATE "C", id)');
        $this->generate();
        $before = (string) file_get_contents($this->dir . '/1.0.0/issue_794.php');
        foreach ($changes as $search => $replace) {
            $this->assertStringContainsString($search, $before);
            $this->replaceInFile('1.0.0', 'issue_794', $search, $replace);
        }

        [$output, $error] = $this->runVersions(['verbose' => true]);
        // A new connection prints no statements
        Migration::setup(static::getMigrationsConfig());

        $this->assertNull($error);
        $this->assertStringContainsString('CREATE INDEX "issue_794_ix"', $output);
        $this->assertStringNotContainsString('the morph makes the index', $output);
    }

    /**
     * The file of an earlier version has no COLLATE: the rule of the new index is not the same, so the morph says it
     */
    #[TestWith([
        '(state, note COLLATE issue_794_ci)',
        ", collations: ['note' => 'issue_794_ci']",
        '',
        "the collation issue_794_ci for the column 'note'",
    ])]
    #[TestWith([
        '(state, lower(note COLLATE "POSIX") COLLATE "C")',
        " COLLATE \"C\"'",
        "'",
        "the collation in the expression 'lower(note::text COLLATE \"POSIX\") COLLATE \"C\"'",
    ])]
    #[TestWith([
        '(note, note COLLATE "C")',
        "new IndexExpression('note COLLATE \"C\"')",
        "'note'",
        "the collation in the expression 'note COLLATE \"C\"'",
    ])]
    #[TestWith([
        '("q""x, (COLLATE", "q""x, (COLLATE" COLLATE "C")',
        "new IndexExpression('\"q\"\"x, (COLLATE\" COLLATE \"C\"')",
        "'q\"x, (COLLATE'",
        "the collation in the expression '\"q\"\"x, (COLLATE\" COLLATE \"C\"'",
    ])]
    public function testRunReportsTheLostCollation(string $parts, string $search, string $replace, string $lost): void
    {
        $this->createIndex('CREATE UNIQUE INDEX issue_794_ix ON issue_794 ' . $parts);
        $this->generate();
        $this->replaceInFile('1.0.0', 'issue_794', $search, $replace);

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertStringContainsString(
            'The index issue_794_ix of the table issue_794 has ' . $lost . ' and the index of the migration file does'
            . ' not: the morph makes the index of the file',
            $output
        );
        $this->assertStringEndsNotWith(' COLLATE "C")', $this->indexSql());
        $this->assertStringNotContainsString('issue_794_ci', $this->indexSql());
    }

    /**
     * The index is correct, but the database gives another text, or no text when it is the collation of the column
     */
    #[TestWith(['note', 'pg_catalog."C"', "the collation '\"C\"'"])]
    #[TestWith(['code', '"C"', 'no collation'])]
    public function testRunReportsTheTextOfTheDatabase(string $column, string $collation, string $text): void
    {
        $this->createIndex('CREATE INDEX issue_794_ix ON issue_794 (' . $column . ' COLLATE "POSIX")');
        $this->generate();
        $this->replaceInFile('1.0.0', 'issue_794', '"POSIX"', $collation);

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertStringContainsString(
            'The index issue_794_ix of the table issue_794: the database gives ' . $text . " for '" . $collation
            . "' of the column '" . $column . "'. Write this in the migration file, else each run makes the index"
            . ' again.',
            $output
        );
    }

    /**
     * The file of the version 1.0.0 is also the file of this version
     */
    private function copyVersion(string $version): void
    {
        mkdir($this->dir . '/' . $version);
        copy($this->dir . '/1.0.0/issue_794.php', $this->dir . '/' . $version . '/issue_794.php');
    }

    /**
     * The table, two collations, and the index on the parts
     */
    private function createIndex(string $index): void
    {
        $adapter = Migration::getAdapter();
        $adapter->execute('CREATE COLLATION "My ""ci, (" (provider = icu, locale = \'und\')');
        $adapter->execute(
            "CREATE COLLATION issue_794_ci (provider = icu, locale = 'und-u-ks-level2', deterministic = false)"
        );
        $adapter->execute(
            'CREATE TABLE issue_794 (id INTEGER NOT NULL PRIMARY KEY, note VARCHAR(20), code TEXT COLLATE "C",'
            . ' state INTEGER, "q""x, (COLLATE" TEXT)'
        );
        $adapter->execute($index);
    }

    private function generate(string $version = '1.0.0', string $tables = 'issue_794'): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->dir,
                'tableName'     => $tables,
                'version'       => $version,
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * Two versions: in the second one, the column note has the name title. The table does not change.
     */
    private function generateARename(string $tables = 'issue_794'): void
    {
        $this->generate('1.0.0', $tables);
        Migration::getAdapter()->execute('ALTER TABLE issue_794 RENAME note TO title');
        $this->generate('1.0.1', $tables);
        Migration::getAdapter()->execute('ALTER TABLE issue_794 RENAME title TO note');
    }

    private function indexSql(): string
    {
        return implode(array_column(Migration::getAdapter()->fetchAll(
            'SELECT pg_get_indexdef(i.oid, 0, true) AS value FROM pg_class i'
            . " WHERE i.relnamespace = '" . Migration::getSchema() . "'::regnamespace AND i.relname = 'issue_794_ix'"
        ), 'value'));
    }

    /**
     * Runs the file on a new table, and the same file as the next version
     *
     * @return string The output of the second run
     */
    private function runTheFileAgain(): string
    {
        $this->copyVersion('1.0.1');
        Migration::getAdapter()->execute('DROP TABLE issue_794');

        [, $first]         = $this->runVersions(['version' => '1.0.0']);
        [$output, $second] = $this->runVersions(['verbose' => true]);
        // A new connection prints no statements
        Migration::setup(static::getMigrationsConfig());
        $this->assertNull($first);
        $this->assertNull($second);
        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);

        return $output;
    }
}
