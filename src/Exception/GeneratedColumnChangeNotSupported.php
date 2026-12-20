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

class GeneratedColumnChangeNotSupported extends RuntimeException
{
    /**
     * The server has no ALTER TABLE for the change of the generated column: PostgreSQL for a plain
     * column to a generated column, for a VIRTUAL column to a plain column and for a change of the
     * kind (#541), MySQL and MariaDB for a change to or from a VIRTUAL column (#525). The column
     * is the name in the table, also when the file renames it. The change is the text of the
     * adapter.
     */
    public function __construct(string $column, string $table, string $server, string $change)
    {
        parent::__construct(
            "{$server} cannot change the column '{$column}' of the table '{$table}' {$change}, with ALTER TABLE. "
            . 'Drop the column and add it again.'
        );
    }
}
