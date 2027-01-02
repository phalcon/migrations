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
use Phalcon\Migrations\Exception\FailedToModifyColumn;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Throwable;

use function array_column;
use function ob_end_clean;
use function ob_start;
use function sprintf;

/**
 * A version changes or removes the index of a UNIQUE constraint, or a column leaves the primary key and accepts NULL
 *
 * @see https://github.com/phalcon/migrations/issues/792
 */
final class Issue792Test extends AbstractPostgresqlTestCase
{
    use VersionFilesTrait;

    /**
     * The table of the version after PRIMARY KEY (id, state)
     *
     * @return array<string, array{string}>
     */
    public static function tableProvider(): array
    {
        return [
            'a smaller key'            => ['state INTEGER, note INTEGER NOT NULL, PRIMARY KEY (id)'],
            'no key'                   => ['state INTEGER, note INTEGER NOT NULL'],
            'another key'              => ['state INTEGER, note INTEGER NOT NULL, PRIMARY KEY (note)'],
            'an included column'       => ['state INTEGER, note INTEGER NOT NULL, PRIMARY KEY (id) INCLUDE (state)'],
            'a new name and an index'  => [
                'status INTEGER, note INTEGER NOT NULL, PRIMARY KEY (id), CONSTRAINT issue_792_ix UNIQUE (status)',
            ],
            'a new type and a default' => [
                "state VARCHAR(20) DEFAULT '5', note INTEGER NOT NULL, PRIMARY KEY (id)",
            ],
        ];
    }

    #[DataProvider('tableProvider')]
    public function testColumnThatLeavesThePrimaryKeyAcceptsNull(string $after): void
    {
        $adapter = Migration::getAdapter();
        $this->writeVersion(
            '1.0.0',
            'id INTEGER NOT NULL, state INTEGER NOT NULL, note INTEGER NOT NULL, PRIMARY KEY (id, state)'
        );
        $expected = $this->writeVersion('1.0.1', 'id INTEGER NOT NULL, ' . $after);
        [, $first] = $this->runVersions(['version' => '1.0.0']);
        $adapter->execute('INSERT INTO issue_792 VALUES (1, 7, 9)');

        [, $second] = $this->runVersions();

        $this->assertNull($first);
        $this->assertNull($second);
        $this->assertSame($expected, $this->structure());
        $this->assertSame([1], $this->ids('issue_792'));
    }

