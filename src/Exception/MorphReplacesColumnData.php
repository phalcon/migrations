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

class MorphReplacesColumnData extends RuntimeException
{
    /**
     * The morph changes a plain column with data to a STORED generated column: MySQL and MariaDB
     * write the result of the expression over the data (#655)
     */
    public function __construct(string $table, string $column, string $generated)
    {
        parent::__construct(
            "The morph of the table '{$table}' changes the column '{$column}', which has data, to the STORED "
            . "generated column '{$generated}'. MySQL and MariaDB write the result of the expression over the data. "
            . 'To replace the column, drop it in one version and add the generated column in the next version.'
        );
    }
}
