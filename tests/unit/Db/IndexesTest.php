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
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Indexes;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Tests\AbstractTestCase;

use function count;
use function iterator_to_array;

/**
 * The rules about a set of indexes. No database.
 */
final class IndexesTest extends AbstractTestCase
{
    public function testCountAndIterationGiveTheIndexesWithTheirKeys(): void
    {
        $code    = new Index('users_code', ['code']);
        $name    = new Index('users_name', ['name']);
        $indexes = Indexes::fromIterable(['users_code' => $code, 'users_name' => $name]);

        $this->assertSame(2, count($indexes));
        $this->assertSame(['users_code' => $code, 'users_name' => $name], iterator_to_array($indexes));
    }

    /**
     * A definition can give the indexes in a Traversable, as an ArrayObject. A Traversable can
     * give a key two times, so its items become a list.
     */
    public function testFromIterableGivesEachItemOfATraversableAsAList(): void
    {
        $code   = new Index('users_code', ['code']);
        $name   = new Index('users_name', ['name']);
        $append = new AppendIterator();
        $append->append(new ArrayIterator([$code]));
        $append->append(new ArrayIterator([$name]));

        $this->assertSame([$code, $name], iterator_to_array(Indexes::fromIterable($append)));
        $this->assertSame(
            [$code, $name],
            iterator_to_array(Indexes::fromIterable(new ArrayObject(['a' => $code, 'b' => $name])))
        );
    }

    public function testIsReadPrimaryKeyIsTheTypeOnly(): void
    {
        $this->assertTrue(Indexes::isReadPrimaryKey(new Index('users_pkey', ['id'], Index::TYPE_PRIMARY)));
        $this->assertFalse(Indexes::isReadPrimaryKey(new Index('PRIMARY', ['id'])));
        $this->assertFalse(Indexes::isReadPrimaryKey(new Index('users_pkey', ['id'], Index::TYPE_PRIMARY_ALT)));
    }

    /**
     * PHP makes the key '1' an int; named() compares the name of the index, so it still finds it
     */
    public function testNamedFindsANameOfDigits(): void
    {
        $index   = new Index('1', ['code']);
        $indexes = Indexes::fromIterable(['1' => $index]);

        $this->assertSame($index, $indexes->named('1'));
        $this->assertNull($indexes->named('2'));
    }

    public function testNamedGivesTheFirstIndexWithTheName(): void
    {
        $first   = new Index('users_code', ['code']);
        $indexes = Indexes::fromIterable(['a' => $first, 'b' => new Index('users_code', ['name'])]);

        $this->assertSame($first, $indexes->named('users_code'));
        $this->assertNull($indexes->named('a'));
        $this->assertNull(Indexes::fromIterable([])->named('users_code'));
    }

    public function testNamesGivesTheNamesInTheOrder(): void
    {
        $indexes = Indexes::fromIterable([
            'x' => new Index('users_name', ['name']),
            'y' => new Index('users_code', ['code']),
        ]);

        $this->assertSame(['users_name', 'users_code'], $indexes->names());
        $this->assertSame([], Indexes::fromIterable([])->names());
    }

    /**
     * The rule of Index::isPrimary(): the type PRIMARY KEY or PRIMARY, or the name PRIMARY
     */
    public function testPrimaryGivesTheFirstIndexWithThePrimaryRule(): void
    {
        $code  = new Index('users_code', ['code']);
        $named = new Index('PRIMARY', ['id']);
        $typed = new Index('users_pkey', ['id'], Index::TYPE_PRIMARY);

        $this->assertSame($named, Indexes::fromIterable([$code, $named, $typed])->primary());
        $this->assertSame($typed, Indexes::fromIterable([$typed, $named])->primary());
        $this->assertNull(Indexes::fromIterable([new Index('users_code', ['code'])])->primary());
        $this->assertNull(Indexes::fromIterable([])->primary());
    }

    /**
     * The primary key that an adapter read: the type PRIMARY KEY only. PostgreSQL allows the name
     * PRIMARY for an index that is not the primary key.
     */
    public function testReadPrimaryKeyGivesTheFirstIndexOfTheTypePrimaryKey(): void
    {
        $typed   = new Index('users_pkey', ['id'], Index::TYPE_PRIMARY);
        $indexes = Indexes::fromIterable([
            new Index('PRIMARY', ['code']),
            $typed,
            new Index('x', ['id'], Index::TYPE_PRIMARY),
        ]);

        $this->assertSame($typed, $indexes->readPrimaryKey());
        $this->assertNull(Indexes::fromIterable([new Index('PRIMARY', ['code'])])->readPrimaryKey());
        $this->assertNull(Indexes::fromIterable([])->readPrimaryKey());
    }

    public function testWithExpressionKeepsTheIndexesOnAnExpressionWithTheirKeys(): void
    {
        $lower   = new Index('users_lower', [new IndexExpression('lower(name)')]);
        $mixed   = new Index('users_mixed', ['code', new IndexExpression('upper(name)')]);
        $partial = new Index('users_active', ['code'], where: 'state = 1');
        $indexes = Indexes::fromIterable(
            ['a' => new Index('users_code', ['code']), 'b' => $lower, 'c' => $mixed, 'd' => $partial]
        );

        $this->assertSame(
            ['b' => $lower, 'c' => $mixed, 'd' => $partial],
            iterator_to_array($indexes->withExpression())
        );
        $this->assertSame(0, count(Indexes::fromIterable([new Index('users_code', ['code'])])->withExpression()));
    }
}
