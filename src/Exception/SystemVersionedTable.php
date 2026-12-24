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

class SystemVersionedTable extends RuntimeException
{
    /**
     * generate read a MariaDB system-versioned table: a run of its file stopped on a new database,
     * or made the table with no system versioning (#587)
     */
    public function __construct(string $table)
    {
        parent::__construct(
            "The table '{$table}' is a MariaDB system-versioned table (WITH SYSTEM VERSIONING). The package"
            . ' does not support such a table: a migration file cannot make it again. Give generate a list'
            . ' of the other tables, and write the migration of this table with SQL.'
        );
    }
}
