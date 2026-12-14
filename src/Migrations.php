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

namespace Phalcon\Migrations;

use DirectoryIterator;
use Exception;
use Phalcon\Migrations\Console\Color;
use Phalcon\Migrations\Console\OptionStack;
use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Dialect\DialectFactory;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\RunLock;
use Phalcon\Migrations\Exception\BoolOptionNotValid;
use Phalcon\Migrations\Exception\CannotWriteDirectory;
use Phalcon\Migrations\Exception\CannotWriteFile;
use Phalcon\Migrations\Exception\ConfigMustBeInstance;
use Phalcon\Migrations\Exception\DatabaseAdapterNotSet;
use Phalcon\Migrations\Exception\DescrNeedsTsBased;
use Phalcon\Migrations\Exception\DescrNotValid;
use Phalcon\Migrations\Exception\DirectoryNotCreated;
use Phalcon\Migrations\Exception\EqualVersions;
use Phalcon\Migrations\Exception\ExportDataNotValid;
use Phalcon\Migrations\Exception\FileLogEmpty;
use Phalcon\Migrations\Exception\InvalidArgumentException;
use Phalcon\Migrations\Exception\LogFolderIsFile;
use Phalcon\Migrations\Exception\LogImportNoTables;
use Phalcon\Migrations\Exception\LogTableEmptyNextToFileLog;
use Phalcon\Migrations\Exception\LogTableNotEmpty;
use Phalcon\Migrations\Exception\MigrationsDirNotFound;
use Phalcon\Migrations\Exception\RunLockTaken;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Exception\TransactionEndedBySql;
use Phalcon\Migrations\Exception\TransactionLeftOpen;
use Phalcon\Migrations\Exception\VersionClassNamesCollide;
use Phalcon\Migrations\Exception\VersionIsStartOfRun;
use Phalcon\Migrations\Mvc\Model\Migration as ModelMigration;
use Phalcon\Migrations\Mvc\Model\Migration\TableAware\ListTablesDb;
use Phalcon\Migrations\Mvc\Model\Migration\TableAware\ListTablesIterator;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Utils\Helper;
use Phalcon\Migrations\Version\IncrementalItem;
use Phalcon\Migrations\Version\ItemCollection as VersionCollection;
use Phalcon\Migrations\Version\ItemInterface;
use Phalcon\Migrations\Version\Stamp;
use Phalcon\Migrations\Version\TimestampedItem;
use SplFileInfo;
use Throwable;

use function array_column;
use function array_diff_key;
use function array_filter;
use function array_flip;
use function array_intersect;
use function array_intersect_key;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_merge;
use function array_pop;
use function array_reverse;
use function array_unique;
use function array_values;
use function chmod;
use function class_exists;
use function constant;
use function count;
use function date;
use function defined;
use function dirname;
use function explode;
use function file;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_dir;
use function is_file;
use function is_writable;
use function join;
use function mkdir;
use function natsort;
use function preg_match;
use function preg_replace;
use function preg_split;
use function realpath;
use function rtrim;
use function sort;
use function sprintf;
use function str_repeat;
use function strcasecmp;
use function strcmp;
use function strlen;
use function touch;
use function trim;
use function usort;
use function var_export;

use const DIRECTORY_SEPARATOR;
use const FILE_IGNORE_NEW_LINES;
use const PHP_EOL;
use const PHP_SAPI;
use const PREG_SPLIT_NO_EMPTY;
use const SORT_NATURAL;

class Migrations
{
    /**
     * name of the migration table
     */
    public const MIGRATION_LOG_TABLE = 'phalcon_migrations';

    /**
     * The date format of the start and end times in the log
     */
    private const DATE_FORMAT = 'Y-m-d H:i:s';

    /**
     * The start of the messages about a version
     */
    private const VERSION = 'Version ';

    /**
     * Filename or db adapter to store migrations log
     *
     * @var string|AdapterInterface|null
     */
    protected static $storage = null;

    /**
     * Add migration version to log
     *
     * @param array       $options   Applications options
     * @param string      $version   Migration version to store
     * @param string|null $startTime Migration start timestamp
     */
    public static function addCurrentVersion(
        array $options,
        string $version,
        ?string $startTime = null
    ): void {
        self::connectionSetup($options);

        $startTime = $startTime === null ? date(self::DATE_FORMAT) : $startTime;
        $endTime = date(self::DATE_FORMAT);

        if (self::usesDatabaseLog($options)) {
            /** @var AdapterInterface $storage */
            $storage = self::$storage;
            $storage->execute(
                'INSERT INTO '
                . $storage->getConnection()->quoteIdentifier(self::getLogTable($options))
                . ' (version, start_time, end_time) VALUES (?, ?, ?)',
                [$version, $startTime, $endTime]
            );
        } else {
            $currentVersions           = self::getCompletedVersions($options);
            $currentVersions[$version] = 1;
            $currentVersions           = array_keys($currentVersions);
            sort($currentVersions, SORT_NATURAL);
            file_put_contents(self::$storage, implode("\n", $currentVersions));
        }
    }

