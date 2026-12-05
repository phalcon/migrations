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

class LogImportNoTables extends RuntimeException
{
    public function __construct(string $table)
    {
        parent::__construct(
            "The database has no table other than the log table '{$table}', so the file log is not its log. "
            . 'The file log was not imported.'
        );
    }
}
