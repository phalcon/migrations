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
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Utils\Config;

use function array_keys;

/**
 * SQLite takes the schema of an index before the name of the index. The package had it before the
 * name of the table, which is a syntax error, and the drop of an index did not use the schema.
 *
 * @see https://github.com/phalcon/migrations/issues/685
 */
final class Issue685Test extends AbstractSqliteTestCase
{
    private const OTHER = 'o"ther';
    private const TABLE = 'issue_685';

    /**
     * Two databases with the same table and no index
     */
    protected function setUp(): void
    {
        parent::setUp();

        $db = $this->getPhalconDb();
        $db->execute('ATTACH DATABASE \':memory:\' AS "o""ther"');
        $db->execute('CREATE TABLE main.issue_685 (id INTEGER NOT NULL, a TEXT)');
        $db->execute('CREATE TABLE "o""ther".issue_685 (id INTEGER NOT NULL, a TEXT)');
    }

    public function testAddIndexMakesTheIndexInItsSchema(): void
    {
        $db = $this->getPhalconDb();

        $db->addIndex(self::TABLE, self::OTHER, new Index('t"a', ['a'], Index::TYPE_UNIQUE));

        $this->assertSame([], $this->indexes('main'));
        $this->assertSame(['t"a'], $this->indexes(self::OTHER));
        $this->assertTrue($db->listIndexes(self::OTHER, self::TABLE)['t"a']->isUnique());

        $db->addIndex(self::TABLE, 'main', new Index('t"a', ['id']));

        $this->assertSame(['id'], $db->listIndexes('main', self::TABLE)['t"a']->getColumns());
        $this->assertSame(['a'], $db->listIndexes(self::OTHER, self::TABLE)['t"a']->getColumns());
    }

    public function testCreateTableMakesTheIndexInItsSchema(): void
    {
        $db = $this->getPhalconDb();

        $db->createTable('issue_685_new', self::OTHER, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER])],
            'indexes' => [new Index('new_id', ['id'])],
        ]);

        $this->assertFalse($db->tableExists('issue_685_new', 'main'));
        $this->assertSame(['new_id'], array_keys($db->listIndexes(self::OTHER, 'issue_685_new')));
    }

    /**
     * SQLite cannot drop a column that an index has: the package drops the index first
     */
    public function testDropColumnDropsTheIndexOfItsSchema(): void
    {
        $this->addTheSameIndexInEachSchema();

        $this->getPhalconDb()->dropColumn(self::TABLE, self::OTHER, 'a');

        $this->assertSame(['t_a'], $this->indexes('main'));
        $this->assertSame([], $this->indexes(self::OTHER));
        $this->assertSame(['id'], array_keys($this->getPhalconDb()->listColumns(self::OTHER, self::TABLE)));
    }

    public function testDropIndexDropsTheIndexOfItsSchema(): void
    {
        $this->addTheSameIndexInEachSchema();

        $this->getPhalconDb()->dropIndex(self::TABLE, self::OTHER, 't_a');

        $this->assertSame(['t_a'], $this->indexes('main'));
        $this->assertSame([], $this->indexes(self::OTHER));
    }

    /**
     * With no schema, SQLite looks in the temporary database first
     */
    public function testDropIndexKeepsATemporaryIndexWithTheSameName(): void
    {
        $db = $this->getPhalconDb();
        $this->addTheSameIndexInEachSchema();
        $db->execute('CREATE TEMPORARY TABLE issue_685 (id INTEGER NOT NULL, a TEXT)');
        $db->execute('CREATE INDEX temp.t_a ON issue_685 (a)');

        $db->dropIndex(self::TABLE, 'MAIN', 't_a');

        $this->assertSame([], $this->indexes('main'));
        $this->assertSame(['t_a'], $this->indexes('temp'));
    }

    public function testGetCreateTableSqlHasTheSchemaBeforeTheIndex(): void
    {
        $sql = $this->getPhalconDb()->getCreateTableSql('t', self::OTHER, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER])],
            'indexes' => [new Index('t_id', ['id'], Index::TYPE_UNIQUE)],
        ]);

        $this->assertSame(['CREATE UNIQUE INDEX IF NOT EXISTS "o""ther"."t_id" ON "t" ("id")'], $sql['indexes']);
    }

    public function testTheMorphUsesTheSchemaOfTheConfiguration(): void
    {
        Migration::setup(Config::fromArray([
            'database' => ['schema' => 'main'] + static::getMigrationsConfig()->toArray(),
        ]));

        // A new table, a second morph, another index, and no index
        foreach ([['id'], ['id'], ['a'], []] as $columns) {
            $this->morph('issue_685_new', $columns);

            $index = Migration::getAdapter()->listIndexes('main', 'issue_685_new')['new_index'] ?? null;
            $this->assertSame($columns, $index?->getColumns() ?? []);
        }
    }

    private function addTheSameIndexInEachSchema(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE INDEX main.t_a ON issue_685 (a)');
        $db->execute('CREATE INDEX "o""ther".t_a ON issue_685 (a)');
    }

    /**
     * @return list<string> The names of the indexes of the test table
     */
    private function indexes(string $schema): array
    {
        return array_keys($this->getPhalconDb()->listIndexes($schema, self::TABLE));
    }

    /**
     * @param list<string> $columns The columns of the index; none for no index
     */
    private function morph(string $table, array $columns): void
    {
        (new MigrationFake())->morphTable($table, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('a', ['type' => Column::TYPE_TEXT, 'notNull' => false]),
            ],
            'indexes' => $columns === [] ? [] : [new Index('new_index', $columns)],
        ]);
    }
}
