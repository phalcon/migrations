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

use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Db\References;
use Phalcon\Migrations\Tests\AbstractTestCase;

/**
 * The rules about a set of foreign keys. No database.
 */
final class ReferencesTest extends AbstractTestCase
{
    public function testNamedGivesTheFirstReferenceWithTheName(): void
    {
        $first      = new Reference('fk_users', ['referencedTable' => 'users']);
        $references = new References([
            'a' => $first,
            'b' => new Reference('fk_users', ['referencedTable' => 'groups']),
        ]);

        $this->assertSame($first, $references->named('fk_users'));
        $this->assertNull($references->named('a'));
        $this->assertNull((new References([]))->named('fk_users'));
    }

    public function testNamesGivesTheNamesInTheOrder(): void
    {
        $references = new References([
            'x' => new Reference('fk_users', ['referencedTable' => 'users']),
            'y' => new Reference('fk_groups', ['referencedTable' => 'groups']),
        ]);

        $this->assertSame(['fk_users', 'fk_groups'], $references->names());
        $this->assertSame([], (new References([]))->names());
    }
}
