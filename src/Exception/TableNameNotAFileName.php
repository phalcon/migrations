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

use function str_replace;

class TableNameNotAFileName extends RuntimeException
{
    /**
     * Generate makes the name of a file from the name of the table (#558). A NUL byte of the name
     * shows as \0.
     */
    public function __construct(string $table)
    {
        parent::__construct(
            "The name of the table '" . str_replace("\0", '\0', $table) . "' cannot be a file name: it has "
            . "'/', '\\' or a NUL byte, or it is '.' or '..'. Rename the table, or leave it out of generate."
        );
    }
}
