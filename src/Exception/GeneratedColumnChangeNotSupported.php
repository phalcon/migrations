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
     * PostgreSQL has no ALTER TABLE that changes a plain column to a generated column, or that
     * changes the kind of a generated column (#541)
     */
    public function __construct(string $column, string $table)
    {
        parent::__construct(
            "PostgreSQL cannot change the column '{$column}' of the table '{$table}' from a plain column to a "
            . 'generated column, or from STORED to VIRTUAL or back, with ALTER TABLE. '
            . 'Drop the column and add it again.'
        );
    }
}