    /**
     * Drops the tables of the database, or deletes their rows ("data-only").
     * The log table stays. After a drop of all the tables, the log is reset,
     * so that the next run starts from the first version.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function clean(array $options): void
    {
        // Many actions in one process: each one starts with the default state (D4.3)
        self::resetState();

        $config = $options['config'] ?? null;
        if (!$config instanceof Config) {
            throw new ConfigMustBeInstance();
        }

        if ($config->adapter === null) {
            throw new DatabaseAdapterNotSet();
        }

        // One connection for the tables and the log (decision D4.4)
        ModelMigration::setup($config);
        $adapter   = ModelMigration::getAdapter();
        $schema    = (string) ModelMigration::resolveDbSchema($config);
        $tableName = (string) ($options['tableName'] ?? '@');
        $tables    = array_filter(
            $adapter->listTables($schema),
            static fn (string $table): bool => !self::isLogTable($table, $options)
        );
        if ($tableName !== '@') {
            $tables = array_intersect($tables, self::tableNames($tableName));
        }

        $tables = array_values($tables);

        if (!empty($options['data-only'])) {
            $adapter->emptyTables($tables, $schema);
            foreach ($tables as $table) {
                print Color::success('The data of table ' . $table . ' was deleted') . PHP_EOL;
            }

            return;
        }

        $adapter->dropTables($tables, $schema);
        foreach ($tables as $table) {
            print Color::success('Table ' . $table . ' was dropped') . PHP_EOL;
        }

        if ($tableName === '@') {
            self::resetLog($options);
            print Color::info('The migrations log was reset') . PHP_EOL;
        }
    }

    /**
     * Executes creation of Migrations Log Table
     *
     * @param string $table Name of the log table
     */
    public static function createLogTable(string $table = self::MIGRATION_LOG_TABLE): void
    {
        /** @var AdapterInterface $storage */
        $storage = self::$storage;
        $storage->createTable($table, '', [
            'columns' => [
                new Column('version', [
                    'type'    => Column::TYPE_VARCHAR,
                    // 191 * 4 bytes (utf8mb4) fits the 767/1000-byte key limits of older InnoDB and MyISAM
                    'size'    => 191,
                    'notNull' => true,
                    'first'   => true,
                    'primary' => true,
                ]),
                new Column('start_time', [
                    'type'    => Column::TYPE_TIMESTAMP,
                    'notNull' => true,
                    'default' => 'CURRENT_TIMESTAMP',
                ]),
                new Column('end_time', [
                    'type'    => Column::TYPE_TIMESTAMP,
                    'notNull' => true,
                    'default' => 'CURRENT_TIMESTAMP',
                ]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['version'], Index::TYPE_PRIMARY),
            ],
        ]);
    }

    /**
     * Prints the SQL of the schema at a version (the newest when no version is
     * given), from the migration files: the tables, then the indexes, then the
     * foreign keys. The database does not change.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function export(array $options): void
    {
        // Many actions in one process: each one starts with the default state (D4.3)
        self::resetState();

        $config = $options['config'] ?? null;
        if (!$config instanceof Config) {
            throw new ConfigMustBeInstance();
        }

        if ($config->adapter === null) {
            throw new DatabaseAdapterNotSet();
        }

        VersionCollection::setType(
            empty($options['tsBased']) ? VersionCollection::TYPE_INCREMENTAL : VersionCollection::TYPE_TIMESTAMPED
        );

        $dirs     = self::uniqueDirs((array) ($options['migrationsDir'] ?? []));
        $versions = [];
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                throw new MigrationsDirNotFound();
            }

            foreach (ModelMigration::scanForVersions($dir) as $item) {
                $item->setPath(rtrim($dir, '\\/'));
                $versions[] = $item;
            }
        }

        self::checkVersions($versions);

        if ($versions === []) {
            return;
        }

        $finalVersion = empty($options['version'])
            ? VersionCollection::maximum($versions)
            : VersionCollection::createItem((string) $options['version']);
        if ($finalVersion === null) {
            return;
        }

        $tableName    = (string) ($options['tableName'] ?? '@');
        $filter       = $tableName === '@' ? null : self::tableNames($tableName);

        ModelMigration::setup($config);
        ModelMigration::setMigrationsDirs($dirs);
        $adapter = ModelMigration::getAdapter();

        // The tables of all the folders: one definition for each table, the newest
        $tables = [];
        foreach ($versions as $version) {
            if (VersionCollection::compare($version, $finalVersion) > 0) {
                continue;
            }

            $folder = $version->getPath() . DIRECTORY_SEPARATOR . $version->getVersion();
            foreach (new DirectoryIterator($folder) as $file) {
                if ($file->isFile() && strcasecmp($file->getExtension(), 'php') === 0) {
                    $tables[$file->getBasename('.php')] = true;
                }
            }
        }

        $tables = array_keys($tables);
        sort($tables);

        $sql = ['tables' => [], 'indexes' => [], 'partitions' => [], 'references' => []];
        foreach ($tables as $table) {
            if ($filter !== null && !in_array($table, $filter, true)) {
                continue;
            }

            $definition = ModelMigration::getTableDefinition($finalVersion, $table);
            if ($definition === null) {
                continue;
            }

            // No schema: the SQL can run on a database with another name
            foreach ($adapter->getCreateTableSql($table, '', $definition) as $part => $statements) {
                $sql[$part] = array_merge($sql[$part], $statements);
            }
        }

        foreach ($sql as $statements) {
            foreach ($statements as $statement) {
                print $statement . ';' . PHP_EOL . PHP_EOL;
            }
        }
    }

    /**
     * Generate migrations
     *
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function generate(array $options): void
    {
        // Many actions in one process: each one starts with the default state (D4.3)
        self::resetState();

        self::checkGenerateOptions($options);

        $helper      = new Helper();
        $optionStack = new OptionStack($options);
        $listTables  = new ListTablesDb();

        $optionStack->offsetSetDefault('version');
        $optionStack->offsetSetDefault('descr');
        $optionStack->offsetSetDefault('noAutoIncrement');
        $optionStack->offsetSetDefault('dry', false);
        $optionStack->offsetSetDefault('verbose', false);
        $optionStack->offsetSetDefault('skip-ref-schema', false);

        // Migrations directory
        $migrationsDirs = $optionStack->offsetGet('migrationsDir');
        $migrationsDir  = $helper->getMigrationsDir($migrationsDirs);

        $versionItem = $optionStack->getVersionNameGeneratingMigration();
        $dry         = $optionStack->offsetGet('dry');
        $verbose     = $optionStack->offsetGet('verbose');
        $force       = $optionStack->offsetGet('force');

        // A dry run writes no files, also no data files
        $exportData   = null;
        $exportTables = [];
        if (!$dry) {
            $exportData   = $optionStack->offsetGet('exportData') ?: null;
            $exportTables = $optionStack->offsetGet('exportDataFromTables') ?: [];
        }

        // The checks of the version folder. The folder is made only when a file is written.
        $migrationPath = $helper->getMigrationsPath($versionItem, $migrationsDir, true, $force);

        // With data, always a new version. The export of the data writes into the folder.
        $compare = $exportData === null && $exportTables === [];
        if (!$compare && !$dry && !is_dir($migrationPath)) {
            mkdir($migrationPath);
        }

        // Try to connect to the DB
        if ($optionStack->offsetGet('config')->adapter === null) {
            throw new DatabaseAdapterNotSet();
        }

        // A dry run also shows the SQL
        ModelMigration::setup($optionStack->offsetGet('config'), $dry || $verbose);
        ModelMigration::setSkipAutoIncrement((bool) $optionStack->offsetGet('noAutoIncrement'));
        ModelMigration::setNamespace((string) $optionStack->offsetGet('namespace'));
        ModelMigration::setMigrationPath($migrationsDir);

        if ($optionStack->offsetGet('tableName') !== '@') {
            $prefix = $optionStack->getPrefixOption($optionStack->offsetGet('tableName'));
            if (!empty($prefix)) {
                $optionStack->offsetSet('tableName', $listTables->listTablesForPrefix($prefix));
            }

            if ($optionStack->offsetGet('tableName') === '') {
                // As before: an empty version folder
                if (!$dry && !is_dir($migrationPath)) {
                    mkdir($migrationPath);
                }

                print Color::info('No one table is created. You should create tables first.') . PHP_EOL;
                return;
            }
        }

        $generateTables = static function () use (
            $optionStack,
            $versionItem,
            $exportData,
            $exportTables,
            $options
        ): array {
            if ($optionStack->offsetGet('tableName') === '@') {
                return ModelMigration::generateAll(
                    $versionItem,
                    $exportData,
                    $exportTables,
                    $optionStack->offsetGet('skip-ref-schema'),
                    [self::getLogTable($options)]
                );
            }

            $migrations = [];
            foreach (self::tableNames($optionStack->offsetGet('tableName')) as $table) {
                $migrations[$table] = ModelMigration::generate(
                    $versionItem,
                    $table,
                    $exportData,
                    $exportTables,
                    $optionStack->offsetGet('skip-ref-schema')
                );
            }

            return $migrations;
        };

        // The data of all the tables is from one moment (#345)
        $migrations = $compare
            ? $generateTables()
            : DialectFactory::create((string) $optionStack->offsetGet('config')->adapter)
                ->readSnapshot(ModelMigration::getAdapter(), $generateTables);

        $dirs = is_array($migrationsDirs) ? $migrationsDirs : [$migrationsDirs];
        if ($compare && $migrations !== [] && self::isUnchanged($migrations, $dirs)) {
            if (self::isConsole()) {
                print Color::info('Nothing to generate: no table changed since the last version') . PHP_EOL;
            }

            return;
        }

        $wasMigrated = false;
        if (!$dry) {
            if (!is_dir($migrationPath)) {
                mkdir($migrationPath);
            }

            foreach ($migrations as $tableName => $migration) {
                $tableFile   = $migrationPath . DIRECTORY_SEPARATOR . $tableName . '.php';
                $wasMigrated = file_put_contents($tableFile, $migration) || $wasMigrated;
            }
        }

        if (self::isConsole()) {
            if ($wasMigrated) {
                print Color::success(
                    self::VERSION . $versionItem->getVersion() . ' was successfully generated'
                ) . PHP_EOL;
            } elseif (!$dry) {
                print Color::info('Nothing to generate. You should create tables first.') . PHP_EOL;
            }
        }
    }

    /**
     * Scan $storage for all completed versions
     */
    public static function getCompletedVersions(array $options): array
    {
        self::connectionSetup($options);

        if (self::usesDatabaseLog($options)) {
            /** @var AdapterInterface $storage */
            $storage           = self::$storage;
            $query             = 'SELECT version FROM '
                . $storage->getConnection()->quoteIdentifier(self::getLogTable($options))
                . ' ORDER BY version DESC';
            $completedVersions = $storage->fetchAll($query);
            $completedVersions = array_column($completedVersions, 'version');
        } else {
            $completedVersions = file(self::$storage, FILE_IGNORE_NEW_LINES);
        }

        return array_flip($completedVersions);
    }

