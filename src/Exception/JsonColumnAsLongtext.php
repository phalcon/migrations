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

class JsonColumnAsLongtext extends RuntimeException
{
    /**
     * The migration file has TYPE_LONGTEXT for a JSON column of MariaDB, as generate of an earlier
     * version wrote it: the change to LONGTEXT removes the check json_valid() of the column (#602)
     */
    public function __construct(string $column, string $table)
    {
        parent::__construct(
            "The column '{$column}' of the table '{$table}' is a JSON column on MariaDB, but the migration file"
            . ' has Column::TYPE_LONGTEXT: generate of an earlier version wrote this type for such a column, and'
            . ' the change to LONGTEXT removes the check json_valid() of the column. Write Column::TYPE_JSON,'
            . ' or run generate again for the table.'
        );
    }
}
