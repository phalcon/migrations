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

namespace Phalcon\Migrations\Mvc\Model;

use DirectoryIterator;
use Phalcon\Migrations\Console\Color;
use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Adapter\Mysql;
use Phalcon\Migrations\Db\Adapter\Postgresql;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\ColumnPlan;
use Phalcon\Migrations\Db\Columns;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Db\DataFile;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Db\FieldDefinition;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Indexes;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\KeyDiff;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Db\References;
use Phalcon\Migrations\Db\TableDefinition;
use Phalcon\Migrations\Exception\BinaryDefaultCut;
use Phalcon\Migrations\Exception\DatabaseAdapterNotSet;
use Phalcon\Migrations\Exception\DatabaseColumnsNotVisible;
use Phalcon\Migrations\Exception\DatabaseReferencesNotVisible;
use Phalcon\Migrations\Exception\DatabaseTableHasNoColumns;
use Phalcon\Migrations\Exception\DatabaseTableNotFound;
use Phalcon\Migrations\Exception\Db\UnknownColumnTypeException;
use Phalcon\Migrations\Exception\FailedToAddColumn;
use Phalcon\Migrations\Exception\FailedToAddForeignKey;
use Phalcon\Migrations\Exception\FailedToAddIndex;
use Phalcon\Migrations\Exception\FailedToAddPrimaryKey;
use Phalcon\Migrations\Exception\FailedToAttachPartition;
use Phalcon\Migrations\Exception\FailedToCreateTable;
use Phalcon\Migrations\Exception\FailedToDropColumn;
use Phalcon\Migrations\Exception\FailedToDropForeignKey;
use Phalcon\Migrations\Exception\FailedToDropIndex;
use Phalcon\Migrations\Exception\FailedToDropPrimaryKey;
use Phalcon\Migrations\Exception\FailedToModifyColumn;
use Phalcon\Migrations\Exception\FourByteTextLost;
use Phalcon\Migrations\Exception\GeneratedColumnChangeNotSupported;
use Phalcon\Migrations\Exception\IndexColumnNotInTable;
use Phalcon\Migrations\Exception\JsonColumnAsLongtext;
use Phalcon\Migrations\Exception\MigrationClassDeclared;
use Phalcon\Migrations\Exception\MigrationClassNotFound;
use Phalcon\Migrations\Exception\MigrationNotReturned;
use Phalcon\Migrations\Exception\MorphDropsColumnsWithData;
use Phalcon\Migrations\Exception\MorphDropsKeyColumn;
use Phalcon\Migrations\Exception\MorphRenamesNextToDroppedColumn;
use Phalcon\Migrations\Exception\MorphReplacesColumnData;
use Phalcon\Migrations\Exception\ReferencedColumnNotInTable;
use Phalcon\Migrations\Exception\ReferencedColumnsUnknown;
use Phalcon\Migrations\Exception\RollbackDropsTablesWithData;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Exception\SystemVersionedTable;
use Phalcon\Migrations\Exception\TableHasOnlyGeneratedColumns;
use Phalcon\Migrations\Exception\TableNameNotAFileName;
use Phalcon\Migrations\Exception\TransactionEndedBySql;
use Phalcon\Migrations\Exception\VersionFolderNotFullVersion;
use Phalcon\Migrations\Listeners\DbProfilerListener;
use Phalcon\Migrations\Migration\Action\Generate as GenerateAction;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Utils\Camelize;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection as VersionCollection;
use Phalcon\Migrations\Version\ItemInterface;
use Phalcon\Migrations\Version\Stamp;
use PhpToken;
use ReflectionClass;
use Throwable;

use function array_diff;
use function array_diff_key;
use function array_fill_keys;
use function array_filter;
use function array_intersect;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_values;
use function bin2hex;
use function class_exists;
use function count;
use function file_exists;
use function file_get_contents;
use function implode;
use function in_array;
use function is_file;
use function is_object;
use function is_string;
use function method_exists;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function realpath;
use function rsort;
use function rtrim;
use function sort;
use function sprintf;
use function str_contains;
use function str_pad;
use function str_starts_with;
use function strpbrk;
use function strtolower;
use function strtoupper;
use function trim;

use const DIRECTORY_SEPARATOR;
use const T_CLASS;
use const T_DOUBLE_COLON;
use const T_NEW;
use const T_STRING;

/**
 * Migrations of DML y DDL over databases
 *
 * Subclasses may optionally implement: morph(), up(), afterUp(), down(),
 * afterDown(), afterCreateTable(). These are invoked via method_exists()
 * at runtime rather than being declared abstract so that migration files
 * can omit any method they do not need.
 */
class Migration
{
    public const DB_ADAPTER_MYSQL      = 'mysql';
    public const DB_ADAPTER_POSTGRESQL = 'postgresql';
    public const DB_ADAPTER_SQLITE     = 'sqlite';
    public const DIRECTION_BACK    = -1;
    public const DIRECTION_FORWARD = 1;

    /**
     * The collect mode of getTableDefinition(): morphTable() keeps the
     * definitions here and changes nothing
     *
     * @var array<string, TableDefinition|null>|null
     */
    private static ?array $collected = null;

    /**
     * The database of setup() (#478)
     */
    private static Database $database;

    /**
     * The versions in the log at the start of run(), as keys: a rollback
     * takes the earlier definition of a table only from their folders (#315).
     * With no list, all the folders. setup() and reset() empty it.
     *
     * @var array<array-key, int>|null
     */
    private static ?array $loggedVersions = null;

    private static string $migrationPath = '';

    /**
     * All the migrations folders of the action: the earlier definition of a
     * table can be in any of them (a rollback, export). setup() empties it.
     */
    private static array $migrationsDirs = [];

    /**
     * Namespace of the generated migration classes
     */
    private static string $namespace = '';

    private static bool $skipAI = true;

    /**
     * The folders that scanForVersions() skipped with a notice in this action
     */
    private static array $skippedFolders = [];

    /**
     * The collect result of the morph() of each table in a version step of run(), by table name
     * (#347). With no step, null.
     *
     * @var array<string, array<string, TableDefinition|null>|null>|null
     */
    private static ?array $stepCollected = null;

    /**
     * Empty each table before batchInsert() loads its data
     */
    private static bool $truncate = false;

    /**
     * The keys that the version of run() dropped, with their definitions (the table, the schema,
     * the key), for the put-back after an error with no transaction (#318). With no list, the
     * drops are not kept.
     *
     * @var array<int, array{0: string, 1: string, 2: Index|Reference}>|null
     */
    private static ?array $versionDroppedKeys = null;

    /**
     * The foreign key adds of the version of run(), for the end of the version (#344). With no
     * list, the morph adds each foreign key at once.
     *
     * @var array<int|string, array{0: Migration, 1: string, 2: string, 3: Reference}>|null
     */
    private static ?array $versionForeignKeys = null;

    /**
     * The new partitions of the version of run(), for the attach at the end of the version
     * (#443). With no list, the morph attaches each new partition at once.
     *
     * @var array<int, array{0: Migration, 1: string, 2: string, 3: string, 4: string}>|null
     */
    private static ?array $versionPartitions = null;

    /**
     * The new tables of the version of run() on SQLite, for the check of the referenced columns
     * at the end of the version (#606). With no list, the morph checks at once.
     *
     * @var array<int, array{0: string, 1: string}>|null
     */
    private static ?array $versionReferences = null;

    protected ?string $version = null;

    /**
     * Prepares component
     *
     * @param Config $config  Database config
     * @param bool   $verbose array with settings
     */
    public static function setup(Config $config, bool $verbose = false): void
    {
        if ($config->adapter === null) {
            throw new DatabaseAdapterNotSet();
        }

        $connection = Connection::fromConfig($config);

        if ($verbose && Migrations::isConsole()) {
            (new DbProfilerListener())->attach($connection);
        }

        self::$database       = new Database(AdapterFactory::create($connection), $config);
        self::$loggedVersions = null;
        self::$migrationsDirs = [];
    }

    /**
     * Generate makes the name of a file from the name of a table: a name with "/", "\" or a NUL
     * byte, or the name "." or "..", stops generate before it writes a file (#558)
     *
     * @internal
     *
     * @param iterable<string> $tables
     *
     * @throws TableNameNotAFileName
     */
    public static function checkFileNames(iterable $tables): void
    {
        foreach ($tables as $table) {
            if (strpbrk($table, "/\\\0") !== false || $table === '.' || $table === '..') {
                throw new TableNameNotAFileName($table);
            }
        }
    }

    /**
     * A rollback step drops only an empty table (#347): when a table that the step drops has rows,
     * the step stops before it changes the database
     *
     * @internal
     *
     * @param string[] $tableNames
     *
     * @throws RuntimeException
     */
    public static function checkRollbackDrops(
        array $tableNames,
        ItemInterface $fromVersion,
        ItemInterface $toVersion
    ): void {
        $schema = (string) self::$database->schema;
        $tables = array_filter(
            self::stepDrops($tableNames, $fromVersion, $toVersion),
            static fn (string $tableName): bool => self::tableHasRows($tableName, $schema)
        );
        if ($tables === []) {
            return;
        }

        sort($tables);

        throw new RollbackDropsTablesWithData((string) $fromVersion, $tables);
    }

    /**
     * The table name of the migration file of the table in the folder of a version. The database can ignore the
     * letter case of a table name, so the name of the file can be different from the given name (#729).
     *
     * @internal
     */
    public static function fileTable(string $folder, string $tableName): ?string
    {
        // The exact name is the usual one: with no read of a folder of many files
        if (is_file($folder . DIRECTORY_SEPARATOR . $tableName . '.php')) {
            return $tableName;
        }

        $names = [];
        foreach (new DirectoryIterator($folder) as $file) {
            if ($file->getExtension() === 'php') {
                $names[] = $file->getBasename('.php');
            }
        }

        // A run applies two files of one table in the order of their names: the last one is the table of the version
        rsort($names);

        return self::$database->tableNames($names)->find($tableName);
    }

