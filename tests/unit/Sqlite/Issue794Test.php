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
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Exception\IndexColumnNotInTable;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Throwable;

use function copy;
use function file_get_contents;
use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * The COLLATE of an index part: generate writes it, a run makes the same index, and the morph compares it
 *
 * @see https://github.com/phalcon/migrations/issues/794
 */
final class Issue794Test extends AbstractSqliteTestCase
{
    use VersionFilesTrait;

    /**
     * The parts of the index, and its columns with their collation after the run
     *
     * @return array<string, array{string, string[]}>
     */
    public static function indexProvider(): array
    {
        return [
            'a column'                 => ['(note COLLATE NOCASE)', ['note NOCASE']],
            'the other parts'          => [
                '(id, note COLLATE RTRIM, state)',
                ['id BINARY', 'note RTRIM', 'state BINARY'],
            ],
            'one column two times'     => [
                '(note, note COLLATE NOCASE DESC, "a COLLATE desc" COLLATE RTRIM, "a COLLATE desc")',
                ['note BINARY', 'note NOCASE', 'a COLLATE desc RTRIM', 'a COLLATE desc BINARY'],
            ],
            'an expression'            => ['(lower(note) COLLATE NOCASE, id)', [' NOCASE', 'id BINARY']],
            'an operator'              => ['((note || state) COLLATE NOCASE)', [' NOCASE']],
            // The package does not keep the order
            'an order'                 => ["(note collate nocase\n DESC, id DESC)", ['note nocase', 'id BINARY']],
            'an order with no space'   => ['(note COLLATE "NOCASE"ASC)', ['note NOCASE']],
            'names with [] and quotes' => ['([note]COLLATE[NOCASE], `id` DESC)', ['note NOCASE', 'id BINARY']],
            'a comment'                => ["(note/* a */COLLATE -- b\n NOCASE /* ASC */)", ['note NOCASE']],
            'names with the words'     => [
                '("a COLLATE desc", "x ""COLLATE")',
                ['a COLLATE desc BINARY', 'x "COLLATE BINARY'],
            ],
            'a condition'              => ['(note COLLATE NOCASE) WHERE id > 0', ['note NOCASE']],
        ];
    }

    /**
     * SQLite refuses the drop of a column with an index: the package drops the index of the column first, also
     * when it has a COLLATE
     */
    #[TestWith(['(state, note COLLATE NOCASE)'])]
    #[TestWith(['(note, note COLLATE NOCASE)'])]
    public function testDropOfTheColumnDropsItsIndex(string $parts): void
    {
        $this->createIndex('CREATE INDEX issue_794_ix ON issue_794 ' . $parts);
        $adapter = Migration::getAdapter();
        $adapter->execute('CREATE INDEX issue_794_state ON issue_794 (state COLLATE NOCASE)');

        $adapter->dropColumn('issue_794', '', 'note');

        $this->assertNotContains('note', $this->columnNames('issue_794'));
        $this->assertSame(['issue_794_state'], $this->indexNames('issue_794'));
    }

    /**
     * An index with an expression can use the column in the expression: the package does not drop it, and SQLite
     * refuses the drop of the column
     */
    public function testDropOfTheColumnKeepsAnIndexOnAnExpression(): void
    {
        $this->createIndex('CREATE INDEX issue_794_ix ON issue_794 (note COLLATE NOCASE, abs(state))');
        $adapter = Migration::getAdapter();

        try {
            $adapter->dropColumn('issue_794', '', 'note');
            $this->fail('The index did not stop the drop of the column');
        } catch (PDOException $error) {
            $this->assertStringContainsString('issue_794_ix', $error->getMessage());
        }

        $this->assertContains('note', $this->columnNames('issue_794'));
        $this->assertSame(['issue_794_ix'], $this->indexNames('issue_794'));
    }

