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

class DatabaseTableHasNoColumns extends RuntimeException
{
    /**
     * generate read a PostgreSQL table with no column (CREATE TABLE t ()): a run of its file made no
     * table, and lost the rows (#576). A user with, for example, only the DELETE right on a table
     * sees the table, but not its columns.
     */
    public function __construct(string $table)
    {
        parent::__construct(
            "The database shows no column for the table '{$table}': the table has no column, or the user of the"
            . ' connection has no right on its columns. A migration file cannot make a table with no column:'
            . ' give generate a list of the other tables, and write the migration of this table with SQL.'
        );
    }
}
