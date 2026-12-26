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
use function in_array;
use function iterator_to_array;
use function mb_check_encoding;
use function mb_strlen;
use function mb_substr;

/**
 * The table names, in their order. The same name can be in the list two times (for example
 * `--table a,a`). Two names are one table when the compare of the list says so: the compare of
 * the database (#347).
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
     * @param array<int|string>             $names  A name of digits that was an array key is an int
     * @param Closure(string, string): bool $isSame The name of a table, then a name of the list
     */
    private function __construct(array $names, private Closure $isSame)
    {
        $this->names = array_values(array_map('strval', $names));
    }

    /**
     * The names in the order of the iterable; the keys do not count
     *
     * @param iterable<int|string>          $names  A name of digits that was an array key is an int
     * @param Closure(string, string): bool $isSame The name of a table, then a name of the list
     */
    public static function fromIterable(iterable $names, Closure $isSame): self
    {
        return new self(iterator_to_array($names, false), $isSame);
    }

    /**
     * The table is one of the names of the list
     */
    public function contains(string $table): bool
    {
        return $this->find($table) !== null;
    }

    public function count(): int
    {
        return count($this->names);
    }

    /**
     * The name of the table in the list: the exact name, else the first name that the compare finds (#729)
     */
    public function find(string $table): ?string
    {
        if (in_array($table, $this->names, true)) {
            return $table;
        }

        foreach ($this->names as $name) {
            if (($this->isSame)($table, $name)) {
                return $name;
            }
        }

        return null;
    }

    /**
     * @return ArrayIterator<int, string>
     */
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->names);
    }

    /**
     * Each name as the other list has it. A name that is not in the other list stays (#729).
     */
    public function namedAs(self $known): self
    {
        return new self(
            array_map(static fn (string $table): string => $known->find($table) ?? $table, $this->names),
            $this->isSame
        );
    }

    /**
     * The names whose first characters are the prefix, in their order (#733). A prefix that is not
     * UTF-8 has bytes, not characters.
     */
    public function startingWith(string $prefix): self
    {
        $encoding = mb_check_encoding($prefix, 'UTF-8') ? 'UTF-8' : '8bit';
        $length   = mb_strlen($prefix, $encoding);

        return new self(
            array_filter(
                $this->names,
                fn (string $table): bool => ($this->isSame)(mb_substr($table, 0, $length, $encoding), $prefix)
            ),
            $this->isSame
        );
    }

    /**
     * One name for each table, the first (#729)
     */
    public function unique(): self
    {
        $names = [];
        foreach ($this->names as $name) {
            if (!(new self($names, $this->isSame))->contains($name)) {
                $names[] = $name;
            }
        }

        return new self($names, $this->isSame);
    }

    /**
     * The names of the list that are none of the names, in their order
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
