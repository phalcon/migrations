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
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;

use function array_keys;
use function array_map;

/**
 * The morph stops with the name of the foreign key when the database does not
 * drop the foreign key. Here, another session reads the table in an open
 * transaction, and the DDL of the morph stops at the lock timeout.
 */
final class MigrationModelTest extends AbstractPostgresqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());

        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE "pg_mm_parent" ("id" INTEGER NOT NULL PRIMARY KEY, "code" INTEGER NOT NULL UNIQUE)'
        );
        $db->execute(
            'CREATE TABLE "pg_mm_child" ("id" INTEGER NOT NULL PRIMARY KEY, "parent_id" INTEGER NOT NULL,'
            . ' CONSTRAINT "fk_pg_mm" FOREIGN KEY ("parent_id") REFERENCES "pg_mm_parent" ("id"))'
        );
    }

    public function testMorphTableThrowsWhenDropOfForeignKeyNotInFileFails(): void
    {
        $message = $this->morphTableWhileChildIsRead([
            'columns'    => [$this->intColumn('id'), $this->intColumn('parent_id')],
            'references' => [],
        ]);

        $this->assertSame($this->dropError(), $message);
        $this->assertSame(['fk_pg_mm'], array_keys($this->references()));
    }

    public function testMorphTableThrowsWhenDropOfForeignKeyOfDroppedColumnFails(): void
    {
        $message = $this->morphTableWhileChildIsRead(['columns' => [$this->intColumn('id')]]);

        $this->assertSame($this->dropError(), $message);
        $this->assertSame(
            ['id', 'parent_id'],
            array_map(fn($c) => $c->getName(), $this->describeColumns('pg_mm_child'))
        );
        $this->assertSame(['fk_pg_mm'], array_keys($this->references()));
    }

    public function testMorphTableThrowsWhenDropOfForeignKeyToChangeFails(): void
    {
        // The change of the referenced column drops the foreign key first
        $message = $this->morphTableWhileChildIsRead([
            'columns'    => [$this->intColumn('id'), $this->intColumn('parent_id')],
            'references' => [
                new Reference('fk_pg_mm', [
                    'referencedSchema'  => $this->getDefaultSchema(),
                    'referencedTable'   => 'pg_mm_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['code'],
                ]),
            ],
        ]);

        $this->assertSame($this->dropError(), $message);
        $this->assertSame(['id'], $this->references()['fk_pg_mm']->getReferencedColumns());
    }

    private function dropError(): string
    {
        return "Failed to drop foreign key 'fk_pg_mm' in 'pg_mm_child'. In '" . MigrationFake::class . "' migration."
            . ' DB error: SQLSTATE[55P03]: Lock not available: 7 ERROR:  canceling statement due to lock timeout';
    }

    private function intColumn(string $name): Column
    {
        return new Column($name, ['type' => Column::TYPE_INTEGER, 'notNull' => true]);
    }

    /**
     * The message of the RuntimeException of the morph, or null
     */
    private function morphTableWhileChildIsRead(array $definition): ?string
    {
        $adapter = Migration::getAdapter();
        $adapter->execute("SET lock_timeout = '100ms'");

        $db = $this->getPhalconDb();
        $db->begin();
        $db->execute('SELECT * FROM "pg_mm_child"');
        try {
            (new MigrationFake())->morphTable('pg_mm_child', $definition);
        } catch (RuntimeException $exception) {
            return $exception->getMessage();
        } finally {
            $db->rollback();
            $adapter->execute('RESET lock_timeout');
        }

        return null;
    }

    private function references(): array
    {
        return $this->getPhalconDb()->listReferences($this->getDefaultSchema(), 'pg_mm_child');
    }
}
