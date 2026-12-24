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
     * table, and lost the rows (#576)
     */
    public function __construct(string $table)
    {
        parent::__construct(
            "The table '{$table}' has no column in the database: a migration file cannot make it again. Give"
            . ' generate a list of the other tables, and write the migration of this table with SQL.'
        );
    }
}
