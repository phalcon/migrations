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
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Db\DataFile;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\RunLock;
use Phalcon\Migrations\Db\TableNames;
use Phalcon\Migrations\Exception\BoolOptionNotValid;
use Phalcon\Migrations\Exception\CannotReadFile;
use Phalcon\Migrations\Exception\CannotWriteDirectory;
use Phalcon\Migrations\Exception\CannotWriteFile;
use Phalcon\Migrations\Exception\ConfigMustBeInstance;
use Phalcon\Migrations\Exception\DatabaseAdapterNotSet;
use Phalcon\Migrations\Exception\DatabaseTableNotFound;
use Phalcon\Migrations\Exception\DatabaseTableNotVisible;
use Phalcon\Migrations\Exception\DescrNeedsTsBased;
use Phalcon\Migrations\Exception\DescrNotValid;
use Phalcon\Migrations\Exception\DirectoryNotCreated;
use Phalcon\Migrations\Exception\EqualVersions;
use Phalcon\Migrations\Exception\ExportDataNotValid;
use Phalcon\Migrations\Exception\ExportTablesNotValid;
use Phalcon\Migrations\Exception\FileExtensionNotValid;
use Phalcon\Migrations\Exception\FileLogEmpty;
use Phalcon\Migrations\Exception\InvalidArgumentException;
use Phalcon\Migrations\Exception\LogFolderIsFile;
use Phalcon\Migrations\Exception\LogImportNoTables;
use Phalcon\Migrations\Exception\LogTableEmptyNextToFileLog;
use Phalcon\Migrations\Exception\LogTableNotEmpty;
use Phalcon\Migrations\Exception\MigrationsDirNotFound;
use Phalcon\Migrations\Exception\MissedVersionSharesTables;
use Phalcon\Migrations\Exception\RunLockTaken;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Exception\TableNameNotValid;
use Phalcon\Migrations\Exception\TableNotInMigrations;
use Phalcon\Migrations\Exception\TablePrefixNoMatch;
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
use Phalcon\Migrations\Version\RunPlan;
use Phalcon\Migrations\Version\Stamp;
use Phalcon\Migrations\Version\TimestampedItem;
use SplFileInfo;
use Stringable;
use Throwable;

use function array_column;
use function array_filter;
use function array_flip;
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
use function fclose;
use function file_exists;
use function file_get_contents;
use function fopen;
use function get_debug_type;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_dir;
use function is_file;
use function is_int;
use function is_link;
use function is_readable;
use function is_string;
use function is_writable;
use function iterator_to_array;
use function join;
use function mkdir;
use function preg_match;
use function preg_replace;
use function preg_split;
use function realpath;
use function rmdir;
use function rtrim;
use function sort;
use function sprintf;
use function str_repeat;
use function str_replace;
use function strcasecmp;
use function strcmp;
use function strlen;
use function touch;
use function trim;
use function unlink;
use function usort;
use function var_export;

