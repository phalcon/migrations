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

use ArrayObject;
use Closure;
use Phalcon\Migrations\Db\TableNames;
use Phalcon\Migrations\Tests\AbstractTestCase;

use function strcasecmp;

/**
 * A list of table names, compared as the database compares them (#347)
 *
 * @see https://github.com/phalcon/migrations/issues/491
 */
final class TableNamesTest extends AbstractTestCase
{
    public function testContainsUsesTheCompareOfTheList(): void
    {
        $same   = static fn (string $first, string $second): bool => $first === $second;
        $noCase = TableNames::fromIterable(['Users'], $this->noCase());
        $exact  = TableNames::fromIterable(['Users'], $same);

        $this->assertTrue($noCase->contains('users'));
        $this->assertFalse($noCase->contains('orders'));
        $this->assertFalse($exact->contains('users'));
        $this->assertTrue($exact->contains('Users'));
    }

    /**
     * A Traversable gives the names in its order; the keys do not count
     */
    public function testFromIterableTakesATraversable(): void
    {
        $names = TableNames::fromIterable(new ArrayObject(['x' => 'b', 'y' => 'a', 'z' => 123]), $this->noCase());

        $this->assertSame(['b', 'a', '123'], [...$names]);
    }

    public function testNamesAreStringsInTheirOrder(): void
    {
        $names = TableNames::fromIterable(['b', 'a', 123], $this->noCase());

        $this->assertCount(3, $names);
        $this->assertSame(['b', 'a', '123'], [...$names]);
    }

    public function testWithoutKeepsTheOtherNamesInTheirOrder(): void
    {
        $names = TableNames::fromIterable(['Users', 'orders', 'Items'], $this->noCase());

        $this->assertSame(['orders'], [...$names->without(['ITEMS', 'users'])]);
        $this->assertSame(['Users', 'orders', 'Items'], [...$names->without([])]);
    }

    /**
     * The compare of SQLite: the case of a name does not matter
     *
     * @return Closure(string, string): bool
     */
    private function noCase(): Closure
    {
        return static fn (string $first, string $second): bool => strcasecmp($first, $second) === 0;
    }
}
