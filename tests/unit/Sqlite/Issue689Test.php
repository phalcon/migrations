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

use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\ReferencedColumnsUnknown;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function array_map;
use function array_values;
use function ob_end_clean;
use function ob_start;

/**
 * A foreign key with no referenced column (REFERENCES other) refers to the primary key of the
 * other table. SQLite gives NULL for the column, and generate stopped with a PHP error.
 *
 * @see https://github.com/phalcon/migrations/issues/689
 */
final class Issue689Test extends AbstractSqliteTestCase
{
    private const OTHER = 'issue_689_other';
    private const TABLE = 'issue_689';

    /**
     * The columns of the table, and the SQL of the other table (null: there is no other table)
     *
     * @return array<string, array{string, string|null}>
     */
    public static function unknownProvider(): array
    {
        $one   = 'a INTEGER REFERENCES ' . self::OTHER;
        $two   = 'a INTEGER, b INTEGER, FOREIGN KEY (a, b) REFERENCES ' . self::OTHER;
        $table = 'CREATE TABLE ' . self::OTHER;

        return [
            'a primary key of one column for two columns' => [$two, $table . ' (id INTEGER PRIMARY KEY)'],
            'a primary key of two columns for one column' => [
                $one,
                $table . ' (x INTEGER, y INTEGER, PRIMARY KEY (x, y))',
            ],
            'a view' => [$one, 'CREATE VIEW ' . self::OTHER . ' AS SELECT 1 AS id'],
            'no primary key' => [$one, $table . ' (id INTEGER)'],
            'no table' => [$one, null],
        ];
    }

    #[DataProvider('unknownProvider')]
    public function testGenerateStopsWithNoColumnToWrite(string $columns, ?string $otherSql): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (' . $columns . ')');
        if ($otherSql !== null) {
            $db->execute($otherSql);
        }

        try {
            $this->generate(__FUNCTION__);
            $this->fail('generate must stop');
        } catch (ReferencedColumnsUnknown $exception) {
            $this->assertStringContainsString("'" . self::TABLE . "'", $exception->getMessage());
            $this->assertStringContainsString("'" . self::OTHER . "'", $exception->getMessage());
        }

        $this->assertDirectoryDoesNotExist($this->getOutputPath(__FUNCTION__) . '/6.8.9');
    }

    /**
     * SQLite uses the columns in the order of the primary key, not of the table
     */
    public function testGenerateWritesTheColumnsOfThePrimaryKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::OTHER . ' (x INTEGER NOT NULL, y INTEGER NOT NULL, PRIMARY KEY (y, x))');
        $db->execute(
            'CREATE TABLE ' . self::TABLE . ' (a INTEGER, b INTEGER, FOREIGN KEY (a, b) REFERENCES ' . self::OTHER . ')'
        );

        $this->generate(__FUNCTION__);
        $db->execute('DROP TABLE ' . self::TABLE);
        $db->execute('DROP TABLE ' . self::OTHER);
        $this->runMigration(__FUNCTION__);

        // The connection of the test has an old copy of the schema: read with the one of the run
        $rows = Migration::getAdapter()->fetchAll('PRAGMA foreign_key_list(' . self::TABLE . ')');
        $this->assertSame(['a' => 'y', 'b' => 'x'], array_column($rows, 'to', 'from'));
    }

    public function testListIndexesReadsThePrimaryKeyOfTheSameDatabase(): void
    {
        $db = $this->getPhalconDb();
        $db->execute("ATTACH DATABASE ':memory:' AS second");
        $db->execute('CREATE TABLE main.' . self::TABLE . ' (x INTEGER, y INTEGER, PRIMARY KEY (x, y))');
        $db->execute('CREATE TABLE second.' . self::TABLE . ' (x INTEGER, y INTEGER, PRIMARY KEY (y, x))');

        $this->assertSame(['x', 'y'], $db->listIndexes('', self::TABLE)['PRIMARY']->getColumns());
        $this->assertSame(['y', 'x'], $db->listIndexes('second', self::TABLE)['PRIMARY']->getColumns());
    }

    public function testListReferencesGivesThePrimaryKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE "issue""689" (Id INTEGER PRIMARY KEY, name TEXT) WITHOUT ROWID');
        $db->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, a INTEGER REFERENCES "ISSUE""689",'
            . ' b TEXT REFERENCES "issue""689" (name), c INTEGER REFERENCES ' . self::TABLE . ')'
        );

        // SQLite gives the last foreign key first
        $this->assertSame([[['c'], ['id']], [['b'], ['name']], [['a'], ['Id']]], $this->references('main'));
    }

    public function testListReferencesReadsThePrimaryKeyOfTheSameDatabase(): void
    {
        $db = $this->getPhalconDb();
        $db->execute("ATTACH DATABASE ':memory:' AS second");
        foreach (['main' => 'id', 'second' => 'code'] as $schema => $column) {
            $db->execute('CREATE TABLE ' . $schema . '.' . self::OTHER . ' (' . $column . ' INTEGER PRIMARY KEY)');
            $db->execute('CREATE TABLE ' . $schema . '.' . self::TABLE . ' (a INTEGER REFERENCES ' . self::OTHER . ')');
        }

        $this->assertSame([[['a'], ['id']]], $this->references(''));
        $this->assertSame([[['a'], ['code']]], $this->references('second'));
    }

    private function generate(string $name): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($name),
                'tableName'     => '@',
                'version'       => '6.8.9',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The columns and the referenced columns of each foreign key of the table
     *
     * @return list<array{string[], string[]}>
     */
    private function references(string $schema): array
    {
        return array_map(
            static fn (Reference $reference): array => [$reference->getColumns(), $reference->getReferencedColumns()],
            array_values($this->getPhalconDb()->listReferences($schema, self::TABLE))
        );
    }

    private function runMigration(string $name): void
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath($name),
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