    /**
     * Get latest completed migration version
     *
     * @return IncrementalItem|TimestampedItem
     */
    public static function getCurrentVersion(array $options): IncrementalItem|TimestampedItem
    {
        self::connectionSetup($options);

        if (self::usesDatabaseLog($options)) {
            // SQL ORDER BY compares versions as strings (1.0.9 > 1.0.10), so pick the maximum in PHP
            $versions = array_map('strval', array_keys(self::getCompletedVersions($options)));
            if ($versions === []) {
                return VersionCollection::createItem();
            }

            sort($versions, SORT_NATURAL);

            return VersionCollection::createItem(array_pop($versions));
        }

        // Get and clean migration
        $version = file_exists(self::$storage) ? file_get_contents(self::$storage) : null;
        $version = $version ? trim($version) : null;

        if ($version !== null) {
            $version = preg_split(
                '/\r\n|\r|\n/',
                $version,
                -1,
                PREG_SPLIT_NO_EMPTY
            );
            natsort($version);
            $version = array_pop($version);
        }

        return VersionCollection::createItem($version);
    }

    /**
     * Copy the versions of the file log into the empty log table of the
     * database, one time. The file log does not change.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws Throwable
     */
    public static function importLog(array $options): void
    {
        // Many actions in one process: each one starts with the default state (D4.3)
        self::resetState();

        if (!($options['config'] ?? null) instanceof Config) {
            throw new ConfigMustBeInstance();
        }

        // The database log of this config, on the connection of the action (decision D4.4)
        $options['migrationsInDb'] = true;
        ModelMigration::setup($options['config']);

        self::connectionSetup($options);

        $table = self::getLogTable($options);
        if (self::getCompletedVersions($options) !== []) {
            throw new LogTableNotEmpty($table);
        }

        if (!self::hasOtherTables($options)) {
            throw new LogImportNoTables($table);
        }

        $file     = self::logFilePath($options);
        $versions = self::fileLogVersions($options);
        if ($versions === []) {
            throw new FileLogEmpty($file);
        }

        /** @var AdapterInterface $storage */
        $storage = self::$storage;
        $sql     = 'INSERT INTO ' . $storage->getConnection()->quoteIdentifier($table) . ' (version) VALUES (?)';
        $storage->begin();
        try {
            foreach ($versions as $version) {
                $storage->execute($sql, [$version]);
            }
        } catch (Throwable $exception) {
            try {
                $storage->rollback();
            } catch (Throwable) {
                // The database can end the transaction by itself: the caller gets the first error (#350)
            }

            throw $exception;
        }

        $storage->commit();

        print Color::success(
            'Imported ' . count($versions) . (count($versions) === 1 ? ' version' : ' versions')
            . " from '" . $file . "' into '" . $table . "'. "
            . 'The file did not change: delete it when the database log works.'
        ) . PHP_EOL;
    }

