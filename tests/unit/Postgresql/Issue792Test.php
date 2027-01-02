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
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use PHPUnit\Framework\Attributes\TestWith;
use Throwable;

use function array_column;

/**
 * A version changes or removes the index of a UNIQUE constraint
 *
 * @see https://github.com/phalcon/migrations/issues/792
 */
final class Issue792Test extends AbstractPostgresqlTestCase
{
    use VersionFilesTrait;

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

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame([], $this->constraints());
        $this->assertSame(['issue_792_pkey'], $this->indexNames('issue_792'));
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
}
