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

class DatabaseColumnsNotVisible extends RuntimeException
{
    /**
     * generate wrote a file with only the columns that the database shows to the user: a run of the file
     * dropped the other columns with their data (#763)
     */
    public function __construct(string $table)
    {
        parent::__construct(
            "The database can hide columns of the table '{$table}' from the user of the connection: the user has a"
            . ' right on some columns, but no SELECT right on the table. Give the user the SELECT right on the table'
            . ' (on MariaDB, the rights SELECT and REFERENCES on the database), or leave the table out of generate.'
        );
    }
}
