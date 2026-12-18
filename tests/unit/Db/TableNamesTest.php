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

use Closure;
use Phalcon\Migrations\Db\TableNames;
use Phalcon\Migrations\Tests\AbstractTestCase;

use function strcasecmp;

/**
 * A set of table names, compared as the database compares them (#347)
 *
 * @see https://github.com/phalcon/migrations/issues/491
 */
final class TableNamesTest extends AbstractTestCase
{
    public function testContainsUsesTheCompareOfTheSet(): void
    {
        $noCase = new TableNames(['Users'], $this->noCase());
        $exact  = new TableNames(['Users'], static fn (string $first, string $second): bool => $first === $second);

        $this->assertTrue($noCase->contains('users'));
        $this->assertFalse($noCase->contains('orders'));
        $this->assertFalse($exact->contains('users'));
        $this->assertTrue($exact->contains('Users'));
    }

    public function testNamesAreStringsInTheirOrder(): void
    {
        $names = new TableNames(['b', 'a', 123], $this->noCase());

        $this->assertCount(3, $names);
        $this->assertSame(['b', 'a', '123'], [...$names]);
    }

    public function testWithoutKeepsTheOtherNamesInTheirOrder(): void
    {
        $names = new TableNames(['Users', 'orders', 'Items'], $this->noCase());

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
