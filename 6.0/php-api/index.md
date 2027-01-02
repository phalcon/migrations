---
title: "PHP API"
description: "Run the actions of the package from PHP code, with the options of each method."
version: "6.0"
---

> Documentation Index
> Fetch the complete documentation index at: https://migrations.phalcon.io/llms.txt
> Use this file to discover all available pages before exploring further.

# PHP API

**Run migrations from specific migrations directory**

```php
<?php

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Utils\Config;

$config = Config::fromArray([
    'database' => [
        'adapter'  => 'mysql',
        'host'     => 'phalcon-db-mysql',
        'username' => 'root',
        'password' => 'root',
        'dbname'   => 'vokuro',
    ],
]);

Migrations::run([
    'directory'      => __DIR__,
    'migrationsDir'  => [
        __DIR__ . '/migrations',
    ],
    'config'         => $config,
    'migrationsInDb' => true,
]);
```

The `config` value must be a `Phalcon\Migrations\Utils\Config` object. Use `Config::fromArray()` to create it from an array with the `database` and `application` sections. If you use a plain array, `Migrations::run()` throws an exception with the message `The option config must be an object of Phalcon\Migrations\Utils\Config (Config::fromArray())`.

`Migrations::run()` does not read the `log-in-db` key of the configuration. Use the `migrationsInDb` key.

`Migrations::run()` accepts these options:

