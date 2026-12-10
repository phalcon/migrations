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

/**
 * The database cannot attach a new partition to its partitioned table (#443)
 */
class FailedToAttachPartition extends RuntimeException
{
    public function __construct(
        string $table,
        string $parent,
        string $migrationClass,
        Throwable $error
    ) {
        parent::__construct(
            sprintf(
                "Failed to attach partition '%s' to '%s'. In '%s' migration. DB error: %s",
                $table,
                $parent,
                $migrationClass,
                $error->getMessage()
            ),
            0,
            $error
        );
    }
}
