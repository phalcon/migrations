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

class CannotReadFile extends RuntimeException
{
    /**
     * The reason is the error of the system (#345)
     */
    public function __construct(string $path, string $reason)
    {
        parent::__construct("Unable to read '{$path}' file. {$reason}");
    }
}
