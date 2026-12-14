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

use function implode;

class MissedVersionSharesTables extends RuntimeException
{
    /**
     * Versions that are not in the log and are lower than the start of the run have tables that
     * higher logged versions also have: their morphs would take these tables back (#346)
     *
     * @param array<array-key, array<array-key, string>> $missed  The tables of each missed version,
     *                                                           each with the highest logged version
     *                                                           that has the table
     * @param string                                     $highest The highest logged version that has
     *                                                           a folder
     */
    public function __construct(array $missed, string $highest)
    {
        $sentences = [];
        foreach ($missed as $version => $tables) {
            $names = [];
            foreach ($tables as $table => $logged) {
                $names[] = $table . ' (' . $logged . ')';
            }

            $sentences[] = "Version {$version} is not in the log, and it is lower than logged versions that have "
                . 'the same tables: ' . implode(', ', $names) . '. Its morph would take these tables back to the '
                . "definition of {$version}. Remove from {$version} the files of the tables that it does not "
                . "change, or make the version again above {$highest}.";
        }

        parent::__construct(implode(' ', $sentences));
    }
}
