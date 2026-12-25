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

use function implode;

class ReferencedColumnsUnknown extends RuntimeException
{
    /**
     * On SQLite, a foreign key with no referenced column refers to the primary key of the other
     * table. SQLite makes it also when there is no such key (#689).
     *
     * @param string[] $columns
     */
    public function __construct(string $table, array $columns, string $referencedTable)
    {
        parent::__construct(
            "The foreign key ('" . implode("', '", $columns) . "') of the table '{$table}' has no referenced "
            . "column, so it refers to the primary key of the table '{$referencedTable}'. This table does not "
            . 'exist, has no primary key, or its primary key does not have the same number of columns. Correct the '
            . 'tables with SQL.'
        );
    }
}
