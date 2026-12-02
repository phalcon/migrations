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

namespace Phalcon\Migrations\Db\Dialect;

use Phalcon\Migrations\Db\Column;

/**
 * The rules of one database: its type tables, and the form in which it
 * stores a column (the normal form)
 *
 * @internal
 */
interface DialectInterface
{
    /**
     * True when the DDL of the type has a size
     */
    public function ddlHasSize(string $type): bool;

    /**
     * The type of the DDL for a Column::TYPE_* constant
     */
    public function ddlType(string $type): string;

    /**
     * The column in the form that the database stores it. The morph compares
     * two columns in this form.
     */
    public function normalizeColumn(Column $column): Column;

    /**
     * The Column::TYPE_* constant that the database stores for a type
     */
    public function normalType(string $type): string;

    /**
     * The Column::TYPE_* constant for the name of a type that the database
     * gives
     */
    public function readType(string $databaseType): string;
}
