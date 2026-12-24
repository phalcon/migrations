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
            "The database shows no table '{$table}': the name is not correct, the table was dropped, or the user"
            . ' of the connection has no right on it. Correct the name, or leave it out of generate.'
        );
    }
}
