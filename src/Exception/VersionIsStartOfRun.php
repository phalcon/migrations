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

class VersionIsStartOfRun extends RuntimeException
{
    /**
     * A version folder is the same version as the start of a run (0.0.0, or
     * 0000000_0 for timestamped versions): run cannot apply it
     */
    public function __construct(string $version, string $path, string $start)
    {
        parent::__construct(
            "The version '{$version}' (in '{$path}') is the same version as the start of a run ({$start}), "
            . 'so run cannot apply it. Rename the version folder to a higher version.'
        );
    }
}
