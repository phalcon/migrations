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

use Phalcon\Migrations\Db\TableNames;

use function array_diff_key;
use function array_filter;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function ksort;

/**
 * The plan of a run, before it changes the database (#346): from the version folders, the log,
 * the target version and the tables of each version. It does not read the database (only the
 * compare of the table names can read a setting of the server, #745) and it prints nothing.
 *
 * - Forward: each version up to the target that is not in the log is applied, from the lowest.
 * - Back (the target is lower than the start): each logged version above the target is rolled
 *   back, from the highest folder.
 * - The start is the highest logged version that has a folder. A logged version with no folder
 *   is unknown (decision D6.1).
 * - A missed version is a version that the plan applies and that is lower than the start. When it
 *   has a table that a higher logged version also has, its morph would take the table back.
 *
 * @internal
 */
final class RunPlan
{
    public const APPLIED     = 'applied';
    public const APPLY       = 'apply';
    public const ROLLBACK    = 'rollback';
    public const ROLLED_BACK = 'rolledBack';

    /**
     * @var array<array-key, mixed> The logged versions that have a folder, as keys
     */
    private array $logged;

    private bool $rollback;

    /**
     * @var array<string, array<string, string>>
     */
    private array $shared = [];

    private ItemInterface $start;

    /**
     * @var list<array{action: string, version: ItemInterface, from: ItemInterface, to: ItemInterface}>
     */
    private array $steps = [];

    /**
     * @var list<string>
     */
    private array $unknown;

    private bool $upToDate;

    /**
     * @param list<ItemInterface>       $versions The version folders, with their paths (not empty)
     * @param array<array-key, mixed>   $logged   The versions of the log, as keys
     * @param array<string, TableNames> $tables   The tables with a morph() of each version folder, by version
     */
    public function __construct(array $versions, array $logged, ?ItemInterface $target, array $tables)
    {
        $folders = [];
        foreach ($versions as $version) {
            $folders[(string) $version] = true;
        }

        $this->logged  = array_intersect_key($logged, $folders);
        $this->unknown = array_map('strval', array_keys(array_diff_key($logged, $folders)));

        $loggedItems = array_values(array_filter(
            $versions,
            fn (ItemInterface $version): bool => isset($this->logged[(string) $version])
        ));

        /** @var ItemInterface $highest The versions are not empty */
        $highest     = ItemCollection::maximum($versions);
        $this->start = ItemCollection::maximum($loggedItems) ?? ItemCollection::createItem();
        $final       = $target ?? $highest;

        $this->upToDate = ItemCollection::compare($this->start, $final) === 0
            && count($this->logged) === count($versions);
        $this->rollback = ItemCollection::compare($final, $this->start) < 0;

        if ($this->upToDate) {
            return;
        }

        $this->steps  = $this->rollback
            ? $this->rollbackSteps($versions, $final, $highest)
            : $this->forwardSteps($versions, $final);
        $this->shared = $this->findSharedTables($loggedItems, $tables);
    }

    public function isRollback(): bool
    {
        return $this->rollback;
    }

    public function isUpToDate(): bool
    {
        return $this->upToDate;
    }

    /**
     * The logged versions that have a folder, in the order of the log
     *
     * @return array<array-key, mixed>
     */
    public function loggedVersions(): array
    {
        return $this->logged;
    }

    /**
     * For each missed version, each table that a higher logged version also has, with the
     * highest logged version that has it
     *
     * @return array<string, array<string, string>>
     */
    public function sharedTables(): array
    {
        return $this->shared;
    }

    /**
     * The highest logged version that has a folder, else the start item (0.0.0)
     */
    public function start(): ItemInterface
    {
        return $this->start;
    }

    /**
     * The steps, in the order of the run. The tables of a step are in the folder of its version.
     *
     * @return list<array{action: string, version: ItemInterface, from: ItemInterface, to: ItemInterface}>
     */
    public function steps(): array
    {
        return $this->steps;
    }

    /**
     * The logged versions that have no folder, in the order of the log
     *
     * @return list<string>
     */
    public function unknownVersions(): array
    {
        return $this->unknown;
    }

    /**
     * @param list<ItemInterface>       $loggedItems
     * @param array<string, TableNames> $tables
     *
     * @return array<string, array<string, string>>
     */
    private function findSharedTables(array $loggedItems, array $tables): array
    {
        $shared = [];
        foreach ($this->steps as $step) {
            $version = $step['version'];
            if ($step['action'] !== self::APPLY || ItemCollection::compare($version, $this->start) >= 0) {
                continue;
            }

            $found = [];
            foreach ($tables[(string) $version] ?? [] as $table) {
                $higher = ItemCollection::maximum(array_filter(
                    $loggedItems,
                    static fn (ItemInterface $logged): bool => ItemCollection::compare($logged, $version) > 0
                        && ($tables[(string) $logged] ?? null)?->contains($table)
                ));
                if ($higher !== null) {
                    $found[$table] = (string) $higher;
                }
            }

            if ($found !== []) {
                ksort($found);
                $shared[(string) $version] = $found;
            }
        }

        return $shared;
    }

    /**
     * Each version up to the target, from the lowest. A version that is not in the log is applied
     * from the version that the run applied before it (the start item for the first one).
     *
     * @param list<ItemInterface> $versions
     *
     * @return list<array{action: string, version: ItemInterface, from: ItemInterface, to: ItemInterface}>
     */
    private function forwardSteps(array $versions, ItemInterface $final): array
    {
        $steps = [];
        $from  = ItemCollection::createItem();
        foreach (ItemCollection::between(ItemCollection::createItem(), $final, $versions) as $version) {
            if (isset($this->logged[(string) $version])) {
                $steps[] = ['action' => self::APPLIED, 'version' => $version, 'from' => $version, 'to' => $version];
                continue;
            }

            $steps[] = ['action' => self::APPLY, 'version' => $version, 'from' => $from, 'to' => $version];
            $from    = $version;
        }

        return $steps;
    }

    /**
     * Each version from the highest folder down to the target, which stays. A version that is not
     * in the log was already rolled back.
     *
     * @param list<ItemInterface> $versions
     *
     * @return list<array{action: string, version: ItemInterface, from: ItemInterface, to: ItemInterface}>
     */
    private function rollbackSteps(array $versions, ItemInterface $final, ItemInterface $highest): array
    {
        $steps   = [];
        $current = $highest;
        foreach (ItemCollection::between($highest, $final, $versions) as $version) {
            if ($version->getVersion() === $current->getVersion()) {
                continue;
            }

            $steps[] = [
                'action'  => isset($this->logged[(string) $current]) ? self::ROLLBACK : self::ROLLED_BACK,
                'version' => $current,
                'from'    => $current,
                'to'      => $version,
            ];
            $current = $version;
        }

        return $steps;
    }
}