    /**
     * Check if the script is running on Console mode
     *
     * @return bool
     */
    public static function isConsole(): bool
    {
        return PHP_SAPI === 'cli';
    }

    /**
     * List migrations along with statuses
     *
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function listAll(array $options): void
    {
        // Many actions in one process: each one starts with the default state (D4.3)
        self::resetState();

        // Define versioning type to be used
        if (true === ($options['tsBased'] ?? false)) {
            VersionCollection::setType(VersionCollection::TYPE_TIMESTAMPED);
        } else {
            VersionCollection::setType(VersionCollection::TYPE_INCREMENTAL);
        }

        $config = $options['config'] ?? null;
        if (!$config instanceof Config) {
            throw new ConfigMustBeInstance();
        }

        // Init ModelMigration
        if ($config->adapter === null) {
            throw new DatabaseAdapterNotSet();
        }

        $versionItems      = [];
        // The folders as a list or as a text, as in run
        $migrationsDirList = (array) ($options['migrationsDir'] ?? []);
        foreach ($migrationsDirList as $migrationsDir) {
            $migrationsDir = rtrim($migrationsDir, '/');
            if (!file_exists($migrationsDir)) {
                throw new MigrationsDirNotFound();
            }
            $versionItem = ModelMigration::scanForVersions($migrationsDir);

            if (!isset($versionItem[0])) {
                print Color::info('Migrations were not found at ' . $migrationsDir);
                continue;
            }
            $versionItems = array_merge($versionItems, $versionItem);
        }

        // The list continues after a folder with no versions
        if ($versionItems === []) {
            return;
        }

        ModelMigration::setup($config);

        self::connectionSetup($options);

        $completedVersions = self::getCompletedVersions($options);
        self::checkFileLog($options, $completedVersions);
        $versionItems      = VersionCollection::sortDesc($versionItems);

        $versionColumnWidth = 27;
        foreach ($versionItems as $versionItem) {
            $versionItemLength = strlen($versionItem->__toString());
            if ($versionItemLength > ($versionColumnWidth - 2)) {
                $versionColumnWidth = $versionItemLength + 2;
            }
        }

        $format = "│ %-" . ($versionColumnWidth - 2) . "s │ %12s │";

        $report = [];
        foreach ($versionItems as $versionItem) {
            $versionNumber = $versionItem->getVersion();
            $report[]      = sprintf($format, $versionNumber, isset($completedVersions[$versionNumber]) ? 'Y' : 'N');
        }

        $header   = sprintf($format, 'Version', 'Was applied');
        $report[] = '├' . str_repeat('─', $versionColumnWidth) . '┼' . str_repeat('─', 14) . '┤';
        $report[] = $header;

        $report = array_reverse($report);

        echo '┌' . str_repeat('─', $versionColumnWidth) . '┬' . str_repeat('─', 14) . '┐' . PHP_EOL;
        echo join(PHP_EOL, $report) . PHP_EOL;
        echo '└' . str_repeat('─', $versionColumnWidth) . '┴' . str_repeat('─', 14) . '┘' . PHP_EOL . PHP_EOL;
    }

    /**
     * Remove migration version from log
     *
     * @param array  $options Applications options
     * @param string $version Migration version to remove
     */
    public static function removeCurrentVersion(array $options, string $version): void
    {
        self::connectionSetup($options);

        if (self::usesDatabaseLog($options)) {
            /** @var AdapterInterface $storage */
            $storage = self::$storage;
            $storage->execute(
                'DELETE FROM '
                . $storage->getConnection()->quoteIdentifier(self::getLogTable($options))
                . ' WHERE version = ?',
                [$version]
            );
        } else {
            $currentVersions = self::getCompletedVersions($options);
            unset($currentVersions[$version]);
            $currentVersions = array_keys($currentVersions);
            sort($currentVersions, SORT_NATURAL);
            file_put_contents(self::$storage, implode("\n", $currentVersions));
        }
    }

    /**
     * In case we need to renew our DB connection or file
     */
    public static function resetStorage(): void
    {
        self::$storage = null;
    }

    /**
     * Run migrations
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws Exception
     */
    public static function run(array $options): void
    {
        // Many actions in one process: each one starts with the default state (D4.3)
        self::resetState();

        $optionStack = new OptionStack($options);

        $optionStack->offsetSetDefault('verbose', false);
        $optionStack->offsetSetDefault('skip-foreign-checks', false);
        $optionStack->offsetSetDefault('skip-transaction', false);
        $optionStack->offsetSetDefault('truncate', false);

        // Define versioning type to be used
        if (!empty($options['tsBased']) || $optionStack->offsetGet('tsBased')) {
            VersionCollection::setType(VersionCollection::TYPE_TIMESTAMPED);
        } else {
            VersionCollection::setType(VersionCollection::TYPE_INCREMENTAL);
        }

        if (!$optionStack->offsetGet('config') instanceof Config) {
            throw new ConfigMustBeInstance();
        }

        // Init ModelMigration
        if ($optionStack->offsetGet('config')->adapter === null) {
            throw new DatabaseAdapterNotSet();
        }

        // A wrong value stops the run before the connection, also with skip-lock. Null is no value, as in the
        // config. A text such as 'false' is not false (#348).
        $lockWait = Config::lockWaitSeconds($options['lock-wait'] ?? 0);
        $skipLock = $options['skip-lock'] ?? false;
        if (!is_bool($skipLock)) {
            throw new BoolOptionNotValid('skip-lock', var_export($skipLock, true));
        }

        // One connection for the migration and the log (decision D4.4)
        ModelMigration::setup($optionStack->offsetGet('config'), $optionStack->offsetGet('verbose'));

        $lock = $skipLock ? null : self::takeRunLock($optionStack, $lockWait);
        try {
            self::migrateVersions($optionStack, $options);
        } finally {
            $lock?->release();
        }
    }

