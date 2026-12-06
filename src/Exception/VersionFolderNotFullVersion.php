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

class VersionFolderNotFullVersion extends RuntimeException
{
    /**
     * The name of a version folder is not the version that the tool reads from
     * it, for example "1.1" for 1.1.0. The tool cannot find the folder.
     */
    public function __construct(string $folder, string $path, string $version)
    {
        parent::__construct(
            "The name of the version folder '{$folder}' (in '{$path}') is not a full version. "
            . "Rename the folder to '{$version}'."
        );
    }
}