    /**
     * @throws DatabaseColumnsNotVisible
     * @throws DatabaseReferencesNotVisible
     * @throws DatabaseTableHasNoColumns
     * @throws DatabaseTableNotFound
     * @throws SystemVersionedTable
     * @throws TableHasOnlyGeneratedColumns
     * @throws TableNameNotAFileName
     * @throws UnknownColumnTypeException
     */
    public static function generate(
        ItemInterface $version,
        string $table,
        string|null $exportData = null,
        array $exportTables = [],
        bool $skipRefSchema = false
    ): string {
        // The data file has the name of the table (#558)
        self::checkFileNames([$table]);

        $adapter       = strtolower((string) self::$database->config->adapter);
        $defaultSchema = self::$database->schema;

        // The package does not support a MariaDB system-versioned table: a run of its file stopped
        // on a new database, or made the table with no system versioning (#587)
        $live = self::$database->adapter;
        if ($live instanceof Mysql && $live->isMariadb() && $live->isSystemVersioned($defaultSchema ?? '', $table)) {
            throw new SystemVersionedTable($table);
        }

        // Generate prints the normal form of each column (#342)
        $dialect = self::$database->dialect;

        // The read gives VARCHAR for a type that the package does not know: the first such
        // column stops generate (#582)
        $unknown = $dialect->unknownColumnTypes(self::$database->adapter, $defaultSchema ?? '', $table);
        foreach ($unknown as $name => $type) {
            throw new UnknownColumnTypeException(new Column((string) $name, ['type' => $type]), $table);
        }

        $liveColumns = self::$database->adapter->listColumns($defaultSchema ?? '', $table);
        $columns     = array_map(
            static fn (Column $column): Column => $dialect->normalizeColumn($column),
            $liveColumns
        );

        // PostgreSQL accepts a table with no column: a run of its file made no table (#576). The
        // user can also have no right on the columns. A table that does not exist also shows no
        // column (#661).
        if ($columns === []) {
            throw self::$database->adapter->tableExists($table, $defaultSchema ?? '')
                ? new DatabaseTableHasNoColumns($table)
                : new DatabaseTableNotFound($table);
        }

        // A run of a file with only the visible columns drops the other ones with their data (#763)
        if (self::$database->adapter->hidesColumns($defaultSchema ?? '', $table, count($columns))) {
            throw new DatabaseColumnsNotVisible($table);
        }

        $indexes    = self::$database->adapter->listIndexes($defaultSchema ?? '', $table);
        $references = self::$database->adapter->listReferences($defaultSchema ?? '', $table);
        $options    = self::$database->adapter->getTableOptions($defaultSchema ?? '', $table);

        // The plain index of an EXCLUDE constraint has no rule, and its name stops the add of the constraint
        // with SQL (#796)
        if ($live instanceof Postgresql) {
            // The text goes into the SQL: it has all the digits of a float (#788)
            $exclusions = $dialect->withAllDigits(
                $live,
                static fn (): array => $live->listExclusions($defaultSchema ?? '', $table)
            );
            foreach ($exclusions as $name => $sql) {
                unset($indexes[$name]);
                if ($sql !== '') {
                    print Color::info(
                        'The table ' . $table . ' has the constraint ' . $name . ', and a migration file cannot have'
                        . ' it. Add it with SQL: ' . $sql
                    );
                }
            }
        }

        // SQLite accepts a foreign key to a primary key that does not exist (#689)
        foreach ($references as $reference) {
            if (in_array(null, $reference->getReferencedColumns(), true)) {
                throw new ReferencedColumnsUnknown($table, $reference->getColumns(), $reference->getReferencedTable());
            }
        }

        // The data mode of the table: no data (null), oncreate or always. A
        // partitioned table has no rows of its own: its partitions have the
        // rows (#443). A table in export-data-from-tables gets always, also
        // with oncreate (#493). The list of the partitions is read only when
        // export-data-from-tables has tables
        if (isset($options[Postgresql::PARTITION_BY])) {
            $exportData = null;
        } elseif (
            $exportTables !== []
            && self::isExportedTable(
                $table,
                $exportTables,
                self::$database->adapter->listPartitions($defaultSchema ?? '')
            )
        ) {
            $exportData = 'always';
        }

        $generateAction = new GenerateAction(
            $adapter,
            $columns,
            $indexes,
            $references,
            $options
        );

        $generateAction->createEntity(false, self::$namespace)
                       ->addMorph($table, $skipRefSchema, self::$skipAI)
                       ->addUp($table, $exportData)
                       ->addDown($table, $exportData)
                       ->addAfterCreateTable($table, $exportData);

        if ($exportData === 'always' || $exportData === 'oncreate') {
            // The numeric columns come from the columns of the table (#345). SQLite has none: a
            // column of each type can hold a text (#615)
            $connection = self::$database->adapter->getConnection();
            $dataFile   = new DataFile(DataFile::path(self::$migrationPath, $version->getVersion(), $table));
            $set        = Columns::fromIterable($columns);
            $utcColumns = $set->ofTypes($dialect->utcTypes());
            // The normal form of a FLOAT(M,D) has no scale (#784)
            $floats     = DataFile::shortFloatFields($connection, $dialect, $liveColumns);
            $numeric    = $dialect->hasDataTypeRules() ? $set->numeric() : [];
            $query      = DataFile::exportQuery($connection, $table, $indexes, $columns, $floats);
            $write      = static function () use (
                $connection,
                $dataFile,
                $floats,
                $numeric,
                $query,
                $utcColumns
            ): void {
                $dataFile->write($connection->iterate($query), $numeric, $utcColumns, $floats);
            };
            // The moments do not depend on the time zone of the session (#707)
            $export = static fn (): mixed => $utcColumns === []
                ? $write()
                : $dialect->inUtc(self::$database->adapter, $write);
            // The digits of a float do not depend on the setting of the session (#788)
            $dialect->withAllDigits(self::$database->adapter, $export);
        }

        return $generateAction->getCode();
    }

    /**
     * @param array $skipTables Tables with no migration (for example the log table)
     *
     * @throws DatabaseColumnsNotVisible
     * @throws DatabaseReferencesNotVisible
     * @throws DatabaseTableHasNoColumns
     * @throws DatabaseTableNotFound
     * @throws SystemVersionedTable
     * @throws TableHasOnlyGeneratedColumns
     * @throws UnknownColumnTypeException
     */
    public static function generateAll(
        ItemInterface $version,
        ?string $exportData = null,
        array $exportTables = [],
        bool $skipRefSchema = false,
        array $skipTables = []
    ): array {
        $classDefinition = [];
        $schema          = self::$database->schema;
        $tables          = self::$database->tableNames(self::$database->adapter->listTables($schema ?? ''))
            ->without($skipTables);
        self::checkFileNames($tables);

        foreach ($tables as $table) {
            $classDefinition[$table] = self::generate(
                $version,
                $table,
                $exportData,
                $exportTables,
                $skipRefSchema
            );
        }

        return $classDefinition;
    }

    /**
     * The text of the drop file of the table: its morph() drops the table (#347)
     */
    public static function generateDrop(string $table): string
    {
        return (new GenerateAction(strtolower((string) self::$database->config->adapter)))
            ->createEntity(false, self::$namespace)
            ->addDropMorph($table)
            ->getCode();
    }

    public static function getAdapter(): AdapterInterface
    {
        return self::$database->adapter;
    }

    /**
     * The database of setup() (#478)
     *
     * @internal
     */
    public static function getDatabase(): Database
    {
        return self::$database;
    }

    /**
     * The database of setup() when the model has this config: an action uses
     * one connection for the migration and the log (decision D4.4, #478)
     *
     * @internal
     */
    public static function getDatabaseFor(Config $config): ?Database
    {
        // Before the first setup() of the process, the property has no value
        /** @psalm-suppress RedundantCondition, RedundantPropertyInitializationCheck */
        return isset(self::$database) && self::$database->config === $config ? self::$database : null;
    }

    public static function getSchema(): ?string
    {
        return self::$database->schema;
    }

    /**
     * The definition of the table at the version, from the newest migration
     * file of the table with a morph(). The database does not change: only the
     * morphTable() call of the morph() is collected.
     *
     * @throws RuntimeException
     */
    public static function getTableDefinition(ItemInterface $version, string $tableName): ?array
    {
        $migration  = self::createPrevClassWithMorphMethod($version, $tableName);
        $definition = $migration === null ? null : self::collectDefinition($migration, $tableName);

        // A definition with no columns key gives no table (#438)
        return $definition !== null && $definition->hasColumns() ? $definition->toArray() : null;
    }

    /**
     * The migration file declares a named class (the old format). A new file
     * returns an object of an anonymous class.
     */
    public static function isClassFile(string $fileName): bool
    {
        $class    = false;
        $previous = null;
        foreach (PhpToken::tokenize((string) file_get_contents($fileName)) as $token) {
            if ($token->isIgnorable()) {
                continue;
            }

            if ($class && $token->is(T_STRING)) {
                return true;
            }

            // "new class" and "Name::class" do not declare a class
            $class    = $token->is(T_CLASS) && ($previous === null || !$previous->is([T_NEW, T_DOUBLE_COLON]));
            $previous = $token;
        }

        return false;
    }

    /**
     * Migrates the table between the versions. A rollback reads the rows of the table first, as
     * run does (#347): it stops when it drops the table and the table has rows.
     *
     * @throws RuntimeException
     */
    public static function migrate(
        string $tableName,
        ?ItemInterface $fromVersion = null,
        ?ItemInterface $toVersion = null,
        bool $skipForeignChecks = false
    ): void {
        $versions = self::migrationVersions($fromVersion, $toVersion);
        if ($versions !== null && VersionCollection::compare($versions[0], $versions[1]) > 0) {
            self::checkRollbackDrops([$tableName], $versions[0], $versions[1]);
        }

        self::migrateTable($tableName, $fromVersion, $toVersion, $skipForeignChecks);
    }

    /**
     * Migrates the tables of one version of run() in two phases (#344): the morph and the methods
     * of each table, then the foreign key adds of all the tables. Thus a foreign key can refer to
     * a table of the version with a later name. SQLite keeps the foreign keys in the CREATE TABLE.
     * Before the foreign keys, the new partitions are attached to their partitioned tables, and a
     * partition runs after its partitioned table (#443). The foreign key drops of the version come
     * first, before the tables (#438). The tables that the version drops come first, after the
     * foreign key drops (#347). If the version fails with no transaction, the keys that it dropped
     * come back (#318). The step reads the definition of each table one time (#347). On SQLite,
     * the check of the referenced columns comes last: a table with a later name can add such a
     * column (#606).
     *
     * @internal
     *
     * @param string[] $tableNames
     */
    public static function migrateVersion(
        array $tableNames,
        ?ItemInterface $fromVersion,
        ?ItemInterface $toVersion
    ): void {
        if (self::$database->dialect->changesKeys()) {
            self::$versionForeignKeys = [];
        } else {
            self::$versionReferences = [];
        }

        self::$stepCollected      = [];
        self::$versionDroppedKeys = [];
        self::$versionPartitions  = [];

        try {
            $tableNames = self::partitionsAfterTheirTables($tableNames);
            if (self::$versionForeignKeys !== null) {
                self::dropVersionForeignKeys($tableNames, $fromVersion, $toVersion);
            }

            $drops = self::dropOrder(self::stepDrops($tableNames, $fromVersion, $toVersion));
            foreach ([...$drops, ...array_diff($tableNames, $drops)] as $tableName) {
                self::migrateTable($tableName, $fromVersion, $toVersion);
            }

            // An attached partition leaves the list
            foreach (self::$versionPartitions as $key => [$migration, $tableName, $schemaName, $parent, $bound]) {
                $migration->attachPartition($tableName, $schemaName, $parent, $bound);
                unset(self::$versionPartitions[$key]);
            }

            foreach (self::$versionForeignKeys ?? [] as [$migration, $tableName, $schemaName, $reference]) {
                $migration->addForeignKey($tableName, $schemaName, $reference);
            }

            foreach (self::$versionReferences ?? [] as [$tableName, $schemaName]) {
                self::checkReferencedColumns($tableName, $schemaName);
            }
        } catch (Throwable $e) {
            self::dropUnattachedPartitions();
            self::dropWrongReferences();
            self::putBackDroppedKeys();

            throw $e;
        } finally {
            self::$stepCollected      = null;
            self::$versionDroppedKeys = null;
            self::$versionForeignKeys = null;
            self::$versionPartitions  = null;
            self::$versionReferences  = null;
        }
    }

    /**
     * The default state of the model, except the connection: each action of
     * Migrations calls it at its start (many actions in one process, D4.3)
     */
    public static function reset(): void
    {
        self::$collected          = null;
        self::$loggedVersions     = null;
        self::$migrationPath      = '';
        self::$migrationsDirs     = [];
        self::$namespace          = '';
        self::$skipAI             = true;
        self::$skippedFolders     = [];
        self::$stepCollected      = null;
        self::$truncate           = false;
        self::$versionDroppedKeys = null;
        self::$versionForeignKeys = null;
        self::$versionPartitions  = null;
        self::$versionReferences  = null;
    }

    public static function scanForVersions(string $dir): array
    {
        $versions = [];
        $iterator = new DirectoryIterator($dir);
        foreach ($iterator as $fileInfo) {
            $filename = $fileInfo->getFilename();
            if (!$fileInfo->isDir() || $fileInfo->isDot()) {
                continue;
            }

            if (!VersionCollection::isCorrectVersion($filename)) {
                self::noticeSkippedFolder($fileInfo->getPathname(), $filename);
                continue;
            }

            // The path of a version is made from its version, not from the name of its folder
            $version = VersionCollection::createItem($filename);
            if ($version->getVersion() !== $filename) {
                throw new VersionFolderNotFullVersion($filename, $dir, $version->getVersion());
            }

            $versions[] = $version;
        }

        return $versions;
    }

    /**
     * The versions in the log at the start of run(), as keys (the form of
     * Migrations::getCompletedVersions())
     *
     * @internal For Migrations::run()
     *
     * @param array<array-key, int> $versions
     */
    public static function setLoggedVersions(array $versions): void
    {
        self::$loggedVersions = $versions;
    }

