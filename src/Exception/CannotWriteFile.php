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

class CannotWriteFile extends RuntimeException
{
    /**
     * The reason can be the error of the system (#345)
     */
    public function __construct(string $path, string $reason = 'Permission denied')
    {
        parent::__construct("Unable to write '{$path}' file. {$reason}");
    }
}