    /**
     * The file has the COLLATE, a run on a new database makes the same index, and the next version with the same file
     * changes no index
     *
     * @param string[] $expected
     */
    #[DataProvider('indexProvider')]
    public function testGenerateAndRunKeepTheCollation(string $parts, array $expected): void
    {
        $this->createIndex('CREATE INDEX issue_794_ix ON issue_794 ' . $parts);
        $this->generate();
        $this->copyVersion();
        Migration::getAdapter()->execute('DROP TABLE issue_794');

        [, $first]         = $this->runVersions(['version' => '1.0.0']);
        [$output, $second] = $this->runVersions(['verbose' => true]);
        // A new connection prints no statements
        Migration::setup(static::getMigrationsConfig());

        $this->assertNull($first);
        $this->assertNull($second);
        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('CREATE INDEX', $output);
        $this->assertSame($expected, $this->indexParts());
    }

    /**
     * The collation has the name of its column, also in an index with more columns
     */
    public function testGenerateWritesTheCollationByTheColumnName(): void
    {
        $this->createIndex('CREATE INDEX issue_794_ix ON issue_794 (state, note COLLATE NOCASE)');

        $this->generate();

        $this->assertStringContainsString(
            "['state', 'note'], '', collations: ['note' => 'NOCASE']",
            (string) file_get_contents($this->dir . '/1.0.0/issue_794.php')
        );
    }

