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

class FileLogEmpty extends RuntimeException
{
    public function __construct(string $file)
    {
        parent::__construct("The file log '{$file}' does not exist or has no version. Nothing was imported.");
    }
}
