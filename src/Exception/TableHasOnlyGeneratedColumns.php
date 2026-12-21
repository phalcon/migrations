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

class TableHasOnlyGeneratedColumns extends RuntimeException
{
    /**
     * The data file has no field of a generated column: with only generated columns, it cannot
     * keep the rows of the table (#547)
     */
    public function __construct(string $table)
    {
        parent::__construct(
            "The table '{$table}' has only generated columns: a data file cannot keep its rows. "
            . 'Generate the data of the other tables only, with export-data-from-tables.'
        );
    }
}
