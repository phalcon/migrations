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

use Phalcon\Migrations\Exception\InvalidArgumentException;

use function explode;
use function preg_match;

/**
 * The version prefixed by timestamp value
 */
class TimestampedItem implements ItemInterface
{
    use VersionAwareTrait;

    protected bool $isFullVersion;

    protected array $parts = [];

    protected string $version;

    private string $path = '';

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(string $version)
    {
        if ((1 !== preg_match('#^[\d]{7,}(?:\_[a-z0-9]+)*$#', $version)) && $version != '000') {
            throw InvalidArgumentException::wrongVersionNumber();
        }

        $this->version       = $version;
        $this->parts         = explode('_', $version);
        $this->isFullVersion = isset($this->parts[1]);
    }

    /**
     * Get version description
     */
    public function getDescription(): string
    {
        return $this->isFullVersion() ? $this->parts[1] : '';
    }

    /**
     * Get migrations directory of incremental item
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * The number of the version. Do not use it for the order: two incremental
     * versions can have the same number (use ItemCollection::compare()). The
     * class names of the old migration files use it. 6.0 removes it.
     */
    public function getStamp(): int
    {
        return (int) $this->parts[0];
    }

    /**
     * Full version has both parts: number and description
     */
    public function isFullVersion(): bool
    {
        return !!$this->isFullVersion;
    }

    /**
     * Set migrations directory of incremental item
     */
    public function setPath(string $path): void
    {
        $this->path = $path;
    }
}
