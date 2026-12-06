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

use Throwable;

use function sprintf;

class FailedToModifyColumn extends RuntimeException
{
    public function __construct(
        string $column,
        string $table,
        string $migrationClass,
        Throwable $error
    ) {
        parent::__construct(
            sprintf(
                "Failed to modify column '%s' in table '%s'. In '%s' migration. DB error: %s",
                $column,
                $table,
                $migrationClass,
                $error->getMessage()
            ),
            0,
            $error
        );
    }
}
