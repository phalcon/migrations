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

namespace Phalcon\Migrations\Console;

use ArrayAccess;
use Phalcon\Migrations\Exception\VersionAlreadyExists;
use Phalcon\Migrations\Mvc\Model\Migration as ModelMigration;
use Phalcon\Migrations\Version\IncrementalItem as IncrementalVersion;
use Phalcon\Migrations\Version\ItemCollection as VersionCollection;
use Phalcon\Migrations\Version\ItemInterface;

use function array_filter;
use function array_key_exists;
use function array_merge;
use function is_dir;
use function microtime;
use function substr;

/**
 * CLI options
 *
 * @template-implements ArrayAccess<string, mixed>
 */
class OptionStack implements ArrayAccess
{
    public function __construct(protected array $options = [])
    {
    }

    /**
     * Get received options
     *
     * @return array
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * Get prefix from the option
     *
     * @param string $prefix
     * @param mixed  $prefixEnd
     *
     * @return mixed
     */
    public function getPrefixOption(string $prefix, $prefixEnd = '*')
    {
        if (substr($prefix, -1) != $prefixEnd) {
            return '';
        }

        return substr($prefix, 0, -1);
    }

    /**
     * Get version name to generate migration
     *
     * @return ItemInterface
     */
    public function getVersionNameGeneratingMigration(): ItemInterface
    {
        /**
         * Use timestamped version if requested or if description is provided.
         */
        $descr = (string) ($this->options['descr'] ?? '');
        if ($descr !== '' || !empty($this->options['tsBased'])) {
            $this->options['version'] = (string) (int) (microtime(true) * 1e6);
            VersionCollection::setType(VersionCollection::TYPE_TIMESTAMPED);

            $versionName = $this->options['version'] . ($descr !== '' ? '_' . $descr : '');

            return VersionCollection::createItem($versionName);
        }

        VersionCollection::setType(VersionCollection::TYPE_INCREMENTAL);
        // The folders as a list or as a text. A folder that does not exist has
        // no versions: the user selects one folder of a list, and only that
        // folder is made (#364).
        $migrationsDirList = array_filter(
            (array) ($this->options['migrationsDir'] ?? []),
            static fn ($migrationsDir): bool => is_dir((string) $migrationsDir)
        );

        /**
         * Elsewhere, use old-style incremental versioning.
         * The version is specified.
         */
        if (isset($this->options['version'])) {
            $versionItem = VersionCollection::createItem($this->options['version']);
            // Check version if exists.
            foreach ($migrationsDirList as $migrationsDir) {
                $migrationsSubDirList = ModelMigration::scanForVersions($migrationsDir);

                foreach ($migrationsSubDirList as $item) {
                    // The same version, also with another name (1.0.0 and 1.0.0.0)
                    if (VersionCollection::compare($item, $versionItem) !== 0) {
                        continue;
                    }

                    if (empty($this->options['force'])) {
                        throw new VersionAlreadyExists($item->getVersion());
                    }

                    // Force: the files of the version folder that exists are overwritten
                    return $item;
                }
            }

            return $versionItem;
        }

        /**
         * The version is guessed automatically
         */
        $versionItems = [];
        foreach ($migrationsDirList as $migrationsDir) {
            $versionItems = array_merge($versionItems, ModelMigration::scanForVersions($migrationsDir));
        }

        if (!isset($versionItems[0])) {
            $versionItem = VersionCollection::createItem('1.0.0');
        } else {
            /** @var IncrementalVersion $versionItem */
            $versionItem = VersionCollection::maximum($versionItems);
            $versionItem = $versionItem->addMinor(1);
        }

        return $versionItem;
    }

    /**
     * @param mixed $offset
     * @return bool
     */
    public function offsetExists($offset): bool
    {
        return isset($this->options[$offset]);
    }

    /**
     * @param mixed $offset
     * @return mixed
     */
    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $this->options[$offset] ?? '';
    }

    /**
     * @param mixed $offset
     * @param mixed $value
     */
    public function offsetSet($offset, $value): void
    {
        $this->options[$offset] = $value;
    }

    /**
     * @param mixed       $offset
     * @param mixed|null  $default
     */
    public function offsetSetDefault($offset, $default = null): void
    {
        if (!array_key_exists($offset, $this->options)) {
            $this->options[$offset] = $default;
        }
    }

    /**
     * Only null and an empty text are no value: 0 can be the name of a table (#759)
     *
     * @param mixed       $offset
     * @param mixed|null  $value
     * @param mixed|null  $default
     */
    public function offsetSetOrDefault($offset, $value = null, $default = null): void
    {
        $this->options[$offset] = $value === null || $value === '' ? $default : $value;
    }

    /**
     * @param mixed $offset
     */
    public function offsetUnset($offset): void
    {
        if (array_key_exists($offset, $this->options)) {
            unset($this->options[$offset]);
        }
    }
}
