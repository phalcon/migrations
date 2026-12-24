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

namespace Phalcon\Migrations\Exception;

class ReferencedColumnNotInTable extends RuntimeException
{
    /**
     * A foreign key of a new table refers to a column that the other table does not have. SQLite
     * makes such a foreign key with no error, and gives no name of the foreign key (#606).
     */
    public function __construct(string $table, string $column, string $referencedTable, string $referencedColumn)
    {
        parent::__construct(
            "The foreign key of the column '{$column}' of the table '{$table}' refers to the column "
            . "'{$referencedColumn}', which the table '{$referencedTable}' does not have."
        );
    }
}
