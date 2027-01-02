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

class DatabaseTableNotVisible extends RuntimeException
{
    /**
     * generate wrote a drop file for a table that the database does not show to the user: a run of the file
     * dropped the table with its rows (#767)
     */
    public function __construct(string $table)
    {
        parent::__construct(
            "The migrations have the table '{$table}', but the database does not show it to the user of the connection."
            . ' The table can exist: a run of its drop file would then drop it with its rows. Run generate with a user'
            . ' that has the SELECT right on the database (MySQL), the rights SELECT and REFERENCES on the database'
            . ' (MariaDB), or the SELECT right on all its tables (PostgreSQL), or give a list of the other tables.'
        );
    }
}
