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

namespace Phalcon\Migrations\Tests\Fakes\Db;

/**
 * Simulates a pre-migration Phalcon\Db\Reference for testing morphTable
 * backwards compatibility without requiring the Phalcon framework.
 */
class FakeReference
{
    public function __construct(
        private string $name,
        private array $definition
    ) {
    }

    public function getColumns(): array
    {
        return $this->definition['columns'] ?? [];
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getOnDelete(): string
    {
        return $this->definition['onDelete'] ?? '';
    }

    public function getOnUpdate(): string
    {
        return $this->definition['onUpdate'] ?? '';
    }

    public function getReferencedColumns(): array
    {
        return $this->definition['referencedColumns'] ?? [];
    }

    public function getReferencedSchema(): string
    {
        return $this->definition['referencedSchema'] ?? '';
    }

    public function getReferencedTable(): string
    {
        return $this->definition['referencedTable'] ?? '';
    }
}