use const DIRECTORY_SEPARATOR;
use const PHP_EOL;
use const PHP_SAPI;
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
            self::writeFileLog(array_keys($currentVersions));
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
        $config = self::startAction($options);
        self::checkTableName($options);

        // One connection for the tables and the log (decision D4.4)
        ModelMigration::setup($config);
        $database  = ModelMigration::getDatabase();
        $adapter   = $database->adapter;
        $schema    = (string) $database->schema;
        $tableName = (string) ($options['tableName'] ?? '@');
        $tables    = [...self::otherTables($database, $options)];
        if ($tableName !== '@') {
            $names = $database->tableNames(self::tableNames($tableName));
            foreach ($names->without($tables) as $name) {
                throw new DatabaseTableNotFound($name);
            }

            $tables = array_filter($tables, $names->contains(...));
        }

        $tables = array_values($tables);

        if (!empty($options['data-only'])) {
            $adapter->emptyTables($tables, $schema);
            foreach ($tables as $table) {
                print Color::success('The data of table ' . $table . ' was deleted') . PHP_EOL;
            }

            return;
        }

        if ($tableName === '@') {
            self::checkFileLogWrite($options);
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
        $config = self::startAction($options);
        self::checkTableName($options);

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

        $tableName = (string) ($options['tableName'] ?? '@');
        if ($versions === []) {
            // With no file, each name is a wrong name (#806)
            foreach ($tableName === '@' ? [] : self::tableNames($tableName) as $name) {
                throw new TableNotInMigrations($name);
            }

            return;
        }

        $finalVersion = empty($options['version'])
            ? VersionCollection::maximum($versions)
            : VersionCollection::createItem((string) $options['version']);
        if ($finalVersion === null) {
            return;
        }

        ModelMigration::setup($config);
        ModelMigration::setMigrationsDirs($dirs);
        $database = ModelMigration::getDatabase();
        // The names compare as the database compares them (#709)
        $filter   = $tableName === '@' ? null : $database->tableNames(self::tableNames($tableName));
        // A table of a later version is a correct name: the files of all the versions count (#806)
        foreach ($filter?->without(self::tablesOf($versions)) ?? [] as $name) {
            throw new TableNotInMigrations($name);
        }

        // The tables of all the folders: one definition for each table, the newest
        $tables = self::tablesOf(array_filter(
            $versions,
            static fn (ItemInterface $version): bool => VersionCollection::compare($version, $finalVersion) <= 0
        ));

        $sql = ['tables' => [], 'indexes' => [], 'partitions' => [], 'references' => []];
        foreach ($tables as $table) {
            if ($filter !== null && !$filter->contains($table)) {
                continue;
            }

            $definition = ModelMigration::getTableDefinition($finalVersion, $table);
            if ($definition === null) {
                continue;
            }

            // No schema: the SQL can run on a database with another name
            foreach ($database->adapter->getCreateTableSql($table, '', $definition) as $part => $statements) {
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
            // A space around a name is not a part of the name, as in a text (#735)
            $exportTables = array_map(
                static fn (mixed $table): string => trim((string) $table),
                $optionStack->offsetGet('exportDataFromTables') ?: []
            );
        }

        // The checks of the version folder. The folder is made only when a file is written.
        $migrationPath = $helper->getMigrationsPath($versionItem, $migrationsDir, true, $force);

        // With data, always a new version. The export of the data writes into the folder.
        $compare = $exportData === null && $exportTables === [];

        // Try to connect to the DB
        if ($optionStack->offsetGet('config')->adapter === null) {
            throw new DatabaseAdapterNotSet();
        }

        // A dry run also shows the SQL
        ModelMigration::setup($optionStack->offsetGet('config'), $dry || $verbose);
        $database = ModelMigration::getDatabase();
        ModelMigration::setSkipAutoIncrement((bool) $optionStack->offsetGet('noAutoIncrement'));
        ModelMigration::setNamespace((string) $optionStack->offsetGet('namespace'));
        ModelMigration::setMigrationPath($migrationsDir);

        // The scope as given: a prefix becomes the list of its tables in the database
        $scope     = (string) $optionStack->offsetGet('tableName');
        $tableList = $scope;
        $prefix    = '';
        if ($tableList !== '@') {
            $prefix = $optionStack->getPrefixOption($tableList);
            if ($prefix !== '') {
                $tableList = $listTables->listTablesForPrefix($prefix);
            }

            if ($tableList === '') {
                // As before: an empty version folder
                if (!$dry) {
                    self::makeFolder($migrationPath);
                }

                print Color::info('No one table is created. You should create tables first.') . PHP_EOL;
                return;
            }
        }

        $dirs    = is_array($migrationsDirs) ? $migrationsDirs : [$migrationsDirs];
        $dropped = self::droppedTables($dirs, $scope, $prefix, $options);

        $generateTables = static function () use (
            $optionStack,
            $versionItem,
            $exportData,
            $exportTables,
            $options,
            $dropped,
            $tableList,
            $database
        ): array {
            if ($tableList === '@') {
                return ModelMigration::generateAll(
                    $versionItem,
                    $exportData,
                    $exportTables,
                    $optionStack->offsetGet('skip-ref-schema'),
                    [self::getLogTable($options)]
                );
            }

            // A listed table that the database does not have gets only its drop file (#347). The
            // names compare as the database compares them. The file has the name of the database (#729).
            $inDatabase = $database->tableNames($database->adapter->listTables($database->schema ?? ''));
            $listed     = $database->tableNames(self::tableNames($tableList))->without($dropped)->namedAs($inDatabase);
            ModelMigration::checkFileNames($listed);

            // The database shows the columns of a view, but a view is not a table (#757)
            foreach ($listed->without([...$inDatabase]) as $table) {
                throw new DatabaseTableNotFound($table);
            }

            $migrations = [];
            foreach ($listed as $table) {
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

        $migrations = [];
        if ($compare) {
            $migrations = $generateTables() + self::dropMigrations($dropped, $versionItem);
            if ($migrations !== [] && self::isUnchanged($migrations, $dirs)) {
                if (self::isConsole()) {
                    print Color::info('Nothing to generate: no table changed since the last version') . PHP_EOL;
                }

                return;
            }
        }

        if (!$dry) {
            // The files go to a hidden folder first, and into the version folder only when no table and no
            // write stops generate: a stop changes no file of the version (#663, #753)
            $version     = $versionItem->getVersion();
            $writeFolder = rtrim($migrationsDir, '\\/') . DIRECTORY_SEPARATOR . '.generate-' . $version;
            if (!is_writable($migrationsDir)) {
                throw new CannotWriteDirectory($writeFolder);
            }

            // Of a generate that was killed
            self::removeFolder($writeFolder);
            try {
                $newFiles = $writeFolder . DIRECTORY_SEPARATOR . $version;
                if (file_exists($writeFolder) || !mkdir($newFiles, recursive: true)) {
                    throw new DirectoryNotCreated($writeFolder);
                }

                if (!$compare) {
                    // The data of all the tables is from one moment (#345)
                    ModelMigration::setMigrationPath($writeFolder);
                    $migrations = $database->dialect->readSnapshot($database->adapter, $generateTables)
                        + self::dropMigrations($dropped, $versionItem);
                }

                foreach ($migrations as $table => $migration) {
                    (new DataFile(self::tableFile($newFiles, $table)))->writeText($migration);
                }

                self::makeFolder($migrationPath);
                self::moveFiles($newFiles, $migrationPath, array_keys($migrations));
            } finally {
                ModelMigration::setMigrationPath($migrationsDir);
                self::removeFolder($writeFolder);
            }
        }

        if (self::isConsole()) {
            if (!$dry && $migrations !== []) {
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
            // The setup makes the file: with no file, the versions of the log are not known (#715)
            $file = (string) self::$storage;
            if (!file_exists($file)) {
                throw new CannotReadFile($file, 'No such file or directory');
            }

            $completedVersions = self::fileLogVersions($file);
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
        // SQL ORDER BY compares versions as strings (1.0.9 > 1.0.10), so pick the maximum in PHP
        $versions = array_map('strval', array_keys(self::getCompletedVersions($options)));
        sort($versions, SORT_NATURAL);

        return VersionCollection::createItem(array_pop($versions));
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
        $config = self::startAction($options);

        // The database log of this config, on the connection of the action (decision D4.4)
        $options['migrationsInDb'] = true;
        ModelMigration::setup($config);

        self::connectionSetup($options);

        $table = self::getLogTable($options);
        if (self::getCompletedVersions($options) !== []) {
            throw new LogTableNotEmpty($table);
        }

        if (count(self::otherTables(ModelMigration::getDatabase(), $options)) === 0) {
            throw new LogImportNoTables($table);
        }

        $file     = self::logFilePath($options);
        $versions = self::fileLogVersions($file);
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
        // Define versioning type to be used
        if (!empty($options['tsBased'])) {
            VersionCollection::setType(VersionCollection::TYPE_TIMESTAMPED);
        } else {
            VersionCollection::setType(VersionCollection::TYPE_INCREMENTAL);
        }

        $config = self::startAction($options);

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

        echo self::versionTable($versionItems, $completedVersions);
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
            self::writeFileLog(array_keys($currentVersions));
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
        $optionStack = new OptionStack($options);

        $optionStack->offsetSetDefault('verbose', false);
        $optionStack->offsetSetDefault('skip-foreign-checks', false);
        $optionStack->offsetSetDefault('skip-transaction', false);
        $optionStack->offsetSetDefault('truncate', false);

        // Define versioning type to be used
        if (!empty($options['tsBased'])) {
            VersionCollection::setType(VersionCollection::TYPE_TIMESTAMPED);
        } else {
            VersionCollection::setType(VersionCollection::TYPE_INCREMENTAL);
        }

        self::startAction($options);
        self::checkTableName($options);

        // A wrong value stops the run before the connection, also with skip-lock. Null is no value, as in the
        // config. A text such as 'false' is not false (#348).
        $lockWait = Config::lockWaitSeconds($options['lock-wait'] ?? 0);
        $skipLock = $options['skip-lock'] ?? false;
        if (!is_bool($skipLock)) {
            throw new BoolOptionNotValid('skip-lock', var_export($skipLock, true));
        }

        $dry = $options['dry'] ?? false;
        if (!is_bool($dry)) {
            throw new BoolOptionNotValid('dry', var_export($dry, true));
        }

        // One connection for the migration and the log (decision D4.4)
        ModelMigration::setup($optionStack->offsetGet('config'), $optionStack->offsetGet('verbose'));

        // A dry run changes nothing, so it takes no lock (#346)
        $lock = $skipLock || $dry ? null : self::takeRunLock($optionStack, $lockWait);
        try {
            self::migrateVersions($optionStack, $options);
        } finally {
            $lock?->release();
            // A dry run makes no log. Thus, its log storage does not stay (#346)
            if ($dry) {
                self::resetStorage();
            }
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
        $database    = ModelMigration::getDatabase();
        $adapter     = $database->adapter;
        $dialect     = $database->dialect;
        $transaction = $dialect->hasTransactionalDdl() && !$optionStack->offsetGet('skip-transaction');
        $log         = static function () use ($options, $direction, $version, $startTime): void {
            if (ModelMigration::DIRECTION_FORWARD === $direction) {
                self::addCurrentVersion($options, $version, $startTime);
            } else {
                self::removeCurrentVersion($options, $version);
            }
        };

        $work = $transaction
            ? static fn () => self::applyVersionInTransaction($adapter, $options, $version, $tables, $log)
            : static fn () => self::applyVersionWithNoTransaction($direction, $version, $tables, $log);

        if ($optionStack->offsetGet('skip-foreign-checks')) {
            $dialect->withoutForeignKeyChecks($adapter, $work);
        } else {
            $work();
        }
    }

    /**
     * Runs the tables of a version in one transaction: a version that fails leaves no change. The
     * database log is a part of the transaction, the file log comes after the commit.
     *
     * @param callable(): void $tables The migrate() calls of the tables of the version
     * @param callable(): void $log    Writes the version in the log, or removes it
     *
     * @throws Throwable
     */
    private static function applyVersionInTransaction(
        AdapterInterface $adapter,
        array $options,
        string $version,
        callable $tables,
        callable $log
    ): void {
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
            self::logTheChange($version, $log);
        }
    }

    /**
     * Runs the tables of a version with no transaction: a version that fails prints how to finish it.
     *
     * @param callable(): void $tables The migrate() calls of the tables of the version
     * @param callable(): void $log    Writes the version in the log, or removes it
     *
     * @throws Throwable
     */
    private static function applyVersionWithNoTransaction(
        int $direction,
        string $version,
        callable $tables,
        callable $log
    ): void {
        try {
            $tables();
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

        self::logTheChange($version, $log);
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

        $versions = self::fileLogVersions(self::logFilePath($options));
        if ($versions === [] || count(self::otherTables(ModelMigration::getDatabase(), $options)) === 0) {
            return;
        }

        throw new LogTableEmptyNextToFileLog(
            self::getLogTable($options),
            self::logFilePath($options),
            count($versions)
        );
    }

    /**
     * A file log that PHP cannot write stops the action before it changes the database (#741)
     *
     * @throws CannotWriteFile
     */
    private static function checkFileLogWrite(array $options): void
    {
        if (!self::usesDatabaseLog($options)) {
            self::connectionSetup($options);
            fclose(self::openFileLog());
        }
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

        self::checkTableName($options);

        $exportTables = ($options['exportDataFromTables'] ?? null) ?: [];
        if (!is_array($exportTables)) {
            throw new ExportTablesNotValid(get_debug_type($exportTables));
        }

        foreach ($exportTables as $table) {
            if (!self::isName($table)) {
                throw new ExportTablesNotValid('a list with ' . get_debug_type($table));
            }
        }
    }

    /**
     * The rows check of each rollback step of the plan, against the database as it is (#347): a
     * dry run stops as a run stops
     *
     * @throws RuntimeException
     */
    private static function checkRollbackSteps(
        OptionStack $optionStack,
        RunPlan $plan,
        string $prefix,
        ListTablesIterator $listTables
    ): void {
        foreach ($plan->steps() as $step) {
            if (RunPlan::ROLLBACK === $step['action']) {
                ModelMigration::checkRollbackDrops(
                    self::stepTableNames($optionStack, $step['version'], $prefix, $listTables),
                    $step['from'],
                    $step['to']
                );
            }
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
     * The option tableName is a text. True is not the table "1" (#737).
     *
     * @throws TableNameNotValid
     */
    private static function checkTableName(array $options): void
    {
        $tableName = $options['tableName'] ?? null;
        if (!self::isName($tableName)) {
            throw new TableNameNotValid(get_debug_type($tableName));
        }
    }

    /**
     * Each name of the option needs a migration file in one of the versions. With no file, the run
     * would change no table, but write the versions in the log (#731). A version with no file of
     * the table is correct: one folder can have the migrations of more than one database.
     *
     * @param ItemInterface[] $versionItems
     *
     * @throws TableNotInMigrations
     * @throws TablePrefixNoMatch
     */
    private static function checkTableNames(
        OptionStack $optionStack,
        array $versionItems,
        string $prefix,
        ListTablesIterator $listTables
    ): void {
        $tableName = (string) $optionStack->offsetGet('tableName');
        if ($tableName === '@') {
            return;
        }

        $missing = ModelMigration::getDatabase()->tableNames(self::tableNames($tableName));
        foreach ($versionItems as $versionItem) {
            $folder  = self::versionFolder($versionItem);
            $files   = array_filter(
                self::versionTableNames($optionStack, new DirectoryIterator($folder), $prefix, $listTables),
                static fn (string $name): bool => is_file(self::tableFile($folder, $name))
            );
            $missing = $missing->without($files);
            if (count($missing) === 0 || ($prefix !== '' && $files !== [])) {
                return;
            }
        }

        [$name] = iterator_to_array($missing);

        throw $prefix === '' ? new TableNotInMigrations($name) : new TablePrefixNoMatch();
    }

    /**
     * Two versions with the same stamp: stop when they are the same version, or when they have the
     * same old class names
     *
     * @param array $completedVersions The versions in the log, as keys
     *
     * @throws RuntimeException
     */
    private static function checkVersionPair(
        ItemInterface $first,
        ItemInterface $second,
        array $completedVersions
    ): void {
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
                return;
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

    /**
     * Stop before any change when two versions are the same version, or when
     * two versions have the same old class names (for example 1.0.10 and
     * 1.1.0, which have the same stamp). Also stop for a migration file that
     * does not run, because its extension is not in small letters (#761).
     *
     * @param ItemInterface[] $versions
     * @param array           $completedVersions The versions in the log, as keys
     *
     * @throws RuntimeException
     */
    private static function checkVersions(array $versions, array $completedVersions = []): void
    {
        foreach ($versions as $version) {
            foreach (new DirectoryIterator(self::versionFolder($version)) as $file) {
                if ($file->getExtension() !== 'php' && self::isPhpFile($file)) {
                    throw new FileExtensionNotValid($file->getPathname());
                }
            }
        }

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
                    self::checkVersionPair($group[$index], $group[$other], $completedVersions);
                }
            }
        }
    }

    /**
     * Initialize migrations log storage. With no create (a dry run), it makes no log table, no
     * log folder and no log file.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    private static function connectionSetup(array $options, bool $create = true): void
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
            self::$storage = (ModelMigration::getDatabaseFor($config) ?? Database::fromConfig($config))->adapter;

            $logTable = self::getLogTable($options);
            if ($create && !self::$storage->tableExists($logTable)) {
                self::createLogTable($logTable);
            }
        } else {
            $logPath = (string) ($options['log-path'] ?? '');
            $file    = self::logFilePath($options);
            $path    = dirname($file);

            if ($create && !is_dir($path) && !is_writable(dirname($path))) {
                throw new CannotWriteDirectory($path);
            }

            // A file .phalcon is a file of the user: do not delete it (decision D6.5)
            if ($logPath === '' && is_file($path)) {
                throw new LogFolderIsFile($path);
            }

            if ($create && !is_dir($path)) {
                if (!mkdir($path) && !is_dir($path)) {
                    throw new DirectoryNotCreated($path);
                }
                chmod($path, 0775);
            }

            self::$storage = $file;

            if ($create && !file_exists(self::$storage)) {
                if (!is_writable($path)) {
                    throw new CannotWriteFile((string) self::$storage);
                }

                touch(self::$storage);
            }
        }
    }

    /**
     * The drop files of the tables (#347), with one line for each table in the console
     *
     * @param string[] $tables
     *
     * @return array<string, string> The text of the drop file, by table
     */
    private static function dropMigrations(array $tables, ItemInterface $version): array
    {
        $migrations = [];
        foreach ($tables as $table) {
            $migrations[$table] = ModelMigration::generateDrop($table);
            if (self::isConsole()) {
                print Color::info(self::VERSION . $version->getVersion() . ' drops the table ' . $table) . PHP_EOL;
            }
        }

        return $migrations;
    }

    /**
     * The tables of the migrations in the scope of generate that the database does not have
     * (#347), in the order of their names. A table of the migrations is a table file of the
     * version folders whose newest file with a morph() defines the table at the highest version.
     * The scope is all the tables ("@"), the tables of the prefix, or the tables of the list. The
     * log table never gets a drop. With no table in the database other than the log table, there
     * is no drop: a database with no table is not a drop of all the tables. generate then stops
     * for a list (#782). A prefix with no table stops before this, and a prefix that only the log
     * table has gets no drop.
     * The database does not show a table on which the user has no right: generate stops for such
     * a table (#767).
     *
     * @param string[] $dirs
     *
     * @return string[]
     *
     * @throws RuntimeException
     */
    private static function droppedTables(array $dirs, string $scope, string $prefix, array $options): array
    {
        $database = ModelMigration::getDatabase();
        $logTable = self::getLogTable($options);

        $inDatabase = $database->tableNames($database->adapter->listTables($database->schema ?? ''));
        $existing   = array_values(array_filter($dirs, 'is_dir'));
        $versions   = self::scanVersions($existing);
        $highest    = VersionCollection::maximum($versions);
        $others     = $inDatabase->without([$logTable]);
        if ($highest === null || ($scope === '@' && count($others) === 0)) {
            return [];
        }

        ModelMigration::setMigrationsDirs($existing);
        $tables  = $database->tableNames(self::tablesOf($versions));
        $tables  = $prefix === '' ? $tables : $tables->startingWith($prefix);
        $listed  = $database->tableNames(self::tableNames($scope));
        $known   = $database->tableNames([...$inDatabase, $logTable]);
        $schema  = $database->schema ?? '';
        $dropped = [];
        foreach ($tables as $table) {
            if (
                ($scope === '@' || $prefix !== '' || $listed->contains($table))
                && !$known->contains($table)
                && ModelMigration::getTableDefinition($highest, $table) !== null
            ) {
                // Not for a visible view or sequence with the name of the table: tableExists() finds it
                if (
                    !$database->adapter->tableExists($table, $schema)
                    && $database->adapter->hidesColumns($schema, $table, 0)
                ) {
                    throw new DatabaseTableNotVisible($table);
                }

                $dropped[] = $table;
            }
        }

        return count($others) === 0 ? [] : $dropped;
    }

    /**
     * The versions in the log, as keys, for a dry run: the setup makes nothing, and a log table or
     * a log file that does not exist is an empty log
     */
    private static function dryCompletedVersions(array $options): array
    {
        self::connectionSetup($options, false);

        if (self::usesDatabaseLog($options)) {
            /** @var AdapterInterface $storage */
            $storage = self::$storage;
            $exists  = $storage->tableExists(self::getLogTable($options));
        } else {
            $exists = is_file((string) self::$storage);
        }

        return $exists ? self::getCompletedVersions($options) : [];
    }

    /**
     * The versions of the file log: each line trimmed, with no empty line and
     * no version two times, in the order of the file. A byte order mark, which an
     * editor can write, ends a line and is not a part of a version (#743).
     */
    private static function fileLogVersions(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }

        if (!is_readable($file)) {
            throw new CannotReadFile($file, 'Permission denied');
        }

        $versions = [];
        foreach ((array) preg_split('/\r\n|\r|\n|\xEF\xBB\xBF/', (string) file_get_contents($file)) as $line) {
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
        $folder = self::versionFolder($version);
        if (!is_dir($folder)) {
            return false;
        }

        foreach (new DirectoryIterator($folder) as $file) {
            if (self::isPhpFile($file) && ModelMigration::isClassFile($file->getPathname())) {
                return true;
            }
        }

        return false;
    }

    /**
     * The file of the table has a morph() method. Only a morph() takes a table to the definition
     * of its version (#346). PHP finds a method with no attention to the case of its name. This is
     * a check of the text: a morph() in a comment also counts, and then the run stops.
     */
    private static function hasMorphMethod(string $fileName): bool
    {
        return is_file($fileName)
            && preg_match('/function\s+morph\s*\(/i', (string) file_get_contents($fileName)) === 1;
    }

    /**
     * The value can be a table name: a name of digits can be an integer (#709), and null or false
     * is no name. True, an array and a float (1.0 is the text "1") are not a name (#737).
     */
    private static function isName(mixed $value): bool
    {
        return $value === null
            || $value === false
            || is_int($value)
            || is_string($value)
            || $value instanceof Stringable;
    }

    /**
     * A file with the extension php, in any case
     */
    private static function isPhpFile(SplFileInfo $file): bool
    {
        return $file->isFile() && strcasecmp($file->getExtension(), 'php') === 0;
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
                $folder = self::versionFolder($version);
                $name   = ModelMigration::fileTable($folder, (string) $table);
                if ($name !== null) {
                    // Another letter case of the name is no change of the table (#729)
                    $newest = str_replace(
                        'TABLE_NAME = ' . var_export($name, true),
                        'TABLE_NAME = ' . var_export((string) $table, true),
                        (string) file_get_contents(self::tableFile($folder, $name))
                    );
                    break;
                }
            }

            if ($newest === null || self::normalizeMigration($newest) !== self::normalizeMigration($migration)) {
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
     * Writes a version in the log, or removes it, after the change of the database stays. When this fails, a new
     * run would apply the version two times: the message tells the user to correct the log first (#741).
     *
     * @param callable(): void $log
     *
     * @throws Throwable
     */
    private static function logTheChange(string $version, callable $log): void
    {
        try {
            $log();
        } catch (Throwable $exception) {
            print Color::error(
                self::VERSION . $version . ' changed the database, but the log does not have the change. Before you'
                    . ' run again, correct the log: add the version after a run, or remove it after a rollback.'
            );

            throw $exception;
        }
    }

    /**
     * Makes the folder when it is not there
     */
    private static function makeFolder(string $folder): void
    {
        if (!is_dir($folder)) {
            mkdir($folder);
        }
    }

    /**
     * The versions of run(), under the run lock: from the read of the log to the last version
     *
     * @throws Exception
     */
    private static function migrateVersions(OptionStack $optionStack, array $options): void
    {
        $dry               = (bool) ($options['dry'] ?? false);
        $listTables        = new ListTablesIterator();
        $completedVersions = $dry
            ? self::dryCompletedVersions($optionStack->getOptions())
            : self::getCompletedVersions($optionStack->getOptions());
        self::checkFileLog($optionStack->getOptions(), $completedVersions);
        $migrationsDirList = $optionStack->offsetGet('migrationsDir');
        $versionItems      = self::scanVersions($migrationsDirList);

        self::checkVersions($versionItems, $completedVersions);
        self::checkStartVersion($versionItems);

        $finalVersion = null;
        if (isset($options['version']) && $optionStack->offsetGet('version') !== null) {
            $finalVersion = VersionCollection::createItem($options['version']);
        }

        $optionStack->offsetSetOrDefault('tableName', (string) ($options['tableName'] ?? ''), '@');

        if (empty($versionItems)) {
            $migrationsPath = is_array($migrationsDirList) ?
                join(PHP_EOL, $migrationsDirList) :
                $migrationsDirList;

            echo Color::error('Migrations were not found at:' . $migrationsPath, 'Warning: ');
            return;
        }

        $prefix = $optionStack->getPrefixOption($optionStack->offsetGet('tableName'));
        self::checkTableNames($optionStack, $versionItems, $prefix, $listTables);
        $plan = new RunPlan(
            $versionItems,
            $completedVersions,
            $finalVersion,
            self::planTables($optionStack, $versionItems, $prefix, $listTables)
        );

        // A logged version with no folder is not the start (decision D6.1)
        foreach ($plan->unknownVersions() as $version) {
            print Color::error(
                self::VERSION . $version . ' is in the log, but it has no folder: run does not start from it',
                'Warning: '
            );
        }

        // A missed version would take back the tables of higher logged versions (#346)
        if ($plan->sharedTables() !== []) {
            throw new MissedVersionSharesTables($plan->sharedTables(), (string) $plan->start());
        }

        ModelMigration::setMigrationsDirs(array_values(array_unique(array_map(
            static fn (ItemInterface $item): string => $item->getPath(),
            $versionItems
        ))));
        ModelMigration::setLoggedVersions($plan->loggedVersions());
        ModelMigration::setTruncate((bool) $optionStack->offsetGet('truncate'));
        self::connectionSetup($optionStack->getOptions());

        /**
         * Everything is up-to-date. Each logged version has a folder, and two
         * folders are not one version (checkVersions()), so the same number is
         * the same set
         */
        if ($plan->isUpToDate()) {
            print Color::info('Everything is up to date');
            return;
        }

        if ($dry) {
            self::checkRollbackSteps($optionStack, $plan, $prefix, $listTables);
            self::printPlan($plan);
            return;
        }

        self::runSteps($optionStack, $plan, $prefix, $listTables);
    }

    /**
     * Moves the new files of the tables into the version folder, the data files first
     *
     * @param list<int|string> $tables
     *
     * @throws CannotWriteFile
     */
    private static function moveFiles(string $from, string $to, array $tables): void
    {
        foreach (['dat', 'php'] as $extension) {
            $names = array_filter(
                $tables,
                static fn (int|string $table): bool => is_file("$from/$table.$extension")
            );
            self::removeOtherNames($to, $names, $extension);
            foreach ($names as $table) {
                (new DataFile("$from/$table.$extension"))->moveTo("$to/$table.$extension");
            }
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
        return (string) preg_replace("/'AUTO_INCREMENT' => '\d*'/", "'AUTO_INCREMENT' => ''", $migration);
    }

    /**
     * Opens the file log for a read and a write. It does not make the file: a file that goes away during a run
     * must not become an empty log (#715).
     *
     * @return resource
     *
     * @throws CannotWriteFile
     */
    private static function openFileLog(): mixed
    {
        $file              = (string) self::$storage;
        [$handle, $reason] = DataFile::withReason(static fn (): mixed => fopen($file, 'r+'));
        if ($handle === false) {
            throw new CannotWriteFile($file, $reason);
        }

        return $handle;
    }

    /**
     * The tables of the database of the action, which is also the database of the log (decision
     * D4.4), with no log table. listTables() leaves out the internal tables of the database
     * (SQLite: sqlite_sequence).
     */
    private static function otherTables(Database $database, array $options): TableNames
    {
        return $database->tableNames($database->adapter->listTables($database->schema ?? ''))
            ->without([self::getLogTable($options)]);
    }

    /**
     * The tables of each version folder for the plan: the tables that the run takes for the
     * version, when the folder has a file for the table with a morph() method
     *
     * @param list<ItemInterface> $versionItems
     *
     * @return array<string, TableNames>
     */
    private static function planTables(
        OptionStack $optionStack,
        array $versionItems,
        string $prefix,
        ListTablesIterator $listTables
    ): array {
        $tables = [];
        foreach ($versionItems as $versionItem) {
            $folder = self::versionFolder($versionItem);
            $names  = self::versionTableNames($optionStack, new DirectoryIterator($folder), $prefix, $listTables);

            $tables[(string) $versionItem] = ModelMigration::getDatabase()->tableNames(array_filter(
                $names,
                static fn (string $name): bool => self::hasMorphMethod(self::tableFile($folder, $name))
            ));
        }

        return $tables;
    }

    /**
     * The steps of a dry run, with no change: the lines of a run, and "will be" for each version
     * that a run would change
     */
    private static function printPlan(RunPlan $plan): void
    {
        $lines = [
            RunPlan::APPLIED     => ' was already applied',
            RunPlan::APPLY       => ' will be migrated',
            RunPlan::ROLLBACK    => ' will be rolled back',
            RunPlan::ROLLED_BACK => ' was already rolled back',
        ];
        foreach ($plan->steps() as $step) {
            print Color::info(self::VERSION . (string) $step['version'] . $lines[$step['action']]);
        }

        print Color::info('Dry run: no change to the database or the log');
    }

    /**
     * Removes the folder with its files and folders. Of a link, only the link.
     */
    private static function removeFolder(string $folder): void
    {
        if (is_link($folder)) {
            unlink($folder);
        }

        if (!is_dir($folder)) {
            return;
        }

        foreach (new DirectoryIterator($folder) as $file) {
            if ($file->isDot()) {
                continue;
            }

            if ($file->isDir()) {
                self::removeFolder($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }

        rmdir($folder);
    }

    /**
     * With --force, the new file of a table takes the place of the file that has the name of the table in another
     * letter case: a run would apply the two (#729)
     *
     * @param array<int|string> $tables
     */
    private static function removeOtherNames(string $folder, array $tables, string $extension): void
    {
        $names = ModelMigration::getDatabase()->tableNames($tables);
        foreach (new DirectoryIterator($folder) as $file) {
            $name = $file->getBasename('.' . $extension);
            if ($file->getExtension() === $extension && !in_array($names->find($name), [null, $name], true)) {
                unlink($file->getPathname());
            }
        }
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
            self::writeFileLog([]);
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
     * The steps of the plan, in their order. A version that the run does not change gives one
     * line. Each other version runs the tables of its folder, then goes in the log or out of it.
     *
     * @throws Throwable
     */
    private static function runSteps(
        OptionStack $optionStack,
        RunPlan $plan,
        string $prefix,
        ListTablesIterator $listTables
    ): void {
        $direction = $plan->isRollback() ? ModelMigration::DIRECTION_BACK : ModelMigration::DIRECTION_FORWARD;
        $done      = $plan->isRollback() ? ' was successfully rolled back' : ' was successfully migrated';
        foreach ($plan->steps() as $step) {
            $version = $step['version'];
            if (RunPlan::APPLIED === $step['action']) {
                print Color::info(self::VERSION . (string) $version . ' was already applied');
                continue;
            }

            if (RunPlan::ROLLED_BACK === $step['action']) {
                print Color::info(self::VERSION . (string) $version . ' was already rolled back');
                continue;
            }

            self::checkFileLogWrite($optionStack->getOptions());

            $tableNames = self::stepTableNames($optionStack, $version, $prefix, $listTables);
            $from       = $step['from'];
            $to         = $step['to'];

            // Outside the transaction of the version: the rows check changes nothing (#347)
            if (RunPlan::ROLLBACK === $step['action']) {
                ModelMigration::checkRollbackDrops($tableNames, $from, $to);
            }

            $migrationStartTime = date(self::DATE_FORMAT);

            self::applyVersion(
                $optionStack,
                $direction,
                (string) $version,
                $migrationStartTime,
                static function () use ($tableNames, $from, $to): void {
                    ModelMigration::migrateVersion($tableNames, $from, $to);
                }
            );

            print Color::success(self::VERSION . (string) $version . $done);
        }
    }

    /**
     * The version folders of the migrations folders (a list or one folder), each one with the
     * path of its migrations folder
     *
     * @return list<ItemInterface>
     *
     * @throws MigrationsDirNotFound
     */
    private static function scanVersions(mixed $migrationsDirList): array
    {
        $versionItems = [];
        $dirs         = is_array($migrationsDirList) ? $migrationsDirList : [$migrationsDirList];
        foreach (self::uniqueDirs($dirs) as $migrationsDir) {
            $migrationsDir = rtrim($migrationsDir, '\\/');
            if (!file_exists($migrationsDir)) {
                throw new MigrationsDirNotFound();
            }

            foreach (ModelMigration::scanForVersions($migrationsDir) as $item) {
                $item->setPath($migrationsDir);
                $versionItems[] = $item;
            }
        }

        return $versionItems;
    }

    /**
     * The start of an action: the default state, then the config with its database adapter
     *
     * @throws ConfigMustBeInstance
     * @throws DatabaseAdapterNotSet
     */
    private static function startAction(array $options): Config
    {
        // Many actions in one process: each one starts with the default state (D4.3)
        self::resetState();

        $config = $options['config'] ?? null;
        if (!$config instanceof Config) {
            throw new ConfigMustBeInstance();
        }

        // Init ModelMigration
        if ($config->adapter === null) {
            throw new DatabaseAdapterNotSet();
        }

        return $config;
    }

    /**
     * The tables of the version of a step, from its folder: the version folder is also the
     * migration path of the model
     *
     * @return string[]
     */
    private static function stepTableNames(
        OptionStack $optionStack,
        ItemInterface $version,
        string $prefix,
        ListTablesIterator $listTables
    ): array {
        ModelMigration::setMigrationPath($version->getPath());

        return self::versionTableNames(
            $optionStack,
            new DirectoryIterator(self::versionFolder($version)),
            $prefix,
            $listTables
        );
    }

    /**
     * The migration file of the table in the folder. A table name of only digits comes as an int
     * key of an array.
     */
    private static function tableFile(string $folder, int|string $table): string
    {
        return $folder . DIRECTORY_SEPARATOR . $table . '.php';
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
     * The tables of the files of the version folders, one time each, in the order of the names. The
     * files of a table can have its name in different letter cases: the name of the newest one (#729)
     *
     * @param ItemInterface[] $versions Each one with the path of its migrations folder
     *
     * @return string[]
     */
    private static function tablesOf(array $versions): array
    {
        $tables = [];
        foreach (VersionCollection::sortDesc($versions) as $version) {
            $folder = self::versionFolder($version);
            foreach (new DirectoryIterator($folder) as $file) {
                if (self::isPhpFile($file)) {
                    $tables[$file->getBasename('.php')] = true;
                }
            }
        }

        $tables = iterator_to_array(ModelMigration::getDatabase()->tableNames(array_keys($tables))->unique());
        sort($tables);

        return $tables;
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
            ModelMigration::getDatabase()->adapter->getConnection(),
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
     * The folder of the version in its migrations folder
     */
    private static function versionFolder(ItemInterface $version): string
    {
        return $version->getPath() . DIRECTORY_SEPARATOR . $version->getVersion();
    }

    /**
     * The text table of list: one line for each version, the oldest version first, and Y when the
     * version is in the log
     *
     * @param ItemInterface[] $versionItems      The versions, the newest version first
     * @param array           $completedVersions The versions of the log, as keys
     */
    private static function versionTable(array $versionItems, array $completedVersions): string
    {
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

        return '┌' . str_repeat('─', $versionColumnWidth) . '┬' . str_repeat('─', 14) . '┐' . PHP_EOL
            . join(PHP_EOL, $report) . PHP_EOL
            . '└' . str_repeat('─', $versionColumnWidth) . '┴' . str_repeat('─', 14) . '┘' . PHP_EOL . PHP_EOL;
    }

    /**
     * The tables of a version: the files of the folder of the version, in
     * the order of their names ("@"), or only the files of the prefix, else
     * the tables of the option, one time each. A table has the name of its
     * file (#731). With no file, the name stays: a rollback takes the
     * definition of an older version.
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
                if (!self::isPhpFile($fileInfo)) {
                    continue;
                }

                $migrationFiles[] = $fileInfo->getBasename('.php');
            }

            sort($migrationFiles);

            return $migrationFiles;
        }

        // All the files of the prefix, as with no prefix (#733)
        if ($prefix !== '') {
            return self::tableNames($listTables->listTablesForPrefix($prefix, $iterator));
        }

        $names  = self::tableNames($optionStack->offsetGet('tableName'));
        $tables = [];
        foreach (ModelMigration::getDatabase()->tableNames($names)->unique() as $table) {
            $tables[] = ModelMigration::fileTable($iterator->getPath(), $table) ?? $table;
        }

        return $tables;
    }

    /**
     * Writes the versions in the file log. When the write fails, the log keeps its versions (#741).
     *
     * @param array<int|string> $versions
     *
     * @throws CannotWriteFile
     */
    private static function writeFileLog(array $versions): void
    {
        sort($versions, SORT_NATURAL);
        (new DataFile((string) self::$storage))->replaceText(implode("\n", $versions));
    }
}
