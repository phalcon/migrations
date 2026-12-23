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

use function array_map;
use function in_array;
use function strtoupper;

final class Index
{
    public const TYPE_PRIMARY     = 'PRIMARY KEY';
    public const TYPE_PRIMARY_ALT = 'PRIMARY';
    public const TYPE_UNIQUE      = 'UNIQUE';

    /**
     * @param array<string|IndexExpression> $columns       The parts: a column name, or an
     *                                                     expression (#410)
     * @param array<int|string, int>        $prefixLengths MySQL: the prefix length of a column
     *                                                     part, by the column name (#624)
     *
     * @throws IndexPrefixNotValid
     */
    public function __construct(
        private readonly string $name,
        private readonly array $columns,
        private readonly string $type = '',
        private readonly array $prefixLengths = [],
    ) {
        // PHP makes a key of digits an int: compare the name as a text
        foreach ($prefixLengths as $column => $length) {
            if (!in_array((string) $column, $columns, true) || $length < 1) {
                throw new IndexPrefixNotValid($name, (string) $column);
            }
        }
    }

    /**
     * @param array<string|IndexExpression> $parts
     * @param array<int|string, int>        $prefixLengths
     *
     * @return array<string>
     */
    private static function partForms(array $parts, array $prefixLengths): array
    {
        return array_map(
            static fn (string|IndexExpression $part): string => $part instanceof IndexExpression
                ? 'expression ' . $part->getText()
                : 'column ' . $part . (isset($prefixLengths[$part]) ? '(' . $prefixLengths[$part] . ')' : ''),
            $parts
        );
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
     * The same parts in the same order: a column name by its name and its prefix length (#624),
     * an expression by its text. A name is never an expression (#410).
     */
    public function hasSameParts(Index $other): bool
    {
        return self::partForms($this->columns, $this->prefixLengths)
            === self::partForms($other->getColumns(), $other->getPrefixLengths());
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
