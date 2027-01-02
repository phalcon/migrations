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

use Phalcon\Migrations\Exception\FailedToDropIndex;
use Phalcon\Migrations\Exception\IndexColumnNotInTable;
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
use function implode;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function str_replace;

/**
 * The INCLUDE columns and the NULLS NOT DISTINCT of an index: generate writes them, a run makes the same index, and
 * the morph compares them
 *
 * @see https://github.com/phalcon/migrations/issues/786
 */
final class Issue786Test extends AbstractPostgresqlTestCase
{
    use VersionFilesTrait;

    /**
     * The end of the SQL of the index, as the server gives it
     *
     * @return array<string, array{string, string}>
     */
    public static function indexProvider(): array
    {
        $index  = 'CREATE UNIQUE INDEX issue_786_ix ON issue_786 ';
        $unique = 'ALTER TABLE issue_786 ADD CONSTRAINT issue_786_ix UNIQUE ';

        return [
            'include'                  => [$index . '(note) INCLUDE (state)', '(note) INCLUDE (state)'],
            'include of a constraint'  => [$unique . '(note) INCLUDE (state)', '(note) INCLUDE (state)'],
            'include, not unique'      => [
                'CREATE INDEX issue_786_ix ON issue_786 (note) INCLUDE (state, id)',
                '(note) INCLUDE (state, id)',
            ],
            'include of a key column'  => [$index . '(note) INCLUDE (note)', '(note) INCLUDE (note)'],
            'nulls'                    => [$index . '(note) NULLS NOT DISTINCT', '(note) NULLS NOT DISTINCT'],
            'nulls of a constraint'    => [$unique . 'NULLS NOT DISTINCT (note)', '(note) NULLS NOT DISTINCT'],
            // The server accepts it, with no effect
            'nulls, not unique'        => [
                'CREATE INDEX issue_786_ix ON issue_786 (note) NULLS NOT DISTINCT',
                '(note) NULLS NOT DISTINCT',
            ],
            'all with an expression'   => [
                $index . '(lower(note), id) INCLUDE (state, "a ""b") NULLS NOT DISTINCT WHERE id > 0',
                '(lower(note::text), id) INCLUDE (state, "a ""b") NULLS NOT DISTINCT WHERE id > 0',
            ],
        ];
    }

    /**
     * The file has the parts, a run on a new database makes the same index, and the next version with the same file
     * changes no index
     */
    #[DataProvider('indexProvider')]
    public function testGenerateAndRunKeepTheParts(string $sql, string $expected): void
    {
        $this->createTable('PRIMARY KEY (id)');
        Migration::getAdapter()->execute($sql);
        $this->assertStringEndsWith(' ' . $expected, $this->indexSql('issue_786_ix'));

        [$first, $second] = $this->generateAndRunTwoTimes();

        $this->assertStringEndsWith(' ' . $expected, $this->indexSql('issue_786_ix'));
        $this->assertStringNotContainsString('the morph makes the index', $first);
        $this->assertStringContainsString('1.0.1 was successfully migrated', $second);
        $this->assertStringNotContainsString('DROP INDEX', $second);
        $this->assertStringNotContainsString(' INDEX "issue_786_ix"', $second);
        // PostgreSQL before 15 does not have this column
        $this->assertStringNotContainsString('.indnullsnotdistinct', $second);
    }

    /**
     * The key is only the id: the included column accepts NULL
     */
    public function testGenerateAndRunKeepThePrimaryKey(): void
    {
        $this->createTable('CONSTRAINT issue_786_pk PRIMARY KEY (id) INCLUDE (state)');

        [, $second] = $this->generateAndRunTwoTimes();

        $this->assertStringEndsWith(' (id) INCLUDE (state)', $this->indexSql('issue_786_pkey'));
        $this->assertStringContainsString('1.0.1 was successfully migrated', $second);
        $this->assertStringNotContainsString('ALTER TABLE', $second);
        Migration::getAdapter()->execute("INSERT INTO issue_786 (id, note, state) VALUES (1, 'a', NULL)");
        $this->expectExceptionMessageMatches('/issue_786_pkey/');
        Migration::getAdapter()->execute("INSERT INTO issue_786 (id, note, state) VALUES (1, 'b', 2)");
    }

