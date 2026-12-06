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

class MorphDropsColumnsWithData extends RuntimeException
{
    /**
     * The morph drops columns with data and adds columns: it can be a rename that it cannot see (#340)
     *
     * @param string[] $dropped
     * @param string[] $added
     */
    public function __construct(string $table, array $dropped, array $added)
    {
        $names = static fn (array $columns): string => "'" . implode("', '", $columns) . "'";

        parent::__construct(
            "The morph of the table '{$table}' drops "
            . (count($dropped) === 1 ? 'the column ' : 'the columns ') . $names($dropped)
            . (count($dropped) === 1 ? ', which has data, ' : ', which have data, ')
            . 'and adds ' . (count($added) === 1 ? 'the column ' : 'the columns ') . $names($added) . '. '
            . 'The morph cannot tell a rename from a new column. To rename a column, keep its type and its place '
            . '(see "Renamed columns"). To replace a column, drop it in one version and add the new column in '
            . 'the next version.'
        );
    }
}
