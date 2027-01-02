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

namespace Phalcon\Migrations\Tests\Unit\Exception;

use PDOException;
use Phalcon\Migrations\Contracts\Exceptions\MigrationsThrowable;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Exception\BinaryDefaultCut;
use Phalcon\Migrations\Exception\BoolOptionNotValid;
use Phalcon\Migrations\Exception\CannotReadFile;
use Phalcon\Migrations\Exception\CannotWriteDirectory;
use Phalcon\Migrations\Exception\CannotWriteFile;
use Phalcon\Migrations\Exception\CleanNeedsForce;
use Phalcon\Migrations\Exception\ColumnNotValid;
use Phalcon\Migrations\Exception\ConfigFileNotValid;
use Phalcon\Migrations\Exception\ConfigFormatNotSupported;
use Phalcon\Migrations\Exception\ConfigMustBeInstance;
use Phalcon\Migrations\Exception\ConfigNotFound;
use Phalcon\Migrations\Exception\DatabaseAdapterNotSet;
use Phalcon\Migrations\Exception\DatabaseColumnsNotVisible;
use Phalcon\Migrations\Exception\DatabaseError;
use Phalcon\Migrations\Exception\DatabaseNameNotSet;
use Phalcon\Migrations\Exception\DatabaseReferencesNotVisible;
use Phalcon\Migrations\Exception\DatabaseTableHasNoColumns;
use Phalcon\Migrations\Exception\DatabaseTableNotFound;
use Phalcon\Migrations\Exception\DatabaseTableNotVisible;
use Phalcon\Migrations\Exception\Db\UnknownColumnTypeException;
use Phalcon\Migrations\Exception\DescrNeedsTsBased;
use Phalcon\Migrations\Exception\DescrNotValid;
use Phalcon\Migrations\Exception\DirectoryNotCreated;
use Phalcon\Migrations\Exception\DirectoryNotFound;
use Phalcon\Migrations\Exception\EqualVersions;
use Phalcon\Migrations\Exception\ExportDataNotValid;
use Phalcon\Migrations\Exception\ExportTablesNotValid;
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
use Phalcon\Migrations\Exception\FileExtensionNotValid;
use Phalcon\Migrations\Exception\FileLogEmpty;
use Phalcon\Migrations\Exception\FourByteTextLost;
use Phalcon\Migrations\Exception\GeneratedColumnChangeNotSupported;
use Phalcon\Migrations\Exception\IndexCollationNotValid;
use Phalcon\Migrations\Exception\IndexColumnNotInTable;
use Phalcon\Migrations\Exception\IndexNotValid;
use Phalcon\Migrations\Exception\IndexOptionNotSupported;
use Phalcon\Migrations\Exception\IndexPrefixNotSupported;
use Phalcon\Migrations\Exception\IndexPrefixNotValid;
use Phalcon\Migrations\Exception\IndexWhereNotSupported;
use Phalcon\Migrations\Exception\IndexWhereNotValid;
use Phalcon\Migrations\Exception\InvalidArgumentException;
use Phalcon\Migrations\Exception\InvalidBooleanOption;
use Phalcon\Migrations\Exception\JsonColumnAsLongtext;
use Phalcon\Migrations\Exception\LockWaitNotValid;
use Phalcon\Migrations\Exception\LogFolderIsFile;
use Phalcon\Migrations\Exception\LogicException;
use Phalcon\Migrations\Exception\LogImportNoTables;
use Phalcon\Migrations\Exception\LogTableEmptyNextToFileLog;
use Phalcon\Migrations\Exception\LogTableNotEmpty;
use Phalcon\Migrations\Exception\MigrationClassDeclared;
use Phalcon\Migrations\Exception\MigrationClassNotFound;
use Phalcon\Migrations\Exception\MigrationEntityEmpty;
use Phalcon\Migrations\Exception\MigrationNotReturned;
use Phalcon\Migrations\Exception\MigrationsDirectoryNotDefined;
use Phalcon\Migrations\Exception\MigrationsDirectoryRequired;
use Phalcon\Migrations\Exception\MigrationsDirNotFound;
use Phalcon\Migrations\Exception\MissedVersionSharesTables;
use Phalcon\Migrations\Exception\MorphDropsColumnsWithData;
use Phalcon\Migrations\Exception\MorphDropsKeyColumn;
use Phalcon\Migrations\Exception\MorphRenamesNextToDroppedColumn;
use Phalcon\Migrations\Exception\MorphReplacesColumnData;
use Phalcon\Migrations\Exception\OptionNeedsValue;
use Phalcon\Migrations\Exception\ParametersNotDefined;
use Phalcon\Migrations\Exception\ReferencedColumnNotInTable;
use Phalcon\Migrations\Exception\ReferencedColumnsUnknown;
use Phalcon\Migrations\Exception\ReferenceNotValid;
use Phalcon\Migrations\Exception\RemovedCliOption;
use Phalcon\Migrations\Exception\RemovedOption;
use Phalcon\Migrations\Exception\RollbackDropsTablesWithData;
use Phalcon\Migrations\Exception\RunLockTaken;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Exception\SkipForeignChecksNeedsPrivilege;
use Phalcon\Migrations\Exception\SystemVersionedTable;
use Phalcon\Migrations\Exception\TableHasNoColumns;
use Phalcon\Migrations\Exception\TableHasOnlyGeneratedColumns;
use Phalcon\Migrations\Exception\TableNameNotAFileName;
use Phalcon\Migrations\Exception\TableNameNotValid;
use Phalcon\Migrations\Exception\TableNotInMigrations;
use Phalcon\Migrations\Exception\TablePrefixNoMatch;
use Phalcon\Migrations\Exception\TemporaryTableNeedsPrivilege;
use Phalcon\Migrations\Exception\TransactionAlreadyOpen;
use Phalcon\Migrations\Exception\TransactionEndedBySql;
use Phalcon\Migrations\Exception\TransactionEndsVersion;
use Phalcon\Migrations\Exception\TransactionLeftOpen;
use Phalcon\Migrations\Exception\UnknownAction;
use Phalcon\Migrations\Exception\UnknownOption;
use Phalcon\Migrations\Exception\UnknownVersionType;
use Phalcon\Migrations\Exception\UnsupportedDatabaseAdapter;
use Phalcon\Migrations\Exception\UnsupportedDatabaseDriver;
use Phalcon\Migrations\Exception\VersionAlreadyExists;
use Phalcon\Migrations\Exception\VersionClassNamesCollide;
use Phalcon\Migrations\Exception\VersionFolderNotFullVersion;
use Phalcon\Migrations\Exception\VersionIsStartOfRun;
use Phalcon\Migrations\Exception\WrongVersionNumber;
use Phalcon\Migrations\Exception\YamlExtensionNotLoaded;
use Phalcon\Migrations\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