    /**
     * Runs the tables of a version, then writes the version in the log. When the DDL of the
     * database can be a part of a transaction and the option skip-transaction is off, the
     * version is one transaction: a version that fails leaves no change, and the first error
     * goes to the caller (#350). With no transaction, a version that fails prints how to finish
     * it. The foreign key checks go off around the whole version, outside the transaction.
     * SQL of a method that ends the version transaction (a COMMIT, a ROLLBACK) stops the version.
     *
     * @param callable(): void $tables The migrate() calls of the tables of the version
     *
     * @throws Throwable
     */
    private static function applyVersion(
        OptionStack $optionStack,
        int $direction,
        string $version,
        string $startTime,
        callable $tables
    ): void {
        $options     = $optionStack->getOptions();
        $adapter     = ModelMigration::getAdapter();
        $dialect     = DialectFactory::create((string) $optionStack->offsetGet('config')->adapter);
        $transaction = $dialect->hasTransactionalDdl() && !$optionStack->offsetGet('skip-transaction');
        $log         = static function () use ($options, $direction, $version, $startTime): void {
            if (ModelMigration::DIRECTION_FORWARD === $direction) {
                self::addCurrentVersion($options, $version, $startTime);
            } else {
                self::removeCurrentVersion($options, $version);
            }
        };

        $work = static function () use ($adapter, $direction, $log, $options, $tables, $transaction, $version): void {
            if (!$transaction) {
                try {
                    $tables();
                    $log();
                } catch (Throwable $exception) {
                    print Color::error(
                        ModelMigration::DIRECTION_FORWARD === $direction
                            ? self::VERSION . $version . ' stopped with no transaction: the tables before the error'
                                . ' are changed, and the version is not in the log. Correct the error and run again.'
                                . ' If the version loads data, run again with --truncate.'
                            : 'The rollback of version ' . $version . ' stopped with no transaction: the tables'
                                . ' before the error are changed, and the version is still in the log. Correct the'
                                . ' error and run again.'
                    );

                    throw $exception;
                }

                return;
            }

            $connection  = $adapter->getConnection();
            $databaseLog = self::usesDatabaseLog($options);
            $connection->begin();
            $connection->setTransactionFloor(1);
            try {
                $tables();
                if (!$connection->inTransaction()) {
                    throw new TransactionEndedBySql();
                }

                if ($connection->getTransactionLevel() !== 1) {
                    throw new TransactionLeftOpen($version);
                }

                if ($databaseLog) {
                    $log();
                }

                $connection->setTransactionFloor(0);
                $connection->commit();
            } catch (Throwable $exception) {
                try {
                    $connection->rollbackAll();
                } catch (Throwable) {
                    // The first error is the error that the caller gets
                }

                throw $exception;
            }

            // The file log is not a part of the transaction: its line comes after the commit
            if (!$databaseLog) {
                $log();
            }
        };

        if ($optionStack->offsetGet('skip-foreign-checks')) {
            $dialect->withoutForeignKeyChecks($adapter, $work);
        } else {
            $work();
        }
    }

    /**
     * Stop before any change when the database log is empty, the file log has
     * versions, and the database has tables: the file can be the log of this
     * database (#59)
     *
     * @throws RuntimeException
     */
    private static function checkFileLog(array $options, array $completedVersions): void
    {
        if (!self::usesDatabaseLog($options) || $completedVersions !== []) {
            return;
        }

        $versions = self::fileLogVersions($options);
        if ($versions === [] || !self::hasOtherTables($options)) {
            return;
        }

        throw new LogTableEmptyNextToFileLog(
            self::getLogTable($options),
            self::logFilePath($options),
            count($versions)
        );
    }

    /**
     * The checks of the options of generate, before it writes a file
     *
     * @throws InvalidArgumentException
     */
    private static function checkGenerateOptions(array $options): void
    {
        if (!($options['config'] ?? null) instanceof Config) {
            throw new ConfigMustBeInstance();
        }

        // A description is a part of a timestamped version only (decision D5.1)
        $descr = (string) ($options['descr'] ?? '');
        if ($descr !== '' && empty($options['tsBased'])) {
            throw new DescrNeedsTsBased();
        }

        if ($descr !== '' && preg_match('/^[a-z0-9]+(?:_[a-z0-9]+)*$/', $descr) !== 1) {
            throw new DescrNotValid($descr);
        }

        // A text such as 'no' is not false
        foreach (['dry', 'verbose'] as $option) {
            if (array_key_exists($option, $options) && !is_bool($options[$option])) {
                throw new BoolOptionNotValid($option, var_export($options[$option], true));
            }
        }

        // An empty value is no value, as in generate
        $exportData = $options['exportData'] ?? null;
        if (!empty($exportData) && !in_array($exportData, ['always', 'oncreate'], true)) {
            throw new ExportDataNotValid(var_export($exportData, true));
        }
    }

    /**
     * Stop before a version runs when a version folder is the same version as
     * the start of a run: run cannot apply it (#383)
     *
     * @param ItemInterface[] $versionItems
     *
     * @throws RuntimeException
     */
    private static function checkStartVersion(array $versionItems): void
    {
        $start = VersionCollection::createItem();
        foreach ($versionItems as $versionItem) {
            if (VersionCollection::compare($versionItem, $start) === 0) {
                throw new VersionIsStartOfRun(
                    $versionItem->getVersion(),
                    $versionItem->getPath(),
                    (string) $start
                );
            }
        }
    }

