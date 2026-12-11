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

use function count;
use function implode;

class MorphDropsKeyColumn extends RuntimeException
{
    /**
     * The morph drops a column of the primary key or of a foreign key of the table: SQLite cannot
     * drop it with ALTER TABLE (#439)
     *
     * @param string[] $columns
     */
    public function __construct(string $table, array $columns)
    {
        $one = count($columns) === 1;

        parent::__construct(
            "The morph of the table '{$table}' drops " . ($one ? 'the column ' : 'the columns ')
            . "'" . implode("', '", $columns) . "'"
            . ($one ? ', which is' : ', which are') . ' in the primary key or in a foreign key of the table. '
            . 'SQLite cannot drop ' . ($one ? 'this column' : 'these columns') . ' with ALTER TABLE. '
            . 'Drop the table and create it again.'
        );
    }
}
