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

use PDOException;

class TemporaryTableNeedsPrivilege extends RuntimeException
{
    /**
     * MySQL and MariaDB show ? for a character of 4 bytes in a value of an ENUM or a SET and in a
     * literal default: only a temporary table shows the real text (#703)
     */
    public function __construct(string $column, string $table, PDOException $error)
    {
        parent::__construct(
            "The values or the default of the column '{$column}' of the table '{$table}' have a ?, which the server"
            . ' also shows for a character of 4 bytes, for example an emoji. The package reads the real text from a'
            . ' temporary table, and the server refused this table. If the user does not have the privilege'
            . ' CREATE TEMPORARY TABLES on the database, grant it. DB error: ' . $error->getMessage(),
            0,
            $error
        );
    }
}
