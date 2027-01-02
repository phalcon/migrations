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

class DatabaseTableNotFound extends RuntimeException
{
    /**
     * generate wrote a file with no columns for a table that the database does not have (#661).
     * MySQL and PostgreSQL do not show a table to a user with no right on it.
     */
    public function __construct(string $table)
    {
        parent::__construct(
            "The database shows no table '{$table}': the name is not correct (a comma at the end of the list gives"
            . ' an empty name), the table was dropped, it is not a table that generate supports (for example a view,'
            . ' a temporary table, a foreign table or a table of an extension), the user of the connection has no'
            . ' right on it, or the configuration has the name of another database or schema. Correct the name or the'
            . ' configuration, or leave the name out of generate. To drop the last table of a database, write its drop'
            . ' file by hand.'
        );
    }
}
