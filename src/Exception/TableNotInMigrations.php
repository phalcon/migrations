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

class TableNotInMigrations extends RuntimeException
{
    /**
     * run changed no table for such a name, but it wrote the versions in the log (#731), and
     * export gave no message for it (#806)
     */
    public function __construct(string $table)
    {
        parent::__construct(
            "No migration file has the name of the table '{$table}': the name is not correct (a comma at the end of the"
            . ' list gives an empty name, and only run and generate accept a prefix, with no other name), it has'
            . ' another letter case than the file on a database that counts the case, or the migrations directory is'
            . ' not correct. Correct the name, or leave it out of the list.'
        );
    }
}
