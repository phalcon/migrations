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

use function strlen;
use function substr;

// PHP sets the method names of a stream wrapper
// phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps

/**
 * Stream wrapper for the "php" scheme. It gives $input as php://stdin.
 */
final class FakeStdinWrapper
{
    public static string $input = '';

    /** @var resource|null */
    public $context = null;

    private int $position = 0;

    public function stream_eof(): bool
    {
        return $this->position >= strlen(self::$input);
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return $path === 'php://stdin';
    }

    public function stream_read(int $count): string
    {
        $data           = substr(self::$input, $this->position, $count);
        $this->position += strlen($data);

        return $data;
    }
}