    /**
     * With no transaction, the old index comes back with its parts when the new index fails
     */
    public function testIndexThatComesBackHasItsParts(): void
    {
        $this->writeIndex('1.0.0', "new Index('issue_786_ix', ['note'], include: ['state'])");
        $this->writeIndex('1.0.1', "new Index('issue_786_ix', ['note'], 'UNIQUE', include: ['state'])");
        [, $error] = $this->runVersions(['version' => '1.0.0']);
        $this->assertNull($error);
        Migration::getAdapter()->execute('INSERT INTO issue_786 (id, note, state) VALUES (1, 7, 0), (2, 7, 0)');

        [$output, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertInstanceOf(Throwable::class, $error);
        $this->assertStringContainsString('came back', $output);
        $this->assertStringEndsWith(' INDEX issue_786_ix ON issue_786 USING btree (note) INCLUDE (state)', str_replace(
            (string) Migration::getSchema() . '.',
            '',
            $this->indexSql('issue_786_ix')
        ));
    }

    /**
     * PostgreSQL 15.4 accepts NULLS NOT DISTINCT for the index of a primary key and a later version refuses it, but
     * no server reads it in PRIMARY KEY
     */
    public function testPrimaryKeyHasNoNullsNotDistinct(): void
    {
        $this->createTable('PRIMARY KEY (id)');
        $adapter = Migration::getAdapter();
        $adapter->execute(
            'UPDATE pg_index SET indnullsnotdistinct = true'
            . " WHERE indrelid = '" . Migration::getSchema() . ".issue_786'::regclass"
        );

        $indexes = $adapter->listIndexes((string) Migration::getSchema(), 'issue_786');

        $this->assertFalse($indexes['issue_786_pkey']->isNullsNotDistinct());
    }

    /**
     * Each change of a part makes the index again, also in a rollback
     */
    public function testRunChangesTheParts(): void
    {
        $this->writeIndex('1.0.0', "new Index('issue_786_ix', ['note'], 'UNIQUE')");
        $this->writeIndex('1.0.1', "new Index('issue_786_ix', ['note'], 'UNIQUE', include: ['state'])");
        $this->writeIndex('1.0.2', "new Index('issue_786_ix', ['note'], 'UNIQUE', nullsNotDistinct: true)");
        $parts = [];
        foreach (['1.0.0', '1.0.1', '1.0.2', '1.0.1', '1.0.0'] as $version) {
            [, $error] = $this->runVersions(['version' => $version]);
            $this->assertNull($error);
            $parts[] = explode(' USING btree ', $this->indexSql('issue_786_ix'))[1];
        }

        $this->assertSame(
            ['(note)', '(note) INCLUDE (state)', '(note) NULLS NOT DISTINCT', '(note) INCLUDE (state)', '(note)'],
            $parts
        );
    }

    /**
     * The file does not have the index: a usual drop, with no line about its parts
     */
    public function testRunDropsAnIndexWithIncludedColumns(): void
    {
        $this->writeIndex('1.0.0', "new Index('issue_786_ix', ['note'], include: ['state'])");
        $this->writeTable('1.0.1', 'issue_786', ['id', 'note', 'state']);

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['issue_786_pkey'], $this->indexNames('issue_786'));
        $this->assertStringNotContainsString('INCLUDE', $output);
    }

    /**
     * The server drops the primary key with its included column: the key of the file comes back
     */
    public function testRunDropsTheIncludedColumn(): void
    {
        $this->writeTable('1.0.0', 'issue_786', ['id', 'note', 'state']);
        $this->replaceInFile('1.0.0', 'issue_786', "['id'], 'PRIMARY')", "['id'], 'PRIMARY', include: ['state'])");
        $this->writeTable('1.0.1', 'issue_786', ['id', 'note']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['id', 'note'], $this->columnNames('issue_786'));
        $this->assertStringEndsWith(' (id)', $this->indexSql('issue_786_pkey'));
    }