    /**
     * With no transaction, the morph adds the dropped key again as the index that it knows
     */
    public function testConstraintComesBackAsAnIndex(): void
    {
        $this->createTable('CONSTRAINT issue_792_ix UNIQUE (note)');
        Migration::getAdapter()->execute('INSERT INTO issue_792 (id, note, state) VALUES (1, 1, 7), (2, 2, 7)');
        $this->writeIndex("new Index('issue_792_ix', ['state'], 'UNIQUE')");

        [$output, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertInstanceOf(Throwable::class, $error);
        $this->assertStringContainsString('came back', $output);
        $this->assertSame([], $this->constraints());
        $this->assertSame(['(note)'], $this->indexParts());
    }

    /**
     * As before, a drop of an index that does not exist gives no error
     */
    public function testDropIndexWithNoTableDoesNothing(): void
    {
        Migration::getAdapter()->dropIndex('issue_792', (string) Migration::getSchema(), 'issue_792_ix');

        $this->assertNotContains('issue_792', $this->tables());
    }

    /**
     * With no transaction, the old key comes back and makes the column NOT NULL again
     */
    public function testFailedVersionGivesTheOldPrimaryKeyBack(): void
    {
        $this->writeVersion('1.0.0', 'id INTEGER NOT NULL, state INTEGER');
        $this->writeTable('1.0.0', 'issue_792_z', ['id'], [], ['up' => "throw new \\RuntimeException('The stop');"]);
        Migration::getAdapter()->execute(
            'CREATE TABLE issue_792 (id INTEGER NOT NULL, state INTEGER NOT NULL, PRIMARY KEY (id, state))'
        );
        $expected = $this->structure();

        [$output, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertSame('The stop', $error?->getMessage());
        $this->assertStringContainsString("The primary key of the table 'issue_792'", $output);
        $this->assertSame($expected, $this->structure());
    }

    /**
     * The key makes the column NOT NULL: NULL in the file has no effect, and the next version changes nothing
     */
    public function testNullOfAKeyColumnChangesNothing(): void
    {
        foreach (['1.0.0', '1.0.1'] as $version) {
            $this->writeTable($version, 'issue_792', ['id', 'state']);
            $this->replaceInFile($version, 'issue_792', "['id'], 'PRIMARY')", "['id', 'state'], 'PRIMARY')");
            $this->replaceInFile($version, 'issue_792', "'state', [", "'state', ['notNull' => false, ");
        }

        [, $first]         = $this->runVersions(['version' => '1.0.0']);
        $expected          = $this->structure();
        [$output, $second] = $this->runVersions(['verbose' => true]);
        // A new connection prints no statements
        Migration::setup(static::getMigrationsConfig());

        $this->assertNull($first);
        $this->assertNull($second);
        $this->assertStringNotContainsString('ALTER TABLE', $output);
        $this->assertSame($expected, $this->structure());
    }

    /**
     * The index of the replica identity needs the column: the error has the name of the column
     */
    public function testRefusedNullGivesTheErrorOfTheColumn(): void
    {
        $this->writeTable('1.0.0', 'issue_792', ['id', 'state']);
        $this->replaceInFile('1.0.0', 'issue_792', "'state', [", "'state', ['notNull' => false, ");
        $this->replaceInFile('1.0.0', 'issue_792', "'PRIMARY')]", "'PRIMARY'), new Index('a', ['state'], 'UNIQUE')]");
        $adapter = Migration::getAdapter();
        $adapter->execute(
            'CREATE TABLE issue_792 (id INTEGER NOT NULL, state INTEGER NOT NULL, PRIMARY KEY (id, state))'
        );
        $adapter->execute('CREATE UNIQUE INDEX a ON issue_792 (state)');
        $adapter->execute('ALTER TABLE issue_792 REPLICA IDENTITY USING INDEX a');

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToModifyColumn::class, $error);
        $this->assertStringContainsString("Failed to modify column 'state' in table 'issue_792'", $error->getMessage());
        $this->assertStringContainsString('replica identity', $error->getMessage());
    }

    #[TestWith(['UNIQUE (note)'])]
    #[TestWith(['UNIQUE (note) INCLUDE (state)'])]
    #[TestWith(['UNIQUE (note) DEFERRABLE INITIALLY DEFERRED'])]
    public function testRunChangesTheIndexOfAUniqueConstraint(string $constraint): void
    {
        $this->createTable('CONSTRAINT issue_792_ix ' . $constraint);
        $this->writeIndex("new Index('issue_792_ix', ['note', 'state'], 'UNIQUE')");

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame([], $this->constraints());
        $this->assertSame(['(note, state)'], $this->indexParts());
    }

    /**
     * PostgreSQL 18 stores WITHOUT OVERLAPS as a UNIQUE constraint. An index does not have its rule.
     */
    public function testRunKeepsAConstraintWithoutOverlaps(): void
    {
        $adapter = Migration::getAdapter();
        if ((int) $adapter->getConnection()->fetchValue('SHOW server_version_num') < 180000) {
            $this->markTestSkipped('WITHOUT OVERLAPS needs PostgreSQL 18');
        }

        $adapter->execute(
            'CREATE TABLE issue_792 (id INTEGER PRIMARY KEY, room INT4RANGE NOT NULL, valid INT4RANGE NOT NULL,'
            . ' CONSTRAINT issue_792_ix UNIQUE (room, valid WITHOUT OVERLAPS))'
        );
        $this->writeTable('1.0.0', 'issue_792', ['id']);
        $this->removeDefinitionKey('1.0.0', 'issue_792', 'columns');

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropIndex::class, $error);
        $this->assertSame(['issue_792_ix u'], $this->constraints());
    }

