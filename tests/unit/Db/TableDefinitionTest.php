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

namespace Phalcon\Migrations\Tests\Unit\Db;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Db\TableDefinition;
use Phalcon\Migrations\Exception\IndexNotValid;
use Phalcon\Migrations\Exception\TableHasNoColumns;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Tests\Fakes\Db\FakeIndex;

use function array_keys;

/**
 * The definition of one table of a migration file. No database.
 */
final class TableDefinitionTest extends AbstractTestCase
{
    /**
     * No key and null are "no change"; an empty list drops each key of the table
     */
    public function testChangesIndexesAndReferencesOnlyWithAValue(): void
    {
        $none  = TableDefinition::fromFile('users', []);
        $nulls = TableDefinition::fromFile('users', ['indexes' => null, 'references' => null]);
        $empty = TableDefinition::fromFile('users', ['indexes' => [], 'references' => []]);

        $this->assertFalse($none->changesIndexes());
        $this->assertFalse($none->changesReferences());
        $this->assertFalse($nulls->changesIndexes());
        $this->assertFalse($nulls->changesReferences());
        $this->assertTrue($empty->changesIndexes());
        $this->assertTrue($empty->changesReferences());
    }

    public function testFromFileChangesTheOldPhalconObjects(): void
    {
        $definition = TableDefinition::fromFile('users', [
            'indexes' => ['idx' => new FakeIndex('users_code', ['code'], 'UNIQUE')],
        ]);

        $index = $definition->indexes()['idx'];

        $this->assertInstanceOf(Index::class, $index);
        $this->assertSame('users_code', $index->getName());
    }

    public function testFromFileThrowsForAnItemThatIsNotValid(): void
    {
        $this->expectException(IndexNotValid::class);

        TableDefinition::fromFile('users', ['indexes' => ['not-an-index']]);
    }

    public function testHasColumnsOnlyWithTheKey(): void
    {
        $column = new Column('id', ['type' => Column::TYPE_INTEGER]);

        $this->assertFalse(TableDefinition::fromFile('users', [])->hasColumns());
        $this->assertFalse(TableDefinition::fromFile('users', ['columns' => null])->hasColumns());
        $this->assertTrue(TableDefinition::fromFile('users', ['columns' => [$column]])->hasColumns());

        $this->expectException(TableHasNoColumns::class);

        TableDefinition::fromFile('users', ['columns' => []]);
    }

    public function testListsAreEmptyWithNoKey(): void
    {
        $definition = TableDefinition::fromFile('users', []);

        $this->assertSame([], $definition->columns());
        $this->assertSame([], $definition->indexes());
        $this->assertSame([], $definition->options());
        $this->assertSame([], $definition->references());
    }

    public function testListsGiveTheItemsOfTheFile(): void
    {
        $column     = new Column('id', ['type' => Column::TYPE_INTEGER]);
        $index      = new Index('users_id', ['id']);
        $reference  = new Reference('fk_users', ['referencedTable' => 'groups']);
        $definition = TableDefinition::fromFile('users', [
            'columns'    => [$column],
            'indexes'    => [$index],
            'references' => [$reference],
            'options'    => ['engine' => 'InnoDB'],
        ]);

        $this->assertSame([$column], $definition->columns());
        $this->assertSame([$index], $definition->indexes());
        $this->assertSame([$reference], $definition->references());
        $this->assertSame(['engine' => 'InnoDB'], $definition->options());
    }

    public function testToArrayGivesTheArrayInItsOrderWithEachKey(): void
    {
        $column = new Column('id', ['type' => Column::TYPE_INTEGER]);
        $array  = ['options' => ['engine' => 'InnoDB'], 'note' => 'kept', 'columns' => [$column]];

        $toArray = TableDefinition::fromFile('users', $array)->toArray();

        $this->assertSame($array, $toArray);
        $this->assertSame(['options', 'note', 'columns'], array_keys($toArray));
    }
}