    /**
     * With no transaction, the old index comes back when the new index fails
     */
    public function testIndexThatComesBackHasItsCollation(): void
    {
        $this->createIndex('CREATE UNIQUE INDEX issue_794_ix ON issue_794 (note COLLATE NOCASE)');
        $this->generate();
        $this->copyVersion();
        $index = "['note'], 'UNIQUE', collations: ['note' => 'NOCASE']";
        $this->replaceInFile('1.0.1', 'issue_794', $index, "['state'], 'UNIQUE'");
        $this->replaceInFile('1.0.1', 'issue_794', "'note'", "'title'");
        Migration::getAdapter()->execute("INSERT INTO issue_794 (id, note, state) VALUES (1, 'a', 7), (2, 'b', 7)");

        [$output, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertInstanceOf(Throwable::class, $error);
        $this->assertStringContainsString("The index 'issue_794_ix' of the table 'issue_794' came back", $output);
        $this->assertSame(['title NOCASE'], $this->indexParts());
    }

    /**
     * The table of a new database refuses the rows that the table of the developer refuses
     */
    public function testRunKeepsTheRuleOfAUniqueIndex(): void
    {
        $this->createIndex('CREATE UNIQUE INDEX issue_794_ix ON issue_794 (note COLLATE NOCASE)');
        $this->generate();
        Migration::getAdapter()->execute('DROP TABLE issue_794');
        [, $error] = $this->runVersions();
        $this->assertNull($error);
        $adapter = Migration::getAdapter();
        $adapter->execute("INSERT INTO issue_794 (id, note) VALUES (1, 'a')");

        $this->expectExceptionMessageMatches('/UNIQUE constraint failed/');
        $adapter->execute("INSERT INTO issue_794 (id, note) VALUES (2, 'A')");
    }

    /**
     * BINARY is the collation of an index with no COLLATE: a file of an earlier version changes nothing. The case
     * of the letters does not count.
     */
    #[TestWith(['binary', ''])]
    #[TestWith(['NoCase', ", collations: ['note' => 'NOCASE']"])]
    public function testRunKeepsTheSameCollation(string $collation, string $file): void
    {
        $this->createIndex('CREATE INDEX issue_794_ix ON issue_794 (note COLLATE ' . $collation . ')');
        $this->generate();
        $this->replaceInFile('1.0.0', 'issue_794', ", collations: ['note' => '" . $collation . "']", $file);

        [$output, $error] = $this->runVersions(['verbose' => true]);
        // A new connection prints no statements
        Migration::setup(static::getMigrationsConfig());

        $this->assertNull($error);
        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertStringNotContainsString(' INDEX IF ', $output);
    }

    /**
     * SQLite makes an expression that is a column with a COLLATE a part on the column: the line tells to write the
     * column name, and the collation
     */
    public function testRunReportsTheColumnOfAnExpression(): void
    {
        $this->createIndex('CREATE INDEX issue_794_ix ON issue_794 (note COLLATE NOCASE)');
        $this->generate();
        $this->replaceInFile(
            '1.0.0',
            'issue_794',
            "['note'], '', collations: ['note' => 'NOCASE']",
            '[new \\' . IndexExpression::class . "('note COLLATE NOCASE')], ''"
        );

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertStringContainsString(
            "The index issue_794_ix of the table issue_794: the database makes the expression 'note COLLATE NOCASE' a"
            . " part on the column 'note' with the collation 'NOCASE'. Write the column name and the collation in the"
            . ' migration file, else each run makes the index again.',
            $output
        );
        $this->assertSame(['note NOCASE'], $this->indexParts());
    }

    /**
     * The file of an earlier version has no COLLATE: the rule of the new index is not the same, so the morph says it
     */
    #[TestWith([
        'note COLLATE NOCASE',
        ", collations: ['note' => 'NOCASE']",
        "the collation NOCASE for the column 'note'",
        'note BINARY',
    ])]
    #[TestWith([
        'lower(note)collate nocase',
        'collate nocase',
        "the collation in the expression 'lower(note)collate nocase'",
        ' BINARY',
    ])]
    #[TestWith([
        'note, note COLLATE NOCASE',
        "new IndexExpression('\"note\" COLLATE NOCASE')",
        "the collation in the expression '\"note\" COLLATE NOCASE'",
        'note BINARY',
    ])]
    public function testRunReportsTheLostCollation(string $part, string $search, string $lost, string $expected): void
    {
        $this->createIndex('CREATE UNIQUE INDEX issue_794_ix ON issue_794 (' . $part . ')');
        $this->generate();
        $this->replaceInFile('1.0.0', 'issue_794', $search, '');

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertStringContainsString(
            'The index issue_794_ix of the table issue_794 has ' . $lost . ' and the index of the migration file does'
            . ' not: the morph makes the index of the file',
            $output
        );
        $this->assertSame([$expected], $this->indexParts());
    }

    /**
     * SQLite takes a name in double quotes that is not a column as a text: the index would be on one constant value
     */
    public function testRunStopsForAWrongColumnName(): void
    {
        $this->createIndex('CREATE UNIQUE INDEX issue_794_ix ON issue_794 (note COLLATE NOCASE)');
        $this->generate();
        $this->replaceInFile(
            '1.0.0',
            'issue_794',
            "['note'], 'UNIQUE', collations: ['note' =>",
            "['title'], 'UNIQUE', collations: ['title' =>"
        );

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(IndexColumnNotInTable::class, $error);
        $this->assertSame(['note NOCASE'], $this->indexParts());
    }

    /**
     * The file of the version 1.0.0 is also the file of the version 1.0.1
     */
    private function copyVersion(): void
    {
        mkdir($this->dir . '/1.0.1');
        copy($this->dir . '/1.0.0/issue_794.php', $this->dir . '/1.0.1/issue_794.php');
    }

    /**
     * The table and the index
     */
    private function createIndex(string $index): void
    {
        $adapter = Migration::getAdapter();
        $adapter->execute(
            'CREATE TABLE issue_794 (id INTEGER NOT NULL PRIMARY KEY, note TEXT, state INTEGER,'
            . ' "a COLLATE desc" TEXT, "x ""COLLATE" TEXT)'
        );
        $adapter->execute($index);
    }

    private function generate(): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->dir,
                'tableName'     => 'issue_794',
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The column and the collation of each part of the index
     *
     * @return string[]
     */
    private function indexParts(): array
    {
        $parts = [];
        foreach (Migration::getAdapter()->fetchAll('PRAGMA index_xinfo(issue_794_ix)') as $part) {
            if ((int) $part['key'] === 1) {
                $parts[] = $part['name'] . ' ' . $part['coll'];
            }
        }

        return $parts;
    }
}
