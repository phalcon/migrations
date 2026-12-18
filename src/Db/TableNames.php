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

namespace Phalcon\Migrations\Db;

use ArrayIterator;
use Closure;
use Countable;
use IteratorAggregate;

use function array_filter;
use function array_map;
use function array_values;
use function count;
use function iterator_to_array;

/**
 * A set of table names. Two names are one table when the compare of the set says so: the compare
 * of the database (#347).
 *
 * @internal
 *
 * @implements IteratorAggregate<int, string>
 *
 * @see https://github.com/phalcon/migrations/issues/491
 */
final readonly class TableNames implements Countable, IteratorAggregate
{
    /**
     * @var list<string>
     */
    private array $names;

    /**
     * @param array<int|string>             $names  A driver can give a name of digits as an int
     * @param Closure(string, string): bool $isSame The name of a table, then a name of the set
     */
    private function __construct(array $names, private Closure $isSame)
    {
        $this->names = array_values(array_map('strval', $names));
    }

    /**
     * The names in the order of the iterable; the keys do not count
     *
     * @param iterable<int|string>          $names  A driver can give a name of digits as an int
     * @param Closure(string, string): bool $isSame The name of a table, then a name of the set
     */
    public static function fromIterable(iterable $names, Closure $isSame): self
    {
        return new self(iterator_to_array($names, false), $isSame);
    }

    /**
     * The table is one of the names of the set
     */
    public function contains(string $table): bool
    {
        foreach ($this->names as $name) {
            if (($this->isSame)($table, $name)) {
                return true;
            }
        }

        return false;
    }

    public function count(): int
    {
        return count($this->names);
    }

    /**
     * @return ArrayIterator<int, string>
     */
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->names);
    }

    /**
     * The names of the set that are none of the names, in their order
     *
     * @param array<int|string> $names
     */
    public function without(array $names): self
    {
        $other = new self($names, $this->isSame);

        return new self(
            array_filter($this->names, static fn (string $table): bool => !$other->contains($table)),
            $this->isSame
        );
    }
}
