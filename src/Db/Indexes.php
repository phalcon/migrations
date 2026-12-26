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
use Countable;
use IteratorAggregate;

use function array_filter;
use function array_map;
use function array_values;
use function count;
use function is_array;
use function iterator_to_array;

/**
 * A set of indexes, with the rules about the set. It does not read the database.
 *
 * @internal
 *
 * @implements IteratorAggregate<int|string, Index>
 */
final readonly class Indexes implements Countable, IteratorAggregate
{
    /**
     * @param array<int|string, Index> $indexes
     */
    private function __construct(private array $indexes)
    {
    }

    /**
     * An array keeps its keys. A definition can also give the indexes in a Traversable that can
     * be read again, as an ArrayObject: its items become a list, because it can give a key two
     * times.
     *
     * @param iterable<int|string, Index> $indexes
     */
    public static function fromIterable(iterable $indexes): self
    {
        return new self(is_array($indexes) ? $indexes : iterator_to_array($indexes, false));
    }

    /**
     * A key that an adapter read is the primary key by its type only: each adapter reads the
     * primary key with the type PRIMARY KEY. The name PRIMARY does not count here, because
     * PostgreSQL allows it for an index that is not the primary key.
     */
    public static function isReadPrimaryKey(Index $index): bool
    {
        return $index->getType() === Index::TYPE_PRIMARY;
    }

    public function count(): int
    {
        return count($this->indexes);
    }

    /**
     * @return ArrayIterator<int|string, Index>
     */
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->indexes);
    }

    /**
     * The first index with the name, or null. The adapters give the indexes by name, but
     * AdapterInterface does not promise it.
     */
    public function named(string $name): ?Index
    {
        foreach ($this->indexes as $index) {
            if ($index->getName() === $name) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_values(array_map(static fn (Index $index): string => $index->getName(), $this->indexes));
    }

    /**
     * The first index that is the primary key by the broad rule (Index::isPrimary()), or null
     */
    public function primary(): ?Index
    {
        foreach ($this->indexes as $index) {
            if ($index->isPrimary()) {
                return $index;
            }
        }

        return null;
    }

    /**
     * The primary key in the indexes that an adapter read, or null
     */
    public function readPrimaryKey(): ?Index
    {
        foreach ($this->indexes as $index) {
            if (self::isReadPrimaryKey($index)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * The indexes with a part on an expression (#391, #410) or with a condition (#747), with their keys
     */
    public function withExpression(): self
    {
        return new self(array_filter(
            $this->indexes,
            static fn (Index $index): bool => $index->hasExpression() || $index->getWhere() !== ''
        ));
    }
}
