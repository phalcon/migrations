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

class VersionClassNamesCollide extends RuntimeException
{
    /**
     * Two versions with the same old order number (the stamp), for example
     * 1.0.10 and 1.1.0: before the fix of the order, only one of them ran
     *
     * @param string $notRun The version of the two that is not in the log,
     *                       when the other one is
     */
    public function __construct(
        string $first,
        string $firstPath,
        string $second,
        string $secondPath,
        string $notRun = ''
    ) {
        parent::__construct(
            "The versions '{$first}' (in '{$firstPath}') and '{$second}' (in '{$secondPath}') have the same old order "
            . 'number, so before this release only one of the two ran. '
            . ($notRun === ''
                ? 'Remove one of the two versions, or generate one of them again.'
                : "The version '{$notRun}' is not in the log: it did not run on this database. "
                . 'Remove it, or generate it again.')
        );
    }
}
