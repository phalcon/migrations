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

class FourByteTextLost extends RuntimeException
{
    /**
     * A value, the default or the expression of the column in the file has ? for a character of 4
     * bytes of the live column, as generate of an earlier version wrote it on MySQL and MariaDB: a
     * change to it loses the character, and the rows with such a value can become empty (#703)
     */
    public function __construct(string $column, string $table, string $file, string $live)
    {
        parent::__construct(
            "The column '{$column}' of the table '{$table}' in the migration file has the text {$file}, but the"
            . " database has {$live}: generate of an earlier version wrote ? for a character of 4 bytes, for"
            . ' example an emoji. Run generate again for the table, or write the character in the file. If the ? is'
            . ' correct, change the column with SQL before the run.'
        );
    }
}
