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

class RunLockTaken extends RuntimeException
{
    /**
     * Another run holds the run lock of the database (#348)
     */
    public function __construct(string $database)
    {
        parent::__construct(
            "Another run holds the migrations lock of the database '{$database}'. Wait for it to end, "
            . 'or use --lock-wait or --skip-lock'
        );
    }
}
