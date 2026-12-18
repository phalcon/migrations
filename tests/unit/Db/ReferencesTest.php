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
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Db\References;
use Phalcon\Migrations\Tests\AbstractTestCase;

/**
 * The rules about a set of foreign keys. No database.
 */
final class ReferencesTest extends AbstractTestCase
{
    /**
     * A Traversable can give a key two times: each item counts
     */
    public function testFromIterableKeepsEachItemOfRepeatedKeys(): void
    {
        $append = new AppendIterator();
        $append->append(new ArrayIterator([new Reference('fk_users', ['referencedTable' => 'users'])]));
        $append->append(new ArrayIterator([new Reference('fk_groups', ['referencedTable' => 'groups'])]));

        $this->assertSame(['fk_users', 'fk_groups'], References::fromIterable($append)->names());
    }

    /**
     * A definition can give the foreign keys in a Traversable, as an ArrayObject
     */
    public function testFromIterableTakesATraversable(): void
    {
        $users      = new Reference('fk_users', ['referencedTable' => 'users']);
        $references = References::fromIterable(new ArrayObject([
            'x' => $users,
            'y' => new Reference('fk_groups', ['referencedTable' => 'groups']),
        ]));

        $this->assertSame(['fk_users', 'fk_groups'], $references->names());
        $this->assertSame($users, $references->named('fk_users'));
    }

    /**
     * PHP makes the key '1' an int; named() compares the name of the foreign key, so it still
     * finds it
     */
    public function testNamedFindsANameOfDigits(): void
    {
        $reference  = new Reference('1', ['referencedTable' => 'users']);
        $references = References::fromIterable(['1' => $reference]);

        $this->assertSame($reference, $references->named('1'));
        $this->assertNull($references->named('2'));
    }

    public function testNamedGivesTheFirstReferenceWithTheName(): void
    {
        $first      = new Reference('fk_users', ['referencedTable' => 'users']);
        $references = References::fromIterable([
            'a' => $first,
            'b' => new Reference('fk_users', ['referencedTable' => 'groups']),
        ]);

        $this->assertSame($first, $references->named('fk_users'));
        $this->assertNull($references->named('a'));
        $this->assertNull(References::fromIterable([])->named('fk_users'));
    }

    public function testNamesGivesTheNamesInTheOrder(): void
    {
        $references = References::fromIterable([
            'x' => new Reference('fk_users', ['referencedTable' => 'users']),
            'y' => new Reference('fk_groups', ['referencedTable' => 'groups']),
        ]);

        $this->assertSame(['fk_users', 'fk_groups'], $references->names());
        $this->assertSame([], References::fromIterable([])->names());
    }
}
