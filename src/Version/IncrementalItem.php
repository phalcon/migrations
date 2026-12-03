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

use function array_map;
use function array_reverse;
use function count;
use function explode;
use function is_numeric;
use function is_object;
use function join;
use function ord;
use function strval;
use function trim;

/**
 * Allows manipulating version texts.
 */
class IncrementalItem implements ItemInterface
{
    use VersionAwareTrait;

    private array $parts;

    private string $path = '';

    public function __construct(private string $version, int $numberParts = 3)
    {
        $version     = trim($version);
        $this->parts = explode('.', $version);
        $nParts      = count($this->parts);

        if ($nParts < $numberParts) {
            for ($i = $nParts; $i < $numberParts; $i++) {
                $this->parts[] = '0';
                $version       .= '.0';
            }
        } elseif ($nParts > $numberParts) {
            for ($i = $nParts; $i <= $numberParts; $i++) {
                if (isset($this->parts[$i - 1])) {
                    unset($this->parts[$i - 1]);
                }
            }

            $version = join('.', $this->parts);
        }

        $this->version = $version;
    }

    public function __toString(): string
    {
        return $this->version;
    }

    /**
     * Allows checking whether a version is in a range between two values.
     *
     * @param IncrementalItem|string $initialVersion
     * @param IncrementalItem|string $finalVersion
     * @param ItemInterface[] $versions
     *
     * @return ItemInterface[]
     */
    public static function between($initialVersion, $finalVersion, array $versions): array
    {
        if (!is_object($initialVersion)) {
            $initialVersion = new self($initialVersion);
        }

        if (!is_object($finalVersion)) {
            $finalVersion = new self($finalVersion);
        }

        return ItemCollection::between($initialVersion, $finalVersion, $versions);
    }

    /**
     * @param ItemInterface[] $versions
     */
    public static function maximum(array $versions): ?IncrementalItem
    {
        if ($versions === []) {
            return null;
        }

        $versions = self::sortDesc($versions);

        return $versions[0];
    }

    /**
     * @param ItemInterface[] $versions
     *
     * @return array ItemInterface[]
     */
    public static function sortAsc(array $versions): array
    {
        return ItemCollection::sortAsc($versions);
    }

    /**
     * @param ItemInterface[] $versions
     */
    public static function sortDesc(array $versions): array
    {
        return ItemCollection::sortDesc($versions);
    }

    public function addMinor(int $number): IncrementalItem
    {
        $parts = array_reverse($this->parts);
        if (isset($parts[0])) {
            if (is_numeric($parts[0])) {
                $parts[0] = (string) ((int) $parts[0] + $number);
            } else {
                $parts[0] = (string) (ord($parts[0]) + $number);
            }
        }

        $parts = array_reverse($parts);
        $this->setParts($parts);
        $this->version = join('.', $parts);

        return $this;
    }

    /**
     * Get migrations directory of incremental item
     */
    public function getPath(): string
    {
        return $this->path;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    /**
     * Set migrations directory of incremental item
     */
    public function setPath(string $path): void
    {
        $this->path = $path;
    }

    protected function setParts(array $parts): IncrementalItem
    {
        $this->parts = array_map(function ($v) {
            return strval($v);
        }, $parts);

        return $this;
    }
}