    /**
     * The file of an earlier version made the included column NOT NULL. The drop of the key before the morph, as the
     * upgrade guide tells it, lets the column accept NULL again.
     */
    public function testRunMakesThePrimaryKeyOfAnOldFileAgain(): void
    {
        $this->writeTable('1.0.0', 'issue_786', ['id', 'note', 'state']);
        $this->replaceInFile('1.0.0', 'issue_786', "['id'], 'PRIMARY')", "['id', 'state'], 'PRIMARY')");
        $this->writeTable('1.0.1', 'issue_786', ['id', 'note', 'state']);
        $this->replaceInFile('1.0.1', 'issue_786', "['id'], 'PRIMARY')", "['id'], 'PRIMARY', include: ['state'])");
        $this->replaceInFile('1.0.1', 'issue_786', "'state', [", "'state', ['notNull' => false, ");
        $this->wrapMorphTable(
            '1.0.1',
            'issue_786',
            "\$this->getConnection()->dropPrimaryKey('issue_786', '" . Migration::getSchema() . "');\n        ",
            ''
        );

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertStringEndsWith(' (id) INCLUDE (state)', $this->indexSql('issue_786_pkey'));
        Migration::getAdapter()->execute('INSERT INTO issue_786 (id, note, state) VALUES (1, 1, NULL)');
        $this->assertSame([1], $this->ids('issue_786'));
    }