use function array_column;
use function array_diff;
use function array_filter;
use function array_values;
use function basename;
use function class_exists;
use function dirname;
use function end;
use function glob;
use function is_subclass_of;

final class ExceptionTest extends AbstractTestCase
{
    /**
     * @return array<string, array{0: class-string, 1: array<int, mixed>, 2: class-string, 3: string}>
     */
    public static function childProvider(): array
    {
        return [
            'BinaryDefaultCut' => [
                BinaryDefaultCut::class,
                ['x', 'users', '0x61', '0x6100FF'],
                RuntimeException::class,
                "The default of the column 'x' of the table 'users' in the migration file is 0x61, but the database"
                . ' has 0x6100FF: a migration file of an earlier version cuts such a default at its first byte 0x00.'
                . ' Run generate again for the table, or write the full default.',
            ],
            'BinaryDefaultCut with no live column' => [
                BinaryDefaultCut::class,
                ['x', 'users', '0x'],
                RuntimeException::class,
                "The default of the column 'x' of the table 'users' in the migration file is 0x: a migration file of"
                . ' an earlier version cuts such a default at its first byte 0x00, and the SQL sends 0x with no'
                . ' digits as a text. Write the full default.',
            ],
            'BoolOptionNotValid' => [
                BoolOptionNotValid::class,
                ['dry', "'no'"],
                InvalidArgumentException::class,
                "The option dry accepts only true or false, not 'no'",
            ],
            'CannotReadFile' => [
                CannotReadFile::class,
                ['/srv/migrations/1.0.0/users.dat', 'No such file or directory'],
                RuntimeException::class,
                "Unable to read '/srv/migrations/1.0.0/users.dat' file. No such file or directory",
            ],
            'CannotWriteDirectory' => [
                CannotWriteDirectory::class,
                ['/srv/migrations'],
                RuntimeException::class,
                "Unable to write '/srv/migrations' directory. Permission denied",
            ],
            'CannotWriteFile' => [
                CannotWriteFile::class,
                ['/srv/.phalcon/migration-version'],
                RuntimeException::class,
                "Unable to write '/srv/.phalcon/migration-version' file. Permission denied",
            ],
            'CleanNeedsForce' => [
                CleanNeedsForce::class,
                [],
                InvalidArgumentException::class,
                'The clean action drops tables or deletes data: add --force to run it.',
            ],
            'ColumnNotValid' => [
                ColumnNotValid::class,
                ['users', 0],
                InvalidArgumentException::class,
                "The item '0' of the columns of the table 'users' is not a Column object.",
            ],
            'ConfigFileNotValid' => [
                ConfigFileNotValid::class,
                ['/srv/config.json', 'JSON'],
                RuntimeException::class,
                "The config file '/srv/config.json' is not valid JSON.",
            ],
            'ConfigFormatNotSupported' => [
                ConfigFormatNotSupported::class,
                ['/srv/config.xml'],
                InvalidArgumentException::class,
                "The config file '/srv/config.xml' must have one of these extensions: php, ini, "
                . 'json, yaml, yml.',
            ],
            'ConfigMustBeInstance' => [
                ConfigMustBeInstance::class,
                [],
                InvalidArgumentException::class,
                'The option config must be an object of Phalcon\\Migrations\\Utils\\Config '
                . '(Config::fromArray())',
            ],
            'ConfigNotFound' => [
                ConfigNotFound::class,
                [],
                RuntimeException::class,
                "Can't locate the configuration file.",
            ],
            'DatabaseAdapterNotSet' => [
                DatabaseAdapterNotSet::class,
                [],
                InvalidArgumentException::class,
                "The configuration has no database adapter. Set 'adapter' in the 'database' block "
                . 'to mysql, pgsql, postgresql or sqlite.',
            ],
            'DatabaseColumnsNotVisible' => [
                DatabaseColumnsNotVisible::class,
                ['users'],
                RuntimeException::class,
                "The database can hide columns of the table 'users' from the user of the connection: the user has a"
                . ' right on some columns, but no SELECT right on the table. Give the user the SELECT right on the'
                . ' table (on MariaDB, the rights SELECT and REFERENCES on the database), or leave the table out of'
                . ' generate.',
            ],
            'DatabaseNameNotSet' => [
                DatabaseNameNotSet::class,
                [],
                InvalidArgumentException::class,
                "The configuration has no database name. Set 'dbname' in the 'database' block to the path of the"
                . ' SQLite database file, or to :memory:.',
            ],
            'DatabaseReferencesNotVisible' => [
                DatabaseReferencesNotVisible::class,
                ['users'],
                RuntimeException::class,
                "The database hides the rules (ON UPDATE and ON DELETE) of the foreign keys of the table 'users' from"
                . ' the user of the connection: on MariaDB, a user with only the SELECT right does not see them. Give'
                . ' the user the rights SELECT and REFERENCES on the database.',
            ],
            'DatabaseTableHasNoColumns' => [
                DatabaseTableHasNoColumns::class,
                ['empty'],
                RuntimeException::class,
                "The database shows no column for the table 'empty': the table has no column, or the user of the"
                . ' connection has no right on its columns. A migration file cannot make a table with no column:'
                . ' give generate a list of the other tables, and write the migration of this table with SQL.',
            ],
            'DatabaseTableNotFound' => [
                DatabaseTableNotFound::class,
                ['missing'],
                RuntimeException::class,
                "The database shows no table 'missing': the name is not correct (a comma at the end of the list"
                . ' gives an empty name, and only run and generate accept a prefix, with no other name), the table was'
                . ' dropped, it is not a table that the action supports (for example a view, a temporary table, a'
                . ' foreign table, a table of an extension, or the log table for clean), the user of the connection has'
                . ' no right on it, or the configuration has the name of another database or schema. Correct the name'
                . ' or the configuration, or leave the name out of the list. If generate must drop the last table of a'
                . ' database, write its drop file by hand.',
            ],
            'DatabaseTableNotVisible' => [
                DatabaseTableNotVisible::class,
                ['users'],
                RuntimeException::class,
                "The migrations have the table 'users', but the database does not show it to the user of the"
                . ' connection. The table can exist: a run of its drop file would then drop it with its rows.'
                . ' Run generate with a user that has the SELECT right on the database (MySQL), the rights SELECT and'
                . ' REFERENCES on the database (MariaDB), or the SELECT right on all its tables (PostgreSQL), or give a'
                . ' list of the other tables.',
            ],
            'DescrNeedsTsBased' => [
                DescrNeedsTsBased::class,
                [],
                InvalidArgumentException::class,
                'The option descr needs ts-based: a description is a part of a timestamped '
                . 'version only. Set ts-based, or remove descr.',
            ],
            'DescrNotValid' => [
                DescrNotValid::class,
                ['Add-Users'],
                InvalidArgumentException::class,
                "The description 'Add-Users' is not valid: use lower case letters and digits, in "
                . 'groups with _ between them (for example add_users)',
            ],
            'DirectoryNotCreated' => [
                DirectoryNotCreated::class,
                ['/srv/migrations'],
                RuntimeException::class,
                'Directory "/srv/migrations" was not created',
            ],
            'DirectoryNotFound' => [
                DirectoryNotFound::class,
                ['/srv/migrations'],
                RuntimeException::class,
                'Directory not found: /srv/migrations',
            ],
            'EqualVersions in two folders' => [
                EqualVersions::class,
                ['1.0.0', '/srv/a', '1.0.0.0', '/srv/b'],
                RuntimeException::class,
                "The versions '1.0.0' (in '/srv/a') and '1.0.0.0' (in '/srv/b') are the same "
                . 'version. Use one config for each set of migrations, each with its own log '
                . '(--log-table or --log-path).',
            ],
            'EqualVersions in one folder' => [
                EqualVersions::class,
                ['1.0.0', '/srv/a', '1.0.0.0', '/srv/a'],
                RuntimeException::class,
                "The versions '1.0.0' and '1.0.0.0' (in '/srv/a') are the same version. Remove or "
                . 'rename one of the two version folders.',
            ],
            'ExportDataNotValid' => [
                ExportDataNotValid::class,
                ["'sometimes'"],
                InvalidArgumentException::class,
                "The option data (exportData) accepts only always or oncreate, not 'sometimes'",
            ],
            'ExportTablesNotValid' => [
                ExportTablesNotValid::class,
                ['int'],
                InvalidArgumentException::class,
                'The option export-data-from-tables (exportDataFromTables) needs a list of table names, not int',
            ],
            'FailedToAddColumn' => [
                FailedToAddColumn::class,
                ['name', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
                RuntimeException::class,
                "Failed to add column 'name' in table 'users'. In 'UsersMigration_100' migration. "
                . 'DB error: SQLSTATE[HY000]: no',
            ],
            'FailedToAddForeignKey' => [
                FailedToAddForeignKey::class,
                ['fk_users_roles', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
                RuntimeException::class,
                "Failed to add foreign key 'fk_users_roles' in 'users'. In 'UsersMigration_100' "
                . 'migration. DB error: SQLSTATE[HY000]: no',
            ],
            'FailedToAddIndex' => [
                FailedToAddIndex::class,
                ['users_email', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
                RuntimeException::class,
                "Failed to add index 'users_email' in 'users'. In 'UsersMigration_100' migration. "
                . 'DB error: SQLSTATE[HY000]: no',
            ],
            'FailedToAddPrimaryKey' => [
                FailedToAddPrimaryKey::class,
                ['PRIMARY', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
                RuntimeException::class,
                "Failed to add primary key 'PRIMARY' in 'users'. In 'UsersMigration_100' "
                . 'migration. DB error: SQLSTATE[HY000]: no',
            ],
            'FailedToAttachPartition' => [
                FailedToAttachPartition::class,
                ['orders_p1', 'orders', 'OrdersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
                RuntimeException::class,
                "Failed to attach partition 'orders_p1' to 'orders'. In 'OrdersMigration_100' "
                . 'migration. DB error: SQLSTATE[HY000]: no',
            ],
            'FailedToCreateTable' => [
                FailedToCreateTable::class,
                ['users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
                RuntimeException::class,
                "Failed to create table 'users'. In 'UsersMigration_100' migration. DB error: "
                . 'SQLSTATE[HY000]: no',
            ],
            'FailedToDropColumn' => [
                FailedToDropColumn::class,
                ['name', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
                RuntimeException::class,
                "Failed to drop column 'name' in table 'users'. In 'UsersMigration_100' "
                . 'migration. DB error: SQLSTATE[HY000]: no',
            ],
            'FailedToDropForeignKey' => [
                FailedToDropForeignKey::class,
                ['fk_users_roles', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
                RuntimeException::class,
                "Failed to drop foreign key 'fk_users_roles' in 'users'. In 'UsersMigration_100' "
                . 'migration. DB error: SQLSTATE[HY000]: no',
            ],
            'FailedToDropIndex' => [
                FailedToDropIndex::class,
                ['users_email', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
                RuntimeException::class,
                "Failed to drop index 'users_email' in 'users'. In 'UsersMigration_100' "
                . 'migration. DB error: SQLSTATE[HY000]: no',
            ],
            'FailedToDropPrimaryKey' => [
                FailedToDropPrimaryKey::class,
                ['users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
                RuntimeException::class,
                "Failed to drop primary key in 'users'. In 'UsersMigration_100' migration. DB "
                . 'error: SQLSTATE[HY000]: no',
            ],
            'FailedToModifyColumn' => [
                FailedToModifyColumn::class,
                ['name', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
                RuntimeException::class,
                "Failed to modify column 'name' in table 'users'. In 'UsersMigration_100' "
                . 'migration. DB error: SQLSTATE[HY000]: no',
            ],
            'FileExtensionNotValid' => [
                FileExtensionNotValid::class,
                ['/srv/migrations/1.0.0/users.PHP'],
                RuntimeException::class,
                "The migration file '/srv/migrations/1.0.0/users.PHP' cannot run: its extension must be 'php' in small"
                . ' letters. Change the extension. A database that has the version in its log does not run the file'
                . ' after this change: examine the table there.',
            ],
            'FileLogEmpty' => [
                FileLogEmpty::class,
                ['/srv/.phalcon/migration-version'],
                RuntimeException::class,
                "The file log '/srv/.phalcon/migration-version' does not exist or has no version. "
                . 'Nothing was imported.',
            ],
            'FourByteTextLost' => [
                FourByteTextLost::class,
                ['x', 'users', 'a?', "a\u{1F600}"],
                RuntimeException::class,
                "The column 'x' of the table 'users' in the migration file has the text a?, but the database has"
                . " a\u{1F600}: generate of an earlier version wrote ? for a character of 4 bytes, for example an"
                . ' emoji. Run generate again for the table, or write the character in the file. If the ? is'
                . ' correct, change the column with SQL before the run.',
            ],
            'GeneratedColumnChangeNotSupported' => [
                GeneratedColumnChangeNotSupported::class,
                ['b', 'users', 'MySQL', 'to or from a VIRTUAL column'],
                RuntimeException::class,
                "MySQL cannot change the column 'b' of the table 'users' to or from a VIRTUAL column, "
                . 'with ALTER TABLE. Drop the column and add it again.',
            ],
            'GeneratedColumnChangeNotSupported PostgreSQL' => [
                GeneratedColumnChangeNotSupported::class,
                [
                    'b',
                    'users',
                    'PostgreSQL',
                    'from a plain column to a generated column, from VIRTUAL to a plain column, or from '
                    . 'STORED to VIRTUAL or back',
                ],
                RuntimeException::class,
                "PostgreSQL cannot change the column 'b' of the table 'users' from a plain column to a "
                . 'generated column, from VIRTUAL to a plain column, or from STORED to VIRTUAL or back, '
                . 'with ALTER TABLE. Drop the column and add it again.',
            ],
            'IndexCollationNotValid' => [
                IndexCollationNotValid::class,
                ['idx_email', 'email'],
                InvalidArgumentException::class,
                "The index 'idx_email' has a collation for 'email' that is not valid. A collation is a text that is "
                . 'not empty, for a column of the index. A primary key cannot have a collation.',
            ],
            'IndexColumnNotInTable' => [
                IndexColumnNotInTable::class,
                ['users', 'idx_email', 'email'],
                RuntimeException::class,
                "The index 'idx_email' of the table 'users' has the column 'email', which the table does not have.",
            ],
            'IndexNotValid' => [
                IndexNotValid::class,
                ['users', 'email'],
                InvalidArgumentException::class,
                "The item 'email' of the indexes of the table 'users' is not an Index object.",
            ],
            'IndexPrefixNotValid' => [
                IndexPrefixNotValid::class,
                ['idx_email', 'email'],
                InvalidArgumentException::class,
                "The index 'idx_email' has a prefix length for 'email' that is not valid. A prefix length is an "
                . 'integer above 0, for a column of the index.',
            ],
            'IndexOptionNotSupported' => [
                IndexOptionNotSupported::class,
                ['idx_email'],
                RuntimeException::class,
                "The index 'idx_email' has INCLUDE columns, NULLS NOT DISTINCT or a collation that this database does "
                . 'not support: remove them from the migration file.',
            ],
            'IndexPrefixNotSupported' => [
                IndexPrefixNotSupported::class,
                ['idx_email'],
                RuntimeException::class,
                "The index 'idx_email' has a prefix length. Only MySQL has prefix lengths: remove them from the "
                . 'migration file.',
            ],
            'IndexWhereNotSupported' => [
                IndexWhereNotSupported::class,
                ['idx_email'],
                RuntimeException::class,
                "The index 'idx_email' has a WHERE condition. MySQL has no partial indexes: remove the condition from "
                . 'the migration file.',
            ],
            'IndexWhereNotValid' => [
                IndexWhereNotValid::class,
                ['t_pkey'],
                InvalidArgumentException::class,
                "The primary key 't_pkey' has a WHERE condition. A primary key is for all the rows: remove the "
                . 'condition.',
            ],
            'InvalidBooleanOption' => [
                InvalidBooleanOption::class,
                ['force', 'maybe'],
                InvalidArgumentException::class,
                "The value 'maybe' of --force is not valid. Use --force, or --force=<value> with "
                . 'true, false, yes, no, y, n, on, off, 1 or 0.',
            ],
            'JsonColumnAsLongtext' => [
                JsonColumnAsLongtext::class,
                ['j', 'users'],
                RuntimeException::class,
                "The column 'j' of the table 'users' is a JSON column on MariaDB, but the migration file has"
                . ' Column::TYPE_LONGTEXT: generate of an earlier version wrote this type for such a column, and'
                . ' the change to LONGTEXT removes the check json_valid() of the column. Write Column::TYPE_JSON,'
                . ' or run generate again for the table.',
            ],
            'LockWaitNotValid' => [
                LockWaitNotValid::class,
                ["'abc'"],
                InvalidArgumentException::class,
                "The option lock-wait accepts only a whole number of seconds, 0 or more, not 'abc'",
            ],
            'LogFolderIsFile' => [
                LogFolderIsFile::class,
                ['/srv/.phalcon'],
                RuntimeException::class,
                "The file log needs the folder '/srv/.phalcon', but it is a file. Move the file, "
                . 'or set the option log-path',
            ],
            'LogImportNoTables' => [
                LogImportNoTables::class,
                ['phalcon_migrations'],
                RuntimeException::class,
                "The database has no table other than the log table 'phalcon_migrations', so the "
                . 'file log is not its log. The file log was not imported.',
            ],
            'LogTableEmptyNextToFileLog with one version' => [
                LogTableEmptyNextToFileLog::class,
                ['phalcon_migrations', '/srv/.phalcon/migration-version', 1],
                RuntimeException::class,
                "The log table 'phalcon_migrations' is empty, but the file log "
                . "'/srv/.phalcon/migration-version' has 1 version. If the file is the log of this "
                . 'database, run import-log, or set log-in-db to false (migrationsInDb in PHP) to '
                . 'keep the file log. If not, delete or rename the file.',
            ],
            'LogTableEmptyNextToFileLog with two versions' => [
                LogTableEmptyNextToFileLog::class,
                ['phalcon_migrations', '/srv/.phalcon/migration-version', 2],
                RuntimeException::class,
                "The log table 'phalcon_migrations' is empty, but the file log "
                . "'/srv/.phalcon/migration-version' has 2 versions. If the file is the log of this "
                . 'database, run import-log, or set log-in-db to false (migrationsInDb in PHP) to '
                . 'keep the file log. If not, delete or rename the file.',
            ],
            'LogTableNotEmpty' => [
                LogTableNotEmpty::class,
                ['phalcon_migrations'],
                RuntimeException::class,
                "The log table 'phalcon_migrations' is not empty. The file log was not imported.",
            ],
            'MigrationClassDeclared' => [
                MigrationClassDeclared::class,
                ['UsersMigration_100', '/srv/m/1.0.0/users.php', '/srv/m/1.0.1/users.php'],
                RuntimeException::class,
                "The class 'UsersMigration_100' of '/srv/m/1.0.0/users.php' is already declared "
                . "in '/srv/m/1.0.1/users.php'",
            ],
            'MigrationClassNotFound' => [
                MigrationClassNotFound::class,
                ['UsersMigration_100', '/srv/m/1.0.0/users.php'],
                RuntimeException::class,
                'Migration class cannot be found UsersMigration_100 at /srv/m/1.0.0/users.php',
            ],
            'MigrationEntityEmpty' => [
                MigrationEntityEmpty::class,
                [],
                LogicException::class,
                'Migration entity is empty. Call Generate::createEntity()',
            ],
            'MigrationNotReturned' => [
                MigrationNotReturned::class,
                ['/srv/m/1.0.0/users.php'],
                RuntimeException::class,
                "The migration file '/srv/m/1.0.0/users.php' does not return a Migration object",
            ],
            'MigrationsDirNotFound' => [
                MigrationsDirNotFound::class,
                [],
                RuntimeException::class,
                'Migrations directory was not found.',
            ],
            'MigrationsDirectoryNotDefined' => [
                MigrationsDirectoryNotDefined::class,
                [],
                InvalidArgumentException::class,
                'Migrations directory is not defined. Cannot proceed',
            ],
            'MigrationsDirectoryRequired' => [
                MigrationsDirectoryRequired::class,
                [],
                InvalidArgumentException::class,
                'Migrations directory is required. Use --migrations=<path>',
            ],
            'MissedVersionSharesTables with one version' => [
                MissedVersionSharesTables::class,
                [['1.0.5' => ['issue_346_t' => '1.1.0']], '1.1.0'],
                RuntimeException::class,
                'Version 1.0.5 is not in the log, and it is lower than logged versions that have the same '
                . 'tables: issue_346_t (1.1.0). Its morph would take these tables back to the definition of '
                . '1.0.5. Remove from 1.0.5 the files of the tables that it does not change, or make the '
                . 'version again above 1.1.0.',
            ],
            'MissedVersionSharesTables with two versions' => [
                MissedVersionSharesTables::class,
                [['1.0.3' => ['a' => '1.1.0'], '1.0.4' => ['b' => '1.2.0', 'c' => '1.1.0']], '1.2.0'],
                RuntimeException::class,
                'Version 1.0.3 is not in the log, and it is lower than logged versions that have the same '
                . 'tables: a (1.1.0). Its morph would take these tables back to the definition of 1.0.3. '
                . 'Remove from 1.0.3 the files of the tables that it does not change, or make the version '
                . 'again above 1.2.0. Version 1.0.4 is not in the log, and it is lower than logged versions '
                . 'that have the same tables: b (1.2.0), c (1.1.0). Its morph would take these tables back '
                . 'to the definition of 1.0.4. Remove from 1.0.4 the files of the tables that it does not '
                . 'change, or make the version again above 1.2.0.',
            ],
            'MorphDropsColumnsWithData with one column' => [
                MorphDropsColumnsWithData::class,
                ['users', ['name'], ['full_name']],
                RuntimeException::class,
                "The morph of the table 'users' drops the column 'name', which has data, and adds "
                . "the column 'full_name'. The morph cannot tell a rename from a new column. To "
                . 'rename a column, keep its type and its place (see "Renamed columns"). To replace '
                . 'a column, drop it in one version and add the new column in the next version.',
            ],
            'MorphDropsColumnsWithData with two columns' => [
                MorphDropsColumnsWithData::class,
                ['users', ['a', 'b'], ['c', 'd']],
                RuntimeException::class,
                "The morph of the table 'users' drops the columns 'a', 'b', which have data, and "
                . "adds the columns 'c', 'd'. The morph cannot tell a rename from a new column. To "
                . 'rename a column, keep its type and its place (see "Renamed columns"). To replace '
                . 'a column, drop it in one version and add the new column in the next version.',
            ],
            'MorphDropsKeyColumn with one column' => [
                MorphDropsKeyColumn::class,
                ['users', ['code']],
                RuntimeException::class,
                "The morph of the table 'users' drops the column 'code', which is in the primary key, in a "
                . 'UNIQUE constraint or in a foreign key of the table, or which a foreign key refers to. SQLite '
                . 'cannot drop this column with ALTER TABLE. Drop the table and create it again.',
            ],
            'MorphDropsKeyColumn with two columns' => [
                MorphDropsKeyColumn::class,
                ['users', ['id', 'code']],
                RuntimeException::class,
                "The morph of the table 'users' drops the columns 'id', 'code', which are in the primary key, "
                . 'in a UNIQUE constraint or in a foreign key of the table, or which a foreign key refers to. '
                . 'SQLite cannot drop these columns with ALTER TABLE. Drop the table and create it again.',
            ],
            'MorphRenamesNextToDroppedColumn' => [
                MorphRenamesNextToDroppedColumn::class,
                ['users', 'name', 'full_name', 'nick'],
                RuntimeException::class,
                "The morph of the table 'users' renames the column 'name' to 'full_name' and "
                . "drops the column 'nick' next to it, which has data. The morph cannot tell which "
                . 'of the two columns is the rename. Drop the column in one version, and do the '
                . 'rename in the next version.',
            ],
            'MorphReplacesColumnData' => [
                MorphReplacesColumnData::class,
                ['users', 'total', 'sum'],
                RuntimeException::class,
                "The morph of the table 'users' changes the column 'total', which has data, to the STORED "
                . "generated column 'sum'. MySQL and MariaDB write the result of the expression over the data. "
                . 'To replace the column, drop it in one version and add the generated column in the next version.',
            ],
            'OptionNeedsValue' => [
                OptionNeedsValue::class,
                ['log-table'],
                InvalidArgumentException::class,
                'The option --log-table needs a value, for example --log-table=<value>',
            ],
            'ParametersNotDefined' => [
                ParametersNotDefined::class,
                ['ListTablesDb::listTablesForPrefix'],
                InvalidArgumentException::class,
                "Parameters weren't defined in ListTablesDb::listTablesForPrefix",
            ],
            'ReferencedColumnNotInTable' => [
                ReferencedColumnNotInTable::class,
                ['robots', 'part_id', 'parts', 'nope'],
                RuntimeException::class,
                "The foreign key of the column 'part_id' of the table 'robots' refers to the column 'nope', "
                . "which the table 'parts' does not have.",
            ],
            'ReferencedColumnsUnknown' => [
                ReferencedColumnsUnknown::class,
                ['robots', ['a', 'b'], 'parts'],
                RuntimeException::class,
                "The foreign key ('a', 'b') of the table 'robots' has no referenced column, so it refers to the "
                . "primary key of the table 'parts'. This table does not exist, has no primary key, or its primary "
                . 'key does not have the same number of columns. Correct the tables with SQL.',
            ],
            'ReferenceNotValid' => [
                ReferenceNotValid::class,
                ['users', 1],
                InvalidArgumentException::class,
                "The item '1' of the references of the table 'users' is not a Reference "
                . 'object.',
            ],
            'RemovedCliOption' => [
                RemovedCliOption::class,
                ['exportDataFromTables', 'export-data-from-tables'],
                InvalidArgumentException::class,
                "The '--exportDataFromTables' option was removed in 6.0. Use "
                . "'--export-data-from-tables'.",
            ],
            'RemovedOption' => [
                RemovedOption::class,
                ['exportDataFromTables', 'export-data-from-tables'],
                InvalidArgumentException::class,
                "The 'exportDataFromTables' option was removed in 6.0. Use "
                . "'export-data-from-tables'.",
            ],
            'RollbackDropsTablesWithData with one table' => [
                RollbackDropsTablesWithData::class,
                ['1.1.0', ['issue_347_b']],
                RuntimeException::class,
                "The rollback of the version '1.1.0' drops the table 'issue_347_b', which has data. "
                . 'To roll back, delete its rows or drop the table, then run again.',
            ],
            'RollbackDropsTablesWithData with two tables' => [
                RollbackDropsTablesWithData::class,
                ['1.1.0', ['issue_347_b', 'issue_347_c']],
                RuntimeException::class,
                "The rollback of the version '1.1.0' drops the tables 'issue_347_b', 'issue_347_c', which "
                . 'have data. To roll back, delete their rows or drop the tables, then run again.',
            ],
            'RunLockTaken' => [
                RunLockTaken::class,
                ['shop'],
                RuntimeException::class,
                "Another run holds the migrations lock of the database 'shop'. Wait for it to end, "
                . 'or use --lock-wait or --skip-lock',
            ],
            'SkipForeignChecksNeedsPrivilege' => [
                SkipForeignChecksNeedsPrivilege::class,
                [new PDOException('SQLSTATE[42501]: denied')],
                RuntimeException::class,
                'The option skip-foreign-checks on PostgreSQL needs a superuser, or on PostgreSQL '
                . '15 and later the SET privilege on session_replication_role (GRANT SET ON '
                . 'PARAMETER session_replication_role TO <role>). DB error: SQLSTATE[42501]: denied',
            ],
            'SystemVersionedTable' => [
                SystemVersionedTable::class,
                ['history'],
                RuntimeException::class,
                "The table 'history' is a MariaDB system-versioned table (WITH SYSTEM VERSIONING). The package"
                . ' does not support such a table: a migration file cannot make it again. Give generate a list'
                . ' of the other tables, and write the migration of this table with SQL.',
            ],
            'TableHasNoColumns' => [
                TableHasNoColumns::class,
                ['users'],
                InvalidArgumentException::class,
                "The definition of the table 'users' has no columns.",
            ],
            'TableHasOnlyGeneratedColumns' => [
                TableHasOnlyGeneratedColumns::class,
                ['totals'],
                RuntimeException::class,
                "The table 'totals' has only generated columns: a data file cannot keep its rows. "
                . 'Generate the data of the other tables only, with export-data-from-tables.',
            ],
            'TableNameNotAFileName' => [
                TableNameNotAFileName::class,
                ["a\0b"],
                RuntimeException::class,
                "The name of the table 'a\\0b' cannot be a file name: it has '/', '\\' or a NUL byte, or it "
                . "is '.' or '..'. Rename the table, or leave it out of generate.",
            ],
            'TableNameNotValid' => [
                TableNameNotValid::class,
                ['bool'],
                InvalidArgumentException::class,
                'The option table (tableName) needs a text, not bool',
            ],
            'TableNotInMigrations' => [
                TableNotInMigrations::class,
                ['user'],
                RuntimeException::class,
                "No migration file has the name of the table 'user': the name is not correct (a comma at the end of the"
                . ' list gives an empty name, and only run and generate accept a prefix, with no other name), it has'
                . ' another letter case than the file on a database that counts the case, or the migrations directory'
                . ' is not correct. Correct the name, or leave it out of the list.',
            ],
            'TablePrefixNoMatch' => [
                TablePrefixNoMatch::class,
                [],
                RuntimeException::class,
                "Specified table prefix doesn't match with any table name",
            ],
            'TemporaryTableNeedsPrivilege' => [
                TemporaryTableNeedsPrivilege::class,
                ['x', 'users', new PDOException('SQLSTATE[42000]: denied')],
                RuntimeException::class,
                "The values or the default of the column 'x' of the table 'users' have a ?, which the server also"
                . ' shows for a character of 4 bytes, for example an emoji. The package reads the real text from a'
                . ' temporary table, and the server refused this table. If the user does not have the privilege'
                . ' CREATE TEMPORARY TABLES on the database, grant it. DB error: SQLSTATE[42000]: denied',
            ],
            'TransactionAlreadyOpen' => [
                TransactionAlreadyOpen::class,
                [],
                LogicException::class,
                'A transaction is open on the connection. The read transaction of the data export '
                . 'starts only on a connection with no open transaction.',
            ],
            'TransactionEndedBySql' => [
                TransactionEndedBySql::class,
                [],
                RuntimeException::class,
                'SQL ended the transaction of the version, for example a COMMIT that execute() '
                . 'sent. Some changes of the version can stay, and the version is not in the log. '
                . 'Use begin(), commit() and rollback() of the adapter.',
            ],
            'TransactionEndsVersion' => [
                TransactionEndsVersion::class,
                [],
                LogicException::class,
                'commit() or rollback() has no begin() before it. A migration method cannot end '
                . 'the transaction of the version.',
            ],
            'TransactionLeftOpen' => [
                TransactionLeftOpen::class,
                ['1.0.0'],
                LogicException::class,
                "A migration method of the version '1.0.0' called begin() with no commit() or "
                . 'rollback(). End each transaction that a migration method starts.',
            ],
            'UnknownAction' => [
                UnknownAction::class,
                [],
                InvalidArgumentException::class,
                'Unknown action. Use help, h or ? to see all available commands',
            ],
            'UnknownColumnTypeException' => [
                UnknownColumnTypeException::class,
                [new Column('my_column', ['type' => 9000])],
                RuntimeException::class,
                'Unrecognized data type "9000" for column "my_column".',
            ],
            'UnknownColumnTypeException with a table' => [
                UnknownColumnTypeException::class,
                [new Column('tags', ['type' => 'ARRAY']), 'posts'],
                RuntimeException::class,
                'Unrecognized data type "ARRAY" for column "tags" of the table "posts".',
            ],
            'UnknownOption' => [
                UnknownOption::class,
                ['migratons', 'migrations'],
                InvalidArgumentException::class,
                "Unknown option 'migratons'. Did you mean 'migrations'?",
            ],
            'UnknownVersionType' => [
                UnknownVersionType::class,
                [],
                LogicException::class,
                'Could not create an item of unknown type.',
            ],
            'UnsupportedDatabaseAdapter' => [
                UnsupportedDatabaseAdapter::class,
                ['oci'],
                InvalidArgumentException::class,
                'Unsupported database adapter: oci',
            ],
            'UnsupportedDatabaseDriver' => [
                UnsupportedDatabaseDriver::class,
                ['oci'],
                InvalidArgumentException::class,
                'Unsupported database driver: oci',
            ],
            'VersionAlreadyExists' => [
                VersionAlreadyExists::class,
                ['1.0.0'],
                RuntimeException::class,
                'Version 1.0.0 already exists',
            ],
            'VersionClassNamesCollide with no log' => [
                VersionClassNamesCollide::class,
                ['1.0.10', '/srv/a', '1.1.0', '/srv/b'],
                RuntimeException::class,
                "The versions '1.0.10' (in '/srv/a') and '1.1.0' (in '/srv/b') have the same old "
                . 'order number, so before this release only one of the two ran. Remove one of the '
                . 'two versions, or generate one of them again.',
            ],
            'VersionClassNamesCollide with a version not run' => [
                VersionClassNamesCollide::class,
                ['1.0.10', '/srv/a', '1.1.0', '/srv/b', '1.1.0'],
                RuntimeException::class,
                "The versions '1.0.10' (in '/srv/a') and '1.1.0' (in '/srv/b') have the same old "
                . 'order number, so before this release only one of the two ran. The version '
                . "'1.1.0' is not in the log: it did not run on this database. Remove it, or "
                . 'generate it again.',
            ],
            'VersionFolderNotFullVersion' => [
                VersionFolderNotFullVersion::class,
                ['1.1', '/srv/m', '1.1.0'],
                RuntimeException::class,
                "The name of the version folder '1.1' (in '/srv/m') is not a full version. Rename "
                . "the folder to '1.1.0'.",
            ],
            'VersionIsStartOfRun' => [
                VersionIsStartOfRun::class,
                ['0.0.0', '/srv/m', '0.0.0'],
                RuntimeException::class,
                "The version '0.0.0' (in '/srv/m') is the same version as the start of a run "
                . '(0.0.0), so run cannot apply it. Rename the version folder to a higher version.',
            ],
            'WrongVersionNumber' => [
                WrongVersionNumber::class,
                [],
                InvalidArgumentException::class,
                'Wrong version number provided',
            ],
            'YamlExtensionNotLoaded' => [
                YamlExtensionNotLoaded::class,
                ['/srv/config.yaml'],
                RuntimeException::class,
                "The config file '/srv/config.yaml' is YAML. To read it, PHP needs the yaml "
                . 'extension.',
            ],
        ];
    }

    /**
     * @return array<string, array{0: class-string, 1: class-string}>
     */
    public static function parentProvider(): array
    {
        return [
            'invalid argument' => [InvalidArgumentException::class, \InvalidArgumentException::class],
            'logic'            => [LogicException::class, \LogicException::class],
            'runtime'          => [RuntimeException::class, \RuntimeException::class],
        ];
    }

    /**
     * @return array<string, array{0: class-string, 1: array<int, mixed>}>
     */
    public static function previousProvider(): array
    {
        return [
            'FailedToAddColumn' => [
                FailedToAddColumn::class,
                ['name', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
            ],
            'FailedToAddForeignKey' => [
                FailedToAddForeignKey::class,
                ['fk_users_roles', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
            ],
            'FailedToAddIndex' => [
                FailedToAddIndex::class,
                ['users_email', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
            ],
            'FailedToAddPrimaryKey' => [
                FailedToAddPrimaryKey::class,
                ['PRIMARY', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
            ],
            'FailedToAttachPartition' => [
                FailedToAttachPartition::class,
                ['orders_p1', 'orders', 'OrdersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
            ],
            'FailedToCreateTable' => [
                FailedToCreateTable::class,
                ['users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
            ],
            'FailedToDropColumn' => [
                FailedToDropColumn::class,
                ['name', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
            ],
            'FailedToDropForeignKey' => [
                FailedToDropForeignKey::class,
                ['fk_users_roles', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
            ],
            'FailedToDropIndex' => [
                FailedToDropIndex::class,
                ['users_email', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
            ],
            'FailedToDropPrimaryKey' => [
                FailedToDropPrimaryKey::class,
                ['users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
            ],
            'FailedToModifyColumn' => [
                FailedToModifyColumn::class,
                ['name', 'users', 'UsersMigration_100', new PDOException('SQLSTATE[HY000]: no')],
            ],
            'SkipForeignChecksNeedsPrivilege' => [
                SkipForeignChecksNeedsPrivilege::class,
                [new PDOException('SQLSTATE[42501]: denied')],
            ],
            'TemporaryTableNeedsPrivilege' => [
                TemporaryTableNeedsPrivilege::class,
                ['x', 'users', new PDOException('SQLSTATE[42000]: denied')],
            ],
        ];
    }

    /**
     * @param array<int, mixed> $arguments
     */
    #[DataProvider('childProvider')]
    public function testChildHasItsParentAndItsMessage(
        string $class,
        array $arguments,
        string $parent,
        string $message
    ): void {
        $exception = new $class(...$arguments);

        $this->assertInstanceOf($parent, $exception);
        $this->assertInstanceOf(MigrationsThrowable::class, $exception);
        $this->assertSame($message, $exception->getMessage());
    }

    /**
     * @param array<int, mixed> $arguments
     */
    #[DataProvider('previousProvider')]
    public function testChildKeepsTheFirstErrorAsPrevious(string $class, array $arguments): void
    {
        $this->assertSame(end($arguments), (new $class(...$arguments))->getPrevious());
    }

    /**
     * @param array<int, mixed> $arguments
     */
    #[DataProvider('previousProvider')]
    public function testChildOfAnErrorHasTheCodeZero(string $class, array $arguments): void
    {
        $this->assertSame(0, (new $class(...$arguments))->getCode());
    }

    public function testCommandsExceptionIsRemoved(): void
    {
        $this->assertFalse(class_exists('Phalcon\\Migrations\\Console\\Commands\\CommandsException'));
    }

    public function testDatabaseErrorKeepsTheFirstError(): void
    {
        $error = new PDOException('SQLSTATE[42P01]: no table');
        // PDO sets the SQLSTATE as the code: a text
        (new ReflectionProperty(PDOException::class, 'code'))->setValue($error, '42P01');
        $error->errorInfo = ['42P01', 7, 'no table'];

        $exception = new DatabaseError($error);

        $this->assertSame('SQLSTATE[42P01]: no table', $exception->getMessage());
        $this->assertSame('42P01', $exception->getCode());
        $this->assertSame(['42P01', 7, 'no table'], $exception->errorInfo);
        $this->assertSame($error, $exception->getPrevious());
        $this->assertInstanceOf(PDOException::class, $exception);
        $this->assertInstanceOf(\RuntimeException::class, $exception);
        $this->assertInstanceOf(MigrationsThrowable::class, $exception);
    }

    /**
     * Each class of src/Exception has a row in childProvider(). The parents and DatabaseError
     * do not: DatabaseError has its own test.
     */
    public function testEachChildClassHasARowInChildProvider(): void
    {
        $skip = [
            DatabaseError::class,
            InvalidArgumentException::class,
            LogicException::class,
            RuntimeException::class,
        ];
        $rows = array_column(self::childProvider(), 0);

        $this->assertSame([], array_values(array_diff($this->exceptionClasses(), $rows, $skip)));
    }

    public function testInvalidArgumentExceptionIsThrowable(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('invalid arg');

        throw new InvalidArgumentException('invalid arg');
    }

    public function testNoExceptionClassHasAStaticMethod(): void
    {
        foreach ($this->exceptionClasses() as $class) {
            $static = array_filter(
                (new ReflectionClass($class))->getMethods(ReflectionMethod::IS_STATIC),
                static fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === $class
            );
            $this->assertSame([], $static, $class);
        }
    }

    #[DataProvider('parentProvider')]
    public function testParentExtendsThePhpClassAndIsMigrationsThrowable(string $class, string $php): void
    {
        $this->assertTrue(is_subclass_of($class, $php));
        $this->assertTrue(is_subclass_of($class, MigrationsThrowable::class));
    }

    public function testRuntimeExceptionIsThrowable(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('test message');

        throw new RuntimeException('test message');
    }

    public function testScriptExceptionIsRemoved(): void
    {
        $this->assertFalse(class_exists('Phalcon\\Migrations\\Script\\ScriptException'));
    }

    public function testUnknownColumnTypeExceptionContainsColumnInfo(): void
    {
        $column = new Column('my_column', ['type' => 9000]);

        try {
            throw new UnknownColumnTypeException($column);
        } catch (UnknownColumnTypeException $e) {
            $this->assertStringContainsString('my_column', $e->getMessage());
            $this->assertSame($column, $e->getColumn());
        }
    }

    public function testUnknownColumnTypeExceptionGetColumnReturnsColumn(): void
    {
        $column    = new Column('test_col', ['type' => Column::TYPE_INTEGER]);
        $exception = new UnknownColumnTypeException($column);

        $this->assertSame($column, $exception->getColumn());
        $this->assertSame('test_col', $exception->getColumn()->getName());
    }

    /**
     * The classes of the files of src/Exception and src/Exception/Db
     *
     * @return list<class-string>
     */
    private function exceptionClasses(): array
    {
        $classes = [];
        foreach (['' => '/src/Exception', 'Db\\' => '/src/Exception/Db'] as $namespace => $folder) {
            foreach (glob(dirname(__DIR__, 3) . $folder . '/*.php') ?: [] as $file) {
                $classes[] = 'Phalcon\\Migrations\\Exception\\' . $namespace . basename($file, '.php');
            }
        }

        return $classes;
    }
}