| Key                   | Type               | Description                                                                                                                                                        |
|-----------------------|--------------------|--------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `config`              | `Config`           | Database configuration (required)                                                                                                                                  |
| `migrationsDir`       | `array` / `string` | Migrations directories (required)                                                                                                                                  |
| `directory`           | `string`           | Project directory, which holds the file log. Default: the `BASE_PATH` constant, or the parent directory of `APP_PATH`. Set it if you do not define these constants |
| `version`             | `string`           | Version to migrate to. Default: the latest version                                                                                                                 |
| `tableName`           | `string`           | Table name, comma-separated table names or a prefix with an asterisk. Default: `@` (all tables)                                                                    |
| `tsBased`             | `bool`             | `true` - use timestamp based versions. A value that is not empty, also the text `'false'`, means `true`: give a `bool`                                            |
| `migrationsInDb`      | `bool`             | `true` - keep the migrations log in the database. `false` - keep it in a file. If you do not set it, the package uses the database log                              |
| `log-path`            | `string`           | Path of the log file (file log). Default: `.phalcon/migration-version` in the project directory                                                                    |
| `log-table`           | `string`           | Name of the log table (database log). Default: `phalcon_migrations`                                                                                                |
| `dry`                 | `bool`             | `true` - dry run. `run` prints the plan and changes nothing. Only `true` or `false`: another value throws `BoolOptionNotValid`. `null` is `false`. See [The dry and verbose keys](#the-dry-and-verbose-keys) |
| `verbose`             | `bool`             | `true` - show the SQL that the package sends. See [The dry and verbose keys](#the-dry-and-verbose-keys)                                                            |
| `skip-foreign-checks` | `bool`             | `true` - disable the foreign key checks during the run                                                                                                             |
| `skip-transaction`    | `bool`             | `true` - run each version with no transaction (PostgreSQL and SQLite). See [The transaction of a version](https://migrations.phalcon.io/6.0/migration-methods#the-transaction-of-a-version)       |
| `skip-lock`           | `bool`             | `true` - take no run lock. Only `true` or `false`: another value, for example the text `'false'`, throws `BoolOptionNotValid`. `null` is `false`. See [The run lock](https://migrations.phalcon.io/6.0/cli#the-run-lock) |
| `lock-wait`           | `int`              | Seconds to wait for the run lock of another run, 0 or more. A text of digits, for example `'5'`, is also correct. `null` is `0`. Default: `0`, stop at once          |
| `truncate`            | `bool`             | `true` - empty each table before `batchInsert()` imports its data                                                                                                  |

## Other actions in PHP

The other actions also have a static method in `Phalcon\Migrations\Migrations`. Each method needs the `config` key, with a `Phalcon\Migrations\Utils\Config` object.

Each method starts with the default state of the package. Thus one PHP process can call more than one method, for example `Migrations::run()` and then `Migrations::listAll()`, and a method does not use the options of an earlier call.

**`Migrations::generate()`**

| Key                    | Type               | Description                                                                                                   |
|------------------------|--------------------|---------------------------------------------------------------------------------------------------------------|
| `config`               | `Config`           | Database configuration (required)                                                                             |
| `migrationsDir`        | `array` / `string` | Migrations directories (required)                                                                             |
| `tableName`            | `string`           | Table name, comma-separated table names or a prefix with an asterisk. `@` - all the tables (required)         |
| `version`              | `string`           | Version to generate. Default: the next version                                                                |
| `force`                | `bool`             | `true` - overwrite the files of an existing version                                                           |
| `tsBased`              | `bool`             | `true` - generate a timestamp based version. A value that is not empty, also the text `'false'`, means `true`: give a `bool` |
| `descr`                | `string`           | Description of a timestamp based version. Use it with `tsBased`                                               |
| `exportData`           | `string`           | `always` or `oncreate`. Other values throw an exception. See [Export data](https://migrations.phalcon.io/6.0/migration-methods#export-data)                      |
| `exportDataFromTables` | `array`            | Tables to export data from, one name for each item. `generate` removes the spaces at the start and at the end of each name. The name of a PostgreSQL partitioned table exports the data of its partitions |
| `noAutoIncrement`      | `bool`             | `true` - leave out the `AUTO_INCREMENT` value of the table                                                    |
| `skip-ref-schema`      | `bool`             | `true` - leave out the schema of the referenced table in the foreign keys                                     |
| `namespace`            | `string`           | Namespace of the generated migration classes                                                                  |
| `log-table`            | `string`           | Name of the log table, which `generate` skips. Default: `phalcon_migrations`                                  |
| `dry`                  | `bool`             | `true` - dry run. `generate` writes no files and makes no version folder. It shows the SQL. See [The dry and verbose keys](#the-dry-and-verbose-keys) |
| `verbose`              | `bool`             | `true` - show the SQL that the package sends. `generate` writes the files. See [The dry and verbose keys](#the-dry-and-verbose-keys) |

**`Migrations::listAll()`**

| Key             | Type               | Description                                      |
|-----------------|--------------------|--------------------------------------------------|
| `config`        | `Config`           | Database configuration (required)                |
| `migrationsDir` | `array` / `string` | Migrations directories (required)                |
| `tsBased`       | `bool`             | `true` - use timestamp based versions. A value that is not empty, also the text `'false'`, means `true`: give a `bool` |

`listAll()` also accepts the `directory`, `migrationsInDb`, `log-path` and `log-table` keys of `Migrations::run()`.

**`Migrations::clean()`**

| Key         | Type     | Description                                                   |
|-------------|----------|---------------------------------------------------------------|
| `config`    | `Config` | Database configuration (required)                             |
| `tableName` | `string` | Comma-separated table names. Default: `@` (all the tables)    |
| `data-only` | `bool`   | `true` - delete the rows and keep the tables                  |

`clean()` also accepts the `directory`, `migrationsInDb`, `log-path` and `log-table` keys of `Migrations::run()`.

:::warning[WARNING]
`Migrations::clean()` has no `force` key. The method drops the tables, or deletes their data, when you call it.
:::

**`Migrations::export()`**

| Key             | Type               | Description                                                |
|-----------------|--------------------|------------------------------------------------------------|
| `config`        | `Config`           | Database configuration (required)                          |
| `migrationsDir` | `array` / `string` | Migrations directories (required)                          |
| `version`       | `string`           | Version to export. Default: the newest version             |
| `tableName`     | `string`           | Comma-separated table names. Default: `@` (all the tables) |
| `tsBased`       | `bool`             | `true` - use timestamp based versions. A value that is not empty, also the text `'false'`, means `true`: give a `bool` |

`export()` prints the SQL. See [Export the schema](https://migrations.phalcon.io/6.0/other-actions#export-the-schema).

```php
<?php

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Utils\Config;

$config = Config::fromArray([
    'database' => [
        'adapter'  => 'mysql',
        'host'     => '127.0.0.1',
        'username' => 'root',
        'password' => '',
        'dbname'   => 'shop',
    ],
]);

Migrations::generate([
    'config'        => $config,
    'migrationsDir' => [__DIR__ . '/db/migrations'],
    'tableName'     => 'invoices,customers',
]);
```

## The dry and verbose keys

The `verbose` key shows the SQL that the package sends. `Migrations::run()` and `Migrations::generate()` accept it:

| Method                   | `'verbose' => true`                                                               | CLI option  |
|--------------------------|-----------------------------------------------------------------------------------|-------------|
| `Migrations::run()`      | Shows the SQL that the package sends, also the SQL of the database log            | `--verbose` |
| `Migrations::generate()` | Shows the SQL that the package sends. `generate` writes the files                 | `--verbose` |

For a dry run of `generate`, use the `dry` key (`--dry` in the CLI). A dry run writes no files and makes no version folder. It also shows the SQL. If the migrations folder does not exist, `generate` makes it, also in a dry run.

For a dry run of `run`, use the `dry` key (`--dry` in the CLI). `run` reads the log and the version folders, and prints the plan: the versions that it would apply or roll back, and the versions that it skips. A dry run takes no run lock, makes no log table or log file, and sends no SQL of the versions. It shows the same warnings and errors as a run. When all the versions are in the log, it prints `Everything is up to date`.

`Migrations::generate()` accepts only `true` or `false` for `dry` and `verbose`. Another value, for example the text `'no'`, throws `BoolOptionNotValid`. `Migrations::run()` accepts only `true` or `false` for `dry`, and `null` is `false`.

The package shows the SQL only when PHP runs on the command line (`PHP_SAPI` is `cli`).

```php
<?php

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Utils\Config;

$config = Config::fromArray([
    'database' => [
        'adapter'  => 'mysql',
        'host'     => '127.0.0.1',
        'username' => 'root',
        'password' => '',
        'dbname'   => 'shop',
    ],
]);

// Shows the SQL of the run
Migrations::run([
    'config'         => $config,
    'migrationsDir'  => [__DIR__ . '/db/migrations'],
    'migrationsInDb' => true,
    'verbose'        => true,
]);

// A dry run: no files
Migrations::generate([
    'config'        => $config,
    'migrationsDir' => [__DIR__ . '/db/migrations'],
    'tableName'     => '@',
    'dry'           => true,
]);
```

## Errors

Each error of the package is a class in the `Phalcon\Migrations\Exception` namespace. Each class implements the `Phalcon\Migrations\Contracts\Exceptions\MigrationsThrowable` interface. To catch all the errors of the package, catch `MigrationsThrowable`.

Each class has one of three parents. The parent is the kind of the error:

| Parent                               | Extends                     | Kind of error                                                                                                                                  |
|--------------------------------------|-----------------------------|------------------------------------------------------------------------------------------------------------------------------------------------|
| `Exception\InvalidArgumentException` | `\InvalidArgumentException` | A value that you give is wrong, and the value alone shows it: an option, a key of the configuration, a CLI option or the definition of a table |
| `Exception\LogicException`           | `\LogicException`           | The code uses the API in the wrong way, for example a `commit()` with no `begin()`. To fix the error, change the code                          |
| `Exception\RuntimeException`         | `\RuntimeException`         | The state at run time: the database, the files, the directories, the log, the version directories or the contents of the migration files       |

**Database errors**

`Phalcon\Migrations\Exception\DatabaseError` is an error of the database. It extends `\PDOException`, thus a `catch (\PDOException $exception)` also gets it. It keeps the message, the code (the SQLSTATE, for example `42P01`) and `errorInfo` of the error of PDO. `getPrevious()` gives the error of PDO.

`DatabaseError` is not a child of the package `RuntimeException`. A `catch (MigrationsThrowable $exception)` gets it.

When the database cannot do a change of the morph, the error is a `FailedTo*` class, for example `FailedToAddColumn`. The message ends with `DB error: ` and the message of the database error. `getPrevious()` gives the database error. A stop of the package, for example `GeneratedColumnChangeNotSupported` or `TransactionEndedBySql`, is not in a `FailedTo*` class.

**Catch the errors**

The example catches one error, then one kind, then all the other errors of the package:

```php
<?php

use Phalcon\Migrations\Contracts\Exceptions\MigrationsThrowable;
use Phalcon\Migrations\Exception\InvalidArgumentException;
use Phalcon\Migrations\Exception\MorphDropsColumnsWithData;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Utils\Config;

try {
    $config = Config::fromArray([
        'database' => [
            'adapter'  => 'mysql',
            'host'     => '127.0.0.1',
            'username' => 'root',
            'password' => '',
            'dbname'   => 'shop',
        ],
    ]);

    Migrations::run([
        'config'         => $config,
        'migrationsDir'  => [__DIR__ . '/db/migrations'],
        'migrationsInDb' => true,
    ]);
} catch (MorphDropsColumnsWithData $exception) {
    // One error: the morph stops before it drops a column with data
    echo 'Examine the columns of the version: ' . $exception->getMessage() . PHP_EOL;
} catch (InvalidArgumentException $exception) {
    // One kind: a wrong option or a wrong table definition
    echo 'Examine the options: ' . $exception->getMessage() . PHP_EOL;
} catch (MigrationsThrowable $exception) {
    // All the other errors of the package, also DatabaseError
    echo 'The run stopped: ' . $exception->getMessage() . PHP_EOL;
}
```

**The classes**

The classes are in the `Phalcon\Migrations\Exception` namespace.

The children of `InvalidArgumentException`:

| Class                           | Cause                                                                                                     |
|---------------------------------|-----------------------------------------------------------------------------------------------------------|
| `BoolOptionNotValid`            | `dry` or `verbose` of `generate()`, or `dry` or `skip-lock` of `run()`, is not `true` or `false`          |
| `CleanNeedsForce`               | `clean` on the CLI has no `--force`                                                                       |
| `ColumnNotValid`                | An item of the `columns` of a table definition is not a `Column` object                                   |
| `ConfigFormatNotSupported`      | The configuration file has no extension, or an extension other than `php`, `ini`, `json`, `yaml` or `yml` |
| `ConfigMustBeInstance`          | The `config` option is not a `Config` object                                                              |
| `DatabaseAdapterNotSet`         | The `database` block of the configuration has no `adapter`                                                |
| `DescrNeedsTsBased`             | `descr` (`--descr`) with no `tsBased` (`--ts-based`)                                                      |
| `DescrNotValid`                 | The description is not in the form of the example `add_users`                                             |
| `ExportDataNotValid`            | The `exportData` value (`--data`) is not `always` or `oncreate`                                           |
| `ExportTablesNotValid`          | `export-data-from-tables` (`exportDataFromTables`) is not a list of table names                           |
| `IndexNotValid`                 | An item of the `indexes` of a table definition is not an `Index` object                                   |
| `IndexPrefixNotValid`           | A prefix length of an index is not an integer above 0, or is for a name that is not a column of the index |
| `IndexWhereNotValid`            | A primary key has a `WHERE` condition                                                                     |
| `InvalidBooleanOption`          | The value of a boolean CLI option is not a boolean, for example `--force=maybe`                           |
| `LockWaitNotValid`              | `lock-wait` (`--lock-wait`) is not a whole number of seconds, 0 or more                                   |
| `MigrationsDirectoryNotDefined` | `generate` has no migrations directory                                                                    |
| `MigrationsDirectoryRequired`   | `migrate-files` has no `--migrations`                                                                     |
| `OptionNeedsValue`              | A CLI option that needs a value has no value, for example `--log-table`                                   |
| `ParametersNotDefined`          | `listTablesForPrefix()` has no prefix, or no directory iterator                                           |
| `ReferenceNotValid`             | An item of the `references` of a table definition is not a `Reference` object                             |
| `RemovedCliOption`              | A CLI option that version 6.0 removed, for example `--exportDataFromTables`                               |
| `RemovedOption`                 | A configuration key that version 6.0 removed, for example `migrationsDir`                                 |
| `TableHasNoColumns`             | The `columns` of a table definition is an empty list                                                      |
| `TableNameNotValid`             | `tableName` cannot be a table name: `true`, an array or a float                                           |
| `UnknownAction`                 | The CLI action does not exist                                                                             |
| `UnknownOption`                 | A key of the `application` block is near an option, for example `migratons`                               |
| `UnsupportedDatabaseAdapter`    | The `adapter` is not `mysql`, `pgsql`, `postgresql` or `sqlite`                                           |
| `UnsupportedDatabaseDriver`     | `AdapterFactory` or `DialectFactory` does not know the driver                                             |
| `WrongVersionNumber`            | The name of a timestamp based version is not valid                                                        |

The children of `LogicException`:

| Class                    | Cause                                                                 |
|--------------------------|-----------------------------------------------------------------------|
| `MigrationEntityEmpty`   | A method of `Generate` before `createEntity()`                        |
| `TransactionEndsVersion` | A migration method calls `commit()` or `rollback()` with no `begin()` |
| `TransactionLeftOpen`    | A migration method calls `begin()` with no `commit()` or `rollback()` |
| `UnknownVersionType`     | `ItemCollection` has a type other than incremental or timestamp based |

The children of `RuntimeException`:

| Class                             | Cause                                                                                                      |
|-----------------------------------|------------------------------------------------------------------------------------------------------------|
| `BinaryDefaultCut`                | A `BINARY` or `VARBINARY` default of the file is cut at its first byte `0x00` (a file of an old version)   |
| `CannotWriteDirectory`            | The package cannot write to a directory                                                                    |
| `CannotWriteFile`                 | The package cannot write a migration or data file, the file log, or the lock file of a SQLite database     |
| `ConfigFileNotValid`              | PHP cannot read the configuration file as its format, for example a PHP file that does not return an array |
| `ConfigNotFound`                  | The configuration file does not exist                                                                      |
| `DatabaseColumnsNotVisible`       | `generate`: the user has a right on only some columns, so the database can hide the other columns          |
| `DatabaseReferencesNotVisible`    | A MariaDB user with only the `SELECT` right does not see the rules of the foreign keys                     |
| `DatabaseTableHasNoColumns`       | `generate`: a PostgreSQL table has no column, or the user has no right on the columns of a table           |
| `DatabaseTableNotFound`           | `generate` with a list: a name is not a table that the database shows, and it gets no drop file            |
| `DatabaseTableNotVisible`         | `generate`: a table of the migrations can exist, but the database does not show it to the user             |
| `Db\UnknownColumnTypeException`   | A column has a type that the package does not know, or (in `generate`) is of a PostgreSQL domain           |
| `DirectoryNotCreated`             | The package cannot create the directory of the file log                                                    |
| `DirectoryNotFound`               | The `--migrations` directory of `migrate-files` does not exist                                             |
| `EqualVersions`                   | Two version directories are the same version, for example in two migrations directories                    |
| `FailedToAddColumn`               | The database cannot add a column                                                                           |
| `FailedToAddForeignKey`           | The database cannot add a foreign key                                                                      |
| `FailedToAddIndex`                | The database cannot add an index                                                                           |
| `FailedToAddPrimaryKey`           | The database cannot add a primary key                                                                      |
| `FailedToAttachPartition`         | The database cannot attach a partition                                                                     |
| `FailedToCreateTable`             | The database cannot create a table                                                                         |
| `FailedToDropColumn`              | The database cannot drop a column                                                                          |
| `FailedToDropForeignKey`          | The database cannot drop a foreign key                                                                     |
| `FailedToDropIndex`               | The database cannot drop an index                                                                          |
| `FailedToDropPrimaryKey`          | The database cannot drop a primary key                                                                     |
| `FailedToModifyColumn`            | The database cannot change a column                                                                        |
| `FileExtensionNotValid`           | `run`, `export`: the extension of a migration file is not `php` in small letters                           |
| `FileLogEmpty`                    | `import-log`: the file log does not exist or has no version                                                |
| `FourByteTextLost`                | On MySQL and MariaDB, the file has `?` for a character of 4 bytes of the live column (an old file)         |
| `GeneratedColumnChangeNotSupported` | The database has no `ALTER TABLE` for the change of a generated column, for example to or from `VIRTUAL` |
| `IndexColumnNotInTable`           | An index of the file, or of a direct call on SQLite, has a column that the table does not have             |
| `IndexOptionNotSupported`         | An index of the file has `INCLUDE` columns or `NULLS NOT DISTINCT`, on a database other than PostgreSQL    |
| `IndexPrefixNotSupported`         | An index of the migration file has a prefix length, on a database other than MySQL                         |
| `IndexWhereNotSupported`          | An index of the migration file has a `WHERE` condition, on MySQL                                           |
| `JsonColumnAsLongtext`            | The file has `TYPE_LONGTEXT` for a MariaDB `JSON` column (a file of an old version)                        |
| `LogFolderIsFile`                 | The directory of the file log is a file, for example `.phalcon`                                            |
| `LogImportNoTables`               | `import-log`: the database has no table other than the log table                                           |
| `LogTableEmptyNextToFileLog`      | The log table is empty, the file log has versions and the database has other tables                        |
| `LogTableNotEmpty`                | `import-log`: the log table has versions                                                                   |
| `MigrationClassDeclared`          | Two migration files declare the same class                                                                 |
| `MigrationClassNotFound`          | A migration file does not declare its class                                                                |
| `MigrationNotReturned`            | A migration file returns a value that is not a `Migration` object                                          |
| `MigrationsDirNotFound`           | A migrations directory does not exist                                                                      |
| `MissedVersionSharesTables`       | `run`: a version that is not in the log has a `morph()` for a table that a higher version in the log also has a `morph()` for. See [Migrations Log](https://migrations.phalcon.io/6.0/log) |
| `MorphDropsColumnsWithData`       | The morph drops a column with data and adds a column to the same table                                     |
| `MorphDropsKeyColumn`             | On SQLite, the morph drops a column of a key of the table, or a column that a foreign key refers to        |
| `MorphRenamesNextToDroppedColumn` | The morph renames a column by its place and drops a column with data next to it                            |
| `MorphReplacesColumnData`         | On MySQL and MariaDB, the morph changes a plain column with data to a `STORED` generated column            |
| `ReferencedColumnNotInTable`      | On SQLite, a foreign key of a new table refers to a column that the referenced table does not have         |
| `ReferencedColumnsUnknown`        | On SQLite, `generate` finds no matching primary key for a foreign key with no referenced column            |
| `RollbackDropsTablesWithData`     | `run`: a rollback drops a table that has rows. See [Drop a table](https://migrations.phalcon.io/6.0/migration-methods#drop-a-table)     |
| `RunLockTaken`                    | Another run holds the run lock of the database. See [The run lock](https://migrations.phalcon.io/6.0/cli#the-run-lock)                  |
| `SkipForeignChecksNeedsPrivilege` | PostgreSQL: `skip-foreign-checks` with no privilege on `session_replication_role`                          |
| `SystemVersionedTable`            | `generate` reads a MariaDB system-versioned table, which the package does not support                      |
| `TableHasOnlyGeneratedColumns`    | `generate` with data: a table has only generated columns, so a data file cannot keep its rows              |
| `TableNameNotAFileName`           | `generate`: a table name has `/`, `\` or a NUL byte, or is `.` or `..`. It writes no file                  |
| `TableNotInMigrations`            | `run`: no migration file has a name of `tableName`                                                         |
| `TablePrefixNoMatch`              | No table of the database, or for `run` no migration file, has the prefix of `tableName`, such as `inv*`    |
| `TemporaryTableNeedsPrivilege`    | MySQL and MariaDB: the user cannot make the temporary table that shows a text with a `?`                   |
| `TransactionEndedBySql`           | SQL ended the transaction of the version, for example a `COMMIT` that `execute()` sent                     |
| `VersionAlreadyExists`            | `generate` of a version that exists, with no `force`                                                       |
| `VersionClassNamesCollide`        | Two versions have the same old order number                                                                |
| `VersionFolderNotFullVersion`     | The name of an incremental version directory has fewer than three parts, for example `1.1`                 |
| `VersionIsStartOfRun`             | A version directory is the same version as `0.0.0`, for example `0.0.0.0`                                  |
| `YamlExtensionNotLoaded`          | The configuration file is YAML, and PHP does not have the `yaml` extension                                 |

Source: https://migrations.phalcon.io/6.0/php-api/index.mdx
