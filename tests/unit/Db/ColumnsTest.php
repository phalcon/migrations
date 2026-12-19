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

use AppendIterator;
use ArrayIterator;
use ArrayObject;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Columns;
use Phalcon\Migrations\Tests\AbstractTestCase;

/**
 * The rules about a set of columns. No database.
 */
final class ColumnsTest extends AbstractTestCase
{
    /**
     * @see https://github.com/phalcon/migrations/issues/543
     */
    public function testDataNamesLeavesOutTheGeneratedColumns(): void
    {
        $columns = Columns::fromIterable([
            new Column('id', ['type' => Column::TYPE_INTEGER, 'primary' => true]),
            new Column('a', ['type' => Column::TYPE_INTEGER]),
            new Column('b', ['type' => Column::TYPE_INTEGER, 'generated' => '(`a` * 2)']),
        ]);

        $this->assertSame(['id', 'a'], $columns->dataNames());
    }

    /**
     * A Traversable can give a key two times: each item counts
     */
    public function testFromIterableKeepsEachItemOfRepeatedKeys(): void
    {
        $append = new AppendIterator();
        $append->append(new ArrayIterator([new Column('id', ['type' => Column::TYPE_INTEGER, 'primary' => true])]));
        $append->append(new ArrayIterator([new Column('code', ['type' => Column::TYPE_INTEGER, 'primary' => true])]));

        $this->assertSame(['id', 'code'], Columns::fromIterable($append)->primaryNames());
    }

    /**
     * A definition can give the columns in a Traversable, as an ArrayObject
     */
    public function testFromIterableTakesATraversable(): void
    {
        $columns = Columns::fromIterable(new ArrayObject([
            'x' => new Column('id', ['type' => Column::TYPE_INTEGER, 'primary' => true]),
            'y' => new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 10]),
        ]));

        $this->assertSame(['id'], $columns->primaryNames());
        $this->assertSame(['id' => true], $columns->numeric());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/543
     */
    public function testHasGenerated(): void
    {
        $a = new Column('a', ['type' => Column::TYPE_INTEGER]);
        $b = new Column('b', ['type' => Column::TYPE_INTEGER, 'generated' => '(`a` * 2)']);

        $this->assertTrue(Columns::fromIterable([$a, $b])->hasGenerated());
        $this->assertFalse(Columns::fromIterable([$a])->hasGenerated());
        $this->assertFalse(Columns::fromIterable([])->hasGenerated());
    }

    public function testNumericIsTheColumnsOfTheSixNumericTypes(): void
    {
        $columns = [
            new Column('b1', ['type' => Column::TYPE_BIGINTEGER]),
            new Column('b2', ['type' => Column::TYPE_DECIMAL]),
            new Column('b3', ['type' => Column::TYPE_INTEGER]),
            new Column('b4', ['type' => Column::TYPE_MEDIUMINTEGER]),
            new Column('b5', ['type' => Column::TYPE_SMALLINTEGER]),
            new Column('b6', ['type' => Column::TYPE_TINYINTEGER]),
            new Column('f1', ['type' => Column::TYPE_FLOAT]),
            new Column('f2', ['type' => Column::TYPE_DOUBLE]),
            new Column('f3', ['type' => Column::TYPE_BOOLEAN]),
            new Column('f4', ['type' => Column::TYPE_VARCHAR]),
        ];

        $this->assertSame(
            ['b1' => true, 'b2' => true, 'b3' => true, 'b4' => true, 'b5' => true, 'b6' => true],
            Columns::fromIterable($columns)->numeric()
        );
    }

    public function testPrimaryNamesGivesTheColumnsWithThePrimaryFlagInTheirOrder(): void
    {
        $columns = Columns::fromIterable([
            'x' => new Column('code', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'primary' => true]),
            'y' => new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 10]),
            'z' => new Column('id', ['type' => Column::TYPE_INTEGER, 'primary' => true]),
        ]);

        $this->assertSame(['code', 'id'], $columns->primaryNames());
    }

    public function testPrimaryNamesOfNoPrimaryColumnIsEmpty(): void
    {
        $name = new Column('name', ['type' => Column::TYPE_VARCHAR]);

        $this->assertSame([], Columns::fromIterable([$name])->primaryNames());
        $this->assertSame([], Columns::fromIterable([])->primaryNames());
    }
}