    public static function setMigrationPath(string $path): void
    {
        self::$migrationPath = rtrim($path, '\\/') . DIRECTORY_SEPARATOR;
    }

    /**
     * All the migrations folders of the action, for the earlier definition of
     * a table. With no folders, only the folder of setMigrationPath().
     */
    public static function setMigrationsDirs(array $dirs): void
    {
        self::$migrationsDirs = $dirs;
    }

    public static function setNamespace(string $namespace): void
    {
        self::$namespace = trim($namespace, '\\');
    }

    public static function setSkipAutoIncrement(bool $skip): void
    {
        self::$skipAI = $skip;
    }

    public static function setTruncate(bool $truncate): void
    {
        self::$truncate = $truncate;
    }

    /**
     * SQLite makes a foreign key to a column that the other table does not have, with no error
     * (#606). The foreign keys come from the database: the version can rename the column, or drop
     * the table again. No check of a table that does not exist (it has no columns), and of a
     * foreign key to a primary key that does not exist (#689).
     *
     * @throws ReferencedColumnNotInTable
     */
    private static function checkReferencedColumns(string $tableName, string $schemaName): void
    {
        $adapter = self::$database->adapter;
        $dialect = self::$database->dialect;
        foreach ($adapter->listReferences($schemaName, $tableName) as $reference) {
            $referencedTable = $reference->getReferencedTable();
            $names           = array_map(
                static fn (Column $column): string => $dialect->normalColumnName($column->getName()),
                $adapter->listColumns($schemaName, $referencedTable)
            );
            foreach ($reference->getReferencedColumns() as $position => $column) {
                if (
                    $names !== []
                    && $column !== null
                    && !in_array($dialect->normalColumnName($column), $names, true)
                ) {
                    throw new ReferencedColumnNotInTable(
                        $tableName,
                        $reference->getColumns()[$position],
                        $referencedTable,
                        $column
                    );
                }
            }
        }
    }

    /**
     * The definition that morphTable() of the morph() keeps for the table, also with no columns
     * key, or null (#438)
     */
    private static function collectDefinition(Migration $migration, string $tableName): ?TableDefinition
    {
        return self::collectMorph($migration, $tableName)[$tableName] ?? null;
    }

    /**
     * Runs the morph() of the migration in the collect mode: the definition of morphTable() for the
     * table, or null for the table of a dropTable(), with the name as the key (#347). With no
     * morph(), null. The database does not change (#438).
     *
     * @return array<string, TableDefinition|null>|null
     */
    private static function collectMorph(Migration $migration, string $tableName): ?array
    {
        if (!method_exists($migration, 'morph')) {
            return null;
        }

        self::$collected = [];
        try {
            $migration->morph();

            return self::underName(self::$collected, $tableName);
        } finally {
            self::$collected = null;
        }
    }

    /**
     * The morph() of the migration drops the table (#347)
     */
    private static function collectsDrop(Migration $migration, string $tableName): bool
    {
        $collected = self::stepCollect($tableName, $migration) ?? [];

        return array_key_exists($tableName, $collected) && $collected[$tableName] === null;
    }

    /**
     * @throws RuntimeException
     */
    private static function createClass(ItemInterface $version, string $tableName): ?Migration
    {
        // A version of a scan of a folder has the folder as its path
        $folder = self::$migrationPath;
        if ($version->getPath() !== '') {
            $folder = rtrim($version->getPath(), '\\/') . DIRECTORY_SEPARATOR;
        }

        $fileName = $folder . $version->getVersion() . DIRECTORY_SEPARATOR . $tableName . '.php';
        if (!file_exists($fileName)) {
            return null;
        }

        if (self::isClassFile($fileName)) {
            $migration = self::createNamedClass($version, $tableName, $fileName);
        } else {
            // A new file returns an object of an anonymous class. The include has
            // its own scope: the variables of the file do not change these.
            $migration = (static fn (string $file): mixed => include $file)($fileName);
            if (!$migration instanceof Migration) {
                throw new MigrationNotReturned($fileName);
            }
        }

        $migration->version = $version->__toString();

        return $migration;
    }

    /**
     * An object of the class of an old migration file: <Table>Migration_<stamp>,
     * in the namespace of the file
     *
     * @throws RuntimeException
     */
    private static function createNamedClass(ItemInterface $version, string $tableName, string $fileName): Migration
    {
        $className = (new Camelize())->__invoke($tableName) . 'Migration_' . Stamp::of($version);

        // A generated file can have a namespace (the "namespace" option)
        if (preg_match('/^namespace\s+([\w\\\\]+)\s*;/m', (string) file_get_contents($fileName), $matches) === 1) {
            $className = $matches[1] . '\\' . $className;
        }

        if (class_exists($className, false)) {
            // The class can come from this file (an earlier load), not from another file
            $declaredIn = (string) (new ReflectionClass($className))->getFileName();
            if (realpath($declaredIn) !== realpath($fileName)) {
                throw new MigrationClassDeclared($className, $fileName, $declaredIn);
            }
        } else {
            include_once $fileName;
            if (!class_exists($className)) {
                throw new MigrationClassNotFound($className, $fileName);
            }
        }

        /** @var Migration $migration */
        $migration = new $className($version);

        return $migration;
    }

    /**
     * With the list of run(), only the folders of the logged versions (#315)
     *
     * @throws RuntimeException
     */
    private static function createPrevClassWithMorphMethod(
        ItemInterface $toVersion,
        string $tableName
    ): ?Migration {
        $prevVersions = [];
        foreach (self::$migrationsDirs !== [] ? self::$migrationsDirs : [self::$migrationPath] as $dir) {
            foreach (self::scanForVersions($dir) as $prevVersion) {
                if (
                    VersionCollection::compare($prevVersion, $toVersion) <= 0
                    && (self::$loggedVersions === null || isset(self::$loggedVersions[(string) $prevVersion]))
                ) {
                    $prevVersion->setPath(rtrim($dir, '\\/'));
                    $prevVersions[] = $prevVersion;
                }
            }
        }

        $prevVersions = VersionCollection::sortDesc($prevVersions);
        foreach ($prevVersions as $prevVersion) {
            $folder    = $prevVersion->getPath() . DIRECTORY_SEPARATOR . $prevVersion->getVersion();
            $name      = self::fileTable($folder, $tableName);
            $migration = $name === null ? null : self::createClass($prevVersion, $name);
            if (is_object($migration) && method_exists($migration, 'morph')) {
                return $migration;
            }
        }

        return null;
    }

    /**
     * The live bytes as 0x<hex> when the default of the file is the live default of a BINARY or
     * VARBINARY column cut at its first byte 0x00 (#626), else null. The default of the file is
     * 0x and the bytes before the cut, and it is not the live value: the SQL writes 0x with no
     * digits as a text. A BINARY value has its pad bytes 0x00 at its end.
     */
    private static function cutBinaryDefault(Column $file, Column $live): ?string
    {
        $types   = [Column::TYPE_BINARY, Column::TYPE_VARBINARY];
        $default = $file->getDefault();
        if (
            !in_array($file->getType(), $types, true)
            || !in_array($live->getType(), $types, true)
            || $file->isDefaultExpression()
            || $live->isDefaultExpression()
            || !is_string($default)
            || preg_match('/\A0x((?:[0-9a-f]{2})*)\z/i', $default, $cut) !== 1
            || preg_match('/\A(?:0x((?:[0-9a-f]{2})*))?\z/i', (string) $live->getDefault(), $read) !== 1
        ) {
            return null;
        }

        $size  = $live->getType() === Column::TYPE_BINARY ? 2 * (int) $live->getSize() : 0;
        $bytes = str_pad(strtoupper($read[1] ?? ''), $size, '0');
        $value = str_pad(strtoupper($cut[1] === '' ? bin2hex($default) : $cut[1]), $size, '0');

        return $value !== $bytes && str_starts_with($bytes, strtoupper($cut[1]) . '00') ? '0x' . $bytes : null;
    }

    /**
     * The morph() of the migration defines the table: the collect mode gives its columns (#347)
     */
    private static function definesTable(Migration $migration, string $tableName): bool
    {
        return self::collectDefinition($migration, $tableName)?->hasColumns() === true;
    }

    /**
     * The order of the drops of a step (#347): each time, the first table in the order of the
     * names that no other remaining table refers to. Thus a table that refers to another dropped
     * table drops first. With a cycle of foreign keys, the first name of the cycle goes first.
     *
     * @param string[] $tables
     *
     * @return string[]
     */
    private static function dropOrder(array $tables): array
    {
        $schema = (string) self::$database->schema;
        sort($tables);
        $refersTo = [];
        foreach ($tables as $table) {
            $refersTo[$table] = array_map(
                static fn (Reference $reference): string => $reference->getReferencedTable(),
                self::$database->adapter->listReferences($schema, $table)
            );
        }

        $ordered = [];
        while ($tables !== []) {
            $next = $tables[0];
            foreach ($tables as $table) {
                $referrers = array_filter(
                    $tables,
                    static fn (string $other): bool => $other !== $table
                        && self::$database->tableNames($refersTo[$other])->contains($table)
                );
                if ($referrers === []) {
                    $next = $table;
                    break;
                }
            }

            $ordered[] = $next;
            $tables    = array_values(array_diff($tables, [$next]));
        }

        return $ordered;
    }

    /**
     * The step drops the table (#347): the migration of the step drops it, or a rollback has no
     * earlier file with a morph() for a table that the rolled-back version created
     *
     * @throws RuntimeException
     */
    private static function dropsTable(string $tableName, ItemInterface $fromVersion, ItemInterface $toVersion): bool
    {
        $migration = self::morphMigration($tableName, $fromVersion, $toVersion);
        if ($migration !== null) {
            return self::collectsDrop($migration, $tableName);
        }

        $fromMigration = VersionCollection::compare($fromVersion, $toVersion) > 0
            ? self::createClass($fromVersion, $tableName)
            : null;

        return $fromMigration !== null && self::definesTable($fromMigration, $tableName);
    }

    /**
     * With no transaction, a new partition that is not attached goes, as a new table whose create
     * fails (#350). The next run creates and attaches it again (#443). In a transaction, the
     * rollback removes it.
     */
    private static function dropUnattachedPartitions(): void
    {
        foreach (self::$versionPartitions ?? [] as [$migration, $tableName, $schemaName]) {
            $migration->dropNewTable($tableName, $schemaName);
        }
    }

    /**
     * The first step of a version of run() (#438): drops the foreign keys that the version drops
     * or changes, before a table of the version changes. Thus a table can drop an index or a
     * column that a foreign key of another table needs, in each order of the names. MySQL also
     * drops the index of each of these foreign keys (#361), after the foreign keys of all the
     * tables. The step reads the definition of each table with the collect mode of morph().
     *
     * @param string[] $tableNames
     *
     * @throws RuntimeException
     */
    private static function dropVersionForeignKeys(
        array $tableNames,
        ?ItemInterface $fromVersion,
        ?ItemInterface $toVersion
    ): void {
        $versions = self::migrationVersions($fromVersion, $toVersion);
        if ($versions === null) {
            return;
        }

        [$fromVersion, $toVersion] = $versions;

        $schema  = (string) self::$database->schema;
        $dialect = self::$database->dialect;
        $tables  = [];
        $renames = [];
        foreach ($tableNames as $tableName) {
            $migration = self::morphMigration($tableName, $fromVersion, $toVersion);
            if ($migration === null) {
                continue;
            }

            $definition = self::stepCollect($tableName, $migration)[$tableName] ?? null;
            if ($definition === null || !self::$database->adapter->tableExists($tableName, $schema)) {
                continue;
            }

            $tables[]            = [$migration, $tableName, $definition];
            $renames[$tableName] = $migration->renamedColumns(
                $dialect,
                $schema,
                $tableName,
                $definition->columns()
            );
        }

        $dropIndexes = [];
        foreach ($tables as [$migration, $tableName, $definition]) {
            $diff = KeyDiff::between(
                $dialect,
                $schema,
                $definition,
                self::$database->adapter->listIndexes($schema, $tableName),
                array_map(
                    static fn (Reference $reference): Reference => self::referenceAfterRenames(
                        $reference,
                        $schema,
                        $tableName,
                        $renames
                    ),
                    self::$database->adapter->listReferences($schema, $tableName)
                )
            );

            foreach ($diff->dropForeignKeys as $name) {
                $migration->dropForeignKey($tableName, $schema, $name);
            }

            foreach ($diff->dropForeignKeyIndexes as $name) {
                $dropIndexes[] = [$migration, $tableName, $name, $definition];
            }
        }

        // The index of a dropped foreign key can be the key of a foreign key of a later table
        foreach ($dropIndexes as [$migration, $tableName, $name, $definition]) {
            try {
                $migration->dropIndex($tableName, $schema, $name);
            } catch (FailedToDropIndex $error) {
                // Another foreign key needs the index: morphKeys() drops it with the new keys (#790)
                if (!$definition->changesIndexes()) {
                    throw $error;
                }
            }
        }
    }

