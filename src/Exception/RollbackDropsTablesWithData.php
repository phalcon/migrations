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

class RollbackDropsTablesWithData extends RuntimeException
{
    /**
     * A rollback drops a table that has rows: the rows go with the table (#347)
     *
     * @param string[] $tables
     */
    public function __construct(string $version, array $tables)
    {
        $one = count($tables) === 1;

        parent::__construct(
            "The rollback of the version '{$version}' drops "
            . ($one ? 'the table ' : 'the tables ') . "'" . implode("', '", $tables) . "'"
            . ($one ? ', which has data. ' : ', which have data. ')
            . ($one
                ? 'To roll back, delete its rows or drop the table, then run again.'
                : 'To roll back, delete their rows or drop the tables, then run again.')
        );
    }
}
