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

class DatabaseReferencesNotVisible extends RuntimeException
{
    /**
     * generate wrote a file with no foreign key when MariaDB did not show the rules of the foreign keys to the
     * user: a run of the file dropped the foreign keys (#778)
     */
    public function __construct(string $table)
    {
        parent::__construct(
            "The database hides the rules (ON UPDATE and ON DELETE) of the foreign keys of the table '{$table}' from"
            . ' the user of the connection: on MariaDB, a user with only the SELECT right does not see them. Give the'
            . ' user the rights SELECT and REFERENCES on the database.'
        );
    }
}
