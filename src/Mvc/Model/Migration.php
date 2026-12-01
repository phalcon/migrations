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
use PDOException;
use Phalcon\Migrations\Console\Color;
use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Adapter\Sqlite;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\FieldDefinition;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\PhalconColumnBridge;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\Db\UnknownColumnTypeException;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Generator\Snippet;
use Phalcon\Migrations\Listeners\DbProfilerListener;
use Phalcon\Migrations\Migration\Action\Generate as GenerateAction;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Utils\Camelize;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection as VersionCollection;
use Phalcon\Migrations\Version\ItemInterface;
use PhpToken;
use ReflectionClass;
use Throwable;

use function array_intersect;
use function array_keys;
use function array_map;
use function class_exists;
use function count;
use function fclose;
use function fgetcsv;
use function file_exists;
use function file_get_contents;
use function fopen;
use function implode;
use function in_array;
use function is_object;
use function method_exists;
use function preg_match;
use function realpath;
use function rtrim;
use function sprintf;
use function strcasecmp;
use function stripslashes;
use function strtolower;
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

    private static AdapterInterface $adapter;

    /**
     * The config of the adapter of setup()
     */
    private static ?Config $adapterConfig = null;

    /**
     * The collect mode of getTableDefinition(): morphTable() keeps the
     * definitions here and changes nothing
     */
    private static ?array $collected = null;

    /**
     * @var Config
     */
    private static Config $databaseConfig;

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
     * Empty each table before batchInsert() loads its data
     */
    private static bool $truncate = false;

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
            throw RuntimeException::unspecifiedDatabaseAdapter();
        }

        $connection = Connection::fromConfig($config);

        if ($verbose && Migrations::isConsole()) {
            (new DbProfilerListener())->attach($connection);
        }

        self::$adapter        = AdapterFactory::create($connection);
        self::$adapterConfig  = $config;
        self::$databaseConfig = $config;
        self::$migrationsDirs = [];
    }

    /**
     * @throws UnknownColumnTypeException
     */
    public static function generate(
        ItemInterface $version,
        string $table,
        string|null $exportData = null,
        array $exportTables = [],
        bool $skipRefSchema = false
    ): string {
        $snippet       = new Snippet();
        $adapter       = strtolower((string) self::$databaseConfig->adapter);
        $defaultSchema = self::resolveDbSchema(self::$databaseConfig);

        $columns    = self::$adapter->listColumns($defaultSchema ?? '', $table);
        $indexes    = self::$adapter->listIndexes($defaultSchema ?? '', $table);
        $references = self::$adapter->listReferences($defaultSchema ?? '', $table);
        $options    = self::$adapter->getTableOptions($defaultSchema ?? '', $table);

        $shouldExportDataFromTable = in_array($table, $exportTables, true);

        $generateAction = new GenerateAction(
            $adapter,
            $columns,
            $indexes,
            $references,
            $options
        );

        $generateAction->createEntity('', false, self::$namespace)
                       ->addMorph($snippet, $table, $skipRefSchema, self::$skipAI)
                       ->addUp($table, $exportData, $shouldExportDataFromTable)
                       ->addDown($table, $exportData, $shouldExportDataFromTable)
                       ->addAfterCreateTable($table, $exportData)
                       ->createDumpFiles(
                           $table,
                           self::$migrationPath,
                           self::$adapter,
                           $version,
                           $exportData,
                           $shouldExportDataFromTable
                       );

        return $generateAction->getCode();
    }

    /**
     * @throws UnknownColumnTypeException
     */
    /**
     * @param array $skipTables Tables with no migration (for example the log table)
     */
    public static function generateAll(
        ItemInterface $version,
        ?string $exportData = null,
        array $exportTables = [],
        bool $skipRefSchema = false,
        array $skipTables = []
    ): array {
        $classDefinition = [];
        $schema          = self::resolveDbSchema(self::$databaseConfig);

        foreach (self::$adapter->listTables($schema ?? '') as $table) {
            foreach ($skipTables as $skipTable) {
                if (self::isSameTable(self::$databaseConfig, (string) $table, (string) $skipTable)) {
                    continue 2;
                }
            }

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

    public static function getAdapter(): AdapterInterface
    {
        return self::$adapter;
    }

    /**
     * The adapter of setup() when the model has this config: an action uses
     * one connection for the migration and the log (decision D4.4)
     */
    public static function getAdapterFor(Config $config): ?AdapterInterface
    {
        return self::$adapterConfig === $config ? self::$adapter : null;
    }

    public static function getSchema(): ?string
    {
        return self::resolveDbSchema(self::$databaseConfig);
    }

    /**
     * @throws RuntimeException
     */
    /**
     * The definition of the table at the version, from the newest migration
     * file of the table with a morph(). The database does not change: only the
     * morphTable() call of the morph() is collected.
     *
     * @throws RuntimeException
     */
    public static function getTableDefinition(ItemInterface $version, string $tableName): ?array
    {
        $migration = self::createPrevClassWithMorphMethod($version, $tableName);
        if ($migration === null || !method_exists($migration, 'morph')) {
            return null;
        }

        self::$collected = [];
        try {
            $migration->morph();
            $definition = self::collectedDefinition($tableName);
        } finally {
            self::$collected = null;
        }

        return $definition;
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
     * Two names of one table. PostgreSQL keeps the case of the quoted names.
     * SQLite, and MySQL with lower_case_table_names, do not.
     */
    public static function isSameTable(Config $config, string $first, string $second): bool
    {
        if (strtolower((string) $config->adapter) === self::DB_ADAPTER_POSTGRESQL) {
            return $first === $second;
        }

        return strcasecmp($first, $second) === 0;
    }

    public static function migrate(
        string $tableName,
        ?ItemInterface $fromVersion = null,
        ?ItemInterface $toVersion = null,
        bool $skipForeignChecks = false
    ): void {
        $fromVersion = $fromVersion ?: VersionCollection::createItem($fromVersion);
        $toVersion   = $toVersion ?: VersionCollection::createItem($toVersion);

        if (VersionCollection::compare($fromVersion, $toVersion) === 0) {
            return;
        }

        $driver   = strtolower(self::$adapter->getConnection()->getDriverName());
        $previous = $skipForeignChecks ? self::turnOffForeignKeyChecks($driver) : null;

        try {
            if (VersionCollection::compare($fromVersion, $toVersion) < 0) {
                $toMigration = self::createClass($toVersion, $tableName);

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
            } else {
                $fromMigration = self::createClass($fromVersion, $tableName);
                if ($fromMigration !== null && method_exists($fromMigration, 'down')) {
                    $fromMigration->down();
                    if (method_exists($fromMigration, 'afterDown')) {
                        $fromMigration->afterDown();
                    }
                }

                $toMigration = self::createPrevClassWithMorphMethod($toVersion, $tableName);
                if ($toMigration !== null && method_exists($toMigration, 'morph')) {
                    $toMigration->morph();
                }
            }
        } finally {
            // The value of before, also after an error
            if ($previous !== null) {
                self::putBackForeignKeyChecks($driver, $previous);
            }
        }
    }

    /**
     * The default state of the model, except the connection: each action of
     * Migrations calls it at its start (many actions in one process, D4.3)
     */
    public static function reset(): void
    {
        self::$collected      = null;
        self::$migrationPath  = '';
        self::$migrationsDirs = [];
        self::$namespace      = '';
        self::$skipAI         = true;
        self::$skippedFolders = [];
        self::$truncate       = false;
    }

    public static function resolveDbSchema(Config $config): ?string
    {
        if ($config->schema !== null) {
            return $config->schema;
        }

        $adapter = strtolower((string) $config->adapter);
        if (self::DB_ADAPTER_POSTGRESQL === $adapter) {
            return 'public';
        }

        if (self::DB_ADAPTER_SQLITE === $adapter) {
            return null;
        }

        return $config->dbname;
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
                throw RuntimeException::versionFolderNotFullVersion($filename, $dir, $version->getVersion());
            }

            $versions[] = $version;
        }

        return $versions;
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

    private static function collectedDefinition(string $tableName): ?array
    {
        return self::$collected[$tableName] ?? null;
    }

    /**
     * The column of the migration file for the compare with the table. SQLite
     * makes TEXT of a TYPE_VARCHAR column, and reads TEXT as TYPE_TEXT with no
     * size (decision D1.2). The DDL of SQLite is the same for the two types.
     */
    private static function columnToCompare(Column $column): Column
    {
        if (!self::$adapter instanceof Sqlite || $column->getType() !== Column::TYPE_VARCHAR) {
            return $column;
        }

        $definition = [
            'type'              => Column::TYPE_TEXT,
            'notNull'           => $column->isNotNull(),
            'unsigned'          => $column->isUnsigned(),
            'autoIncrement'     => $column->isAutoIncrement(),
            'primary'           => $column->isPrimary(),
            'first'             => $column->isFirst(),
            'after'             => $column->getAfterPosition(),
            'comment'           => $column->getComment(),
            'onUpdate'          => $column->getOnUpdate(),
            'options'           => $column->getOptions(),
            'defaultExpression' => $column->isDefaultExpression(),
        ];
        if ($column->hasDefault()) {
            $definition['default'] = $column->getDefault();
        }

        return new Column($column->getName(), $definition);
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
                throw RuntimeException::migrationNotReturned($fileName);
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
        $className = (new Camelize())->__invoke($tableName) . 'Migration_' . $version->getStamp();

        // A generated file can have a namespace (the "namespace" option)
        if (preg_match('/^namespace\s+([\w\\\\]+)\s*;/m', (string) file_get_contents($fileName), $matches) === 1) {
            $className = $matches[1] . '\\' . $className;
        }

        if (class_exists($className, false)) {
            // The class can come from this file (an earlier load), not from another file
            $declaredIn = (string) (new ReflectionClass($className))->getFileName();
            if (realpath($declaredIn) !== realpath($fileName)) {
                throw RuntimeException::migrationClassDeclared($className, $fileName, $declaredIn);
            }
        } else {
            include_once $fileName;
            if (!class_exists($className)) {
                throw RuntimeException::migrationClassNotFound($className, $fileName);
            }
        }

        /** @var Migration $migration */
        $migration = new $className($version);

        return $migration;
    }

    /**
     * @throws RuntimeException
     */
    private static function createPrevClassWithMorphMethod(
        ItemInterface $toVersion,
        string $tableName
    ): ?Migration {
        $prevVersions = [];
        foreach (self::$migrationsDirs !== [] ? self::$migrationsDirs : [self::$migrationPath] as $dir) {
            foreach (self::scanForVersions($dir) as $prevVersion) {
                if (VersionCollection::compare($prevVersion, $toVersion) <= 0) {
                    $prevVersion->setPath(rtrim($dir, '\\/'));
                    $prevVersions[] = $prevVersion;
                }
            }
        }

        $prevVersions = VersionCollection::sortDesc($prevVersions);
        foreach ($prevVersions as $prevVersion) {
            $migration = self::createClass($prevVersion, $tableName);
            if (is_object($migration) && method_exists($migration, 'morph')) {
                return $migration;
            }
        }

        return null;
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
     * Puts back the value of the foreign key checks of before the migration
     */
    private static function putBackForeignKeyChecks(string $driver, string $previous): void
    {
        if ($driver === 'mysql') {
            self::$adapter->execute('SET FOREIGN_KEY_CHECKS=' . (int) $previous);

            return;
        }

        self::$adapter->execute('SET session_replication_role = ' . self::$adapter->quote($previous));
    }

    /**
     * Turns off the foreign key checks for the migration. Gives the value of
     * before, or null for a driver with no such checks (SQLite).
     *
     * @throws RuntimeException
     */
    private static function turnOffForeignKeyChecks(string $driver): ?string
    {
        if ($driver === 'mysql') {
            $previous = (string) self::$adapter->fetchOne('SELECT @@FOREIGN_KEY_CHECKS AS checks')['checks'];
            self::$adapter->execute('SET FOREIGN_KEY_CHECKS=0');

            return $previous;
        }

        if ($driver !== 'pgsql') {
            return null;
        }

        $previous = (string) self::$adapter->fetchOne(
            "SELECT current_setting('session_replication_role') AS role"
        )['role'];
        try {
            self::$adapter->execute("SET session_replication_role = 'replica'");
        } catch (PDOException $exception) {
            // A role that is not a superuser, and has no SET privilege on the parameter
            if ($exception->getCode() === '42501') {
                throw RuntimeException::skipForeignChecksNeedsPrivilege($exception->getMessage());
            }

            throw $exception;
        }

        return $previous;
    }

    public function batchDelete(string $tableName): void
    {
        $migrationData = self::$migrationPath . $this->version . '/' . $tableName . '.dat';
        if (!file_exists($migrationData)) {
            return;
        }

        // The rollback of the data empties the table (the behavior of 2.x)
        self::$adapter->execute(
            'DELETE FROM ' . self::$adapter->getConnection()->quoteIdentifier($tableName)
        );
    }

    public function batchInsert(string $tableName, array $fields, int $size = 1024): void
    {
        $migrationData = self::$migrationPath . $this->version . '/' . $tableName . '.dat';
        if (!file_exists($migrationData)) {
            return;
        }

        $connection = self::$adapter;
        $connection->begin();

        $str          = '';
        $pointer      = 1;
        $booleans     = $this->booleanFields($tableName, $fields);
        $batchHandler = fopen($migrationData, 'r');
        try {
            // DELETE, not TRUNCATE: on MySQL, TRUNCATE ends the transaction
            if (self::$truncate) {
                $connection->execute('DELETE FROM ' . $connection->getConnection()->quoteIdentifier($tableName));
            }

            while (($line = fgetcsv($batchHandler, null, ',', '"', '\\')) !== false) {
                $values = array_map(
                    static function ($value, $position) use ($connection, $booleans) {
                        if ($value === null || $value === 'NULL') {
                            return 'NULL';
                        }

                        // An older file wrote a boolean false as an empty field
                        if ($value === '' && isset($booleans[$position])) {
                            return $connection->quote('0');
                        }

                        return $connection->quote(stripslashes($value));
                    },
                    $line,
                    array_keys($line)
                );

                $str .= sprintf('(%s),', implode(',', $values));
                if ($pointer === $size) {
                    $this->executeMultiInsert($tableName, $fields, $str);
                    $str     = '';
                    $pointer = 1;
                } else {
                    $pointer++;
                }

                unset($line, $values);
            }

            if ($str !== '') {
                $this->executeMultiInsert($tableName, $fields, $str);
            }
        } catch (Throwable $e) {
            $connection->rollback();

            throw $e;
        } finally {
            fclose($batchHandler);
        }

        $connection->commit();
    }

    public function getConnection(): AdapterInterface
    {
        return self::$adapter;
    }

    public function morphTable(string $tableName, array $definition): void
    {
        $schema      = self::resolveDbSchema(self::$databaseConfig);
        $tableExists = self::$adapter->tableExists($tableName, $schema ?? '');
        $tableSchema = (string) $schema;

        if (isset($definition['columns'])) {
            if (count($definition['columns']) === 0) {
                throw RuntimeException::tableMustHaveAtLeastOneColumn();
            }

            $fields        = [];
            $previousField = null;
            foreach ($definition['columns'] as $key => $tableColumn) {
                if (!$tableColumn instanceof Column) {
                    // Transparently convert Phalcon\Db\Column objects from pre-upgrade migration files
                    if (is_object($tableColumn) && method_exists($tableColumn, 'getType')) {
                        $tableColumn                    = PhalconColumnBridge::fromPhalcon($tableColumn);
                        $definition['columns'][$key]    = $tableColumn;
                    } else {
                        throw RuntimeException::tableMustHaveAtLeastOneColumn();
                    }
                }

                $field = new FieldDefinition(self::columnToCompare($tableColumn));
                $field->setPrevious($previousField);
                if ($previousField !== null) {
                    $previousField->setNext($field);
                }

                $previousField                     = $field;
                $fields[$field->getName()]         = $field;
            }

            foreach ($definition['indexes'] ?? [] as $key => $index) {
                if (!$index instanceof Index && is_object($index) && method_exists($index, 'getName')) {
                    $definition['indexes'][$key] = new Index(
                        $index->getName(),
                        $index->getColumns(),
                        (string) $index->getType()
                    );
                }
            }

            foreach ($definition['references'] ?? [] as $key => $ref) {
                if (!$ref instanceof Reference && is_object($ref) && method_exists($ref, 'getName')) {
                    $definition['references'][$key] = new Reference($ref->getName(), [
                        'referencedTable'   => $ref->getReferencedTable(),
                        'referencedSchema'  => $ref->getReferencedSchema(),
                        'columns'           => $ref->getColumns(),
                        'referencedColumns' => $ref->getReferencedColumns(),
                        'onUpdate'          => $ref->getOnUpdate(),
                        'onDelete'          => $ref->getOnDelete(),
                    ]);
                }
            }

            // The collect mode of getTableDefinition()
            if (self::$collected !== null) {
                self::$collected[$tableName] = $definition;

                return;
            }

            if ($tableExists) {
                $localFields   = [];
                $previousField = null;
                foreach (self::$adapter->listColumns($schema ?? '', $tableName) as $localColumn) {
                    $field = new FieldDefinition($localColumn);
                    $field->setPrevious($previousField);
                    if ($previousField !== null) {
                        $previousField->setNext($field);
                    }

                    $previousField                 = $field;
                    $localFields[$field->getName()] = $field;
                }

                foreach ($fields as $fieldDefinition) {
                    $localFieldDefinition = $fieldDefinition->getPairedDefinition($localFields);
                    if ($localFieldDefinition === null) {
                        try {
                            self::$adapter->addColumn(
                                $tableName,
                                $tableSchema,
                                $fieldDefinition->getColumn()
                            );
                        } catch (Throwable $e) {
                            throw RuntimeException::failedToAddColumn(
                                $fieldDefinition->getName(),
                                $tableName,
                                $this->getMigrationName(),
                                $e->getMessage()
                            );
                        }

                        continue;
                    }

                    if ($fieldDefinition->isChanged($localFieldDefinition)) {
                        try {
                            self::$adapter->modifyColumn(
                                $tableName,
                                $tableSchema,
                                $fieldDefinition->getColumn(),
                                $localFieldDefinition->getColumn()
                            );
                        } catch (Throwable $e) {
                            throw RuntimeException::failedToModifyColumn(
                                $fieldDefinition->getName(),
                                $tableName,
                                $this->getMigrationName(),
                                $e->getMessage()
                            );
                        }
                    }
                }

                $droppedColumns = [];
                foreach ($localFields as $fieldDefinition) {
                    if ($fieldDefinition->getPairedDefinition($fields) === null) {
                        $droppedColumns[] = $fieldDefinition->getName();
                    }
                }

                // A foreign key on a column stops the drop of the column (MySQL)
                if ($droppedColumns !== []) {
                    foreach (self::$adapter->listReferences($schema ?? '', $tableName) as $reference) {
                        if (array_intersect($reference->getColumns(), $droppedColumns) === []) {
                            continue;
                        }

                        try {
                            self::$adapter->dropForeignKey($tableName, $tableSchema, $reference->getName());
                        } catch (Throwable $e) {
                            throw RuntimeException::failedToDropForeignKey(
                                $reference->getName(),
                                $tableName,
                                $this->getMigrationName(),
                                $e->getMessage()
                            );
                        }
                    }
                }

                foreach ($droppedColumns as $columnName) {
                    try {
                        self::$adapter->dropColumn($tableName, $tableSchema, $columnName);
                    } catch (Throwable $e) {
                        throw RuntimeException::failedToDropColumn(
                            $columnName,
                            $tableName,
                            $this->getMigrationName(),
                            $e->getMessage()
                        );
                    }
                }
            } else {
                try {
                    self::$adapter->createTable($tableName, $tableSchema, $definition);
                } catch (Throwable $e) {
                    throw RuntimeException::failedToCreateTable(
                        $tableName,
                        $this->getMigrationName(),
                        $e->getMessage()
                    );
                }

                if (method_exists($this, 'afterCreateTable')) {
                    $this->afterCreateTable();
                }
            }
        }

        if (isset($definition['references']) && $tableExists) {
            $references = [];
            foreach ($definition['references'] as $ref) {
                $references[$ref->getName()] = $ref;
            }

            $localReferences  = [];
            foreach (self::$adapter->listReferences($schema ?? '', $tableName) as $activeRef) {
                $localReferences[$activeRef->getName()] = [
                    'columns'           => $activeRef->getColumns(),
                    'referencedTable'   => $activeRef->getReferencedTable(),
                    'referencedSchema'  => $activeRef->getReferencedSchema(),
                    'referencedColumns' => $activeRef->getReferencedColumns(),
                ];
            }

            // The foreign key is on the table in its own schema. The referenced
            // schema is only for the REFERENCES part.
            foreach ($definition['references'] as $tableReference) {
                if (!isset($localReferences[$tableReference->getName()])) {
                    try {
                        self::$adapter->addForeignKey($tableName, $tableSchema, $tableReference);
                    } catch (Throwable $e) {
                        throw RuntimeException::failedToAddForeignKey(
                            $tableReference->getName(),
                            $tableName,
                            $this->getMigrationName(),
                            $e->getMessage()
                        );
                    }

                    continue;
                }

                $local   = $localReferences[$tableReference->getName()];
                $changed = $tableReference->getReferencedTable() !== $local['referencedTable']
                    || count($tableReference->getColumns()) !== count($local['columns'])
                    || count($tableReference->getReferencedColumns()) !== count($local['referencedColumns']);

                if (!$changed) {
                    foreach ($tableReference->getColumns() as $col) {
                        if (!in_array($col, $local['columns'], true)) {
                            $changed = true;
                            break;
                        }
                    }
                }

                if (!$changed) {
                    foreach ($tableReference->getReferencedColumns() as $col) {
                        if (!in_array($col, $local['referencedColumns'], true)) {
                            $changed = true;
                            break;
                        }
                    }
                }

                if ($changed) {
                    try {
                        self::$adapter->dropForeignKey($tableName, $tableSchema, $tableReference->getName());
                    } catch (Throwable $e) {
                        throw RuntimeException::failedToDropForeignKey(
                            $tableReference->getName(),
                            $tableName,
                            $this->getMigrationName(),
                            $e->getMessage()
                        );
                    }

                    try {
                        self::$adapter->addForeignKey($tableName, $tableSchema, $tableReference);
                    } catch (Throwable $e) {
                        throw RuntimeException::failedToAddForeignKey(
                            $tableReference->getName(),
                            $tableName,
                            $this->getMigrationName(),
                            $e->getMessage()
                        );
                    }
                }
            }

            foreach ($localReferences as $refName => $_) {
                if (!isset($references[$refName])) {
                    try {
                        self::$adapter->dropForeignKey($tableName, $tableSchema, $refName);
                    } catch (Throwable $e) {
                        throw RuntimeException::failedToDropForeignKey(
                            $refName,
                            $tableName,
                            $this->getMigrationName(),
                            $e->getMessage()
                        );
                    }
                }
            }
        }

        if (isset($definition['indexes']) && $tableExists) {
            $indexes = [];
            foreach ($definition['indexes'] as $idx) {
                $indexes[$idx->getName()] = $idx;
            }

            $localIndexes = [];
            foreach (self::$adapter->listIndexes($schema ?? '', $tableName) as $actualIndex) {
                $localIndexes[$actualIndex->getName()] = $actualIndex->getColumns();
            }

            foreach ($definition['indexes'] as $tableIndex) {
                if (!isset($localIndexes[$tableIndex->getName()])) {
                    if (
                        $tableIndex->getName() === 'PRIMARY'
                        || $tableIndex->getType() === Index::TYPE_PRIMARY
                        || $tableIndex->getType() === Index::TYPE_PRIMARY_ALT
                    ) {
                        $this->addPrimaryKey($tableName, $tableSchema, $tableIndex);
                    } else {
                        $this->addIndex($tableName, $tableSchema, $tableIndex);
                    }
                } else {
                    $changed = count($tableIndex->getColumns()) !== count($localIndexes[$tableIndex->getName()]);
                    if (!$changed) {
                        foreach ($tableIndex->getColumns() as $col) {
                            if (!in_array($col, $localIndexes[$tableIndex->getName()], true)) {
                                $changed = true;
                                break;
                            }
                        }
                    }

                    if ($changed) {
                        if (
                            $tableIndex->getName() === 'PRIMARY'
                            || $tableIndex->getType() === Index::TYPE_PRIMARY
                            || $tableIndex->getType() === Index::TYPE_PRIMARY_ALT
                        ) {
                            $this->dropPrimaryKey($tableName, $tableSchema);
                            $this->addPrimaryKey($tableName, $tableSchema, $tableIndex);
                        } else {
                            $this->dropIndex($tableName, $tableSchema, $tableIndex->getName());
                            $this->addIndex($tableName, $tableSchema, $tableIndex);
                        }
                    }
                }
            }

            foreach ($localIndexes as $indexName => $_) {
                if (!isset($indexes[$indexName])) {
                    $this->dropIndex($tableName, $tableSchema, $indexName);
                }
            }
        }
    }

    protected function executeMultiInsert(string $table, array $columns, string $values): void
    {
        $connection = self::$adapter->getConnection();
        $cols       = implode(',', array_map(
            // A name in quotes (a hand-written file) stays as it is
            static fn ($column): string => preg_match('/^([`"]).*\\1$/s', (string) $column) === 1
                ? (string) $column
                : $connection->quoteIdentifier((string) $column),
            $columns
        ));
        $query = sprintf(
            "INSERT INTO %s (%s) VALUES %s",
            $connection->quoteIdentifier($table),
            $cols,
            rtrim($values, ',') . ';'
        );

        self::$adapter->execute($query);
    }

    private function addIndex(string $tableName, string $schemaName, Index $index): void
    {
        try {
            self::$adapter->addIndex($tableName, $schemaName, $index);
        } catch (Throwable $e) {
            throw RuntimeException::failedToAddIndex(
                $index->getName(),
                $tableName,
                $this->getMigrationName(),
                $e->getMessage()
            );
        }
    }

    private function addPrimaryKey(string $tableName, string $schemaName, Index $index): void
    {
        try {
            self::$adapter->addPrimaryKey($tableName, $schemaName, $index);
        } catch (Throwable $e) {
            throw RuntimeException::failedToAddPrimaryKey(
                $index->getName(),
                $tableName,
                $this->getMigrationName(),
                $e->getMessage()
            );
        }
    }

    /**
     * The positions of the fields of a boolean column of the table
     */
    private function booleanFields(string $tableName, array $fields): array
    {
        $schema   = self::resolveDbSchema(self::$databaseConfig);
        $columns  = self::$adapter->listColumns($schema ?? '', $tableName);
        $booleans = [];
        foreach ($fields as $position => $field) {
            $name = trim((string) $field, '`"');
            if (isset($columns[$name]) && $columns[$name]->getType() === Column::TYPE_BOOLEAN) {
                $booleans[$position] = true;
            }
        }

        return $booleans;
    }

    private function dropIndex(string $tableName, string $schemaName, string $indexName): void
    {
        try {
            self::$adapter->dropIndex($tableName, $schemaName, $indexName);
        } catch (Throwable $e) {
            throw RuntimeException::failedToDropIndex(
                $indexName,
                $tableName,
                $this->getMigrationName(),
                $e->getMessage()
            );
        }
    }

    private function dropPrimaryKey(string $tableName, string $schemaName): void
    {
        try {
            self::$adapter->dropPrimaryKey($tableName, $schemaName);
        } catch (Throwable $e) {
            throw RuntimeException::failedToDropPrimaryKey(
                $tableName,
                $this->getMigrationName(),
                $e->getMessage()
            );
        }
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
}
