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
     * A foreign key of the migration file refers to a column that the other table does not have.
     * SQLite makes such a foreign key with no error (#606).
     */
    public function __construct(string $table, string $reference, string $referencedTable, string $column)
    {
        parent::__construct(
            "The foreign key '{$reference}' of the table '{$table}' refers to the column '{$column}', "
            . "which the table '{$referencedTable}' does not have."
        );
    }
}
