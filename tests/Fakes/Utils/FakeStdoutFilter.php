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

namespace Phalcon\Migrations\Tests\Fakes\Utils;

use php_user_filter;

use function stream_bucket_make_writeable;

use const PSFS_PASS_ON;

/**
 * Stream filter for STDOUT. It keeps the text that the code writes to STDOUT
 * in $output, and does not write it.
 */
final class FakeStdoutFilter extends php_user_filter
{
    public const NAME = 'fake.stdout';

    public static string $output = '';

    /**
     * @param resource $in
     * @param resource $out
     * @param int      $consumed
     */
    public function filter($in, $out, &$consumed, bool $closing): int
    {
        while ($bucket = stream_bucket_make_writeable($in)) {
            self::$output .= $bucket->data;
            $consumed     += $bucket->datalen;
        }

        return PSFS_PASS_ON;
    }
}
