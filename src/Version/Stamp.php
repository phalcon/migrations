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

namespace Phalcon\Migrations\Version;

use function explode;
use function is_numeric;
use function ord;
use function pow;

/**
 * The stamp of a version: the number in the class name of an old migration
 * file (4.0.1 and earlier), <Table>Migration_<stamp>. Two incremental
 * versions can have the same stamp, for example 1.0.10 and 1.1.0.
 *
 * @internal
 */
final class Stamp
{
    /**
     * An incremental version: X * 100 + Y * 10 + Z (a part that is not a
     * number gives the code of its first character, an empty part gives 0).
     * Another version: the number before the first "_".
     */
    public static function of(ItemInterface $version): int
    {
        if (!$version instanceof IncrementalItem) {
            return (int) explode('_', $version->getVersion())[0];
        }

        $stamp = 0;
        $power = 2;
        foreach (explode('.', $version->getVersion()) as $part) {
            $value  = is_numeric($part) ? (int) $part : ord($part[0] ?? "\0");
            $stamp += $value * (int) pow(10, $power);
            $power--;
        }

        return $stamp;
    }
}