    /**
     * Drops each new table of the version with a wrong foreign key, for any cause of the stop: with
     * no transaction, the table stays, and the next run makes no check of it (#606). In a
     * transaction, the rollback gives the same result. An error here is ignored: the caller gets
     * the first error.
     */
    private static function dropWrongReferences(): void
    {
        foreach (self::$versionReferences ?? [] as [$tableName, $schemaName]) {
            try {
                try {
                    self::checkReferencedColumns($tableName, $schemaName);
                } catch (ReferencedColumnNotInTable) {
                    self::$database->adapter->dropTable($tableName, $schemaName);
                }
            } catch (Throwable) {
                // The first error is the error that the caller gets
            }
        }
    }

    /**
     * The definitions of the columns by name, each with its previous and its next column
     *
     * @param Column[] $columns
     *
     * @return FieldDefinition[]
     */
    private static function fieldDefinitions(DialectInterface $dialect, array $columns): array
    {
        $fields   = [];
        $previous = null;
        foreach ($columns as $column) {
            // The form of the server: MariaDB stores some defaults in another form (#571)
            $field = new FieldDefinition(
                $column,
                compareColumn: $dialect->normalizeColumn($column, self::$database->adapter)
            );
            $field->setPrevious($previous);
            $previous?->setNext($field);

            $previous                  = $field;
            $fields[$field->getName()] = $field;
        }

        return $fields;
    }

    /**
     * The literal default of a BINARY or VARBINARY column is 0x with no digits (#626): generate
     * never writes it, and the SQL sends it as the text 0x. A file of an earlier version has it
     * for a MySQL default that starts with a byte 0x00.
     */
    private static function isEmptyHexDefault(Column $column): bool
    {
        return in_array($column->getType(), [Column::TYPE_BINARY, Column::TYPE_VARBINARY], true)
            && !$column->isDefaultExpression()
            && strtolower((string) $column->getDefault()) === '0x';
    }

