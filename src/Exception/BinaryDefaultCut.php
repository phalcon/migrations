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

class BinaryDefaultCut extends RuntimeException
{
    /**
     * MySQL: the default of a BINARY or VARBINARY column in the file is the live default, cut at
     * its first byte 0x00, as generate of an earlier version wrote it (#626)
     */
    public function __construct(string $column, string $table, string $file, string $live)
    {
        parent::__construct(
            "The default of the column '{$column}' of the table '{$table}' in the migration file is {$file}, but the"
            . " database has {$live}: a migration file of an earlier version cuts such a default at its first byte"
            . ' 0x00. Run generate again for the table, or write the full default.'
        );
    }
}
