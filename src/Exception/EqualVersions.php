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

class EqualVersions extends RuntimeException
{
    /**
     * Two versions that are the same version, for example the same version in
     * two migrations folders, or 1.0.0 and 1.0.0.0
     */
    public function __construct(
        string $first,
        string $firstPath,
        string $second,
        string $secondPath
    ) {
        parent::__construct(
            $firstPath === $secondPath
                ? "The versions '{$first}' and '{$second}' (in '{$firstPath}') are the same version. "
                . 'Remove or rename one of the two version folders.'
                : "The versions '{$first}' (in '{$firstPath}') and '{$second}' (in '{$secondPath}') are the same "
                . 'version. Use one config for each set of migrations, each with its own log (--log-table or '
                . '--log-path).'
        );
    }
}
