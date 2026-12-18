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
        $indexes = new Indexes(['users_code' => $code, 'users_name' => $name]);

        $this->assertSame(2, count($indexes));
        $this->assertSame(['users_code' => $code, 'users_name' => $name], iterator_to_array($indexes));
    }

    public function testIsReadPrimaryKeyIsTheTypeOnly(): void
    {
        $this->assertTrue(Indexes::isReadPrimaryKey(new Index('users_pkey', ['id'], Index::TYPE_PRIMARY)));
        $this->assertFalse(Indexes::isReadPrimaryKey(new Index('PRIMARY', ['id'])));
        $this->assertFalse(Indexes::isReadPrimaryKey(new Index('users_pkey', ['id'], Index::TYPE_PRIMARY_ALT)));
    }

    public function testNamedGivesTheFirstIndexWithTheName(): void
    {
        $first   = new Index('users_code', ['code']);
        $indexes = new Indexes(['a' => $first, 'b' => new Index('users_code', ['name'])]);

        $this->assertSame($first, $indexes->named('users_code'));
        $this->assertNull($indexes->named('a'));
        $this->assertNull((new Indexes([]))->named('users_code'));
    }

    public function testNamesGivesTheNamesInTheOrder(): void
    {
        $indexes = new Indexes([
            'x' => new Index('users_name', ['name']),
            'y' => new Index('users_code', ['code']),
        ]);

        $this->assertSame(['users_name', 'users_code'], $indexes->names());
        $this->assertSame([], (new Indexes([]))->names());
    }

    /**
     * The rule of Index::isPrimary(): the type PRIMARY KEY or PRIMARY, or the name PRIMARY
     */
    public function testPrimaryGivesTheFirstIndexWithThePrimaryRule(): void
    {
        $named = new Index('PRIMARY', ['id']);
        $typed = new Index('users_pkey', ['id'], Index::TYPE_PRIMARY);

        $this->assertSame($named, (new Indexes([new Index('users_code', ['code']), $named, $typed]))->primary());
        $this->assertSame($typed, (new Indexes([$typed, $named]))->primary());
        $this->assertNull((new Indexes([new Index('users_code', ['code'])]))->primary());
        $this->assertNull((new Indexes([]))->primary());
    }

    /**
     * The primary key that an adapter read: the type PRIMARY KEY only. PostgreSQL allows the name
     * PRIMARY for an index that is not the primary key.
     */
    public function testReadPrimaryKeyGivesTheFirstIndexOfTheTypePrimaryKey(): void
    {
        $typed   = new Index('users_pkey', ['id'], Index::TYPE_PRIMARY);
        $indexes = new Indexes([new Index('PRIMARY', ['code']), $typed, new Index('x', ['id'], Index::TYPE_PRIMARY)]);

        $this->assertSame($typed, $indexes->readPrimaryKey());
        $this->assertNull((new Indexes([new Index('PRIMARY', ['code'])]))->readPrimaryKey());
        $this->assertNull((new Indexes([]))->readPrimaryKey());
    }

    public function testWithExpressionKeepsTheIndexesOnAnExpressionWithTheirKeys(): void
    {
        $lower   = new Index('users_lower', [new IndexExpression('lower(name)')]);
        $mixed   = new Index('users_mixed', ['code', new IndexExpression('upper(name)')]);
        $indexes = new Indexes(['a' => new Index('users_code', ['code']), 'b' => $lower, 'c' => $mixed]);

        $this->assertSame(['b' => $lower, 'c' => $mixed], iterator_to_array($indexes->withExpression()));
        $this->assertSame(0, count((new Indexes([new Index('users_code', ['code'])]))->withExpression()));
    }
}
