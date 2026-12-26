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

class FileExtensionNotValid extends RuntimeException
{
    /**
     * run did not find such a file, but it wrote the version in the log (#761)
     */
    public function __construct(string $file)
    {
        parent::__construct(
            "The migration file '{$file}' cannot run: its extension must be 'php' in small letters. Change the"
            . ' extension. If a database has the version in its log, the file did not run there: move the file to a new'
            . ' version.'
        );
    }
}
