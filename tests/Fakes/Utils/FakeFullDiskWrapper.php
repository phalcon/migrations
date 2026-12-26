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

use function max;
use function str_starts_with;
use function strlen;
use function substr;

// PHP sets the method names of a stream wrapper
// phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps

/**
 * Stream wrapper for one file on a disk that is full: the file can have only $size bytes. As on a real disk,
 * the mode "w" empties the file, and a write takes only a part of the text.
 */
final class FakeFullDiskWrapper
{
    public static string $content = '';

    public static int $size = 0;

    /** @var resource|null */
    public $context = null;

    private int $position = 0;

    public function stream_eof(): bool
    {
        return $this->position >= strlen(self::$content);
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        if (str_starts_with($mode, 'w')) {
            self::$content = '';
        }

        return true;
    }

    public function stream_read(int $count): string
    {
        $data           = substr(self::$content, $this->position, $count);
        $this->position += strlen($data);

        return $data;
    }

    public function stream_seek(int $offset): bool
    {
        $this->position = $offset;

        return true;
    }

    /**
     * @return array<string, int>
     */
    public function stream_stat(): array
    {
        return ['mode' => 0100644, 'size' => strlen(self::$content)];
    }

    public function stream_tell(): int
    {
        return $this->position;
    }

    public function stream_truncate(int $size): bool
    {
        self::$content = substr(self::$content, 0, $size);

        return true;
    }

    public function stream_write(string $data): int
    {
        $data           = substr($data, 0, max(0, self::$size - $this->position));
        $end            = $this->position + strlen($data);
        self::$content  = substr(self::$content, 0, $this->position) . $data . substr(self::$content, $end);
        $this->position = $end;

        return strlen($data);
    }

    /**
     * @return array<string, int>
     */
    public function url_stat(): array
    {
        return $this->stream_stat();
    }
}
