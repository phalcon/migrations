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

class FailedToDropForeignKey extends RuntimeException
{
    public function __construct(
        string $key,
        string $table,
        string $migrationClass,
        Throwable $error
    ) {
        parent::__construct(
            sprintf(
                "Failed to drop foreign key '%s' in '%s'. In '%s' migration. DB error: %s",
                $key,
                $table,
                $migrationClass,
                $error->getMessage()
            ),
            0,
            $error
        );
    }
}
