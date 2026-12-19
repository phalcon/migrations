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

use function in_array;
use function iterator_to_array;

/**
 * A set of columns, with the rules about the set. It does not read the database.
 *
 * @internal
 */
final readonly class Columns
{
    /**
     * The column types that the data file writes as numbers: an empty value is NULL
     */
    private const NUMERIC_TYPES = [
        Column::TYPE_BIGINTEGER,
        Column::TYPE_DECIMAL,
        Column::TYPE_INTEGER,
        Column::TYPE_MEDIUMINTEGER,
        Column::TYPE_SMALLINTEGER,
        Column::TYPE_TINYINTEGER,
    ];

    /**
     * @param array<int|string, Column> $columns
     */
    private function __construct(private array $columns)
    {
    }

    /**
     * The names of the columns that the data file has, in the order of the columns. The database
     * calculates the value of a generated column, and does not accept a value for it (#543).
     *
     * @return list<string>
     */
    public function dataNames(): array
    {
        $names = [];
        foreach ($this->columns as $column) {
            if ($column->getGenerated() === null) {
                $names[] = $column->getName();
            }
        }

        return $names;
    }

    /**
     * A definition can give the columns in a Traversable that can be read again, as an
     * ArrayObject. The keys do not count: a Traversable can give a key two times.
     *
     * @param iterable<int|string, Column> $columns
     */
    public static function fromIterable(iterable $columns): self
    {
        return new self(iterator_to_array($columns, false));
    }

    /**
     * One or more columns are generated columns (#543)
     */
    public function hasGenerated(): bool
    {
        foreach ($this->columns as $column) {
            if ($column->getGenerated() !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * The names of the numeric columns, as keys
     *
     * @return array<string, true>
     */
    public function numeric(): array
    {
        $numeric = [];
        foreach ($this->columns as $column) {
            if (in_array($column->getType(), self::NUMERIC_TYPES, true)) {
                $numeric[$column->getName()] = true;
            }
        }

        return $numeric;
    }

    /**
     * The names of the columns with the primary flag, in the order of the columns
     *
     * @return list<string>
     */
    public function primaryNames(): array
    {
        $names = [];
        foreach ($this->columns as $column) {
            if ($column->isPrimary()) {
                $names[] = $column->getName();
            }
        }

        return $names;
    }
}
