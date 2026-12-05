---
title: "Upgrade"
description: "The steps to upgrade from an earlier version of the package."
version: "6.0"
---

> Documentation Index
> Fetch the complete documentation index at: https://migrations.phalcon.io/llms.txt
> Use this file to discover all available pages before exploring further.

# Upgrade

## Upgrade from 5.x to 6.0

Version 6.0 changes some behavior of version 5.0. To upgrade:

1. Rename each incremental version directory with fewer than three parts in its name, for example `1.1` to `1.1.0`. For such a directory, `run`, `list`, `export` and `generate` stop with an error. See [Migration files](/6.0/migration-files).
2. Examine the directories with a version and other text in their name, for example `1.0.0-old`. Version 5.0.0 ran them as versions. Now the package skips them with a notice. If such a directory is a version, rename it to its version.
3. Add `--ts-based` (or `ts-based`) to each `generate` with a description. In version 5.0.0, `--descr` alone created a timestamp based version that `run`, `list` and `export` did not see. Now it stops with an error. See [Timestamp based migrations](/6.0/versions#timestamp-based-migrations).
4. Examine your descriptions and your `--data` values. `generate` stops with an error for a description that is not in the form of the example `create_users`, and for a `--data` value other than `always` or `oncreate`. In version 5.0.0, a wrong `--data` value created a version with no data.
5. PostgreSQL: make sure that your migration files have the defaults of the columns. The morph now removes a default of the live column that the file does not have, as on MySQL. See [Column options](/6.0/migration-files#column-options).
6. If the project directory has a file with the name `.phalcon`, move the file, or set `log-path`. In version 5.0.0, the file log deleted the file. Now the action stops with an error. See [Migrations log](/6.0/log).
7. Generate again the versions that did not run yet, if their files have the wrong data of some PostgreSQL and SQLite tables. See [Files from version 5.0.0 or earlier](/6.0/migration-files#files-from-version-500-or-earlier).
8. If your code catches the exception for a `config` value that is not a `Config` object, examine the message. The new message is `The option config must be an object of Phalcon\Migrations\Utils\Config (Config::fromArray())`. `Migrations::generate()` now also throws this exception.
9. If your PHP code reads the size of a time column from `listColumns()`, expect the precision: the size of a `TIMESTAMP`, `DATETIME` or `TIME` column is now its precision, for example `0` on MySQL and `6` on PostgreSQL for a column with no precision.
10. Before the first `run`, compare the keys of your migration files with the database, for example with `generate` to another directory. The morph now applies each difference of the column order or the type of an index, and of the actions or the referenced schema of a foreign key. Version 5.0.0 did not see these differences. Generate again the PostgreSQL files that version 5.0.0 or earlier made for tables with indexes of more than one column: the column order of such an index can be wrong in the file.
11. If your PHP code reads the columns of an index from `listIndexes()`, expect `null` for a part of the index on an expression (for example `lower(email)`); `Index::hasExpression()` tells you. On PostgreSQL, an index on an expression is now in the list. See [Indexes and foreign keys](/6.0/migration-files#indexes-and-foreign-keys).
12. Use the new names of the configuration keys (`migrations`, `log-in-db`, `ts-based`, `export-data-from-tables`) and the CLI option `--export-data-from-tables`. Version 5.0.0 gave a PHP deprecation notice for an old name (`migrationsDir`, `logInDb`, `migrationsTsBased`, `exportDataFromTables`, `--exportDataFromTables`). Now an old name stops the action with an error that names the new name. See [Application options](/6.0/configuration#application-options).
13. Choose the migrations log. With no `log-in-db` setting, version 5.0.0 used the file log and gave a PHP deprecation notice. Now the actions use the database log. To move to the database log, set `log-in-db` to `true` and run `import-log`. To keep the file log, set `log-in-db` to `false` (`--log-in-db=false` on the CLI, `'migrationsInDb' => false` in PHP). With no setting, `run` (before it changes the database) and `list` stop with an error when the log table is empty, the file log has versions and the database has other tables. See [Migrations log](/6.0/log#the-default-log).
14. PostgreSQL and SQLite: examine the migration methods that run SQL. Each version is now one transaction. SQL that cannot run in a transaction (for example `CREATE INDEX CONCURRENTLY` on PostgreSQL, or `VACUUM` on SQLite) stops the version: run such a version with `--skip-transaction` (or `skip-transaction` in the configuration). A migration method must end each transaction that it starts: a `begin()` with no `commit()` or `rollback()`, or a `commit()` or `rollback()` with no `begin()` of the method, stops the version with an error. On PostgreSQL, a method that catches an SQL error with no `begin()` of its own and goes on now stops the version: the next statement gets the error `current transaction is aborted`. Put such a statement between `begin()` and `commit()`, and call `rollback()` in the `catch` block. Do not send `BEGIN`, `COMMIT` or `ROLLBACK` with `execute()`: a `COMMIT` or a `ROLLBACK` now stops the version with an error (on SQLite, from PHP 8.4). Use `begin()`, `commit()` and `rollback()` of the adapter. On SQLite, a `PRAGMA foreign_keys` of a migration method has no effect in the transaction of the version. See [The transaction of a version](/6.0/migration-methods#the-transaction-of-a-version).

### Changes you can see

- The morph compares the form in which the database stores each column. A type that the database stores as another type, a size that it does not keep, or an attribute that it does not store (for example `unsigned` on PostgreSQL) gives no change at each run, and a rename of such a column keeps its data.
- The files of `generate` can change one time. `generate` then writes one new version for each changed table:
  - PostgreSQL: a `FLOAT` or `DOUBLE PRECISION` column is `TYPE_DOUBLE` (was `TYPE_FLOAT`), and a `VARCHAR` with no length has no size (was `1`);
  - SQLite: each column has the type that SQLite stores, with no size (for example `TYPE_TEXT` for `VARCHAR` and `CHARACTER`, `TYPE_INTEGER` for `BIGINT` and `TINYINT`, `TYPE_DATETIME` for `TIMESTAMP`);
  - MySQL and PostgreSQL: a time column with a precision has its `size`, and a `CURRENT_TIMESTAMP(n)` default or a MySQL `ON UPDATE CURRENT_TIMESTAMP(n)` is in the file;
  - PostgreSQL: a column with a comment and a default that is an expression has `'defaultExpression' => true`;
  - MySQL and PostgreSQL: a text default with `CURRENT_TIMESTAMP` in it (for example `'Not CURRENT_TIMESTAMP'`) is in the file.
- The data files (`.dat`) of `generate --data` can change one time: the rows are in the order of the primary key, a boolean is `1` or `0`, and the text `NULL` is `\NULL`. The older files load as before.
- With `--verbose`, the SQL of the database log is also printed.
- MySQL with `lower_case_table_names=0` (the default on Linux): the compare of two table names keeps the case. A table `Phalcon_Migrations` is not the log table `phalcon_migrations`.
- SQLite: `--skip-foreign-checks` turns off `PRAGMA foreign_keys` during the migration, and then puts back the value of before.
- The morph applies a change of the column order or the type of an index, and of the actions or the referenced schema of a foreign key. It drops the foreign keys first and adds them last, so the order of the statements with `--verbose` changes.
- PostgreSQL: a primary key index with the name `PRIMARY` in the file is the primary key `<table>_pkey` of the table. A second morph changes nothing.
- MySQL: the morph keeps the index that MySQL made for a foreign key, also when the file does not list it, and it changes the columns of a foreign key.
- The primary key of the column flags (`'primary' => true`) stays when the file also has a list of indexes.
- An index with a part on an expression (for example `lower(email)`) is not in the files of `generate`, which prints a message for it. The morph does not drop or change such an index, also when an older PostgreSQL file lists it as an index on its columns only.
- `generate` with a `migrationsDir` list that has a directory that does not exist finds the next version in the other directories. Before, it stopped with an error.
- A key of the `application` block that is 2 changes or fewer from a known key, with no case, `-` or `_`, stops the action with an error, for example `Unknown option 'migratons'. Did you mean 'migrations'?`. A key near an old name gives the new name, for example `Unknown option 'migrations-dir'. Did you mean 'migrations'?`. The package ignores the other keys, as before. If a key of your application is near an option, rename the key, or give the migrations their own configuration file with `--config`.
- `Config::$logInDb` is a `bool`, and `true` when the configuration does not set `log-in-db`. In version 5.0.0, it was `null`.
- `ItemInterface::getStamp()` is removed, also from `IncrementalItem` and `TimestampedItem`. The protected method `IncrementalItem::regenerateVersionStamp()` is also removed. The migration files of version 4.0.1 and earlier load as before.
- `Generate::createEntity()` has no `$className` parameter: `createEntity(bool $recreate = false, string $namespace = '')`.
- A rename of a column keeps the data when the stored type stays the same. The other attributes of the column can change in the same version (SQLite only renames the column). Before, the morph added the new column and dropped the old column with its data. See [Renamed columns](/6.0/migration-files#renamed-columns).
- A new column with the same stored type at the place of a dropped column is now a rename: it gets the data of the dropped column. Before, the morph added the new column and dropped the old column. To replace a column, drop it in one version and add the new column in the next version.
- A morph that drops a column with data and adds a column to the same table stops before it changes the table, with an error that names the columns. Before, the data of the dropped column was lost. To replace a column, drop it in one version and add the new column in the next version.
- A morph that renames a column by its place and drops a column with data next to it stops before it changes the table. Before, the morph could rename the wrong column, or drop the data. Drop the column in one version, and do the rename in the next version. See [A morph that drops data](/6.0/migration-files#a-morph-that-drops-data).
- A new column before a column with the same definition is a new column. Before, the morph renamed that column to the new name when the file also had it by name.
- `run` applies a missed version that is lower than all the versions in the log, for example a version from another branch. Before, `run` added the version to the log, but its morph did not run. The morph of the missed version runs after the morphs of the higher versions. If the missed version has a table that a higher version changed, its morph changes the table back to the definition of the missed version, and can drop columns and their data. Before you run, make sure that the files of the missed version have only the tables that it changes. A version that an earlier `run` logged in this way stays in the log. To apply it, remove it from the log (the row of the log table, or the line of the log file), then run again.
- A version directory that is the same version as `0.0.0`, for example `0.0.0.0`, stops `run` with an error. Before, `run` added the version to the log, but its morph did not run. If `0.0.0` is in the log, remove it from the log. Then rename the directory to a higher version: its morph runs as a missed version (see the item before). If the higher versions already make the tables of the directory, remove the directory, and do not rename it.
- PostgreSQL and SQLite: a version that fails leaves no change. The package rolls back the changes of the tables of the version and its log row, and `run` stops with the error of the method. Before, the tables before the failure kept their changes. In a migration method, `begin()`, `commit()` and `rollback()` are savepoints in the transaction of the version. With the file log, the line of a version comes after the commit.
- MySQL, and `--skip-transaction`: a version that fails prints how to finish it before `run` stops. A new table whose create or `afterCreateTable()` fails is dropped, so the next run creates it and loads its rows again. Before, the table stayed with no rows, and the next run did not load them.
- `--skip-foreign-checks` turns off the foreign key checks one time for each version, not for each table. On PostgreSQL and SQLite, the checks go off before the transaction of the version.
- When the database ends a transaction by itself, for example with a SQLite trigger that uses `RAISE(ROLLBACK)`, `batchInsert()` and `import-log` stop with the error of the statement that failed. Before, the error of their rollback replaced it.

## Upgrade from 4.x to 5.0

Version 5.0.0 changes some behavior of version 4. To upgrade:

1. Use the new names of the configuration keys, and `--export-data-from-tables` in place of `--exportDataFromTables`. The old names give a PHP deprecation notice. Version 6.0 removes them. See [Application options](/6.0/configuration#application-options).
2. Choose the migrations log with `log-in-db`. Version 6.0 makes the database log the default. To move to the database log, run `import-log`. See [Migrations log](/6.0/log).
3. Examine your scripts. A CLI option now wins over the configuration for each setting, also `--descr`.
4. MySQL: the connection uses the `utf8mb4` character set. In version 4, it used `utf8`. To keep `utf8`, set `charset` in the `database` section. See [Database options](/6.0/configuration#database-options).
5. Generate again the versions that did not run yet, if their files do not have all the data of the table. See [Files from version 4.0.1 or earlier](/6.0/migration-files#files-from-version-401-or-earlier).
6. Make sure that your migration files have the comments of the columns. The morph now compares the comment. A column with no comment in the file loses the comment of the live column.
7. Examine your incremental versions. `run` and `export` can stop with an error for two versions with the same old order number. See [Order of the versions](/6.0/versions#order-of-the-versions).
8. Remove `--dry` from `run`. In version 4, `run --dry` ran the migrations. Now it stops with an error.
9. Examine the boolean keys of the configuration that have a text value. A text such as `"false"` or `"off"` is now `false`. In version 4, it was `true`.

:::warning[WARNING]
The morph of version 5 reads the `CURRENT_TIMESTAMP` defaults and the `ON UPDATE CURRENT_TIMESTAMP` of the live columns, and compares them with the file. The `generate` of version 4.0.1 and earlier left them out of the files. When an old file runs, the morph removes them from the live columns. This happens each time that the version runs, also on a new database, where all the versions run. Before you run the migrations, add the missing values to the old files, for example `'default' => "CURRENT_TIMESTAMP"` or `'onUpdate' => "CURRENT_TIMESTAMP"`. See [Files from version 4.0.1 or earlier](/6.0/migration-files#files-from-version-401-or-earlier).
:::

The first `generate` after the update creates a version, because the format of the generated files changed. The old files run as before. See [Old migration files](/6.0/migration-files#old-migration-files).

If your code uses the classes of the package, also examine these changes:

* `Config::$logInDb` is `null` when the configuration does not set `log-in-db`. In version 4, it was `false`.
* `Generate::getEntity()` gives only the header of the file: the `declare` line, the namespace and the `use` lines. Use `Generate::getCode()` for the text of the file.

## Upgrade from 3.x to 4.0

Version 4.0.0 removes the dependency on the Phalcon extension. To upgrade:

1. Use PHP 8.2 or later.
2. Change your PHP configuration file to return an array. See [Create the configuration file](/6.0/quick-start#create-the-configuration-file).
3. If you call `Migrations::run()` in your code, use `Config::fromArray()` for the `config` option. See [Usage example](/6.0/php-api).
4. Update your migration files with the `migrate-files` command.

First, see the files that the command changes:

```
vendor/bin/phalcon-migrations migrate-files --migrations=db/migrations --dry-run
```

Then change the files:

```
vendor/bin/phalcon-migrations migrate-files --migrations=db/migrations
```

`--dry-run=false` is the same as no `--dry-run`: the command changes the files.

The `--migrations` option is required. The path is relative to the current directory. The command reads all the `.php` files in the directory and its subdirectories, and replaces these lines:

| Old line                    | New line                               |
|-----------------------------|----------------------------------------|
| `use Phalcon\Db\Column;`    | `use Phalcon\Migrations\Db\Column;`    |
| `use Phalcon\Db\Index;`     | `use Phalcon\Migrations\Db\Index;`     |
| `use Phalcon\Db\Reference;` | `use Phalcon\Migrations\Db\Reference;` |

:::warning[WARNING]
The command replaces only these exact lines. If a file refers to the `Phalcon\Db` classes in a different way, for example with a fully qualified class name or a grouped `use` statement, change the file manually. If a file uses integer column types instead of the `Column::TYPE_*` constants, change them to the constants.
:::

Migration files that you do not update continue to work if the `Phalcon\Db` classes are available, for example from the Phalcon extension. The package converts the `Phalcon\Db\Column`, `Phalcon\Db\Index` and `Phalcon\Db\Reference` objects when the migration runs.

Source: https://migrations.phalcon.io/6.0/upgrade/index.mdx