    /**
     * The data of the table goes into the files when its name is in the list,
     * as the database compares the names (#709).
     * A partition also exports its data when the name of one of its
     * partitioned tables is in the list (#443).
     *
     * @param string[]              $exportTables
     * @param array<string, string> $partitions
     */
    private static function isExportedTable(string $table, array $exportTables, array $partitions): bool
    {
        $listed = self::$database->tableNames($exportTables);
        for ($name = $table; $name !== null; $name = $partitions[$name] ?? null) {
            if ($listed->contains($name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The text of the file is the live text with ? for one or more characters of 4 bytes. MariaDB shows
     * ???? for such a character in an expression (#703). The pattern is on bytes: the text of a file is
     * not always UTF-8.
     */
    private static function isLostText(mixed $file, mixed $live): bool
    {
        if (!is_string($file) || !is_string($live) || $file === $live) {
            return false;
        }

        $pattern = preg_replace('/[\xF0-\xF4][\x80-\xBF]{3}/', '(?:\?{4}|\?|$0)', preg_quote($live, '/'));

        return preg_match("/\A{$pattern}\z/", $file) === 1;
    }

    /**
     * Keeps a key that the version of run() dropped, for the put-back (#318)
     */
    private static function keepDroppedKey(string $tableName, string $schemaName, Index|Reference|null $key): void
    {
        if (self::$versionDroppedKeys === null || $key === null) {
            return;
        }

        self::$versionDroppedKeys[] = [$tableName, $schemaName, $key];
    }

    /**
     * A column of the primary key does not accept NULL (#792). In the column steps, it stays NOT NULL when the
     * file lets it accept NULL: NULL has no effect for a column that stays in the key, and it comes after the
     * key steps for a column that leaves the key. MariaDB gives no error for the other order.
     *
     * @param FieldDefinition[]                       $fields The columns of the file, by name
     * @param array<int|string, FieldDefinition|null> $pairs  The pairs of the column plan
     *
     * @return array{FieldDefinition[], FieldDefinition[]} The columns for the column steps, and the columns of the
     *                                                     file that accept NULL after the key steps
     */
    private static function keepKeyColumnsNotNull(
        DialectInterface $dialect,
        TableDefinition $table,
        array $fields,
        array $pairs
    ): array {
        // SQLite does not change the key, and its key columns can accept NULL
        if (!$dialect->changesKeys()) {
            return [$fields, []];
        }

        $keyParts   = KeyDiff::filePrimaryKey($dialect, $table->indexes(), $table->columns())?->getColumns() ?? [];
        $keyColumns = array_map($dialect->normalColumnName(...), array_filter($keyParts, is_string(...)));
        $nullFields = [];
        foreach ($pairs as $name => $local) {
            $field  = $fields[$name];
            $leaves = !in_array($dialect->normalColumnName($field->getName()), $keyColumns, true);
            // With no indexes in the file, the key stays, and the server refuses the NULL
            if (
                $local?->getColumn()->isPrimary() !== true
                || !$field->acceptsNull()
                || ($leaves && !$table->changesIndexes())
            ) {
                continue;
            }

            if ($leaves) {
                $nullFields[] = $field;
            }

            $fields[$name] = $field->withNotNull();
        }

        return [$fields, $nullFields];
    }

    /**
     * Migrates the table between the versions, with no rows check: the step of run() reads the
     * rows of its tables before (#347)
     *
     * @throws RuntimeException
     */
    private static function migrateTable(
        string $tableName,
        ?ItemInterface $fromVersion,
        ?ItemInterface $toVersion,
        bool $skipForeignChecks = false
    ): void {
        $versions = self::migrationVersions($fromVersion, $toVersion);
        if ($versions === null) {
            return;
        }

        [$fromVersion, $toVersion] = $versions;

        $work = VersionCollection::compare($fromVersion, $toVersion) < 0
            ? static fn () => self::migrateTableForward($tableName, $fromVersion, $toVersion)
            : static fn () => self::rollbackTable($tableName, $fromVersion, $toVersion);

        if (!$skipForeignChecks) {
            $work();

            return;
        }

        // The checks get back the value of before, also after an error
        self::$database->dialect->withoutForeignKeyChecks(self::$database->adapter, $work);
    }

    /**
     * Migrates the table forward to the version: morph(), then up() and afterUp(), of the
     * migration file of the version
     *
     * @throws RuntimeException
     */
    private static function migrateTableForward(
        string $tableName,
        ItemInterface $fromVersion,
        ItemInterface $toVersion
    ): void {
        $toMigration = self::morphMigration($tableName, $fromVersion, $toVersion);

        if ($toMigration !== null) {
            if (method_exists($toMigration, 'morph')) {
                $toMigration->morph();
            }

            if (method_exists($toMigration, 'up')) {
                $toMigration->up();
                if (method_exists($toMigration, 'afterUp')) {
                    $toMigration->afterUp();
                }
            }
        }
    }

    /**
     * The versions of a migration, with 0.0.0 for no version, or null for two equal versions
     *
     * @return array{ItemInterface, ItemInterface}|null
     */
    private static function migrationVersions(?ItemInterface $fromVersion, ?ItemInterface $toVersion): ?array
    {
        $fromVersion = $fromVersion ?: VersionCollection::createItem($fromVersion);
        $toVersion   = $toVersion ?: VersionCollection::createItem($toVersion);

        return VersionCollection::compare($fromVersion, $toVersion) === 0 ? null : [$fromVersion, $toVersion];
    }

    /**
     * The indexes of the table that the morph compares with the file. The index of an EXCLUDE constraint
     * (PostgreSQL) that the file does not have is not one of them: generate prints the SQL of the constraint (#796).
     *
     * @return Index[]
     */
    private static function morphIndexes(string $schema, string $tableName, Indexes $fileSet): array
    {
        $adapter = self::$database->adapter;
        $indexes = $adapter->listIndexes($schema, $tableName);
        if (!$adapter instanceof Postgresql) {
            return $indexes;
        }

        $exclusions = $adapter->listExclusions($schema, $tableName);

        return array_filter(
            $indexes,
            static fn (Index $index): bool => !isset($exclusions[$index->getName()])
                || $fileSet->named($index->getName()) !== null
        );
    }

    /**
     * The migration whose morph() changes the table in migrate(): forward, the file of the new
     * version; for a rollback, the newest file with a morph() at the version
     *
     * @throws RuntimeException
     */
    private static function morphMigration(
        string $tableName,
        ItemInterface $fromVersion,
        ItemInterface $toVersion
    ): ?Migration {
        return VersionCollection::compare($fromVersion, $toVersion) < 0
            ? self::createClass($toVersion, $tableName)
            : self::createPrevClassWithMorphMethod($toVersion, $tableName);
    }

    /**
     * A folder with a version in its name, which is not a version (for example
     * the backup 1.0.0-old), is skipped with a notice, one time in an action
     * (decision D6.2)
     */
    private static function noticeSkippedFolder(string $path, string $filename): void
    {
        if (isset(self::$skippedFolders[$path]) || !VersionCollection::containsVersion($filename)) {
            return;
        }

        self::$skippedFolders[$path] = true;
        print Color::info(
            'The folder ' . $path . ' is skipped: the name of a version folder is only its version (for example 1.0.0)'
        );
    }

    /**
     * A partition runs after its partitioned table when both are in the version, so that a
     * change of the partitioned table goes to its partitions first (#443). PostgreSQL does not
     * change a column or an attached index of a partition alone. A partition waits for the
     * nearest of its partitioned tables in the version. The other tables keep their order.
     *
     * @param string[] $tableNames
     *
     * @return string[]
     */
    private static function partitionsAfterTheirTables(array $tableNames): array
    {
        $parents = self::$database->adapter->listPartitions(self::$database->schema ?? '');
        $ordered = [];
        $waiting = [];
        $place   = static function (string $table) use (&$place, &$ordered, &$waiting, $parents, $tableNames): void {
            $parent = $parents[$table] ?? null;
            while ($parent !== null && !in_array($parent, $tableNames, true)) {
                $parent = $parents[$parent] ?? null;
            }

            if ($parent !== null && !in_array($parent, $ordered, true)) {
                $waiting[$parent][] = $table;

                return;
            }

            $ordered[] = $table;
            foreach ($waiting[$table] ?? [] as $partition) {
                $place($partition);
            }
        };

        foreach ($tableNames as $table) {
            $place($table);
        }

        return $ordered;
    }

    /**
     * Puts back each key that the failed version dropped and that the table does not have, when
     * the version has no transaction (#318). In the version transaction, the rollback gives back
     * the keys, and PostgreSQL refuses SQL in a transaction that has an error: the method sends no
     * SQL. The primary keys come back first, then the indexes, then the foreign keys: a foreign
     * key can need an index of its table or of the table that it refers to.
     *
     * A method that failed can leave its own transaction open. Its rollback comes first: an
     * ALTER TABLE of MySQL commits an open transaction, and the rows of the failed method must not
     * stay.
     */
    private static function putBackDroppedKeys(): void
    {
        if (
            self::$versionDroppedKeys === null
            || self::$database->adapter->getConnection()->getTransactionFloor() > 0
        ) {
            return;
        }

        try {
            self::$database->adapter->getConnection()->rollbackAll();
        } catch (Throwable) {
            // The first error is the error that the caller gets
        }

        $passes = [[], [], []];
        foreach (self::$versionDroppedKeys as $item) {
            $key  = $item[2];
            $pass = match (true) {
                $key instanceof Reference       => 2,
                Indexes::isReadPrimaryKey($key) => 0,
                default                         => 1,
            };

            $passes[$pass][] = $item;
        }

        foreach ($passes as $items) {
            foreach ($items as [$tableName, $schemaName, $key]) {
                self::putBackKey($tableName, $schemaName, $key);
            }
        }
    }

    /**
     * Adds the dropped key again when the table does not have it now: a key that the version
     * added again before the error keeps its new form. An index or a foreign key is found by its
     * name, a primary key by its type. A key that comes back prints one info line. An error prints
     * one error line and does not stop the put-back of the other keys: the caller gets the first
     * error of the version. A foreign key to a table that does not exist (the version dropped it)
     * does not come back, with one info line (#347).
     */
    private static function putBackKey(string $tableName, string $schemaName, Index|Reference $key): void
    {
        $label = match (true) {
            $key instanceof Reference       => "The foreign key '" . $key->getName() . "'",
            Indexes::isReadPrimaryKey($key) => 'The primary key',
            default                         => "The index '" . $key->getName() . "'",
        } . " of the table '" . $tableName . "'";

        try {
            if ($key instanceof Reference) {
                $listed = self::$database->adapter->listReferences($schemaName, $tableName);
                if (References::fromIterable($listed)->named($key->getName()) !== null) {
                    return;
                }

                $referenced = $key->getReferencedTable();
                if (!self::$database->adapter->tableExists($referenced, $key->getReferencedSchema() ?: $schemaName)) {
                    print Color::info(
                        $label . " does not come back: the table '" . $referenced
                        . "' that it refers to does not exist"
                    );

                    return;
                }

                self::$database->adapter->addForeignKey($tableName, $schemaName, $key);
            } elseif (Indexes::isReadPrimaryKey($key)) {
                $indexes = Indexes::fromIterable(self::$database->adapter->listIndexes($schemaName, $tableName));
                if ($indexes->readPrimaryKey() !== null) {
                    return;
                }

                self::$database->adapter->addPrimaryKey($tableName, $schemaName, $key);
            } else {
                $indexes = Indexes::fromIterable(self::$database->adapter->listIndexes($schemaName, $tableName));
                if ($indexes->named($key->getName()) !== null) {
                    return;
                }

                self::$database->adapter->addIndex($tableName, $schemaName, $key);
            }

            print Color::info($label . ' came back');
        } catch (Throwable $e) {
            // The line has the message of the database error and goes to the terminal, not to an HTML page
            /** @psalm-suppress TaintedInput */
            print Color::error($label . ' did not come back: ' . $e->getMessage());
        }
    }

    /**
     * The name of the table for a query, with its schema when the schema is not empty
     */
    private static function quotedTableName(string $tableName, string $schema): string
    {
        $connection = self::$database->adapter->getConnection();
        $table      = $connection->quoteIdentifier($tableName);
        if ($schema !== '') {
            $table = $connection->quoteIdentifier($schema) . '.' . $table;
        }

        return $table;
    }

    /**
     * The foreign key of the table after the column renames of the version: a rename keeps the
     * foreign key (#438). The renames are by table name: all the tables of a run have the schema
     * of the config. A foreign key to a table of another schema keeps its referenced columns.
     *
     * @param array<int|string, array<int|string, string>> $renames The new name of each column by
     *                                                              its old name, by table; a name of
     *                                                              digits is an int key
     */
    private static function referenceAfterRenames(
        Reference $reference,
        string $schema,
        string $tableName,
        array $renames
    ): Reference {
        $rename = static fn (array $columns, string $table): array => array_map(
            static fn (string $column): string => $renames[$table][$column] ?? $column,
            $columns
        );

        $referencedColumns = $reference->getReferencedColumns();
        if (($reference->getReferencedSchema() ?: $schema) === $schema) {
            $referencedColumns = $rename($referencedColumns, $reference->getReferencedTable());
        }

        return new Reference($reference->getName(), [
            'referencedTable'   => $reference->getReferencedTable(),
            'referencedSchema'  => $reference->getReferencedSchema(),
            'columns'           => $rename($reference->getColumns(), $tableName),
            'referencedColumns' => $referencedColumns,
            'onUpdate'          => $reference->getOnUpdate(),
            'onDelete'          => $reference->getOnDelete(),
        ]);
    }

    /**
     * The rollback of the table in migrate(): down() and afterDown() of the file of the rolled-back
     * version, then the morph() of the newest earlier file of the table in the log. When no
     * earlier file in the log has a morph() for the table, a rollback drops a table that the
     * rolled-back version created (#347).
     *
     * @throws RuntimeException
     */
    private static function rollbackTable(string $tableName, ItemInterface $fromVersion, ItemInterface $toVersion): void
    {
        $fromMigration = self::createClass($fromVersion, $tableName);
        if ($fromMigration !== null && method_exists($fromMigration, 'down')) {
            $fromMigration->down();
            if (method_exists($fromMigration, 'afterDown')) {
                $fromMigration->afterDown();
            }
        }

        $toMigration = self::morphMigration($tableName, $fromVersion, $toVersion);
        if ($toMigration !== null && method_exists($toMigration, 'morph')) {
            $toMigration->morph();
        } elseif ($fromMigration !== null && self::definesTable($fromMigration, $tableName)) {
            $fromMigration->dropTable($tableName);
        }
    }

    /**
     * The collect result of the morph() of the migration of the table (#347). In a version step,
     * the foreign key step and the drop check share one result for each table. The store keeps
     * the result by the table name only: each caller in a step gives the migration of
     * morphMigration() for the versions of the step.
     *
     * @return array<string, TableDefinition|null>|null
     */
    private static function stepCollect(string $tableName, Migration $migration): ?array
    {
        if (self::$stepCollected === null) {
            return self::collectMorph($migration, $tableName);
        }

        if (!array_key_exists($tableName, self::$stepCollected)) {
            self::$stepCollected[$tableName] = self::collectMorph($migration, $tableName);
        }

        return self::$stepCollected[$tableName];
    }

    /**
     * The tables that the step of run() drops and that exist, in the order of the list (#347)
     *
     * @param string[] $tableNames
     *
     * @return string[]
     *
     * @throws RuntimeException
     */
    private static function stepDrops(array $tableNames, ?ItemInterface $fromVersion, ?ItemInterface $toVersion): array
    {
        $versions = self::migrationVersions($fromVersion, $toVersion);
        if ($versions === null) {
            return [];
        }

        [$fromVersion, $toVersion] = $versions;

        $schema = (string) self::$database->schema;

        return array_values(
            array_filter(
                $tableNames,
                static fn (string $tableName): bool => self::dropsTable($tableName, $fromVersion, $toVersion)
                    && self::$database->adapter->tableExists($tableName, $schema)
            )
        );
    }

    /**
     * The table has a row (#347), with the query of columnHasData()
     */
    private static function tableHasRows(string $tableName, string $schema): bool
    {
        $sql = 'SELECT 1 FROM ' . self::quotedTableName($tableName, $schema) . ' LIMIT 1';

        return self::$database->adapter->fetchOne($sql) !== [];
    }

    /**
     * The texts of a column that can have a character of 4 bytes: the default, the expression and the
     * values of an ENUM or a SET (#703)
     *
     * @return list<mixed>
     */
    private static function texts(Column $column): array
    {
        return [$column->getDefault(), $column->getGenerated(), ...array_values($column->getOptions() ?? [])];
    }

    /**
     * The definition of the table in a file, with the given name: the database can ignore the letter case of a
     * table name, and an older file can have another one (#729)
     *
     * @param array<array-key, TableDefinition|null> $collected
     *
     * @return array<array-key, TableDefinition|null>
     */
    private static function underName(array $collected, string $tableName): array
    {
        $definitions = [];
        foreach ($collected as $table => $definition) {
            if (self::$database->isSameTable((string) $table, $tableName)) {
                $definitions[$tableName] = $definition;
            }
        }

        return $definitions;
    }

    public function batchDelete(string $tableName): void
    {
        if (!(new DataFile(DataFile::path(self::$migrationPath, (string) $this->version, $tableName)))->exists()) {
            return;
        }

        // The rollback of the data empties the table (the behavior of 2.x)
        self::$database->adapter->execute(
            'DELETE FROM ' . self::$database->adapter->getConnection()->quoteIdentifier($tableName)
        );
    }

    public function batchInsert(string $tableName, array $fields, int $size = 1024): void
    {
        $dataFile = new DataFile(DataFile::path(self::$migrationPath, (string) $this->version, $tableName));
        if (!$dataFile->exists()) {
            return;
        }

        $connection = self::$database->adapter;
        $connection->begin();

        $str      = '';
        $count    = 0;
        $utc      = null;
        $dialect  = $connection->getConnection()->getDialect();
        $types    = $this->fieldTypes($dialect, $tableName, $fields);
        // SQLite has no boolean fields: a column of each type can hold a text (#615)
        $booleans = $dialect->hasDataTypeRules()
            ? array_fill_keys(array_keys($types, Column::TYPE_BOOLEAN, true), true)
            : [];
        try {
            // DELETE, not TRUNCATE: on MySQL, TRUNCATE ends the transaction
            if (self::$truncate) {
                $connection->execute('DELETE FROM ' . $connection->getConnection()->quoteIdentifier($tableName));
            }

            foreach ($dataFile->read($booleans) as $line) {
                // The literal of a value is a rule of the dialect: for example a blob on SQLite (#607)
                $values = [];
                foreach ($line as $position => $value) {
                    $values[] = $value === null
                        ? 'NULL'
                        : $dialect->dataLiteral($connection, $types[$position] ?? null, $value);
                }

                // The rows of one INSERT have one time zone: UTC, or the time zone of the session (#707)
                $rowUtc    = $dialect->isUtcRow($types, $line);
                $otherZone = $rowUtc !== null && $utc !== null && $rowUtc !== $utc;
                if ($str !== '' && ($otherZone || $count === $size)) {
                    $this->insertRows($tableName, $fields, $str, $utc === true);
                    $str   = '';
                    $count = 0;
                    $utc   = null;
                }

                $str .= sprintf('(%s),', implode(',', $values));
                $utc ??= $rowUtc;
                $count++;

                unset($line, $values);
            }

            if ($str !== '') {
                $this->insertRows($tableName, $fields, $str, $utc === true);
            }

            $dialect->moveSequences($connection, $dialect->quoteIdentifier($tableName));
        } catch (Throwable $e) {
            try {
                $connection->rollback();
            } catch (Throwable) {
                // The database can end the transaction by itself: the caller gets the first error (#350)
            }

            throw $e;
        }

        $connection->commit();
    }

    /**
     * Drops the table when it exists (#347). In the collect mode, it keeps that the file drops the
     * table, and sends no SQL.
     */
    public function dropTable(string $tableName): void
    {
        if (self::$collected !== null) {
            self::$collected[$tableName] = null;

            return;
        }

        self::$database->adapter->dropTable($tableName, (string) self::$database->schema);
    }

    public function getConnection(): AdapterInterface
    {
        return self::$database->adapter;
    }

    public function morphTable(string $tableName, array $definition): void
    {
        $schema      = self::$database->schema;
        $tableExists = self::$database->adapter->tableExists($tableName, $schema ?? '');
        $tableSchema = (string) $schema;
        // The compare uses the normal form of each column (#342) and of each key (#393)
        $dialect = self::$database->dialect;

        // Change the old Phalcon objects, and check each item, also with no columns key
        $table = TableDefinition::fromFile($tableName, $definition);

        $fields = [];
        if ($table->hasColumns()) {
            $fields = self::fieldDefinitions($dialect, $table->columns());
        }

        // The collect mode keeps the definition after the checks and changes nothing, also with
        // no columns key (#438)
        if (self::$collected !== null) {
            self::$collected[$tableName] = $table;

            return;
        }

        $this->checkIndexColumns($tableName, $tableSchema, $table, $tableExists);

        $nullFields = [];
        if ($table->hasColumns()) {
            if ($tableExists) {
                $localFields = self::fieldDefinitions(
                    $dialect,
                    self::$database->adapter->listColumns($schema ?? '', $tableName)
                );

                // The plan first: the pairs, the adds and the drops (the columns of the table with no pair)
                $plan   = ColumnPlan::between($fields, $localFields);
                $fields = $plan->fields;

                $this->checkDroppedColumns($tableName, $tableSchema, $localFields, $plan->dropped, $plan->added);
                $this->checkRenamedColumns($tableName, $tableSchema, $fields, $plan->pairs, $plan->dropped);
                // SQLite cannot drop a column of a key with ALTER TABLE (#439)
                $this->checkDroppedKeyColumns($tableName, $tableSchema, $plan->dropped);
                $this->checkCutBinaryDefaults($tableName, $fields, $plan->pairs);
                $this->checkJsonColumns($tableName, $fields, $plan->pairs);
                $this->checkLostTexts($tableName, $fields, $plan->pairs);
                $this->checkStoredColumns($tableName, $tableSchema, $fields, $plan->pairs);
                $this->checkGeneratedColumns($tableName, $fields, $plan->pairs);

                // The drops of the indexes on an expression come before the column changes: MySQL
                // refuses to drop or to rename a column that such an index uses (#410)
                $retyped = [];
                foreach (array_filter($plan->pairs) as $name => $local) {
                    if ($local->getColumn()->getType() !== $fields[$name]->getColumn()->getType()) {
                        $retyped[$local->getName()] = $name;
                    }
                }

                $this->dropExpressionIndexes($dialect, $tableName, $tableSchema, $table, $retyped);

                [$fields, $nullFields] = self::keepKeyColumnsNotNull($dialect, $table, $fields, $plan->pairs);

                // A generated column of the table changes after the other columns: its expression
                // in the file can use the new name of a column that the loop renames (#541)
                $late = array_filter(
                    $fields,
                    static fn (FieldDefinition $field): bool => $field->getColumn()->getGenerated() !== null
                        && $plan->pairs[$field->getName()] !== null
                );

                foreach (array_diff_key($fields, $late) + $late as $name => $fieldDefinition) {
                    $localFieldDefinition = $plan->pairs[$name];
                    if ($localFieldDefinition === null) {
                        try {
                            self::$database->adapter->addColumn(
                                $tableName,
                                $tableSchema,
                                $fieldDefinition->getColumn()
                            );
                        } catch (Throwable $e) {
                            throw new FailedToAddColumn(
                                $fieldDefinition->getName(),
                                $tableName,
                                $this->getMigrationName(),
                                $e
                            );
                        }

                        continue;
                    }

                    try {
                        $fieldDefinition = $fieldDefinition->withStoredDefault(
                            $localFieldDefinition,
                            static fn (Column $column): mixed
                                => $dialect->storedDefault(
                                    $column,
                                    $localFieldDefinition->getColumn(),
                                    self::$database->adapter
                                )
                        );
                        if ($fieldDefinition->isChanged($localFieldDefinition)) {
                            self::$database->adapter->modifyColumn(
                                $tableName,
                                $tableSchema,
                                $fieldDefinition->getColumn(),
                                $localFieldDefinition->getColumn()
                            );
                        }
                    } catch (Throwable $e) {
                        throw new FailedToModifyColumn(
                            $fieldDefinition->getName(),
                            $tableName,
                            $this->getMigrationName(),
                            $e
                        );
                    }
                }

                // A foreign key on a column stops the drop of the column (MySQL)
                if ($plan->dropped !== []) {
                    foreach (self::$database->adapter->listReferences($schema ?? '', $tableName) as $reference) {
                        if (array_intersect($reference->getColumns(), $plan->dropped) !== []) {
                            $this->dropForeignKey($tableName, $tableSchema, $reference->getName());
                        }
                    }
                }

                foreach ($plan->dropped as $columnName) {
                    try {
                        self::$database->adapter->dropColumn($tableName, $tableSchema, $columnName);
                    } catch (TransactionEndedBySql $e) {
                        // SQLite drops in a savepoint: a stop of the package, not an error of the
                        // database, so no wrap
                        throw $e;
                    } catch (Throwable $e) {
                        throw new FailedToDropColumn(
                            $columnName,
                            $tableName,
                            $this->getMigrationName(),
                            $e
                        );
                    }
                }
            } else {
                $this->checkCutBinaryDefaults($tableName, $fields, array_fill_keys(array_keys($fields), null));
                $this->createNewTable($tableName, $tableSchema, $table);
            }
        } elseif ($tableExists) {
            $this->dropExpressionIndexes($dialect, $tableName, $tableSchema, $table);
        }

        if ($tableExists && ($table->changesIndexes() || $table->changesReferences())) {
            $this->morphKeys($dialect, $tableName, $tableSchema, $table, $nullFields);
        }
    }

    protected function executeMultiInsert(string $table, array $columns, string $values): void
    {
        $connection = self::$database->adapter->getConnection();
        $cols       = implode(',', array_map(
            // A name in quotes (a hand-written file) stays as it is
            static fn ($column): string => preg_match('/^([`"]).*\\1$/s', (string) $column) === 1
                ? (string) $column
                : $connection->quoteIdentifier((string) $column),
            $columns
        ));
        $query = sprintf(
            "INSERT INTO %s (%s)%s VALUES %s",
            $connection->quoteIdentifier($table),
            $cols,
            $connection->getDialect()->insertOverride(),
            rtrim($values, ',') . ';'
        );

        self::$database->adapter->execute($query);
    }

    private function addForeignKey(string $tableName, string $schemaName, Reference $reference): void
    {
        try {
            self::$database->adapter->addForeignKey($tableName, $schemaName, $reference);
        } catch (Throwable $e) {
            throw new FailedToAddForeignKey(
                $reference->getName(),
                $tableName,
                $this->getMigrationName(),
                $e
            );
        }
    }

    private function addIndex(string $tableName, string $schemaName, Index $index): void
    {
        try {
            self::$database->adapter->addIndex($tableName, $schemaName, $index);
        } catch (Throwable $e) {
            throw new FailedToAddIndex(
                $index->getName(),
                $tableName,
                $this->getMigrationName(),
                $e
            );
        }
    }

    private function addPrimaryKey(string $tableName, string $schemaName, Index $index): void
    {
        try {
            self::$database->adapter->addPrimaryKey($tableName, $schemaName, $index);
        } catch (Throwable $e) {
            throw new FailedToAddPrimaryKey(
                $index->getName(),
                $tableName,
                $this->getMigrationName(),
                $e
            );
        }
    }

    /**
     * A failed attach gives the name of the migration (#443). The import of a new partition had no
     * sequence to move: the attach links the partition to it (#573).
     */
    private function attachPartition(string $tableName, string $schemaName, string $parent, string $bound): void
    {
        try {
            self::$database->adapter->attachPartition($tableName, $schemaName, $parent, $bound);
        } catch (Throwable $e) {
            throw new FailedToAttachPartition($tableName, $parent, $this->getMigrationName(), $e);
        }

        $adapter = self::$database->adapter;
        $adapter->getConnection()->getDialect()->moveSequences(
            $adapter,
            self::quotedTableName($tableName, $schemaName)
        );
    }

    /**
     * Stop before a change of the table when the file has the default of a BINARY or VARBINARY
     * column cut at its first byte 0x00, as generate of an earlier version wrote it on MySQL: the
     * run would change the live default (#626). A column with no live column (a new table or an
     * added column) stops only for the default 0x with no digits: a cut such as 0x61 can be a real
     * default.
     *
     * @param FieldDefinition[]                       $fields The columns of the file, by name
     * @param array<int|string, FieldDefinition|null> $pairs  The pairs of the column plan, or null
     *                                                        for each column of a new table
     */
    private function checkCutBinaryDefaults(string $tableName, array $fields, array $pairs): void
    {
        foreach ($pairs as $name => $local) {
            $file = $fields[$name]->getColumn();
            if ($local === null) {
                if (self::isEmptyHexDefault($file)) {
                    throw new BinaryDefaultCut($file->getName(), $tableName, (string) $file->getDefault());
                }

                continue;
            }

            $live = self::cutBinaryDefault($file, $local->getColumn());
            if ($live !== null) {
                throw new BinaryDefaultCut($file->getName(), $tableName, (string) $file->getDefault(), $live);
            }
        }
    }

    /**
     * Stop before a change of the table when the morph drops a column with data
     * and adds a column: it can be a rename that the morph cannot see (#340).
     * A generated column has no data of its own.
     *
     * @param FieldDefinition[] $localFields The columns of the table, by name
     * @param string[]          $dropped
     * @param string[]          $added
     */
    private function checkDroppedColumns(
        string $tableName,
        string $tableSchema,
        array $localFields,
        array $dropped,
        array $added
    ): void {
        if ($added === []) {
            return;
        }

        $withData = array_filter(
            $dropped,
            fn (string $column): bool => $localFields[$column]->getColumn()->getGenerated() === null
                && $this->columnHasData($tableName, $tableSchema, $column)
        );
        if ($withData !== []) {
            throw new MorphDropsColumnsWithData($tableName, $withData, $added);
        }
    }

    /**
     * Stop before a change of the table when the morph drops a column of a key, or a column that
     * a foreign key refers to: SQLite cannot drop it with ALTER TABLE (#439)
     *
     * @param string[] $dropped
     */
    private function checkDroppedKeyColumns(string $tableName, string $schema, array $dropped): void
    {
        $droppedKeyColumns = self::$database->dialect->undroppableColumns(
            self::$database->adapter,
            $schema,
            $tableName,
            $dropped
        );
        if ($droppedKeyColumns !== []) {
            throw new MorphDropsKeyColumn($tableName, $droppedKeyColumns);
        }
    }

    /**
     * Stop before a change of the table when the server has no ALTER TABLE for the change of a
     * generated column: MySQL cannot take back the changes of the other columns (#691). SQLite has
     * no such stop.
     *
     * @param FieldDefinition[]                       $fields The columns of the file, by name
     * @param array<int|string, FieldDefinition|null> $pairs  The pairs of the column plan
     *
     * @throws GeneratedColumnChangeNotSupported
     */
    private function checkGeneratedColumns(string $tableName, array $fields, array $pairs): void
    {
        $adapter = self::$database->adapter;
        if (!$adapter instanceof Mysql && !$adapter instanceof Postgresql) {
            return;
        }

        foreach (array_filter($pairs) as $name => $local) {
            $adapter->checkGeneratedChange($tableName, $fields[$name]->getColumn(), $local->getColumn());
        }
    }

    /**
     * Stop before a change of the table when an index of the file has a column that the table
     * does not have: SQLite makes such an index on a text, with no error (#578). The table has
     * the columns of the file, or with no columns key, its live columns. The names compare as
     * the database compares them.
     */
    private function checkIndexColumns(
        string $tableName,
        string $schema,
        TableDefinition $table,
        bool $tableExists
    ): void {
        if ($table->hasColumns()) {
            $columns = $table->columns();
        } elseif ($tableExists && $table->indexes() !== []) {
            $columns = self::$database->adapter->listColumns($schema, $tableName);
        } else {
            return;
        }

        $dialect = self::$database->dialect;
        $names   = array_map(
            static fn (Column $column): string => $dialect->normalColumnName($column->getName()),
            $columns
        );
        foreach ($table->indexes() as $index) {
            foreach ([...$index->getColumns(), ...$index->getInclude()] as $part) {
                if (is_string($part) && !in_array($dialect->normalColumnName($part), $names, true)) {
                    throw new IndexColumnNotInTable($tableName, $index->getName(), $part);
                }
            }
        }
    }

    /**
     * Stop before a change of the table when the file has TYPE_LONGTEXT for a JSON column of
     * MariaDB, as generate of an earlier version wrote it: the change to LONGTEXT removes the
     * check json_valid() of the column (#602). MySQL keeps no such check: the change is real.
     *
     * @param FieldDefinition[]                       $fields The columns of the file, by name
     * @param array<int|string, FieldDefinition|null> $pairs  The pairs of the column plan
     */
    private function checkJsonColumns(string $tableName, array $fields, array $pairs): void
    {
        $adapter = self::$database->adapter;
        foreach ($pairs as $name => $local) {
            $file = $fields[$name]->getColumn();
            if (
                $local?->getColumn()->getType() === Column::TYPE_JSON
                && $file->getType() === Column::TYPE_LONGTEXT
                && $adapter instanceof Mysql
                && $adapter->isMariadb()
            ) {
                throw new JsonColumnAsLongtext($file->getName(), $tableName);
            }
        }
    }

    /**
     * Stop before a change of the table when the file has ? for a character of 4 bytes of the live
     * column, as generate of an earlier version wrote it on MySQL and MariaDB: the change loses the
     * character, and with an SQL mode that is not strict, the rows lose the value with no message (#703)
     *
     * @param FieldDefinition[]                       $fields The columns of the file, by name
     * @param array<int|string, FieldDefinition|null> $pairs  The pairs of the column plan
     */
    private function checkLostTexts(string $tableName, array $fields, array $pairs): void
    {
        if (!self::$database->adapter instanceof Mysql) {
            return;
        }

        foreach (array_filter($pairs) as $name => $local) {
            $file = $fields[$name]->getColumn();
            $live = self::texts($local->getColumn());
            foreach (self::texts($file) as $index => $text) {
                if (self::isLostText($text, $live[$index] ?? null)) {
                    throw new FourByteTextLost($file->getName(), $tableName, (string) $text, (string) $live[$index]);
                }
            }
        }
    }

    /**
     * Stop before a change of the table when a rename by place has a dropped
     * column with data next to it in the table: the rename can be of the
     * dropped column (#340)
     *
     * @param FieldDefinition[]                       $fields  The columns of the file, by name
     * @param array<int|string, FieldDefinition|null> $pairs   The pairs of the column plan
     * @param string[]                                $dropped
     */
    private function checkRenamedColumns(
        string $tableName,
        string $tableSchema,
        array $fields,
        array $pairs,
        array $dropped
    ): void {
        foreach ($fields as $name => $field) {
            $pair = $pairs[$name];
            if ($pair === null || !$field->isChangedName($pair)) {
                continue;
            }

            foreach ([$pair->getPrevious(), $pair->getNext()] as $neighbor) {
                if (
                    $neighbor !== null
                    && in_array($neighbor->getName(), $dropped, true)
                    && $this->columnHasData($tableName, $tableSchema, $neighbor->getName())
                ) {
                    throw new MorphRenamesNextToDroppedColumn(
                        $tableName,
                        $pair->getName(),
                        $field->getName(),
                        $neighbor->getName()
                    );
                }
            }
        }
    }

    /**
     * Stop before a change of the table when a plain column with data becomes a STORED generated
     * column: MySQL and MariaDB write the result of the expression over the data (#655).
     * PostgreSQL has its own stop, and SQLite keeps the plain column.
     *
     * @param FieldDefinition[]                       $fields The columns of the file, by name
     * @param array<int|string, FieldDefinition|null> $pairs  The pairs of the column plan
     */
    private function checkStoredColumns(string $tableName, string $tableSchema, array $fields, array $pairs): void
    {
        if (!self::$database->adapter instanceof Mysql) {
            return;
        }

        foreach ($pairs as $name => $local) {
            $file = $fields[$name]->getColumn();
            if (
                $local !== null
                && $file->getGenerated() !== null
                && $file->isStored()
                && $local->getColumn()->getGenerated() === null
                && $this->columnHasData($tableName, $tableSchema, $local->getName())
            ) {
                throw new MorphReplacesColumnData($tableName, $local->getName(), $file->getName());
            }
        }
    }

    /**
     * True when a row of the table has a value in the column
     */
    private function columnHasData(string $tableName, string $tableSchema, string $columnName): bool
    {
        $sql = sprintf(
            'SELECT 1 FROM %s WHERE %s IS NOT NULL LIMIT 1',
            self::quotedTableName($tableName, $tableSchema),
            self::$database->adapter->getConnection()->quoteIdentifier($columnName)
        );

        return self::$database->adapter->fetchOne($sql) !== [];
    }

    /**
     * Creates a new table, then calls afterCreateTable(). In the version of run(), the foreign
     * keys of the table go to the end of the version (#344), only when the table is created. A
     * create that fails leaves no new table: the next run creates it again (#350). SQLite makes
     * the foreign keys in the CREATE TABLE, and does not examine their referenced columns (#606).
     */
    private function createNewTable(string $tableName, string $tableSchema, TableDefinition $table): void
    {
        $definition = $table->toArray();
        $references = [];
        if (self::$versionForeignKeys !== null) {
            $references = $table->references();
            unset($definition['references']);
        }

        try {
            try {
                self::$database->adapter->createTable($tableName, $tableSchema, $definition);
            } catch (Throwable $e) {
                throw new FailedToCreateTable(
                    $tableName,
                    $this->getMigrationName(),
                    $e
                );
            }

            if (self::$versionReferences !== null) {
                self::$versionReferences[] = [$tableName, $tableSchema];
            } elseif (!self::$database->dialect->changesKeys()) {
                self::checkReferencedColumns($tableName, $tableSchema);
            }

            $this->reportExpressionTexts($tableName, $tableSchema, $table->indexes());

            if (method_exists($this, 'afterCreateTable')) {
                $this->afterCreateTable();
            }
        } catch (Throwable $e) {
            $this->dropNewTable($tableName, $tableSchema);

            throw $e;
        }

        foreach ($references as $reference) {
            $this->queueForeignKey($tableName, $tableSchema, $reference);
        }

        $this->queuePartition($tableName, $tableSchema, $table->options());
    }

    /**
     * Drops each table index on an expression (#410) or with a condition (#747) that the morph drops.
     * An index that the file does not have, or has with no condition, prints a line. When the file has
     * no indexes, they do not change.
     *
     * @param array<int|string, int|string> $retyped The columns that get a new type (#794): the name in the
     *                                               table => the name in the file
     */
    private function dropExpressionIndexes(
        DialectInterface $dialect,
        string $tableName,
        string $schemaName,
        TableDefinition $file,
        array $retyped = []
    ): void {
        if (!$file->changesIndexes()) {
            return;
        }

        $fileIndexes  = $file->indexes();
        $fileSet      = Indexes::fromIterable($fileIndexes);
        $tableIndexes = self::morphIndexes($schemaName, $tableName, $fileSet);
        $tableSet     = Indexes::fromIterable($tableIndexes);
        foreach (KeyDiff::expressionIndexDrops($dialect, $fileIndexes, $tableIndexes, $retyped) as $name) {
            $fileIndex  = $fileSet->named($name);
            $tableIndex = $tableSet->named($name);
            $where      = (string) $tableIndex?->getWhere();
            if ($fileIndex === null && ($where !== '' || $tableIndex?->hasExpression())) {
                print Color::info(
                    'The index ' . $name . ' of the table ' . $tableName . ' has '
                    . ($where === '' ? 'a part on an expression' : 'a WHERE condition')
                    . ' and is not in the migration file: the morph drops it'
                );
            } elseif ($where !== '' && $fileIndex->getWhere() === '') {
                print Color::info(
                    'The index ' . $name . ' of the table ' . $tableName . " has the condition '" . $where . "' and the"
                    . ' migration file has no condition: the morph makes the index for all the rows'
                );
            }

            $this->reportLostOptions($tableName, $tableIndex, $fileIndex);
            try {
                $this->dropIndex($tableName, $schemaName, $name);
            } catch (FailedToDropIndex $error) {
                // A foreign key needs the index: morphKeys() drops it with the new keys (#790)
                if (!self::$database->adapter instanceof Mysql) {
                    throw $error;
                }
            }
        }
    }

    /**
     * In a version of run(), the definition of the foreign key goes in the list of the dropped
     * keys (#318)
     */
    private function dropForeignKey(string $tableName, string $schemaName, string $referenceName): void
    {
        $reference = null;
        if (self::$versionDroppedKeys !== null) {
            $references = References::fromIterable(self::$database->adapter->listReferences($schemaName, $tableName));
            $reference  = $references->named($referenceName);
        }

        try {
            self::$database->adapter->dropForeignKey($tableName, $schemaName, $referenceName);
        } catch (Throwable $e) {
            throw new FailedToDropForeignKey(
                $referenceName,
                $tableName,
                $this->getMigrationName(),
                $e
            );
        }

        self::keepDroppedKey($tableName, $schemaName, $reference);
    }

    /**
     * In a version of run(), the definition of the index goes in the list of the dropped keys
     * (#318)
     */
    private function dropIndex(string $tableName, string $schemaName, string $indexName): void
    {
        $index = null;
        if (self::$versionDroppedKeys !== null) {
            $indexes = Indexes::fromIterable(self::$database->adapter->listIndexes($schemaName, $tableName));
            $index   = $indexes->named($indexName);
        }

        try {
            self::$database->adapter->dropIndex($tableName, $schemaName, $indexName);
        } catch (Throwable $e) {
            throw new FailedToDropIndex(
                $indexName,
                $tableName,
                $this->getMigrationName(),
                $e
            );
        }

        self::keepDroppedKey($tableName, $schemaName, $index);
    }

    /**
     * Drops a new table whose create failed, when the version has no transaction (#350). In the
     * version transaction, the rollback removes the table, and PostgreSQL refuses SQL in a
     * transaction that has an error: the method sends no SQL. An error of the drop is ignored:
     * the caller gets the first error.
     */
    private function dropNewTable(string $tableName, string $tableSchema): void
    {
        if (self::$database->adapter->getConnection()->getTransactionFloor() > 0) {
            return;
        }

        try {
            if (self::$database->adapter->tableExists($tableName, $tableSchema)) {
                self::$database->adapter->dropTable($tableName, $tableSchema);
            }
        } catch (Throwable) {
            // The first error is the error that the caller gets
        }
    }

    /**
     * In a version of run(), the definition of the primary key goes in the list of the dropped
     * keys (#318)
     */
    private function dropPrimaryKey(string $tableName, string $schemaName): void
    {
        $primaryKey = null;
        if (self::$versionDroppedKeys !== null) {
            $indexes    = Indexes::fromIterable(self::$database->adapter->listIndexes($schemaName, $tableName));
            $primaryKey = $indexes->readPrimaryKey();
        }

        try {
            self::$database->adapter->dropPrimaryKey($tableName, $schemaName);
        } catch (Throwable $e) {
            throw new FailedToDropPrimaryKey(
                $tableName,
                $this->getMigrationName(),
                $e
            );
        }

        self::keepDroppedKey($tableName, $schemaName, $primaryKey);
    }

    /**
     * The type of the column of each field of the table, by the position of the field. A field
     * with no column in the table has no type. A name in quotes is the name of the column, and
     * the names compare with the rule of the database, for example with no case on SQLite. A
     * name in brackets has no type.
     *
     * @return array<int, string>
     */
    private function fieldTypes(DialectInterface $dialect, string $tableName, array $fields): array
    {
        $schema  = self::$database->schema;
        $columns = [];
        foreach (self::$database->adapter->listColumns($schema ?? '', $tableName) as $column) {
            $columns[$dialect->normalColumnName($column->getName())] = $column->getType();
        }

        $types = [];
        foreach ($fields as $position => $field) {
            $name = $dialect->normalColumnName(trim((string) $field, '`"'));
            if (isset($columns[$name])) {
                $types[$position] = $columns[$name];
            }
        }

        return $types;
    }

    /**
     * The name of the migration for the messages: the class name, or the file
     * name of an anonymous class
     */
    private function getMigrationName(): string
    {
        $reflection = new ReflectionClass($this);

        return $reflection->isAnonymous() ? (string) $reflection->getFileName() : $reflection->getName();
    }

    /**
     * One INSERT with the rows, in a UTC session when the rows have moments in UTC (#707)
     */
    private function insertRows(string $tableName, array $fields, string $rows, bool $utc): void
    {
        $insert = function () use ($tableName, $fields, $rows): void {
            $this->executeMultiInsert($tableName, $fields, $rows);
        };

        $utc ? self::$database->dialect->inUtc(self::$database->adapter, $insert) : $insert();
    }

    /**
     * The key steps of a table that exists, in the order of KeyDiff: the
     * foreign keys are dropped first and added last (#393). A column that leaves the primary key accepts
     * NULL only after the key steps, and ON DELETE SET NULL needs such a column (#792).
     *
     * @param FieldDefinition[] $nullFields The columns of the file that leave the primary key
     */
    private function morphKeys(
        DialectInterface $dialect,
        string $tableName,
        string $schema,
        TableDefinition $table,
        array $nullFields
    ): void {
        $fileSet      = Indexes::fromIterable($table->indexes());
        $tableIndexes = self::morphIndexes($schema, $tableName, $fileSet);
        $diff         = KeyDiff::between(
            $dialect,
            $schema,
            $table,
            $tableIndexes,
            self::$database->adapter->listReferences($schema, $tableName)
        );

        foreach ($diff->dropForeignKeys as $name) {
            $this->dropForeignKey($tableName, $schema, $name);
        }

        $tableSet = Indexes::fromIterable($tableIndexes);
        try {
            foreach ($diff->dropForeignKeyIndexes as $name) {
                $this->dropIndex($tableName, $schema, $name);
            }

            foreach ($diff->dropIndexes as $name) {
                $this->reportLostOptions($tableName, $tableSet->named($name), $fileSet->named($name));
                $this->dropIndex($tableName, $schema, $name);
            }

            if ($diff->dropPrimaryKey) {
                $this->reportLostOptions($tableName, $tableSet->readPrimaryKey(), $diff->addPrimaryKey);
                $this->dropPrimaryKey($tableName, $schema);
            }

            if ($diff->addPrimaryKey !== null) {
                $this->addPrimaryKey($tableName, $schema, $diff->addPrimaryKey);
            }

            foreach ($diff->addIndexes as $index) {
                $this->addIndex($tableName, $schema, $index);
            }
        } catch (FailedToDropIndex | FailedToDropPrimaryKey $error) {
            $this->replaceKeys($tableName, $schema, $diff, $error);
        }

        foreach ($nullFields as $field) {
            try {
                self::$database->adapter->modifyColumn(
                    $tableName,
                    $schema,
                    $field->getColumn(),
                    $field->withNotNull()->getColumn()
                );
            } catch (Throwable $e) {
                throw new FailedToModifyColumn($field->getName(), $tableName, $this->getMigrationName(), $e);
            }
        }

        foreach ($diff->addForeignKeys as $reference) {
            $this->queueForeignKey($tableName, $schema, $reference);
        }

        $this->reportExpressionTexts($tableName, $schema, $diff->addIndexes);
    }

    /**
     * Adds the foreign key, or keeps it for the end of the version of run() (#344). A second morph
     * of the table in the version gives the add again, because the foreign key does not exist
     * yet: the list keeps one item for each table and foreign key name. All the tables of a run
     * have the schema of the config.
     */
    private function queueForeignKey(string $tableName, string $schemaName, Reference $reference): void
    {
        if (self::$versionForeignKeys === null) {
            $this->addForeignKey($tableName, $schemaName, $reference);

            return;
        }

        $item = [$this, $tableName, $schemaName, $reference];
        if ($reference->getName() === '') {
            self::$versionForeignKeys[] = $item;

            return;
        }

        self::$versionForeignKeys[$tableName . '.' . $reference->getName()] = $item;
    }

    /**
     * A new partition: the attach to its partitioned table goes to the end of the version of
     * run(), after the tables and before the foreign keys (#443). With no list, the attach is at
     * once.
     */
    private function queuePartition(string $tableName, string $schemaName, array $options): void
    {
        if (!isset($options[Postgresql::PARTITION_OF], $options[Postgresql::PARTITION_BOUND])) {
            return;
        }

        $parent = $options[Postgresql::PARTITION_OF];
        $bound  = $options[Postgresql::PARTITION_BOUND];
        if (self::$versionPartitions === null) {
            $this->attachPartition($tableName, $schemaName, $parent, $bound);

            return;
        }

        self::$versionPartitions[] = [$this, $tableName, $schemaName, $parent, $bound];
    }

    /**
     * The column renames of the morph of a table that exists, with the pairs of the morph: the new
     * name of each column by its old name (#438)
     *
     * @param Column[] $columns The columns of the file
     *
     * @return array<int|string, string>
     */
    private function renamedColumns(DialectInterface $dialect, string $schema, string $tableName, array $columns): array
    {
        return ColumnPlan::between(
            self::fieldDefinitions($dialect, $columns),
            self::fieldDefinitions($dialect, self::$database->adapter->listColumns($schema, $tableName))
        )->renames;
    }

    /**
     * MySQL: the server refused the drop of a key that a foreign key or an AUTO_INCREMENT column needs. The
     * drops that are left and the adds go in one statement, in which a new key can take its place (#790).
     */
    private function replaceKeys(
        string $tableName,
        string $schemaName,
        KeyDiff $diff,
        FailedToDropIndex|FailedToDropPrimaryKey $error
    ): void {
        $adapter = self::$database->adapter;
        if (!$adapter instanceof Mysql || ($diff->addPrimaryKey === null && $diff->addIndexes === [])) {
            throw $error;
        }

        $drops = [];
        try {
            $indexes = Indexes::fromIterable($adapter->listIndexes($schemaName, $tableName));
            $drops   = array_values(
                array_intersect([...$diff->dropForeignKeyIndexes, ...$diff->dropIndexes], $indexes->names())
            );
            $adapter->replaceKeys(
                $tableName,
                $schemaName,
                $drops,
                $diff->dropPrimaryKey,
                $diff->addPrimaryKey,
                $diff->addIndexes
            );
        } catch (Throwable $e) {
            throw match (true) {
                // MariaDB refuses the copy with this number: the first error tells the cause
                str_contains($e->getMessage(), 'errno: 150') => $error,
                $drops !== [] => new FailedToDropIndex($drops[0], $tableName, $this->getMigrationName(), $e),
                $error instanceof FailedToDropPrimaryKey
                    => new FailedToDropPrimaryKey($tableName, $this->getMigrationName(), $e),
                default => $error,
            };
        }

        foreach ($drops as $name) {
            self::keepDroppedKey($tableName, $schemaName, $indexes->named($name));
        }

        if ($diff->dropPrimaryKey) {
            self::keepDroppedKey($tableName, $schemaName, $indexes->readPrimaryKey());
        }
    }

    /**
     * After the add of indexes: a line for each part on an expression, for each condition (#747), and for
     * each collation (#794) that the database gives with another text. The morph compares the texts, and
     * makes such an index again on each run (#410).
     *
     * @param Index[] $indexes The indexes of the file that the morph added
     */
    private function reportExpressionTexts(string $tableName, string $schemaName, array $indexes): void
    {
        $expressions = array_filter(
            $indexes,
            static fn (Index $index): bool => $index->hasExpression()
                || $index->getWhere() !== ''
                || $index->getCollations() !== []
        );
        if ($expressions === []) {
            return;
        }

        $dialect      = self::$database->dialect;
        $tableIndexes = Indexes::fromIterable(self::$database->adapter->listIndexes($schemaName, $tableName));
        foreach ($expressions as $index) {
            $tableIndex = $tableIndexes->named($index->getName());
            $where      = (string) $tableIndex?->getWhere();
            if ($where !== $dialect->normalExpression($index->getWhere())) {
                print Color::info(
                    'The index ' . $index->getName() . ' of the table ' . $tableName . ": the database gives the"
                    . " condition '" . $where . "' for '" . $index->getWhere() . "'. Write the text of the database"
                    . ' in the migration file, else each run makes the index again.'
                );
            }

            // The normal form has no default collation of the server (#794)
            $fileForm   = $dialect->normalizeIndex($index);
            $tableForm  = $tableIndex === null ? null : $dialect->normalizeIndex($tableIndex);
            $collations = $tableForm?->getCollations() ?? [];
            foreach ($fileForm?->getCollations() ?? [] as $column => $collation) {
                $tableCollation = $collations[$column] ?? null;
                if ($tableCollation !== $collation) {
                    print Color::info(
                        'The index ' . $index->getName() . ' of the table ' . $tableName . ': the database gives '
                        . ($tableCollation === null ? 'no collation' : "the collation '" . $tableCollation . "'")
                        . " for '" . $collation . "' of the column '" . $column . "'. Write this in the migration file,"
                        . ' else each run makes the index again.'
                    );
                }
            }

            $fileParts  = $fileForm?->getColumns() ?? [];
            $tableParts = $tableForm?->getColumns() ?? [];
            foreach ($index->getColumns() as $position => $part) {
                $filePart  = $fileParts[$position] ?? null;
                $tablePart = $tableParts[$position] ?? null;
                if (
                    !$part instanceof IndexExpression
                    || ($tablePart instanceof IndexExpression
                        && $filePart instanceof IndexExpression
                        && $tablePart->getText() === $filePart->getText())
                ) {
                    continue;
                }

                // A column name is not an expression with the same text
                $collation = is_string($tablePart) ? $tableIndex?->getCollations()[$tablePart] ?? '' : '';
                $message   = is_string($tablePart)
                    ? "the database makes the expression '" . $part->getText() . "' a part on the column '"
                        . $tablePart . ($collation === ''
                            ? "'. Write the column name"
                            : "' with the collation '" . $collation . "'. Write the column name and the collation")
                        . ' in the migration file'
                    : "the database gives the expression '" . $tablePart?->getText() . "' for '"
                        . $part->getText() . "'. Write the text of the database in the migration file";
                print Color::info(
                    'The index ' . $index->getName() . ' of the table ' . $tableName . ': ' . $message
                    . ', else each run makes the index again.'
                );
            }
        }
    }

    /**
     * Before the drop of an index that the morph makes again: a line when the file, for example of an earlier
     * version, does not have the INCLUDE columns or the NULLS NOT DISTINCT of the table (#786), its UNIQUE
     * rule (#792), or the collation of a part (#794)
     */
    private function reportLostOptions(string $tableName, ?Index $tableIndex, ?Index $fileIndex): void
    {
        if ($tableIndex === null || $fileIndex === null) {
            return;
        }

        $lost = [];
        if ($tableIndex->isUnique() && !$fileIndex->isUnique()) {
            $lost[] = 'a UNIQUE rule';
        }

        if ($tableIndex->getInclude() !== [] && $fileIndex->getInclude() === []) {
            $lost[] = 'INCLUDE columns';
        }

        if ($tableIndex->isNullsNotDistinct() && !$fileIndex->isNullsNotDistinct()) {
            $lost[] = 'NULLS NOT DISTINCT';
        }

        $fileParts      = $fileIndex->getColumns();
        $fileCollations = $fileIndex->getCollations();
        foreach ($tableIndex->getCollations() as $column => $collation) {
            if (in_array((string) $column, $fileParts, true) && !isset($fileCollations[$column])) {
                $lost[] = 'the collation ' . $collation . " for the column '" . $column . "'";
            }
        }

        // The collation of an expression is in its text. Such a text can be a column name, also in quotes.
        $fileTexts = [];
        foreach ($fileParts as $part) {
            $fileTexts[] = is_string($part) ? $part : $part->getText();
            $fileTexts[] = is_string($part) ? self::$database->dialect->quoteIdentifier($part) : '';
        }

        foreach ($tableIndex->getColumns() as $part) {
            $text = is_string($part) ? '' : $part->getText();
            $base = preg_replace('/\s*\bCOLLATE\s*(?:[^\s"\'()]|"[^"]*")+\z/i', '', $text);
            if (!in_array($text, $fileTexts, true) && in_array($base, $fileTexts, true)) {
                $lost[] = "the collation in the expression '" . $text . "'";
            }
        }

        if ($lost !== []) {
            print Color::info(
                'The index ' . $tableIndex->getName() . ' of the table ' . $tableName . ' has '
                . implode(' and ', $lost) . ' and the index of the migration file does not: the morph makes the'
                . ' index of the file'
            );
        }
    }
}