    /**
     * generate writes an EXCLUDE constraint as a plain index: the morph does not remove its rule
     */
    public function testRunKeepsAnExcludeConstraint(): void
    {
        $this->createTable('CONSTRAINT issue_792_ix EXCLUDE USING btree (note WITH =)');
        $this->writeTable('1.0.0', 'issue_792', ['id', 'note', 'state']);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropIndex::class, $error);
        $this->assertSame(['issue_792_ix x'], $this->constraints());
    }

    /**
     * A plain index and a foreign key of the table can have the same name
     */
    public function testRunKeepsTheForeignKeyWithTheNameOfTheIndex(): void
    {
        $this->createTable('CONSTRAINT issue_792_ix FOREIGN KEY (note) REFERENCES issue_792 (id)');
        Migration::getAdapter()->execute('CREATE INDEX issue_792_ix ON issue_792 (note)');
        $this->writeTable('1.0.0', 'issue_792', ['id', 'note', 'state']);
        $this->removeDefinitionKey('1.0.0', 'issue_792', 'references');

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['issue_792_ix f'], $this->constraints());
        $this->assertSame([], $this->indexParts());
    }

    /**
     * The partitions lose their constraint with the constraint of the partitioned table
     */
    public function testRunRemovesTheIndexOfAPartitionedTable(): void
    {
        $adapter = Migration::getAdapter();
        $adapter->execute(
            'CREATE TABLE issue_792 (id INTEGER NOT NULL, note INTEGER NOT NULL, state INTEGER NOT NULL,'
            . ' PRIMARY KEY (id), CONSTRAINT issue_792_ix UNIQUE (id, note)) PARTITION BY RANGE (id)'
        );
        $adapter->execute('CREATE TABLE issue_792_p PARTITION OF issue_792 FOR VALUES FROM (1) TO (10)');
        $this->writeTable('1.0.0', 'issue_792', ['id', 'note', 'state']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['issue_792_pkey'], $this->indexNames('issue_792'));
        $this->assertSame(['issue_792_p_pkey'], $this->indexNames('issue_792_p'));
    }

    #[TestWith(['issue_792_ix'])]
    #[TestWith(['Issue "792"'])]
    public function testRunRemovesTheIndexOfAUniqueConstraint(string $name): void
    {
        $this->createTable('CONSTRAINT ' . $this->quoted($name) . ' UNIQUE (note)');
        $this->writeTable('1.0.0', 'issue_792', ['id', 'note', 'state']);

        [$output, $error] = $this->runVersions(['verbose' => true]);
        // A new connection prints no statements
        Migration::setup(static::getMigrationsConfig());

        $this->assertNull($error);
        $this->assertStringNotContainsString('DROP INDEX', $output);
        $this->assertSame([], $this->constraints());
        $this->assertSame(['issue_792_pkey'], $this->indexNames('issue_792'));
    }

    /**
     * The file has the index with no type: the table loses a rule, so the run prints a line
     */
    #[TestWith(['UNIQUE (note)', 'a UNIQUE rule'])]
    #[TestWith(['UNIQUE (note) INCLUDE (state)', 'a UNIQUE rule and INCLUDE columns'])]
    public function testRunReportsTheLostUniqueRule(string $constraint, string $part): void
    {
        $this->createTable('CONSTRAINT issue_792_ix ' . $constraint);
        $this->writeIndex("new Index('issue_792_ix', ['note'])");

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertStringContainsString(
            'The index issue_792_ix of the table issue_792 has ' . $part . ' and the index of the migration file'
            . ' does not: the morph makes the index of the file',
            $output
        );
        $this->assertSame(['(note)'], $this->indexParts());
    }

    public function testRunStopsWhenAnotherTableNeedsTheConstraint(): void
    {
        $this->createTable('CONSTRAINT issue_792_ix UNIQUE (note)');
        Migration::getAdapter()->execute('CREATE TABLE issue_792_b (n INTEGER REFERENCES issue_792 (note))');
        $this->writeTable('1.0.0', 'issue_792', ['id', 'note', 'state']);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropIndex::class, $error);
        $this->assertStringContainsString('issue_792_b_n_fkey', $error->getMessage());
        $this->assertSame(['issue_792_ix u'], $this->constraints());
    }

    /**
     * The foreign keys and the UNIQUE and EXCLUDE constraints of the table, each with its type
     *
     * @return string[]
     */
    private function constraints(): array
    {
        return array_column(Migration::getAdapter()->fetchAll(
            "SELECT conname || ' ' || CAST(contype AS text) AS value FROM pg_constraint"
            . " WHERE conrelid = '" . Migration::getSchema() . ".issue_792'::regclass AND contype IN ('f', 'u', 'x')"
            . ' ORDER BY conname'
        ), 'value');
    }

    private function createTable(string $constraint): void
    {
        Migration::getAdapter()->execute(
            'CREATE TABLE issue_792 (id INTEGER NOT NULL, note INTEGER NOT NULL, state INTEGER NOT NULL,'
            . ' PRIMARY KEY (id), ' . $constraint . ')'
        );
    }

    /**
     * The parts of the index issue_792_ix
     *
     * @return string[]
     */
    private function indexParts(): array
    {
        return array_column(Migration::getAdapter()->fetchAll(
            "SELECT split_part(indexdef, ' USING btree ', 2) AS value FROM pg_indexes"
            . " WHERE schemaname = '" . Migration::getSchema() . "' AND indexname = 'issue_792_ix'"
        ), 'value');
    }

    private function quoted(string $name): string
    {
        return Migration::getAdapter()->getConnection()->quoteIdentifier($name);
    }

    /**
     * The columns and the indexes of the table
     *
     * @return string[]
     */
    private function structure(): array
    {
        $adapter = Migration::getAdapter();
        $table   = " = '" . Migration::getSchema() . "' AND %s = 'issue_792' ORDER BY 1";

        return [
            ...array_column($adapter->fetchAll(
                "SELECT concat_ws(' ', column_name, data_type, is_nullable, column_default) AS value"
                . ' FROM information_schema.columns WHERE table_schema' . sprintf($table, 'table_name')
            ), 'value'),
            ...array_column($adapter->fetchAll(
                'SELECT indexdef AS value FROM pg_indexes WHERE schemaname' . sprintf($table, 'tablename')
            ), 'value'),
        ];
    }

    /**
     * The table with the integer columns id, note and state, and one more index
     */
    private function writeIndex(string $index): void
    {
        $this->writeTable('1.0.0', 'issue_792', ['id', 'note', 'state']);
        $this->replaceInFile(
            '1.0.0',
            'issue_792',
            "new Index('PRIMARY', ['id'], 'PRIMARY')",
            "new Index('PRIMARY', ['id'], 'PRIMARY'), " . $index
        );
    }

    /**
     * Makes the table, generates its file, and drops the table
     *
     * @return string[] The columns and the indexes of the table
     */
    private function writeVersion(string $version, string $definition): array
    {
        Migration::getAdapter()->execute('CREATE TABLE issue_792 (' . $definition . ')');
        $structure = $this->structure();
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->dir,
                'tableName'     => 'issue_792',
                'version'       => $version,
            ]);
        } finally {
            ob_end_clean();
        }

        Migration::getAdapter()->execute('DROP TABLE issue_792');

        return $structure;
    }
}