    /**
     * A file of an earlier version has the included columns as columns of the index, and no NULLS NOT DISTINCT: the
     * rule of the new index is weaker, so the morph says it
     */
    #[TestWith(["['note'], 'UNIQUE', include: ['state']", "['note', 'state'], 'UNIQUE'", 'INCLUDE columns'])]
    #[TestWith(["['note'], 'UNIQUE', nullsNotDistinct: true", "['note'], 'UNIQUE'", 'NULLS NOT DISTINCT'])]
    #[TestWith([
        "['note'], 'UNIQUE', where: 'id > 0', include: ['state']",
        "['note', 'state'], 'UNIQUE', where: 'id > 0'",
        'INCLUDE columns',
    ])]
    #[TestWith([
        "['note'], 'UNIQUE', include: ['state'], nullsNotDistinct: true",
        "['note'], 'UNIQUE'",
        'INCLUDE columns and NULLS NOT DISTINCT',
    ])]
    public function testRunReportsAPartThatTheFileDoesNotHave(string $new, string $old, string $part): void
    {
        $this->writeIndex('1.0.0', "new Index('issue_786_ix', " . $new . ')');
        $this->writeIndex('1.0.1', "new Index('issue_786_ix', " . $old . ')');

        [$first]           = $this->runVersions(['version' => '1.0.0']);
        [$output, $error] = $this->runVersions();

        $message = 'The index issue_786_ix of the table issue_786 has ' . $part . ' and the index of the migration file'
            . ' does not: the morph makes the index of the file';
        $this->assertNull($error);
        $this->assertStringNotContainsString($message, $first);
        $this->assertStringContainsString($message, $output);
        $this->assertDoesNotMatchRegularExpression('/INCLUDE|NULLS NOT/', $this->indexSql('issue_786_ix'));
    }

    public function testRunReportsAPrimaryKeyWithNoIncludedColumns(): void
    {
        $this->writeTable('1.0.0', 'issue_786', ['id', 'note', 'state']);
        $this->replaceInFile('1.0.0', 'issue_786', "['id'], 'PRIMARY')", "['id'], 'PRIMARY', include: ['state'])");
        $this->writeTable('1.0.1', 'issue_786', ['id', 'note', 'state']);

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertStringContainsString(
            'The index issue_786_pkey of the table issue_786 has INCLUDE columns and the index of the migration file'
            . ' does not: the morph makes the index of the file',
            $output
        );
        $this->assertStringEndsWith(' (id)', $this->indexSql('issue_786_pkey'));
    }

    public function testRunReportsNoLineForOtherIncludedColumns(): void
    {
        $this->writeIndex('1.0.0', "new Index('issue_786_ix', ['note'], include: ['state'])");
        $this->writeIndex('1.0.1', "new Index('issue_786_ix', ['note'], include: ['id'])");

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertStringNotContainsString('the morph makes the index', $output);
        $this->assertStringEndsWith(' (note) INCLUDE (id)', $this->indexSql('issue_786_ix'));
    }

    public function testRunStopsForAnIncludedColumnThatTheTableDoesNotHave(): void
    {
        $this->writeIndex('1.0.0', "new Index('issue_786_ix', ['note'], include: ['stat'])");

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(IndexColumnNotInTable::class, $error);
        $this->assertNotContains('issue_786', $this->tables());
    }

    /**
     * The server does not drop the index that a foreign key of another table needs: the run stops, and the rule of the
     * table stays. With no transaction, a second statement for the keys (#790) would give another error.
     */
    public function testRunStopsWhenAnotherTableNeedsTheIndex(): void
    {
        $this->writeIndex('1.0.0', "new Index('issue_786_ix', ['note'], 'UNIQUE', include: ['state'])");
        $this->writeIndex('1.0.1', "new Index('issue_786_ix', ['note', 'state'], 'UNIQUE')");
        [, $error] = $this->runVersions(['version' => '1.0.0']);
        $this->assertNull($error);
        Migration::getAdapter()->execute('CREATE TABLE issue_786_b (note INTEGER REFERENCES issue_786 (note))');

        [, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertInstanceOf(FailedToDropIndex::class, $error);
        $this->assertStringContainsString('cannot drop index issue_786_ix because', $error->getMessage());
        $this->assertStringEndsWith(' (note) INCLUDE (state)', $this->indexSql('issue_786_ix'));
    }

    private function createTable(string $keys): void
    {
        Migration::getAdapter()->execute(
            'CREATE TABLE issue_786 (id INTEGER NOT NULL, note VARCHAR(20), state INTEGER, "a ""b" INTEGER, '
            . $keys . ')'
        );
    }

    /**
     * Generates the file of the table, drops the table, runs the file, and runs the same file as the next version
     *
     * @return array{string, string} The output of the two runs
     */
    private function generateAndRunTwoTimes(): array
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->dir,
                'tableName'     => 'issue_786',
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }

        mkdir($this->dir . '/1.0.1');
        copy($this->dir . '/1.0.0/issue_786.php', $this->dir . '/1.0.1/issue_786.php');
        Migration::getAdapter()->execute('DROP TABLE issue_786');

        $outputs = [];
        foreach (['1.0.0', '1.0.1'] as $version) {
            [$output, $error] = $this->runVersions(['version' => $version, 'verbose' => true]);
            // A new connection prints no statements
            Migration::setup(static::getMigrationsConfig());
            $this->assertNull($error);
            $outputs[] = $output;
        }

        return $outputs;
    }

    private function indexSql(string $name): string
    {
        return implode(array_column(Migration::getAdapter()->fetchAll(
            'SELECT pg_get_indexdef(i.oid, 0, true) AS value FROM pg_class i WHERE i.relkind = \'i\''
            . " AND i.relnamespace = '" . Migration::getSchema() . "'::regnamespace AND i.relname = '" . $name . "'"
        ), 'value'));
    }

    /**
     * The table with the integer columns id, note and state, and one more index
     */
    private function writeIndex(string $version, string $index): void
    {
        $this->writeTable($version, 'issue_786', ['id', 'note', 'state']);
        $this->replaceInFile(
            $version,
            'issue_786',
            "new Index('PRIMARY', ['id'], 'PRIMARY')",
            "new Index('PRIMARY', ['id'], 'PRIMARY'), " . $index
        );
    }
}
