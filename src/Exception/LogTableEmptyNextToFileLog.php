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

class LogTableEmptyNextToFileLog extends RuntimeException
{
    public function __construct(string $table, string $file, int $count)
    {
        parent::__construct(
            "The log table '{$table}' is empty, but the file log '{$file}' has {$count} "
            . ($count === 1 ? 'version. ' : 'versions. ')
            . 'If the file is the log of this database, run import-log, or set log-in-db to false '
            . '(migrationsInDb in PHP) to keep the file log. If not, delete or rename the file.'
        );
    }
}