    /**
     * Stop before any change when two versions are the same version, or when
     * two versions have the same old class names (for example 1.0.10 and
     * 1.1.0, which have the same stamp)
     *
     * @param ItemInterface[] $versions
     * @param array           $completedVersions The versions in the log, as keys
     *
     * @throws RuntimeException
     */
    private static function checkVersions(array $versions, array $completedVersions = []): void
    {
        // One order for the message: equal versions by the folder and the name
        usort(
            $versions,
            static fn (ItemInterface $first, ItemInterface $second): int =>
                VersionCollection::compare($first, $second)
                ?: strcmp(
                    $first->getPath() . '/' . $first->getVersion(),
                    $second->getPath() . '/' . $second->getVersion()
                )
        );

        $groups = [];
        foreach ($versions as $version) {
            $groups[Stamp::of($version)][] = $version;
        }

        foreach ($groups as $group) {
            $count = count($group);
            for ($index = 0; $index < $count; $index++) {
                for ($other = $index + 1; $other < $count; $other++) {
                    $first  = $group[$index];
                    $second = $group[$other];
                    if (VersionCollection::compare($first, $second) === 0) {
                        throw new EqualVersions(
                            $first->getVersion(),
                            $first->getPath(),
                            $second->getVersion(),
                            $second->getPath()
                        );
                    }

                    if ($first instanceof IncrementalItem && $second instanceof IncrementalItem) {
                        // When only one of the two is in the log, the old order hid the other one
                        $firstLogged  = isset($completedVersions[$first->getVersion()]);
                        $secondLogged = isset($completedVersions[$second->getVersion()]);
                        $hidden       = match (true) {
                            $firstLogged && !$secondLogged => $second,
                            !$firstLogged && $secondLogged => $first,
                            default                        => null,
                        };

                        // Two old files (a named class) have the same class name. A hidden
                        // old version would run now, and its morph() can take the tables back.
                        if (
                            !(self::hasClassFile($first) && self::hasClassFile($second))
                            && !($hidden !== null && self::hasClassFile($hidden))
                        ) {
                            continue;
                        }

                        throw new VersionClassNamesCollide(
                            $first->getVersion(),
                            $first->getPath(),
                            $second->getVersion(),
                            $second->getPath(),
                            $hidden?->getVersion() ?? ''
                        );
                    }
                }
            }
        }
    }

    /**
     * The logged versions that have a folder. A logged version with no folder
     * (for example a version of another branch) gives a warning (decision D6.1)
     *
     * @param ItemInterface[] $versionItems
     */
    private static function completedWithFolder(array $completedVersions, array $versionItems): array
    {
        $folders = [];
        foreach ($versionItems as $versionItem) {
            $folders[(string) $versionItem] = true;
        }

        foreach (array_keys(array_diff_key($completedVersions, $folders)) as $version) {
            print Color::error(
                self::VERSION . $version . ' is in the log, but it has no folder: run does not start from it',
                'Warning: '
            );
        }

        return array_intersect_key($completedVersions, $folders);
    }

    /**
     * Initialize migrations log storage
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    private static function connectionSetup(array $options): void
    {
        if (self::$storage) {
            return;
        }

        if (self::usesDatabaseLog($options)) {
            $config = $options['config'] ?? null;
            if (!$config instanceof Config) {
                throw new ConfigMustBeInstance();
            }

            if ($config->adapter === null) {
                throw new DatabaseAdapterNotSet();
            }

            // The connection of the migration, when the action has one (decision D4.4)
            self::$storage = ModelMigration::getAdapterFor($config)
                ?? AdapterFactory::create(Connection::fromConfig($config));

            $logTable = self::getLogTable($options);
            if (!self::$storage->tableExists($logTable)) {
                self::createLogTable($logTable);
            }
        } else {
            $logPath = (string) ($options['log-path'] ?? '');
            $file    = self::logFilePath($options);
            $path    = dirname($file);

            if (!is_dir($path) && !is_writable(dirname($path))) {
                throw new CannotWriteDirectory($path);
            }

            // A file .phalcon is a file of the user: do not delete it (decision D6.5)
            if ($logPath === '' && is_file($path)) {
                throw new LogFolderIsFile($path);
            }

            if (!is_dir($path)) {
                if (!mkdir($path) && !is_dir($path)) {
                    throw new DirectoryNotCreated($path);
                }
                chmod($path, 0775);
            }

            self::$storage = $file;

            if (!file_exists(self::$storage)) {
                if (!is_writable($path)) {
                    throw new CannotWriteFile((string) self::$storage);
                }

                touch(self::$storage);
            }
        }
    }

    /**
     * The versions of the file log: each line trimmed, with no empty line and
     * no version two times, in the order of the file
     */
    private static function fileLogVersions(array $options): array
    {
        $file = self::logFilePath($options);
        if (!is_file($file)) {
            return [];
        }

        $versions = [];
        foreach ((array) preg_split('/\r\n|\r|\n/', (string) file_get_contents($file)) as $line) {
            $line = trim((string) $line);
            if ($line !== '') {
                $versions[$line] = $line;
            }
        }

        return array_values($versions);
    }

    /**
     * Name of the log table: the "log-table" option, or the default name
     */
    private static function getLogTable(array $options): string
    {
        $logTable = (string) ($options['log-table'] ?? '');

        return $logTable !== '' ? $logTable : self::MIGRATION_LOG_TABLE;
    }

