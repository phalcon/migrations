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

use LogicException;

use function count;
use function explode;
use function is_numeric;
use function max;
use function ord;
use function preg_match;
use function usort;

/**
 * The item collection lets you work with an abstract ItemInterface.
 */
class ItemCollection
{
    /**
     * Incremental version item
     */
    public const TYPE_INCREMENTAL = 1;

    /**
     * Timestamp prefixed version item
     */
    public const TYPE_TIMESTAMPED = 2;

    public static int $type = self::TYPE_INCREMENTAL;

    /**
     * Get all the versions between two limitary version items
     *
     * @param ItemInterface   $initialVersion
     * @param ItemInterface   $finalVersion
     * @param ItemInterface[] $versions
     *
     * @return ItemInterface[]|array
     */
    public static function between(ItemInterface $initialVersion, ItemInterface $finalVersion, array $versions): array
    {
        $betweenVersions = [];
        $direction       = self::compare($initialVersion, $finalVersion);
        if ($direction === 0) {
            return $betweenVersions; // nothing to do
        }

        if ($direction < 0) {
            $versions = self::sortAsc($versions);
        } else {
            $versions = self::sortDesc($versions);
            list($initialVersion, $finalVersion) = [$finalVersion, $initialVersion];
        }

        foreach ($versions as $version) {
            if (
                self::compare($version, $initialVersion) >= 0 &&
                self::compare($version, $finalVersion) <= 0
            ) {
                $betweenVersions[] = $version;
            }
        }

        return $betweenVersions;
    }

    /**
     * Compare two versions, as the <=> operator. Incremental versions compare
     * part by part (a missing part is 0, so 1.0.0 is equal to 1.0.0.0).
     * Timestamp versions compare by the timestamp.
     */
    public static function compare(ItemInterface $first, ItemInterface $second): int
    {
        if (!$first instanceof IncrementalItem || !$second instanceof IncrementalItem) {
            return $first->getStamp() <=> $second->getStamp();
        }

        $firstParts  = explode('.', $first->getVersion());
        $secondParts = explode('.', $second->getVersion());
        $count       = max(count($firstParts), count($secondParts));
        for ($index = 0; $index < $count; $index++) {
            $result = self::partValue($firstParts[$index] ?? '0') <=> self::partValue($secondParts[$index] ?? '0');
            if ($result !== 0) {
                return $result;
            }
        }

        return 0;
    }

    /**
     * A name with an incremental version in it, for example the backup folder
     * 1.0.0-old. The pattern before decision D6.2 took it as a version.
     */
    public static function containsVersion(string $name): bool
    {
        return self::TYPE_INCREMENTAL === self::$type && 1 === preg_match('#\d+(?:\.\d+)+#', $name);
    }

    /**
     * Create new version item
     */
    public static function createItem(?string $version = null): TimestampedItem|IncrementalItem
    {
        if (self::TYPE_INCREMENTAL === self::$type) {
            $version = $version ?: '0.0.0';

            return new IncrementalItem($version);
        } elseif (self::TYPE_TIMESTAMPED === self::$type) {
            $version = $version ?: '0000000_0';

            return new TimestampedItem($version);
        }

        throw new LogicException('Could not create an item of unknown type.');
    }

    /**
     * Check if provided version is correct
     */
    public static function isCorrectVersion(string $version): bool
    {
        if (self::TYPE_INCREMENTAL === self::$type) {
            return 1 === preg_match('#^\d+(?:\.\d+)+$#', $version);
        } elseif (self::TYPE_TIMESTAMPED === self::$type) {
            return 1 === preg_match('#^[\d]{7,}(?:\_[a-z0-9]+)*$#', $version);
        }

        return false;
    }

    /**
     * Get the maximum value from the list of version items
     */
    public static function maximum(array $versions): ?ItemInterface
    {
        if ($versions === []) {
            return null;
        }

        $versions = self::sortDesc($versions);

        return $versions[0] ?? null;
    }

    /**
     * Set collection type
     */
    public static function setType(int $type): void
    {
        self::$type = $type;
    }

    /**
     * Sort items in the ascending order. Equal items stay in the order of the
     * input.
     *
     * @param ItemInterface[] $versions
     *
     * @return ItemInterface[]
     */
    public static function sortAsc(array $versions): array
    {
        usort($versions, [self::class, 'compare']);

        return $versions;
    }

    /**
     * Sort items in the descending order. Equal items stay in the order of the
     * input.
     *
     * @param ItemInterface[] $versions
     *
     * @return ItemInterface[]
     */
    public static function sortDesc(array $versions): array
    {
        usort(
            $versions,
            static fn (ItemInterface $first, ItemInterface $second): int => -self::compare($first, $second)
        );

        return $versions;
    }

    /**
     * The value of a part of an incremental version: the number, or the
     * character code of the first character (the same value as in the stamp)
     */
    private static function partValue(string $part): int
    {
        return is_numeric($part) ? (int) $part : ord($part);
    }
}
