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

use function array_map;
use function strtoupper;

final class Index
{
    public const TYPE_PRIMARY     = 'PRIMARY KEY';
    public const TYPE_PRIMARY_ALT = 'PRIMARY';
    public const TYPE_UNIQUE      = 'UNIQUE';

    /**
     * @param array<string|IndexExpression> $columns The parts: a column name, or an expression (#410)
     */
    public function __construct(
        private readonly string $name,
        private readonly array $columns,
        private readonly string $type = '',
    ) {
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
     * The same parts in the same order: a column name by its name, an
     * expression by its text. A name is never an expression (#410).
     */
    public function hasSameParts(Index $other): bool
    {
        return self::partForms($this->columns) === self::partForms($other->getColumns());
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