    /**
     * A migration file of the version is in the old format (a named class)
     */
    private static function hasClassFile(ItemInterface $version): bool
    {
        $folder = $version->getPath() . DIRECTORY_SEPARATOR . $version->getVersion();
        if (!is_dir($folder)) {
            return false;
        }

        foreach (new DirectoryIterator($folder) as $file) {
            if (
                $file->isFile()
                && strcasecmp($file->getExtension(), 'php') === 0
                && ModelMigration::isClassFile($file->getPathname())
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The database of the log has a table that is not the log table and not
     * an internal table of the database (SQLite: sqlite_sequence)
     */
    private static function hasOtherTables(array $options): bool
    {
        /** @var AdapterInterface $storage */
        $storage  = self::$storage;
        $schema   = ModelMigration::resolveDbSchema($options['config']) ?? '';
        foreach ($storage->listTables($schema) as $table) {
            // listTables() leaves out the internal tables of the database
            if (!self::isLogTable((string) $table, $options)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The table is the log table of the options
     */
    private static function isLogTable(string $table, array $options): bool
    {
        return ModelMigration::isSameTable($options['config'], $table, self::getLogTable($options), self::$storage);
    }

    /**
     * The new migration of each table is the same as the newest migration
     * file of that table, in all the migrations folders
     */
    private static function isUnchanged(array $migrations, array $migrationsDirs): bool
    {
        $versions = [];
        foreach ($migrationsDirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }

            foreach (ModelMigration::scanForVersions($dir) as $item) {
                $item->setPath(rtrim($dir, '\\/'));
                $versions[] = $item;
            }
        }

        $versions = VersionCollection::sortDesc($versions);
        foreach ($migrations as $table => $migration) {
            $newest = null;
            foreach ($versions as $version) {
                $file = $version->getPath() . DIRECTORY_SEPARATOR . $version->getVersion()
                    . DIRECTORY_SEPARATOR . $table . '.php';
                if (is_file($file)) {
                    $newest = $file;
                    break;
                }
            }

            if ($newest === null) {
                return false;
            }

            $current = self::normalizeMigration((string) file_get_contents($newest));
            if ($current !== self::normalizeMigration($migration)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The path of the file log: the "log-path" option, else the file
     * migration-version in the .phalcon folder of the project
     */
    private static function logFilePath(array $options): string
    {
        $logPath = (string) ($options['log-path'] ?? '');
        if ($logPath !== '') {
            return $logPath;
        }

        if (!empty($options['directory'])) {
            $path = (string) $options['directory'];
        } elseif (defined('BASE_PATH')) {
            $path = (string) constant('BASE_PATH');
        } elseif (defined('APP_PATH')) {
            $path = dirname((string) constant('APP_PATH'));
        } else {
            $path = '';
        }

        return rtrim($path, '\\/') . '/.phalcon/migration-version';
    }

    /**
     * The versions of run(), under the run lock: from the read of the log to the last version
     *
     * @throws Exception
     */
    private static function migrateVersions(OptionStack $optionStack, array $options): void
    {
        $listTables        = new ListTablesIterator();
        $completedVersions = self::getCompletedVersions($optionStack->getOptions());
        self::checkFileLog($optionStack->getOptions(), $completedVersions);
        $versionItems      = [];
        $migrationsDirList = $optionStack->offsetGet('migrationsDir');
        if (is_array($migrationsDirList)) {
            foreach (self::uniqueDirs($migrationsDirList) as $migrationsDir) {
                $migrationsDir = rtrim($migrationsDir, '\\/');
                if (!file_exists($migrationsDir)) {
                    throw new MigrationsDirNotFound();
                }
                foreach (ModelMigration::scanForVersions($migrationsDir) as $items) {
                    $items->setPath($migrationsDir);
                    $versionItems[] = $items;
                }
            }
        } else {
            $migrationsDir = rtrim($migrationsDirList, '\\/');
            if (!file_exists($migrationsDir)) {
                throw new MigrationsDirNotFound();
            }

            foreach (ModelMigration::scanForVersions($migrationsDir) as $items) {
                $items->setPath($migrationsDir);
                $versionItems[] = $items;
            }
        }

        self::checkVersions($versionItems, $completedVersions);
        self::checkStartVersion($versionItems);

        $finalVersion = null;
        if (isset($options['version']) && $optionStack->offsetGet('version') !== null) {
            $finalVersion = VersionCollection::createItem($options['version']);
        }

        $optionStack->offsetSetOrDefault('tableName', $options['tableName'] ?? null, '@');

        if (empty($versionItems)) {
            $migrationsPath = is_array($migrationsDirList) ?
                join(PHP_EOL, $migrationsDirList) :
                $migrationsDirList;

            echo Color::error('Migrations were not found at:' . $migrationsPath, 'Warning: ');
            return;
        }

        // A logged version with no folder is not the start (decision D6.1)
        $completedVersions = self::completedWithFolder($completedVersions, $versionItems);
        $initialVersion    = self::startVersion($completedVersions, $versionItems);

        // Set default final version
        if ($finalVersion === null) {
            $finalVersion = VersionCollection::maximum($versionItems);
        }

        if ($finalVersion === null) {
            echo Color::info('No versions were found');
            return;
        }

        ModelMigration::setMigrationsDirs(array_values(array_unique(array_map(
            static fn (ItemInterface $item): string => $item->getPath(),
            $versionItems
        ))));
        ModelMigration::setLoggedVersions($completedVersions);
        ModelMigration::setTruncate((bool) $optionStack->offsetGet('truncate'));
        self::connectionSetup($optionStack->getOptions());

        /**
         * Everything is up-to-date. Each logged version has a folder, and two
         * folders are not one version (checkVersions()), so the same number is
         * the same set
         */
        if (
            VersionCollection::compare($initialVersion, $finalVersion) === 0 &&
            count($completedVersions) === count($versionItems)
        ) {
            print Color::info('Everything is up to date');
            return;
        }

        if (VersionCollection::compare($finalVersion, $initialVersion) < 0) {
            $direction = ModelMigration::DIRECTION_BACK;
        } else {
            $direction = ModelMigration::DIRECTION_FORWARD;
        }

        if (ModelMigration::DIRECTION_FORWARD === $direction) {
            // A forward run starts below all the versions, so each version that is not in the log runs (#383)
            $initialVersion = VersionCollection::createItem();
        } else {
            /**
             * If we migrate downs, we should go from the last migration
             * to revert some migrations which may have been missed.
             */
            $versionItemsTmp = VersionCollection::sortDesc(array_merge($versionItems, [$initialVersion]));
            $initialVersion  = $versionItemsTmp[0];
        }

        // Run migration
        $versionsBetween = VersionCollection::between($initialVersion, $finalVersion, $versionItems);
        $prefix          = $optionStack->getPrefixOption($optionStack->offsetGet('tableName'));

        /** @var IncrementalItem $versionItem */
        foreach ($versionsBetween as $versionItem) {
            if ($initialVersion->getVersion() === $versionItem->getVersion()) {
                $initialVersion->setPath($versionItem->getPath());
            }

            // If we are rolling back, we skip migrating when initialVersion is the same as current
            if (
                ModelMigration::DIRECTION_BACK === $direction
                && $initialVersion->getVersion() === $versionItem->getVersion()
            ) {
                continue;
            }

            if (
                ModelMigration::DIRECTION_FORWARD === $direction
                && isset($completedVersions[(string) $versionItem])
            ) {
                print Color::info(self::VERSION . (string) $versionItem . ' was already applied');
                continue;
            }

            if (
                ModelMigration::DIRECTION_BACK === $direction
                && !isset($completedVersions[(string) $initialVersion])
            ) {
                print Color::info(self::VERSION . (string) $initialVersion . ' was already rolled back');
                $initialVersion = $versionItem;
                continue;
            }

            // Directory depends on Forward or Back Migration
            if (ModelMigration::DIRECTION_BACK === $direction) {
                $migrationsDir     = $initialVersion->getPath();
                $directoryIterator = $migrationsDir . DIRECTORY_SEPARATOR . $initialVersion->getVersion();
            } else {
                $migrationsDir     = $versionItem->getPath();
                $directoryIterator = $migrationsDir . DIRECTORY_SEPARATOR . $versionItem->getVersion();
            }

            ModelMigration::setMigrationPath($migrationsDir);

            if (!is_dir($directoryIterator)) {
                continue;
            }

            $iterator = new DirectoryIterator($directoryIterator);
            if (
                ModelMigration::DIRECTION_BACK === $direction
                && $initialVersion->getVersion() === $finalVersion->getVersion()
            ) {
                break;
            }

            $migrationStartTime = date(self::DATE_FORMAT);

            $tableNames = self::versionTableNames($optionStack, $iterator, $prefix, $listTables);

            self::applyVersion(
                $optionStack,
                $direction,
                (string) (ModelMigration::DIRECTION_FORWARD === $direction ? $versionItem : $initialVersion),
                $migrationStartTime,
                static function () use ($tableNames, $initialVersion, $versionItem): void {
                    ModelMigration::migrateVersion($tableNames, $initialVersion, $versionItem);
                }
            );

            if (ModelMigration::DIRECTION_FORWARD === $direction) {
                print Color::success(self::VERSION . (string) $versionItem . ' was successfully migrated');
            } else {
                print Color::success(self::VERSION . (string) $initialVersion . ' was successfully rolled back');
            }

            $initialVersion = $versionItem;
        }
    }

    /**
     * The part of a migration that changes, but not with the structure: the
     * AUTO_INCREMENT value (MySQL). A file in the old format (a named class)
     * is not the same as a new file, so the first generate after it writes
     * one new version (#337)
     */
    private static function normalizeMigration(string $migration): string
    {
        return (string) preg_replace("/'AUTO_INCREMENT' => '[0-9]*'/", "'AUTO_INCREMENT' => ''", $migration);
    }

    /**
     * Removes all the versions from the log
     */
    private static function resetLog(array $options): void
    {
        self::connectionSetup($options);

        if (self::usesDatabaseLog($options)) {
            /** @var AdapterInterface $storage */
            $storage = self::$storage;
            $storage->execute(
                'DELETE FROM ' . $storage->getConnection()->quoteIdentifier(self::getLogTable($options))
            );
        } else {
            file_put_contents((string) self::$storage, '');
        }
    }

    /**
     * The default state of the log and of the model: many actions in one
     * process do not see the state of the actions before (decision D4.3)
     */
    private static function resetState(): void
    {
        self::resetStorage();
        ModelMigration::reset();
    }

    /**
     * The start of run: the highest logged version that has a folder
     * (decision D6.1)
     *
     * @param ItemInterface[] $versionItems
     */
    private static function startVersion(
        array $completedVersions,
        array $versionItems
    ): IncrementalItem|TimestampedItem {
        $logged = array_filter(
            $versionItems,
            static fn (ItemInterface $versionItem): bool => isset($completedVersions[(string) $versionItem])
        );

        return VersionCollection::createItem((string) VersionCollection::maximum($logged));
    }

    /**
     * The names of a list of table names: a space after a comma is not a part
     * of a name
     */
    private static function tableNames(string $tableName): array
    {
        return array_map('trim', explode(',', $tableName));
    }

    /**
     * The run lock of #348
     *
     * @throws RunLockTaken
     */
    private static function takeRunLock(OptionStack $optionStack, int $lockWait): RunLock
    {
        /** @var Config $config */
        $config = $optionStack->offsetGet('config');
        $lock   = new RunLock(
            ModelMigration::getAdapter()->getConnection(),
            $config,
            self::getLogTable($optionStack->getOptions())
        );
        if (!$lock->acquire($lockWait)) {
            throw new RunLockTaken((string) $config->dbname);
        }

        return $lock;
    }

    /**
     * The migrations folders, each one time: two names of one folder (for
     * example "m" and "m/.") have the same real path
     */
    private static function uniqueDirs(array $dirs): array
    {
        $unique = [];
        foreach ($dirs as $dir) {
            $key            = realpath((string) $dir) ?: (string) $dir;
            $unique[$key] ??= $dir;
        }

        return array_values($unique);
    }

    /**
     * The log is in the database, unless migrationsInDb is false: the
     * default in 6.0 (#59, #415)
     */
    private static function usesDatabaseLog(array $options): bool
    {
        return (bool) ($options['migrationsInDb'] ?? true);
    }

    /**
     * The tables of a version: the files of the folder of the version, in
     * the order of their names ("@"), else the tables of the option or of
     * the prefix
     *
     * @return string[]
     */
    private static function versionTableNames(
        OptionStack $optionStack,
        DirectoryIterator $iterator,
        string $prefix,
        ListTablesIterator $listTables
    ): array {
        if ($optionStack->offsetGet('tableName') === '@') {
            $migrationFiles = [];
            foreach ($iterator as $fileInfo) {
                if (!$fileInfo->isFile() || 0 !== strcasecmp($fileInfo->getExtension(), 'php')) {
                    continue;
                }

                $migrationFiles[] = $fileInfo->getBasename('.php');
            }

            sort($migrationFiles);

            return $migrationFiles;
        }

        if (!empty($prefix)) {
            $optionStack->offsetSet('tableName', $listTables->listTablesForPrefix($prefix, $iterator));
        }

        return self::tableNames($optionStack->offsetGet('tableName'));
    }
}
