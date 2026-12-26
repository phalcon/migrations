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

use Phalcon\Migrations\Exception\IndexPrefixNotValid;
use Phalcon\Migrations\Exception\IndexWhereNotValid;

use function array_map;
use function in_array;
use function is_int;
use function ksort;
use function strtoupper;
use function trim;

use const SORT_STRING;

final class Index
{
    public const TYPE_PRIMARY     = 'PRIMARY KEY';
    public const TYPE_PRIMARY_ALT = 'PRIMARY';
    public const TYPE_UNIQUE      = 'UNIQUE';

    /**
     * @var array<int|string, int>
     */
    private readonly array $prefixLengths;

    private readonly string $where;

    /**
     * @param array<string|IndexExpression> $columns       The parts: a column name, or an
     *                                                     expression (#410)
     * @param array<int|string, mixed>      $prefixLengths MySQL: the prefix length of a column
     *                                                     part, by the column name (#624)
     * @param string                        $where         PostgreSQL and SQLite: the condition of a
     *                                                     partial index, as the SQL after the WHERE
     *                                                     for the database of the file (#747)
     *
     * @throws IndexPrefixNotValid
     * @throws IndexWhereNotValid
     */
    public function __construct(
        private readonly string $name,
        private readonly array $columns,
        private readonly string $type = '',
        array $prefixLengths = [],
        string $where = '',
    ) {
        // The database gives the condition with no spaces at its ends
        $this->where = trim($where);
        if ($this->where !== '' && $this->isPrimary()) {
            throw new IndexWhereNotValid($name);
        }

        // A length is an integer: a text or a float makes an index that differs at each run. PHP
        // makes a key of digits an int: compare the name as a text.
        $lengths = [];
        foreach ($prefixLengths as $column => $length) {
            if (!is_int($length) || $length < 1 || !in_array((string) $column, $columns, true)) {
                throw new IndexPrefixNotValid($name, (string) $column);
            }

            $lengths[$column] = $length;
        }

        $this->prefixLengths = $lengths;
    }

    /**
     * @param array<string|IndexExpression> $parts
     *
     * @return array<string>
     */
    private static function partForms(array $parts): array
    {
        return array_map(
            static fn (string|IndexExpression $part): string => $part instanceof IndexExpression
                ? 'expression ' . $part->getText()
                : 'column ' . $part,
            $parts
        );
    }

    /**
     * @param array<int|string, int> $prefixLengths
     *
     * @return array<int|string, int>
     */
    private static function sortedLengths(array $prefixLengths): array
    {
        // As texts: the names 10 and 1e1 are the same number
        ksort($prefixLengths, SORT_STRING);

        return $prefixLengths;
    }

    /**
     * @return array<string|IndexExpression>
     */
    public function getColumns(): array
    {
        return $this->columns;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return array<int|string, int>
     */
    public function getPrefixLengths(): array
    {
        return $this->prefixLengths;
    }

    public function getType(): string
    {
        return $this->type;
    }

    /**
     * The condition of a partial index, else an empty text (#747)
     */
    public function getWhere(): string
    {
        return $this->where;
    }

    /**
     * An index with a part on an expression (#391, #410)
     */
    public function hasExpression(): bool
    {
        foreach ($this->columns as $part) {
            if ($part instanceof IndexExpression) {
                return true;
            }
        }

        return false;
    }

    /**
     * The same parts in the same order: a column name by its name, an expression by its text. A
     * name is never an expression (#410). Also the same prefix lengths, in any order of the list:
     * a name with a length in it, for example v(4), is not the column v with a length (#624). Also
     * the same text of the condition (#747).
     */
    public function hasSameParts(Index $other): bool
    {
        return self::partForms($this->columns) === self::partForms($other->getColumns())
            && self::sortedLengths($this->prefixLengths) === self::sortedLengths($other->getPrefixLengths())
            && $this->where === $other->getWhere();
    }

    /**
     * The primary key by the broad rule: the type PRIMARY KEY or PRIMARY, or
     * the name PRIMARY. The case must match.
     */
    public function isPrimary(): bool
    {
        return $this->type === self::TYPE_PRIMARY
            || $this->type === self::TYPE_PRIMARY_ALT
            || $this->name === 'PRIMARY';
    }

    /**
     * The type UNIQUE; the case of the letters does not count
     */
    public function isUnique(): bool
    {
        return strtoupper($this->type) === self::TYPE_UNIQUE;
    }
}
