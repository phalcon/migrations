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

class LogFolderIsFile extends RuntimeException
{
    /**
     * The folder of the file log (.phalcon) is a file of the user
     */
    public function __construct(string $path)
    {
        parent::__construct(
            "The file log needs the folder '{$path}', but it is a file. Move the file, or set the option log-path"
        );
    }
}
