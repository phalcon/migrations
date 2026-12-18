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

/**
 * The definition of one table of a migration file: the columns, the indexes, the foreign keys and
 * the options. It keeps the array of the file, so that toArray() gives each key in its order, also
 * a key that the package does not read.
 *
 * @internal
 */
final readonly class TableDefinition
{
    private function __construct(private array $definition)
    {
    }

    /**
     * Changes the old Phalcon objects, and checks each item, also with no columns key (#420)
     */
    public static function fromFile(string $tableName, array $definition): self
    {
        return new self(PhalconDefinitionBridge::fromPhalcon($tableName, $definition));
    }

    /**
     * No indexes key, or null: the indexes of the table do not change
     */
    public function changesIndexes(): bool
    {
        return isset($this->definition['indexes']);
    }

    /**
     * No references key, or null: the foreign keys of the table do not change
     */
    public function changesReferences(): bool
    {
        return isset($this->definition['references']);
    }

    /**
     * @return array<int|string, Column>
     */
    public function columns(): array
    {
        return $this->definition['columns'] ?? [];
    }

    /**
     * A definition with no columns key changes only the keys of a table that exists (#438)
     */
    public function hasColumns(): bool
    {
        return isset($this->definition['columns']);
    }

    /**
     * @return array<int|string, Index>
     */
    public function indexes(): array
    {
        return $this->definition['indexes'] ?? [];
    }

    public function options(): array
    {
        return $this->definition['options'] ?? [];
    }

    /**
     * @return array<int|string, Reference>
     */
    public function references(): array
    {
        return $this->definition['references'] ?? [];
    }

    /**
     * The array of the file, after the change of the old Phalcon objects
     */
    public function toArray(): array
    {
        return $this->definition;
    }
}
