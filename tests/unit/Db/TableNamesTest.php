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

use function iterator_to_array;
use function mb_strtolower;
use function str_starts_with;
use function strcasecmp;

/**
 * A list of table names, compared as the database compares them (#347)
 *
 * @see https://github.com/phalcon/migrations/issues/491
 */
final class TableNamesTest extends AbstractTestCase
{
    /**
     * The compare gets the name of the table first, then the name of the list
     */
    public function testCompareGetsTheTableFirst(): void
    {
        // The name of the table starts with the name of the list
        $prefix = static fn (string $table, string $name): bool => str_starts_with($table, $name);
        $names  = TableNames::fromIterable(['user'], $prefix);

        $this->assertTrue($names->contains('users'));
        $this->assertFalse($names->contains('use'));

        $tables = TableNames::fromIterable(['users', 'orders'], $prefix);
        $this->assertSame(['orders'], iterator_to_array($tables->without(['user'])));
    }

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
     * @see https://github.com/phalcon/migrations/issues/729
     */
    public function testFindTakesTheExactNameFirst(): void
    {
        $names = TableNames::fromIterable(['USERS', 'users', 'Orders'], $this->noCase());

        $this->assertSame('users', $names->find('users'));
        $this->assertSame('USERS', $names->find('Users'));
        $this->assertSame('Orders', $names->find('orders'));
        $this->assertNull($names->find('items'));
    }

    /**
     * A Traversable gives the names in its order; the keys do not count
     */
    public function testFromIterableTakesATraversable(): void
    {
        $names = TableNames::fromIterable(new ArrayObject(['x' => 'b', 'y' => 'a', 'z' => 123]), $this->noCase());

        $this->assertSame(['b', 'a', '123'], iterator_to_array($names));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/729
     */
    public function testNamedAsGivesTheNamesOfTheOtherList(): void
    {
        $names = TableNames::fromIterable(['USERS', 'new', 'orders', 'users'], $this->noCase());
        $known = TableNames::fromIterable(['Items', 'Orders', 'Users'], $this->noCase());

        $this->assertSame(['Users', 'new', 'Orders', 'Users'], iterator_to_array($names->namedAs($known)));
    }

    public function testNamesAreStringsInTheirOrder(): void
    {
        $names = TableNames::fromIterable(['b', 'a', 123], $this->noCase());

        $this->assertCount(3, $names);
        $this->assertSame(['b', 'a', '123'], iterator_to_array($names));
    }

    /**
     * The prefix is a number of characters, not of bytes
     *
     * @see https://github.com/phalcon/migrations/issues/733
     */
    public function testStartingWithComparesTheFirstCharacters(): void
    {
        $names = TableNames::fromIterable(['Users', 'us', 'u', 'roles', 'US_x', 'Été_a', 'été_b'], $this->noCase());

        $this->assertSame(['Users', 'us', 'US_x'], iterator_to_array($names->startingWith('us')));
        $this->assertSame(['Été_a'], iterator_to_array($names->startingWith('ÉTé_')));
        $this->assertSame([], iterator_to_array($names->startingWith('x')));

        // The two letters have a different number of bytes
        $names = TableNames::fromIterable(
            ["\u{1E9E}_a", "\u{DF}_b"],
            static fn (string $first, string $second): bool => mb_strtolower($first) === mb_strtolower($second)
        );

        $this->assertSame(["\u{1E9E}_a", "\u{DF}_b"], iterator_to_array($names->startingWith("\u{DF}_")));
    }

    /**
     * A name of SQLite can have each byte: with no valid UTF-8, the prefix is a number of bytes
     *
     * @see https://github.com/phalcon/migrations/issues/733
     */
    public function testStartingWithTakesANameThatIsNotUtf8(): void
    {
        $names = TableNames::fromIterable(["\xC9t\xC9_a", "\xC9", 'users'], $this->noCase());

        $this->assertSame(["\xC9t\xC9_a"], iterator_to_array($names->startingWith("\xC9T")));
        $this->assertSame(["\xC9t\xC9_a", "\xC9"], iterator_to_array($names->startingWith("\xC9")));
        $this->assertSame(['users'], iterator_to_array($names->startingWith('us')));

        // The first byte of a letter
        $names = TableNames::fromIterable(["\u{C9}t", 'users'], $this->noCase());

        $this->assertSame(["\u{C9}t"], iterator_to_array($names->startingWith("\xC3")));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/729
     */
    public function testUniqueKeepsTheFirstNameOfEachTable(): void
    {
        $names = TableNames::fromIterable(['b', 'Users', 'a', 'users', 'B', 'a'], $this->noCase());

        $this->assertSame(['b', 'Users', 'a'], iterator_to_array($names->unique()));
    }

    public function testWithoutKeepsTheOtherNamesInTheirOrder(): void
    {
        $names = TableNames::fromIterable(['Users', 'orders', 'Items'], $this->noCase());

        $this->assertSame(['orders'], iterator_to_array($names->without(['ITEMS', 'users'])));
        $this->assertSame(['Users', 'orders', 'Items'], iterator_to_array($names->without([])));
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
