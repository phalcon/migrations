# Changelog

All notable changes are documented here. The format is based on [Keep a Changelog][keep_a_changelog] and this project adheres to [Semantic Versioning][semantic_versioning].

## [Unreleased]

### Added

- Added tests for the code coverage of the small classes: `ListTablesDb`, `Helper` (the choice of a migrations folder, a parent folder that is not writable), `Camelize`, `FieldDefinition` (the pairing of a renamed column), `InvalidArgumentException` and `Color`, and the fake `tests/Fakes/Utils/FakeStdinWrapper` for `php://stdin` [#299](https://github.com/phalcon/migrations/issues/299)
- Added tests for the code coverage of the CLI command: the `clean`, `export`, `list` and `migrate-files` actions, the default migrations folders, a relative migrations folder of the config, and the search for `config/config.php` [#301](https://github.com/phalcon/migrations/issues/301)
- Added tests for the code coverage of the adapters and `Generate`: the SQLite no-op methods (foreign keys, the primary key), `dropIndex()`, `getCurrentSchema()` and the defaults; the PostgreSQL scale, `DEFAULT NULL` and a reference with no name; the MySQL `first` column position and a reference with no name; `Generate::createDumpFiles()` with a connection and `getCode()` before `createEntity()` [#303](https://github.com/phalcon/migrations/issues/303)
- Added tests for the code coverage of `Migrations`: the errors of the actions (no folder, no config, no adapter), `export` with a table name and with a file that has no morph, `generate` and `run` with a table prefix or names, the version column of `list`, a rollback over a version that did not run, the paths and the errors of the file log, and `import-log` with a version that does not fit [#313](https://github.com/phalcon/migrations/issues/313)
- Added tests for the code coverage of `Mvc\Model\Migration`: the errors of `morphTable()` (a failed add, modify or drop of a column, an index, a foreign key or the primary key, on MySQL and PostgreSQL), the changes of an index, a primary key and a foreign key, an old-format reference, `--skip-foreign-checks`, the hooks `afterUp()`, `afterDown()` and `afterCreateTable()`, and the errors of the class loader [#317](https://github.com/phalcon/migrations/issues/317)
- Added tests for the escaped Infection mutants of the small classes: `addMinor()` and the stamp of `IncrementalItem`, the compare of an incremental and a timestamped version, the timestamped version pattern, the folder question of `Helper` (the new fake `tests/Fakes/Utils/FakeStdoutFilter` for `STDOUT`), `Camelize` with a dash between delimiters and with a multibyte letter, the output of `Profiler` and `DbProfilerListener`, and `ListTablesDb` on PostgreSQL [#354](https://github.com/phalcon/migrations/issues/354)
- Added tests for the escaped Infection mutants of the DB core classes: the default ports and the port of the config, an adapter name in upper case, the logger of each query and the escape of a quote in an identifier of `Connection`; the casts of `Column`; the flags, the position and a size or scale of 0 of `PhalconColumnBridge`; the compare of the auto increment and of a `null` default of `FieldDefinition`; the actions of `Reference` [#356](https://github.com/phalcon/migrations/issues/356)
- Added tests for the escaped Infection mutants of the adapters: the exact SQL of a new table (the keys, the foreign keys, the table options, a type with no DDL name, the defaults of a function), the foreign key checks of `dropTables()` and `emptyTables()` (MySQL, SQLite), the typed defaults of the numeric columns and the statistics cache (MySQL), the columns with a comment, `modifyColumn()` and the tables of another schema (PostgreSQL), the declared types, the index types and two foreign keys (SQLite) [#358](https://github.com/phalcon/migrations/issues/358)
- Added tests for the escaped Infection mutants of `Generate` and `Mvc\Model\Migration`: the checks before `createEntity()`, the defaults of the `add*()` methods and of `createDumpFiles()`, the order of the parts of the morph, the type and the primary flag of each adapter, the text of a foreign key; the profiler of `setup()`, `isSameTable()` on PostgreSQL, `migrate()` to the same version, the batches of `batchInsert()`, the collect mode of `getTableDefinition()`, the namespace, an old format foreign key on a table that exists, the changes of a foreign key and of a primary key [#360](https://github.com/phalcon/migrations/issues/360)
- Added tests for the escaped Infection mutants of `Migrations`: the exact output of `listAll()`, `generate()`, `clean()`, `run()` and `importLog()`, the log of each call (also after another call in one process), the file log (the folder, the reset, the order), `getCurrentVersion()`, `removeCurrentVersion()`, `createLogTable()`, the rollback of `importLog()`, the export with a separator at the end of the folder and with the adapter of its config, the order of the tables of a version, the compare of `generate()` with the newest version, and the checks of the versions with one old order number [#363](https://github.com/phalcon/migrations/issues/363)
- Added tests for the escaped Infection mutants of the console: the whole help text of the `migration` and `migrate-files` commands (the files `tests/_data/console/*.txt`), the text of each message style of `Color` and its terminal check, the messages of `migrate-files`, the options that the command gives to `generate`, `run`, `list` and `clean`, the config in `app/config/` and in an `ini` file, a `JSON` extension, and the version of `OptionStack` (the type, an existing version, the newest version of all the folders) [#366](https://github.com/phalcon/migrations/issues/366)
- Added `pgsql` (the PDO name) as an alias of `postgresql` for the `adapter` of the config. `postgresql` stays the documented name [#326](https://github.com/phalcon/migrations/issues/326)
- Added the round-trip contract tests of the morph on MySQL, PostgreSQL and SQLite: a second morph with the same definition sends no change, the file of `generate` sends no change, and a rename of a column keeps the data. Each failure of today is a skipped test with its issue, and a listed case that passes fails the test [#341](https://github.com/phalcon/migrations/issues/341)
- Added a report of the round-trip tests: each run records the result of each step in `tests/_output/round-trip/`, `composer round-trip-report` prints the entries to remove, correct or add, `composer test-round-trip` runs only these tests, and `tests/RoundTrip/README.md` has the steps for a fix. The cause of a known failure is a field of its entry [#396](https://github.com/phalcon/migrations/issues/396)
- Added the step N of the round-trip tests: the normal form of the file column equals the normal form of the column that the database gives back, attribute by attribute [#342](https://github.com/phalcon/migrations/issues/342)
- Added `UPGRADE.md`: the changes of behavior between the versions and the steps for an upgrade, the newest version first, starting with "Upgrade from 5.0.0". Each change of behavior adds its entry there [#403](https://github.com/phalcon/migrations/issues/403)
- Added the documentation site in `docs/` (Astro and nimbus-docs, as the Phalcon documentation site): one folder for each version, 6.0 (in development, the text of `master`), 5.0 (stable), 4.0, 3.0 and 2.2 (deprecated), `docs/serve` for a local preview, a changelog page for each version from this file, and the workflow `docs.yml`, which builds the site for each change of `docs/` or of this file and publishes it from `master` to [migrations.phalcon.io](https://migrations.phalcon.io). The folder is not in the Composer package. This file now has the 3.0.0 and 3.0.1 releases, from their GitHub release notes [#413](https://github.com/phalcon/migrations/issues/413)
- Added the option `--skip-transaction` (the configuration key `skip-transaction`, the PHP key `'skip-transaction'`) of `run`: each version of the run has no transaction on PostgreSQL and SQLite, for SQL that cannot run in a transaction, for example `CREATE INDEX CONCURRENTLY` [#350](https://github.com/phalcon/migrations/issues/350)
- Added one exception class for each error, in `Phalcon\Migrations\Exception`, thrown with `new` (for example `throw new CannotWriteFile($path)`). Each class implements the new interface `Phalcon\Migrations\Contracts\Exceptions\MigrationsThrowable` and has one of three parents for its kind: `InvalidArgumentException` (a value that you give), `LogicException` (new: the use of the API) or `RuntimeException` (the state at run time). A `catch (MigrationsThrowable $exception)` gets all the errors of the package [#420](https://github.com/phalcon/migrations/issues/420)
- Added `Phalcon\Migrations\Exception\DatabaseError`, the error of the database. It extends `\PDOException`, and keeps the message, the code (the SQLSTATE) and `errorInfo` of the error of PDO, which is its previous error. `Db\Connection` throws it for each error of PDO, also for the rows of `iterate()` [#420](https://github.com/phalcon/migrations/issues/420)
- Added the check of each item of a table definition before the morph changes the database: an item of `columns`, `indexes` or `references` that is not a `Column`, `Index` or `Reference` object, or an old Phalcon object that the morph can change, stops with `ColumnNotValid`, `IndexNotValid` or `ReferenceNotValid`. The check of `indexes` and `references` also runs for a definition with no `columns` key [#420](https://github.com/phalcon/migrations/issues/420)
- Added the `dry` key to `Migrations::generate()`: a dry run writes no files and makes no version folder, and shows the SQL. The CLI sends `--dry` of `generate` as `dry`, and `--verbose` as `verbose`. A value of `dry` or `verbose` that is not `true` or `false` throws `BoolOptionNotValid` [#427](https://github.com/phalcon/migrations/issues/427)
- Added the run lock: `run` takes a lock on the database before it reads the log, and ends it after the run (MySQL `GET_LOCK()`, a PostgreSQL advisory lock, the file `<database file>.<log table>.lock` next to a SQLite database). A second `run` on one database stops at once with `RunLockTaken`. Added the options `--lock-wait=<seconds>` (wait for the lock) and `--skip-lock` (take no lock) of `run`, the configuration keys and the PHP keys `lock-wait` and `skip-lock`, and `LockWaitNotValid` for a value of `lock-wait` that is not a whole number of 0 or more. A value of the PHP key `skip-lock` that is not `true` or `false` throws `BoolOptionNotValid`. Added `Connection::getProfiler()` [#348](https://github.com/phalcon/migrations/issues/348)
- Added `run --dry` (`'dry' => true` in `Migrations::run()`): `run` reads the log and the version folders, and prints the plan: the versions that it applies or rolls back, and the versions that it skips. A dry run changes nothing: no lock, no log table or log file, and no SQL of the versions [#346](https://github.com/phalcon/migrations/issues/346)
- Added table drops: `generate` writes a drop file (`<table>.php` whose `morph()` calls `$this->dropTable()`) for each table of the migrations that the database does not have, and prints `Version <version> drops the table <table>` for each. `run` drops these tables first in the version. New method `Migration::dropTable()` [#347](https://github.com/phalcon/migrations/issues/347)
- Added `Phalcon\Migrations\Db\IndexExpression`, a part of an index on an expression, for example ``new Index('users_email_lower', [new IndexExpression('lower(`email`)')], 'UNIQUE')``. `listIndexes()` gives it for such a part, `generate` writes it with the text of the database, and the morph makes, changes and drops such an index as any other index [#410](https://github.com/phalcon/migrations/issues/410)

### Fixed

- Fixed `generate` on PostgreSQL removing the primary key column from the other indexes: a composite index `(id, name)` was written as `(name)`, and a unique index on the primary key column was not written. The generated files of such tables change one time [#304](https://github.com/phalcon/migrations/issues/304)
- Fixed `listIndexes()` on PostgreSQL giving the columns of an index in no fixed order, not in the order of the index. `generate` wrote this order, so a table made from the file could get a different index. The generated files of such tables change one time [#308](https://github.com/phalcon/migrations/issues/308)
- Fixed `listColumns()` on PostgreSQL reading a text column with `DEFAULT NULL` (stored as `NULL::character varying`) with the default text `NULL`. `generate` wrote `'default' => "NULL"`, and a table made from the file got `DEFAULT 'NULL'`. The text `'NULL'` stays a text default. The generated files of such tables change one time [#305](https://github.com/phalcon/migrations/issues/305)
- Fixed `listColumns()` on SQLite reading a text default with a quote with two quotes (`it''s` for `it's`), and removing all the quotes at the start and the end of a default. The generated files of such tables change one time [#306](https://github.com/phalcon/migrations/issues/306)
- Fixed an incremental version folder with a short name, for example `1.1`: the tool read it as the version `1.1.0` and looked for the folder `1.1.0`. `run` skipped it with no message, `list` showed `1.1.0`, and `export` stopped with a PHP error. Now `run`, `list`, `export` and `generate` stop before any change with an error that tells the user to rename the folder [#314](https://github.com/phalcon/migrations/issues/314)
- Fixed the morph sending DDL on each run for two kinds of columns: a numeric default of the migration file (a text, for example `"0"`) and the same default of the table (a number) were a change; on PostgreSQL, a default of the table that the migration file has not was not removed. Now the morph compares a numeric default by its value, and PostgreSQL removes the default (`DROP DEFAULT`), as MySQL does [#320](https://github.com/phalcon/migrations/issues/320)
- Fixed the morph on SQLite never finding a `TYPE_VARCHAR` column of the migration file equal to the column of the table: SQLite makes `TEXT` of it and reads it as `TYPE_TEXT` with no size. A rename of such a column dropped the column and its data. Now the compare treats `TYPE_VARCHAR` as `TYPE_TEXT` with no size on SQLite. The DDL and the generated files do not change [#321](https://github.com/phalcon/migrations/issues/321)
- Fixed `run --skip-foreign-checks` on PostgreSQL stopping with a raw database error for a role that is not a superuser. Now it stops with a message that names the privilege: a superuser, or on PostgreSQL 15 and later the `SET` privilege on `session_replication_role` [#322](https://github.com/phalcon/migrations/issues/322)
- Fixed the foreign key checks after a migration with `--skip-foreign-checks`: after an error they stayed off, and after the migration they were on also when they were off before. Now `Migration::migrate()` puts back the value of before (`FOREIGN_KEY_CHECKS` on MySQL, `session_replication_role` on PostgreSQL), also after an error [#323](https://github.com/phalcon/migrations/issues/323)
- Fixed the morph dropping columns, foreign keys and indexes in the current schema of the connection, not in the `schema` of the config where it adds them (MySQL with a `schema` that is not `dbname`). Fixed `dropPrimaryKey()` on PostgreSQL dropping only a primary key with the name `<table>_pkey`: now it reads the name from the catalog, also for a renamed table or a name that another tool gave [#324](https://github.com/phalcon/migrations/issues/324)
- Fixed the data load for a PostgreSQL boolean `false` and for column names that need quotes. The data file has a boolean as `1` or `0` (before, `false` was an empty field, which PostgreSQL rejects); the load reads an empty field of a boolean column as `false`, so the older files load too. The `INSERT` of the data quotes each column name (a reserved word such as `order`, or a PostgreSQL name in mixed case such as `userId`); a name that is already in quotes stays as it is [#327](https://github.com/phalcon/migrations/issues/327)
- Fixed the text `NULL` (the four letters) of a text column loading as SQL `NULL`. The data file now has the text `NULL` as `\NULL`; a field `NULL` stays SQL `NULL`, so the older files keep their meaning [#328](https://github.com/phalcon/migrations/issues/328)
- Fixed the rollback and `export` with two or more migrations folders. A rollback looked for the earlier definition of a table only in the folder of the version that it rolled back, so the table kept the newer structure; `export` gave a `CREATE TABLE` for each folder of a table. Now both take the newest definition, not higher than the version, of all the folders [#330](https://github.com/phalcon/migrations/issues/330)
- Fixed many actions in one PHP process depending on the static state of the actions before. Each action (`generate`, `run`, `list`, `export`, `clean`, `import-log`) now starts with the default state of the log and of `Mvc\Model\Migration` (`Migration::reset()`, new). An old-format migration file (a named class) still loads one time for each process [#331](https://github.com/phalcon/migrations/issues/331)
- Fixed each action opening more than one connection to the database. `run`, `list`, `clean` and `import-log` now use one connection for the migration and the database log, so SQLite `:memory:` keeps the tables and the log in one database. With `--verbose`, the SQL of the log is now also printed [#332](https://github.com/phalcon/migrations/issues/332)
- Fixed `generate` with a `descr` (from `--descr` or the config) and no `ts-based` writing a timestamped version that `run`, `list` and `export` do not see. Now `generate` stops with an error and writes nothing [#333](https://github.com/phalcon/migrations/issues/333)
- Fixed the checks of the options of the actions [#334](https://github.com/phalcon/migrations/issues/334):
- Fixed a file of `generate` that changes each FLOAT, DOUBLE, TEXT and BLOB column again at each run: on MySQL the read gives a size that the file does not have, and on PostgreSQL `generate` wrote `TYPE_FLOAT` for a double precision column. The morph now compares the normal forms, and `generate` writes `TYPE_DOUBLE` [#389](https://github.com/phalcon/migrations/issues/389)
- Fixed `generate` on PostgreSQL writing `'size' => 1` for a VARCHAR column with no length [#390](https://github.com/phalcon/migrations/issues/390)
- Fixed the read of a PostgreSQL column with a comment and a default that is an expression (for example `DEFAULT gen_random_uuid()`): it lost `defaultExpression`, so `generate` wrote the default as a text, and the file could not make the table on a new database [#398](https://github.com/phalcon/migrations/issues/398)
- Fixed the time precision (decision D1.4): the read gives the precision of a `TIMESTAMP`, `DATETIME` or `TIME` column as its `size`, and it reads a `CURRENT_TIMESTAMP(n)` default and a MySQL `ON UPDATE CURRENT_TIMESTAMP(n)`; `generate` writes them, and the DDL writes `TIMESTAMP(n)` and the default with its precision. Before, the precision was lost: a file of `generate` made the column with no precision and no default, and on MySQL a change of another attribute of the column removed the precision and the fraction of the values. A column with no precision (0 on MySQL, 6 on PostgreSQL) still has no size in the file, so only the files of a column with a precision change, one time. `listColumns()` now gives the precision as the size of a time column, for example 0 on MySQL and 6 on PostgreSQL for a column with no precision [#339](https://github.com/phalcon/migrations/issues/339)
  - `generate` stops with a clear error for a `descr` that is not of the timestamped form (lower case letters and digits, in groups with `_` between them), and for a `data` (`exportData`) value that is not `always` or `oncreate`. Before, a wrong `data` value wrote a new version with no data each time.
  - `listAll` gives no PHP warning for a missing `tsBased` or `config`, and reads a `migrationsDir` text, as `run` does. The version guess of `generate` also reads a `migrationsDir` text, and gives no PHP warning for a missing `force`.
  - `generate` checks that `config` is a `Config` object, as the other actions do. The message of this check now says that the caller gave a wrong `config`.
  - The table names of `--table` and `--export-data-from-tables` are trimmed, so `a, b` is the tables `a` and `b`.
- Fixed `run`, `list` and the version folders [#335](https://github.com/phalcon/migrations/issues/335):
  - A logged version with no folder (for example a version of another branch) stopped `run` with no message. Now `run` prints a warning for each such version, and starts from the highest logged version that has a folder. The "Everything is up to date" check compares the sets of versions, not only their number.
  - An incremental version folder is now only a version (`^\d+(\.\d+)+$`). Before, each folder name with a version in it (for example the backup `1.0.0-old`) ran as a version. Such a folder is now skipped with a notice.
  - `list` with many folders continues after a folder with no versions.
- Fixed the file log deleting a file named `.phalcon` in the project folder (when no `log-path` is set). Now the action stops with an error that tells the user to move the file or to set `log-path` [#336](https://github.com/phalcon/migrations/issues/336)
- Fixed `generate` not seeing a change of a name with `Migration_` in it (for example a column `Migration_a` renamed to `Migration_b`). The "no change" check no longer changes the text of the class names. When the newest file of a table is in the old format (a named class), the first `generate` writes one new version in the new format; the next `generate` writes nothing if no table changed [#337](https://github.com/phalcon/migrations/issues/337)
- Fixed the read of a text default with `CURRENT_TIMESTAMP` in it on MySQL and PostgreSQL (for example `DEFAULT 'Not CURRENT_TIMESTAMP'`): it was read as no default, so `generate` left it out and the morph sent a change at each run. Now only an expression default with `CURRENT_TIMESTAMP` in it stays out of the read. The generated files of such tables change one time [#402](https://github.com/phalcon/migrations/issues/402)
- Fixed the compare of two table names on MySQL: it ignored the case, also on a server with `lower_case_table_names=0` (the default on Linux), where `Phalcon_Migrations` and `phalcon_migrations` are two tables, so `generate` and `run` took such a table for the log table. Now the compare reads `lower_case_table_names` of the server one time for each connection: with `0` the case matters (decision D2.4) [#343](https://github.com/phalcon/migrations/issues/343)
- Fixed `run --skip-foreign-checks` on SQLite: it did not change the foreign key checks. Now it turns `PRAGMA foreign_keys` off for the migration and puts back the value of before, also after an error [#343](https://github.com/phalcon/migrations/issues/343)
- Fixed the morph not applying a change of the column order or the type of an index, or of the actions or the referenced schema of a foreign key: it compared an index only by its name and its set of columns, and a foreign key only by its tables and its sets of columns. Now the morph compares the keys in the form in which the database stores them, drops the foreign keys first and adds them last. `CREATE TABLE` on MySQL also writes `UNIQUE KEY` for the index type `unique` in lower case. The round-trip tests have a new step K: the keys that the database gives back equal the keys of the file [#393](https://github.com/phalcon/migrations/issues/393)
- Fixed the second morph of a table on PostgreSQL when the file gives the primary key index with the name `PRIMARY` (the form of the documentation and of the files of `generate` on MySQL): the morph added the primary key again, and PostgreSQL stopped with `multiple primary keys`. Now the morph pairs the primary key by its type, not by its name [#386](https://github.com/phalcon/migrations/issues/386)
- Fixed a change of the columns of a foreign key on MySQL: the morph stopped with `1061 Duplicate key name`, because MySQL keeps the index of the dropped foreign key. Now the morph also drops that index, when the file has no index with that name [#361](https://github.com/phalcon/migrations/issues/361)
- Fixed the second morph on MySQL of a file with a list of indexes and a foreign key: the morph dropped the index that MySQL made for the foreign key, and MySQL stopped with `1553`. Now the morph keeps an index with the name of a foreign key of the table [#405](https://github.com/phalcon/migrations/issues/405)
- Fixed the second morph of a file that gives the primary key with the column flag `primary` and also has a list of indexes: the morph dropped the primary key (MySQL), or stopped with an error (PostgreSQL). Now the columns with the primary flag are the primary key of the file when its indexes have no primary key [#406](https://github.com/phalcon/migrations/issues/406)
- Fixed `generate` stopping with a `TypeError` on MySQL and SQLite for a table with an index on an expression (for example `lower(email)`), and writing such an index on PostgreSQL as an index on its columns only. The adapters now read the parts of such an index (`Index::hasExpression()`, new) [#391](https://github.com/phalcon/migrations/issues/391), [#410](https://github.com/phalcon/migrations/issues/410)
- Fixed `generate` with incremental versions stopping with `DirectoryIterator::__construct(...): Failed to open directory` when a folder of a `migrationsDir` list does not exist. The user selects one folder of a list, and only that folder is made. Now a folder that does not exist has no versions, as in the compare of `generate` [#364](https://github.com/phalcon/migrations/issues/364)
- Fixed the morph losing the data of a renamed column when the same version also changed another attribute of the column (the default, `notNull`, the size, the comment): the morph added the new column and dropped the old column. The morph now renames the column and changes it when the stored type is the same (SQLite only renames it) [#340](https://github.com/phalcon/migrations/issues/340)
- Fixed the morph renaming a column of the table to the name of a new column next to it, when the file also had that column by name: the column of the table was lost. The new column is now an add [#340](https://github.com/phalcon/migrations/issues/340)
- Fixed `run` adding a missed version that is lower than all the logged versions to the log with no morph. The morph of the version now runs [#383](https://github.com/phalcon/migrations/issues/383)
- Fixed `run` adding a version that is the same version as `0.0.0` (for example `0.0.0.0`) to the log with no morph. `run` now stops with an error that tells you to rename the version folder [#383](https://github.com/phalcon/migrations/issues/383)
- Fixed a version that fails with no transaction (MySQL, or `--skip-transaction`): a new table whose create or `afterCreateTable()` failed stayed with no rows, and the next run did not load them. Now `morphTable()` drops the new table, and `run` prints how to finish the version (correct the error and run again; with data, `--truncate`) before it stops [#350](https://github.com/phalcon/migrations/issues/350)
- Fixed a config file that PHP cannot read as its format (a PHP file that does not return an array, an INI or JSON file that is not valid): the command stopped with the error of the missing database adapter. Now it stops with `The config file '<file>' is not valid <format>.` [#420](https://github.com/phalcon/migrations/issues/420)
- Fixed a YAML config file when PHP does not have the `yaml` extension: the command stopped with a PHP error. Now it stops with `The config file '<file>' is YAML. To read it, PHP needs the yaml extension.`, and `composer.json` suggests `ext-yaml` [#420](https://github.com/phalcon/migrations/issues/420)
- Fixed a package `Reference` in the `indexes` of a table definition, an `Index` in `references` or in `columns`: the morph stopped with a PHP error. Now it stops with `IndexNotValid`, `ReferenceNotValid` or `ColumnNotValid` [#420](https://github.com/phalcon/migrations/issues/420)
- Fixed `run` adding the foreign keys of a table with the table, in the order of the file names: a foreign key to a table of the same version with a later name failed on MySQL and PostgreSQL. `run` now adds the foreign keys of a version after all its tables [#344](https://github.com/phalcon/migrations/issues/344)
- Fixed `listReferences()` of the PostgreSQL adapter: it did not list a foreign key that refers to a unique index, so `generate` did not write it and the morph did not see it. Also, it gave each column of a foreign key two times for a partitioned table or a partition, and when another table of the schema had a foreign key with the same name (then the rules could be the rules of the other foreign key) [#435](https://github.com/phalcon/migrations/issues/435)
- Fixed `listReferences()` of the PostgreSQL adapter: it listed the foreign keys that PostgreSQL adds for each partition of a partitioned table, so `generate` wrote them and the morph of a later version stopped when it dropped them [#437](https://github.com/phalcon/migrations/issues/437)
- Fixed the PostgreSQL partitioned tables in `generate` and `run`: `listIndexes()` and `listColumns()` read the indexes and the column comments of a partitioned table, `generate` writes the options `PARTITION_BY`, `PARTITION_OF` and `PARTITION_BOUND`, and `run` creates the partitioned tables and attaches the partitions. `AdapterInterface` has the new methods `listPartitions()` and `attachPartition()` [#443](https://github.com/phalcon/migrations/issues/443)
- Fixed `run` on MySQL and PostgreSQL for a version that drops an index or a column and the foreign key of another table that needs it: the foreign key drops of a version come before its tables, in each order of the table names [#438](https://github.com/phalcon/migrations/issues/438)
- Fixed `export` for a migration file with no `columns` key: it changed the keys of the table [#438](https://github.com/phalcon/migrations/issues/438)
- Fixed `run` on SQLite for a version that drops a column with an index: SQLite cannot drop such a column, so the package now drops the indexes of the column first, and the morph adds again the indexes of the migration file [#439](https://github.com/phalcon/migrations/issues/439)
- Fixed `run` on SQLite for a version that drops a column of the primary key, of a `UNIQUE` constraint or of a foreign key of the table, or a column that a foreign key of another table refers to: the morph now stops with `MorphDropsKeyColumn` before it changes the table. Before, it stopped with `FailedToDropColumn` after the adds and the changes of the columns of the table [#439](https://github.com/phalcon/migrations/issues/439)
- Fixed `run` for a version that fails with no transaction (MySQL, or `--skip-transaction`) after it dropped a key: a failed change of a foreign key, a unique index or the primary key left the table with no such key. Now the package adds back each key that the version dropped and that the table does not have, then stops with the first error; a key that comes back gives an info line, a foreign key to a table that the version dropped does not come back and gives an info line, and a key that cannot come back gives an error line [#318](https://github.com/phalcon/migrations/issues/318), [#347](https://github.com/phalcon/migrations/issues/347)
- Fixed `run` for a rollback over a version directory that is not in the log (for example a directory from another branch): the tables got the definition of that version, which never ran. Now a rollback uses only the files of the versions in the log [#315](https://github.com/phalcon/migrations/issues/315)
- Fixed the PHP deprecation of `ord()` on PHP 8.5 and later for an incremental version with a part that is not a number and not one character (for example `1.0.0a`, or an empty part), in the order of the versions and the class names of old migration files. The stamp of the version does not change [#345](https://github.com/phalcon/migrations/issues/345)
- Fixed `export` with a table file whose name has only digits, for example `2024.php`: the name became a number, and `export` stopped with a `TypeError` [#347](https://github.com/phalcon/migrations/issues/347)
- Fixed `listAll()` with a `tsBased` that is not a `bool`, for example `1` or `'1'`: it listed the incremental versions, while `run` and `export` used the timestamped versions. Now a value that is not empty means timestamped versions in each action [#464](https://github.com/phalcon/migrations/issues/464)
- Fixed the connection to a PostgreSQL schema with a `"` in its name: `SET search_path` did not double the quote and gave a syntax error. Now the schema has the quote of the dialect [#474](https://github.com/phalcon/migrations/issues/474)
- Fixed the read of the columns of a PostgreSQL table with a column whose name has only digits, for example `"123"`, and that has a comment: the name became a number, and `listColumns()` stopped with a `TypeError`, so `generate` and `run` could not read the table [#485](https://github.com/phalcon/migrations/issues/485)
- Fixed `clean --table` on SQLite, and on MySQL with `lower_case_table_names` other than 0: a name in another case than the table, for example `--table=users` for the table `Users`, dropped nothing and printed nothing. Now `clean` compares the names as the database does, as for the log table [#489](https://github.com/phalcon/migrations/issues/489)
- Fixed `generate --data=oncreate` for a table in `export-data-from-tables`: its file called `batchInsert()` in `afterCreateTable()` and in `up()`, so a version that created the table loaded the rows two times, or stopped on a primary key or a unique index. Now such a table gets only the code of `always`, as the docs say. The data mode of each table is one value, decided one time in `Mvc\Model\Migration::generate()` [#493](https://github.com/phalcon/migrations/issues/493)
- Fixed the `--verbose` output of a query that fails, or of a connect that fails: its line had no end, so the error text or the next SQL went on the same line. Now `Profiler::end()` also runs for a failed query or connect, with the time of the failure: a class that extends `Profiler` sees an `end()` for each `start()` [#503](https://github.com/phalcon/migrations/issues/503)
- Fixed the read of a PostgreSQL column with a function default: on a number column, for example `INTEGER DEFAULT pg_backend_pid()`, the default was `0`, and when the server showed the function with one cast, for example `timezone('utc'::text, now())`, the default was the text before the cast. `generate` wrote this default, and `run` created the column with `DEFAULT 0`, or stopped with an SQL error. Now the read keeps the text of the function [#508](https://github.com/phalcon/migrations/issues/508)
- Fixed the read of a MySQL `ENUM` or `SET` value with a new line, a carriage return, a NUL or a backslash: the read gave the escape of `column_type`, for example a backslash and the letter `n` in place of a new line. `generate` wrote this text, and a table that `run` created had other values and did not accept the real value. Now the read decodes the escapes. `generate` writes a value with a control character or a Unicode line end in double quotes, with an escape for each such character, because the printer of the file changes such a character [#509](https://github.com/phalcon/migrations/issues/509)
- Fixed the read of a MySQL column with `ON UPDATE` and `INVISIBLE` or `NOT SECONDARY`: the read took the text after `on update ` with the word that follows it, for example `CURRENT_TIMESTAMP INVISIBLE`, and refused it. So the column had no ON UPDATE, `generate` did not write it, and a table that `run` created had no ON UPDATE. Now the read takes only the first word. The package still does not support `INVISIBLE` and `NOT SECONDARY` [#510](https://github.com/phalcon/migrations/issues/510)
- Fixed the read of a MySQL or SQLite column with an expression default (for example `DEFAULT (FLOOR(RAND() * 10))`): MySQL gave `0` for a number column, or the text of `column_default` with its escapes, and SQLite gave the text with no `defaultExpression`. `generate` wrote a wrong default, and a table that `run` created had a wrong default or failed. Now the read keeps the expression with `defaultExpression` (on MySQL, also `now()` on a column that is not `DATETIME` or `TIMESTAMP`, and a non-ASCII character), and the SQL of the column is `DEFAULT (<expression>)`. SQLite also reads a name in double quotes, back quotes or brackets as a text [#511](https://github.com/phalcon/migrations/issues/511)
- Fixed the read of a PostgreSQL column with an expression default that is not one function call (for example `DEFAULT (1 + 2)`, `now()::date` or `CURRENT_DATE`): a number column gave `0`, another column the text before the cast or the expression as a text, with no `defaultExpression`. `generate` wrote a wrong default, and a table that `run` created had a wrong default or failed. Now the read keeps each default that is not one literal with `defaultExpression` [#512](https://github.com/phalcon/migrations/issues/512)
- Fixed the read of a PostgreSQL text default with a quote or with `::` in it (for example `DEFAULT 'it''s'` or `DEFAULT 'a::b'`): the read gave `it''s` or the full literal `'a::b'::text`. `generate` wrote a wrong default, and each `run` of the file doubled the quotes. Now the read gives the real text [#517](https://github.com/phalcon/migrations/issues/517)
- Fixed the read of a PostgreSQL default `NaN`, `Infinity` or `-Infinity` of a `NUMERIC` or `REAL` column: the read gave `0`, so `generate` wrote `"0"` and a table made from the file had the default `0`. Now the read keeps the value [#518](https://github.com/phalcon/migrations/issues/518)
- Fixed the read of a MySQL `DECIMAL` or PostgreSQL `NUMERIC` default: the read cast it to a float, so a default with 15 or more significant digits lost digits (for example `"1.2345678901235E+19"` for `12345678901234567890.123456789`), and a default over the range of a float became `INF`. `generate` wrote this value, and `run` set it on the column. Now the read gives the text of the database, and the compare of two such defaults is exact [#528](https://github.com/phalcon/migrations/issues/528)
- Fixed a text default that is the name of the time function (`'CURRENT_TIMESTAMP'`, `'now()'` or `'CURRENT_TIMESTAMP(3)'`): the read gave the name with no expression flag, which is the form of the function. On PostgreSQL and SQLite a table made from the file had the function, so a new row got the time; on MySQL the `run` stopped. Now the PostgreSQL and SQLite read keeps the text in quotes with the flag, and MySQL writes the function only on a `DATETIME` or `TIMESTAMP` column [#526](https://github.com/phalcon/migrations/issues/526)
- Fixed a PostgreSQL sequence column in a table that `run` makes: only an auto increment key was `SERIAL`, so a sequence column that is not the key (`SERIAL`, `SMALLSERIAL` or a default `nextval(...)`) had no default, and a `BIGSERIAL` or `SMALLSERIAL` key became an `integer` key. Now each auto increment column of an integer type is `SMALLSERIAL`, `SERIAL` or `BIGSERIAL` by its type, with a sequence of its own, when the morph creates the table or adds the column [#522](https://github.com/phalcon/migrations/issues/522), [#534](https://github.com/phalcon/migrations/issues/534)
- Fixed the read of a MariaDB column with `ON UPDATE` and `INVISIBLE`: MariaDB puts a comma after the function (`on update current_timestamp(), INVISIBLE`), so the read refused the word and the column had no ON UPDATE. `generate` did not write it, and a table that `run` created had no ON UPDATE. Now the read cuts the word at the comma [#524](https://github.com/phalcon/migrations/issues/524)

### Changed

- Changed the code for the small SonarQube code smell findings: constants for repeated texts, `include` with no parentheses, the checks for an empty array, no nested ternary, and the arguments of the descending sort. No change of behavior [#297](https://github.com/phalcon/migrations/issues/297)
- Changed the octocov coverage floor from 88.0% to the measured value, 99.0% [#351](https://github.com/phalcon/migrations/issues/351)
- Changed the data export of `generate --data`: the rows are in the order of the primary key, when the table has one, so that two exports of the same data give the same file (the `.dat` files can change one time at the next `generate`). On MySQL, the export reads the rows one at a time (an unbuffered query), so that a large table is not all in memory [#329](https://github.com/phalcon/migrations/issues/329)
- Changed the database servers of the tests to versions that have support: MySQL 8.4 (was 8.0) in CI and in `docker-compose.yml`, and PostgreSQL 18 (was 14) in CI. The local `docker-compose.yml` already used PostgreSQL 18. MySQL 8.0 and PostgreSQL 14 are at end of life [#387](https://github.com/phalcon/migrations/issues/387)
- Changed the round-trip tests: the failure of the step R lists the statements of the rename, and the skip line shows the line of the failure that has the text of the known failure. The data-loss entries now match the drop of the old column [#394](https://github.com/phalcon/migrations/issues/394)
- Changed the compare of the morph and the columns of `generate`: each database has a dialect class (`Phalcon\Migrations\Db\Dialect`, internal) with its type tables and the normal form of a column, the form in which the database stores it. The morph compares the normal forms, so a type that the database stores as another type, a size that it does not keep, or an attribute that it does not store gives no change at each run, and a rename of such a column keeps its data. `listColumns()` gives the same result as before. The files of `generate` can change one time: on PostgreSQL a FLOAT or DOUBLE PRECISION column is `TYPE_DOUBLE` (was `TYPE_FLOAT`), and a VARCHAR with no length has no size (was 1); on SQLite each column has the type that SQLite stores, with no size (for example `TYPE_TEXT` for VARCHAR and CHARACTER, `TYPE_INTEGER` for BIGINT and TINYINT, `TYPE_DATETIME` for TIMESTAMP, `TYPE_FLOAT` for DOUBLE). `generate` then writes one new version for each such table, one time [#342](https://github.com/phalcon/migrations/issues/342)
- Changed the rules of each database in `Mvc\Model\Migration`, `Connection` and the adapters: the quote of a name, the default schema, the compare of two table names and the switch of the foreign key checks are methods of the dialect classes (`Phalcon\Migrations\Db\Dialect`, internal), with one copy of each rule. `Connection::quoteIdentifier()` needs no connection. `Migration::isSameTable()` has a new optional parameter, the adapter for the read of the MySQL setting [#343](https://github.com/phalcon/migrations/issues/343)
- Changed `CHANGELOG.md` to the format of phalcon, cphalcon and crest: the releases `## [x.y.z](url) (date)`, the groups `### Added`, the references at the end of an entry with no parentheses, and the link definitions at the end. `docs/scripts/changelog.mjs` reads this format and the old format. The changelog files and the address of the repository are in `docs/src/lib/site.mjs`, so another site can copy the script with no change [#417](https://github.com/phalcon/migrations/issues/417)
- Changed the default migrations log to the database log: with no `log-in-db` setting (no `migrationsInDb` in PHP), `run`, `list` and `clean` use the log table, and the deprecation notice of 5.x is removed. `Config::$logInDb` is a `bool`, `true` when not set. To keep the file log, set `log-in-db` to `false`. With no setting, `run` (before it changes the database) and `list` stop when the log table is empty, the file log has versions and the database has other tables, and the error names `import-log` and `log-in-db`. `getCompletedVersions()`, `getCurrentVersion()`, `addCurrentVersion()` and `removeCurrentVersion()` with no `config` stop with the config error [#415](https://github.com/phalcon/migrations/issues/415)
- Changed the old names of the configuration keys (`migrationsDir`, `logInDb`, `migrationsTsBased`, `exportDataFromTables`) and the CLI option `--exportDataFromTables` from a deprecation notice to an error that names the new name. A key of the `application` block that is 2 changes or fewer from a known key, with no case, `-` or `_`, stops with `Unknown option '<key>'. Did you mean '<known key>'?`. A key near an old name gives the new name, for example `Unknown option 'migrations-dir'. Did you mean 'migrations'?` [#415](https://github.com/phalcon/migrations/issues/415)
- Changed the morph to stop before it changes a table when it drops a column with data and adds a column, also when two new columns are at the place of one column with data, and when it renames a column by its place and drops a column with data next to it. Before, the data of the dropped column was lost, or went to another column. The error names the columns [#340](https://github.com/phalcon/migrations/issues/340)
- Changed `run` on PostgreSQL and SQLite to run each version in one transaction, with its database log row: a version that fails leaves no change. `begin()`, `commit()` and `rollback()` of a migration method (and `batchInsert()`) are savepoints in the transaction of the version, and a method must end each transaction that it starts. `--skip-foreign-checks` turns off the checks one time for each version, outside the transaction. SQL that ends the transaction of the version (a `COMMIT` or a `ROLLBACK` sent with `execute()`) stops the version with an error. With `--skip-foreign-checks`, an error of the put-back of the checks no longer replaces the first error; when the database ends a transaction by itself (for example a trigger with `RAISE(ROLLBACK)`), `batchInsert()` and `import-log` give the first error [#350](https://github.com/phalcon/migrations/issues/350)
- Changed the parent of `Phalcon\Migrations\Exception\RuntimeException` from `\InvalidArgumentException` to `\RuntimeException`. A `catch (\InvalidArgumentException $exception)` does not get the runtime errors of the package now [#420](https://github.com/phalcon/migrations/issues/420)
- Changed the kind of some errors: `ConfigMustBeInstance`, `DatabaseAdapterNotSet`, `DescrNeedsTsBased`, `DescrNotValid`, `ExportDataNotValid`, `MigrationsDirectoryNotDefined`, `RemovedOption`, `UnknownOption`, `TableHasNoColumns` and `ColumnNotValid` are `InvalidArgumentException` (were `RuntimeException`); `MigrationEntityEmpty`, `TransactionEndsVersion` and `TransactionLeftOpen` are `LogicException` (were `RuntimeException`); `TablePrefixNoMatch` (was `InvalidArgumentException`) and `VersionAlreadyExists` for a `version` option of `generate` (was `\LogicException`) are `RuntimeException`. The errors of the CLI are `InvalidArgumentException`, or `RuntimeException` for `ConfigNotFound` and `DirectoryNotFound` [#420](https://github.com/phalcon/migrations/issues/420)
- Changed the messages of the missing database adapter (`The configuration has no database adapter. Set 'adapter' in the 'database' block to mysql, pgsql, postgresql or sqlite.`, was `Cannot load database configuration` and `Unspecified database Adapter in your configuration!`), of a table definition with no columns (`The definition of the table '<table>' has no columns.`, was `Table must have at least one column`) and of a config file with no extension or another extension (`The config file '<file>' must have one of these extensions: php, ini, json, yaml, yml.`, was `Config file extension not found.` and `Builder can't locate the configuration file.`) [#420](https://github.com/phalcon/migrations/issues/420)
- Changed the prefixes of the errors on the CLI: `DB Error: ` for an error of the database, `Runtime Error: ` for a `RuntimeException`, and `Error: ` for the other errors of the package. Before, the errors of the CLI had `Exception Error: `, and the `InvalidArgumentException` and `LogicException` of the package had `Fatal Error: ` [#420](https://github.com/phalcon/migrations/issues/420)
- Changed the `verbose` key of `Migrations::generate()`: it shows the SQL that the package sends, and `generate` writes the files. It is not a dry run; use `dry` [#427](https://github.com/phalcon/migrations/issues/427)
- Changed `createTable()` of the MySQL and PostgreSQL adapters: the foreign keys are `ALTER TABLE` statements after the `CREATE TABLE` [#344](https://github.com/phalcon/migrations/issues/344)
- Changed the lowest PostgreSQL version to 11: `listReferences()` of the PostgreSQL adapter reads the column `conparentid` of `pg_constraint` [#437](https://github.com/phalcon/migrations/issues/437)
- Changed the documentation site in `docs/` to the docs kit of phalcon/assets (`@phalcon/docs-kit`, kit-v2.4.0): the site keeps its pages, sidebars and values, and gets the components, the layouts, the scripts and the workflow from the kit. Each documentation page now shows the date of its last change [#449](https://github.com/phalcon/migrations/issues/449)
- Changed the data files (`.dat`) of `generate` and `batchInsert()`: one internal class, `Phalcon\Migrations\Db\DataFile`, writes and reads the format and gives the path, with no change of the format. `generate` with data reads all the tables in one read transaction (MySQL `REPEATABLE READ` with a consistent snapshot, PostgreSQL `REPEATABLE READ`, SQLite `BEGIN`), so the data of all the tables is from one moment. On SQLite, another connection that writes waits until the export ends. When a data file does not open, the error (`CannotReadFile`, new, or `CannotWriteFile`) gives the reason of the system, with no PHP warning [#345](https://github.com/phalcon/migrations/issues/345)
- Changed `run`: it computes the plan of all the versions before it changes the database. A missed version (not in the log, and lower than a logged version, for example a version from another branch) that has a `morph()` for a table that a higher logged version also has a `morph()` for stops `run` before any change, with `MissedVersionSharesTables`. A missed version with no `morph()` for these tables (for example only `up()`) runs. Before, its morph took the table back to the definition of the missed version, and could drop columns and their data [#346](https://github.com/phalcon/migrations/issues/346)
- Changed the rollback of a version that created a table: the rollback drops the table when it is empty. When a table that a rollback drops has rows, the rollback stops before it changes the version, with `RollbackDropsTablesWithData`, also with a direct call of `Migration::migrate()`. Before, the table stayed [#347](https://github.com/phalcon/migrations/issues/347)
- Changed `run` on SQLite: before the tables of a version, it calls `morph()` of each table to read its definition, as on MySQL and PostgreSQL. Code in `morph()` other than `morphTable()` and `dropTable()` runs two times, and the first time is before a table of the version changes [#347](https://github.com/phalcon/migrations/issues/347)
- Changed the morph of an index on an expression: the morph drops such an index that the file does not have, with an info line, and drops such indexes before the column changes. Against 5.0.0: on PostgreSQL, the morph now drops such an index, and replaces a mixed index of a 5.0.0 file with its columns only; on MySQL and SQLite, 5.0.0 already dropped such an index. Run `generate` before the first `run` [#410](https://github.com/phalcon/migrations/issues/410)
- Changed the code of the adapters, `Connection`, `Generate`, `Migrations` and `Mvc\Model\Migration` with no change of behavior: the fixed SQL parts of the adapters are protected constants (the protected methods `getAutoIncSql()`, `getCommentSql()`, `getExtendedSql()`, `getOnUpdateSql()`, `getTableExistsSql()` and `getUnsignedSql()`, and the property `$currentSchemaSql`, are removed), one method for the SQLite default schema, one method for the savepoint name of `Connection`, one method for the `batchInsert()` body of `Generate`, and no left-over docblocks or banner comments. The protected members of the adapters and of `Generate` are not a public API [#461](https://github.com/phalcon/migrations/issues/461)
- Changed the octocov check of a pull request: the coverage can drop by 0.1 points at most (`diff >= -0.1%`), so that a pull request that removes covered lines can pass. The floor stays 99.0% [#468](https://github.com/phalcon/migrations/issues/468)
- Changed the code of `Migrations` and `Mvc\Model\Migration` with no change of behavior: one config property of the model, one helper for the quoted table name, named methods for the migration of a table and for the run of a version, helpers for the version folder, a PHP file, the table file and the folder of `generate`, one start for the actions, no write of `tableName` into the options, and the table of `list` as one method [#466](https://github.com/phalcon/migrations/issues/466)
- Changed the code of the adapters, `AbstractDialect`, `Generate` and `Mvc\Model\Migration` with no change of behavior: the new methods `Index::isPrimary()` and `Index::isUnique()` hold the rules of a primary key and of a unique index (the protected method `isPrimaryIndex()` of the adapters is removed), the rule of the model for a primary key that an adapter read has a name, and the adapters have one method for the primary key from the column flags, one for the indexes after the `CREATE TABLE` and one for `CREATE INDEX` [#470](https://github.com/phalcon/migrations/issues/470)
- Changed the code of the adapters with no change of behavior: one method for the foreign key clause, one for the size and scale of a type, one for the value of a PostgreSQL default, one for the indexes and one for the foreign keys of a read, and the SQLite adapter quotes with its connection (the private methods `quoteName()` and `buildForeignKeyClause()` of `Sqlite` are removed) [#472](https://github.com/phalcon/migrations/issues/472)
- Changed the adapters, `Connection::iterate()` and `AdapterFactory` to use the dialect of the connection (the new method `Connection::getDialect()`), with no change of behavior: the protected `DIALECT` constants of the adapters are removed, and `AdapterFactory::create()` still opens the connection, so that an error of the connection comes at the setup [#476](https://github.com/phalcon/migrations/issues/476)
- Changed `Mvc\Model\Migration` and `Migrations` to keep the connection state of an action in one object, the new internal class `Db\Database` (the adapter, the config, the schema and the dialect, made one time, and the compare of two table names), with no change of behavior: the model gets the internal methods `getDatabase()` and `getDatabaseFor()`, and `Migrations` reads the object in place of the methods `getAdapter()`, `getAdapterFor()`, `getSchema()`, `isSameTable()` and `resolveDbSchema()` of the model, which stay [#478](https://github.com/phalcon/migrations/issues/478)
- Changed the adapters so that the SQL that only MySQL uses is in `Db\Adapter\Mysql`, not in `Db\Adapter\AbstractAdapter`, with no change of behavior: the base adds a column with no place and an index with `CREATE INDEX`, it has no drop of a foreign key (`Mysql` and `Postgresql` each have their own `dropForeignKey()`), its protected `buildCreateTableSql()` is abstract, and the new protected `columnDefinition()` gives the definition of a column of the column read, which `Mysql` extends with the values of an `ENUM` or a `SET` and the `ON UPDATE` [#480](https://github.com/phalcon/migrations/issues/480)
- Changed `Db\Adapter\AbstractAdapter::createTable()` to run the statements of `getCreateTableSql()` (the table, the other statements of the table, then the foreign keys; not the attach of a PostgreSQL partition), with no change of behavior: the `createTable()` methods of `Db\Adapter\Postgresql` and `Db\Adapter\Sqlite` are removed, so each adapter writes the statements of a new table one time [#482](https://github.com/phalcon/migrations/issues/482)
- Changed the column read of `Db\Adapter\Postgresql` to get the comments in its query (`col_description()`), with no change of behavior: the second query for the comments, the protected `processColumnInformation()` (also in `Db\Adapter\AbstractAdapter`) and the private `columnToDefinition()` are removed, so a column with a comment is no longer made a second time [#484](https://github.com/phalcon/migrations/issues/484)
- Changed the dialects so that what a database can change in a table that exists is in the dialect only, with no change of the DDL: `changesForeignKeys()` of the internal `Db\Dialect\DialectInterface` is now `changesKeys()` and also applies to the primary key, so on SQLite a version with another primary key no longer calls the methods of `Db\Adapter\Sqlite` that do nothing, and reads the indexes one time less; the new `undroppableColumns()` gives the dropped columns that a key keeps (#439), so `Mvc\Model\Migration` no longer tests for the SQLite adapter. On SQLite with `--skip-transaction`, a failed version whose table is gone no longer prints the false line that its primary key came back [#487](https://github.com/phalcon/migrations/issues/487)
- Changed the table name compares of `clean`, `generate`, `import-log` and `run` (the check of the file log) to use one set of table names, with no change of behavior: the internal `Db\TableNames`, made by `Db\Database::tableNames()`, compares the names as the database does (#347); the loops of `Migrations` and the skip list of `Mvc\Model\Migration::generateAll()` use it, and the private `isAnyTable()`, `hasOtherTables()` and `isLogTable()` of `Migrations` are removed [#491](https://github.com/phalcon/migrations/issues/491)
- Changed `Migration\Action\Generate` to keep no hidden state, with no change of the generated files: `getColumns()` no longer adds to the column list of `batchInsert()` or sets the primary column, so a second read no longer gives each column name two times; `getQuoteWrappedColumns()` and `getPrimaryColumnName()` come from the columns, and now also give their values before a read of `getColumns()`; the protected properties `$quoteWrappedColumns` and `$primaryColumnName` are removed; one private method prints one column; the query of the data export is in the internal `Db\DataFile::exportQuery()`, and `Generate::exportQuery()` calls it [#495](https://github.com/phalcon/migrations/issues/495)
- Changed `Mvc\Model\Migration::morphTable()` with no change of behavior: the change of the old Phalcon objects of a table definition (indexes, references, columns) and the check of each item are one function of the new internal `Db\PhalconDefinitionBridge`, with the checks in the order of before (#420); the plan of the columns of a table that exists (the pairs, the adds, the drops and the renames, #340, #438) is the new internal value `Db\ColumnPlan`, which `morphTable()` and the foreign key step of a version use [#497](https://github.com/phalcon/migrations/issues/497)
- Changed the rules about a set of indexes, columns or foreign keys to one place each, with no change of behavior: the new internal collections `Db\Indexes` (the primary index, the primary key that an adapter read, an index by its name, the names, the indexes on an expression), `Db\Columns` (the names of the primary columns, the numeric columns of a data file) and `Db\References` (a foreign key by its name, the names) replace the copies in `Mvc\Model\Migration`, `Db\KeyDiff`, `Db\DataFile` and the adapters; the internal `Db\DataFile::numericColumns()` is removed [#499](https://github.com/phalcon/migrations/issues/499)
- Changed `Mvc\Model\Migration` to read the definition of one table through the new internal readonly `Db\TableDefinition`, made one time in `morphTable()`, with no change of behavior: the collect results (#438, #347) keep it, and the internal `Db\KeyDiff::between()` gets it; `morphTable(string, array)`, `getTableDefinition()` and `AdapterInterface` keep their arrays. The internal collections `Db\Indexes`, `Db\Columns`, `Db\References` and `Db\TableNames` are made with `fromIterable()`, so `getCreateTableSql()` and `createTable()` of an adapter again take `indexes` and `columns` in a Traversable that can be read again, as an `ArrayObject` [#501](https://github.com/phalcon/migrations/issues/501)
- Changed the comments, the docblocks and the docs that the reviews of the refactoring found not exact, with no change of behavior: `tsBased` with a text that is not empty, also `'false'`, means `true`; the name of the log table is compared as each database compares table names; step 29 of the upgrade guide says that `createTable()` does not call the public `addIndex()` or `addForeignKey()` of the adapter [#505](https://github.com/phalcon/migrations/issues/505)

### Removed

- Removed `ItemInterface::getStamp()`, its implementations in `IncrementalItem` and `TimestampedItem`, and `IncrementalItem::regenerateVersionStamp()`. The migration files of 4.0.1 and earlier load as before [#415](https://github.com/phalcon/migrations/issues/415)
- Removed the `$className` parameter of `Generate::createEntity()`, which was not used: `createEntity(bool $recreate = false, string $namespace = '')` [#415](https://github.com/phalcon/migrations/issues/415)
- Removed the static methods of the exceptions of the package, for example `RuntimeException::cannotWriteFile()` and `UnknownColumnTypeException::forColumn()`. Use `throw new` with the class of the error [#420](https://github.com/phalcon/migrations/issues/420)
- Removed `Phalcon\Migrations\Console\Commands\CommandsException` (the errors of the CLI have their own classes) and `Phalcon\Migrations\Script\ScriptException` (nothing threw it) [#420](https://github.com/phalcon/migrations/issues/420)
- Removed the `$sql` parameter of `Observer\Profiler::end()`, which was not used: `end(float $startTime, float $endTime)` [#425](https://github.com/phalcon/migrations/issues/425)
- Removed `Generate::createDumpFiles()`, `Generate::getNumericColumns()` and the protected properties `Generate::$numericColumns` and `Generate::$numericColumnTypes`: `generate` writes the data files. `Generate::exportQuery()` is public [#345](https://github.com/phalcon/migrations/issues/345)

## [5.0.0](https://github.com/phalcon/migrations/releases/tag/v5.0.0) (2026-11-30)

### Added

- Added the `namespace` option (`--namespace` and `application.namespace`) to generate migration classes in a namespace [#41](https://github.com/phalcon/migrations/issues/41)
- Added the `log-path` option (`--log-path` and `application.log-path`) for the path of the file log [#5](https://github.com/phalcon/migrations/issues/5)
- Added the `charset` key of the `database` configuration (MySQL), with the default `utf8mb4`. Before, the connection always used `utf8` [#254](https://github.com/phalcon/migrations/issues/254)
- Added the column option `onUpdate` for MySQL `ON UPDATE CURRENT_TIMESTAMP` [#258](https://github.com/phalcon/migrations/issues/258)
- Added the column option `defaultExpression` for a PostgreSQL default that is an expression, for example `gen_random_uuid()` [#113](https://github.com/phalcon/migrations/issues/113)
- Added the `clean` action to drop the tables or delete their data, and the adapter methods `dropTables()` and `emptyTables()` [#72](https://github.com/phalcon/migrations/issues/72)
- Added the `export` action to show the SQL of the schema of the migration files at a version, the adapter method `getCreateTableSql()` and `Migration::getTableDefinition()` [#25](https://github.com/phalcon/migrations/issues/25)
- Added the `log-table` option (`--log-table` and `application.log-table`) for the name of the log table [#60](https://github.com/phalcon/migrations/issues/60)
- Added the `truncate` option (`--truncate` and `application.truncate`) for `run`, to empty each table before `batchInsert()` imports its data [#83](https://github.com/phalcon/migrations/issues/83)
- Added the column comments on PostgreSQL. Before, the comments were read but not written [#89](https://github.com/phalcon/migrations/issues/89)
- Added the MySQL `SET` column type (`Column::TYPE_SET`) [#155](https://github.com/phalcon/migrations/issues/155)
- Added the MySQL `ROW_FORMAT` to the generated table options [#125](https://github.com/phalcon/migrations/issues/125)
- Added `ItemCollection::compare()` to compare two versions [#269](https://github.com/phalcon/migrations/issues/269)
- Added `Generate::getCode()` and `Migration::isClassFile()`. `Generate::getEntity()` now gives only the header of the file [#87](https://github.com/phalcon/migrations/issues/87)
- Added the `import-log` action (and `Migrations::importLog()`) to copy the file log into the empty log table of the database [#59](https://github.com/phalcon/migrations/issues/59)

### Fixed

- Fixed `generate` writing the numeric precision as the size of MySQL integer columns [#139](https://github.com/phalcon/migrations/issues/139)
- Fixed a MySQL `TYPE_BOOLEAN` column with a size giving `TINYINT(1)(3)`, and the table morph changing the integer columns on each run [#218](https://github.com/phalcon/migrations/issues/218)
- Fixed PostgreSQL `uuid` columns read as `TYPE_VARCHAR`; added `Column::TYPE_UUID`. Generate again the migration files of tables with `uuid` columns [#105](https://github.com/phalcon/migrations/issues/105)
- Fixed a new table on PostgreSQL and SQLite getting only its primary key, with no other indexes [#221](https://github.com/phalcon/migrations/issues/221)
- Fixed `batchDelete()` failing on a table with no `id` column, and `batchInsert()` leaving its transaction open after an error [#223](https://github.com/phalcon/migrations/issues/223)
- Fixed `generate` writing values into the migration file with no escaping [#225](https://github.com/phalcon/migrations/issues/225)
- Fixed the table morph failing to drop a column that has a foreign key [#6](https://github.com/phalcon/migrations/issues/6)
- Fixed an absolute `--config` path getting the project directory in front of it, a missing configuration file loading as an empty configuration, and the configuration example of the README [#21](https://github.com/phalcon/migrations/issues/21)
- Fixed `generate` writing `'size' => 1` for JSON and JSONB columns, changing enum values that have a comma or a quote, and leaving out the `CURRENT_TIMESTAMP` defaults [#155](https://github.com/phalcon/migrations/issues/155)
- Fixed `listColumns()` on MySQL and PostgreSQL giving a column more than one time when the column is in more than one key [#235](https://github.com/phalcon/migrations/issues/235)
- Fixed the MySQL table morph changing the primary key column and each `ENUM` and `SET` column on each run [#237](https://github.com/phalcon/migrations/issues/237)
- Fixed the PostgreSQL table morph changing each `SERIAL` column on each run, and `dropIndex()` not dropping the index [#239](https://github.com/phalcon/migrations/issues/239)
- Fixed the foreign keys to a table in another schema, and the composite foreign keys [#241](https://github.com/phalcon/migrations/issues/241)
- Fixed a short version getting one part too many (`1.1` gave `1.1.0.0`), and the versions of a second migrations directory being lost in `generate` and `list` [#243](https://github.com/phalcon/migrations/issues/243)
- Fixed `generate` with `--data` writing the data of the log table [#245](https://github.com/phalcon/migrations/issues/245)
- Fixed the help: it did not list the `--skip-ref-schema` and `--skip-foreign-checks` options [#247](https://github.com/phalcon/migrations/issues/247)
- Fixed a new SQLite table getting no foreign keys [#249](https://github.com/phalcon/migrations/issues/249)
- Fixed `generate --dry` exporting the data, and `run --dry` running the migrations [#252](https://github.com/phalcon/migrations/issues/252)
- Fixed the database log turning off the MySQL foreign key checks on its own connection [#254](https://github.com/phalcon/migrations/issues/254)
- Fixed `composer.json` having the version `4.0.0` after the release of `v4.0.1`; the `version` field is removed [#256](https://github.com/phalcon/migrations/issues/256)
- Fixed the last foreign key or index of a table staying in the database [#227](https://github.com/phalcon/migrations/issues/227)
- Fixed `migrate-files --dry-run=false` making a dry run [#82](https://github.com/phalcon/migrations/issues/82)
- Fixed SQLite tables created from a generated migration file having no primary key and no `AUTOINCREMENT`. Generate again the SQLite versions that create tables [#267](https://github.com/phalcon/migrations/issues/267)
- Fixed the order of incremental versions: `1.0.10` and `1.1.0`, and `1.0.0` and `1.0.0.1`, are now two versions. Before, only one of them ran [#269](https://github.com/phalcon/migrations/issues/269)
- Fixed the banner and the error messages going to stdout, so the output of `export` was not valid SQL, and the help of `--skip-foreign-checks` and `--log-path` [#273](https://github.com/phalcon/migrations/issues/273)
- Fixed `generate` on MySQL 8.0 writing an empty or old `AUTO_INCREMENT` value [#275](https://github.com/phalcon/migrations/issues/275)
- Fixed `generate --version` making a second directory for the same version with another name, for example `1.0.0.0` next to `1.0.0`, and `--force` giving a PHP warning [#277](https://github.com/phalcon/migrations/issues/277)
- Fixed `listTables()` giving the SQLite internal tables and the PostgreSQL tables of an extension [#279](https://github.com/phalcon/migrations/issues/279)
- Fixed the database log for a second call in one process, for `import-log` with no `Config`, and for a `log-table` name in another case on MySQL and SQLite [#59](https://github.com/phalcon/migrations/issues/59)
- Fixed a boolean key of the configuration with a text value, for example `"false"`, being `true` [#282](https://github.com/phalcon/migrations/issues/282)
- Fixed the SQLite table morph failing to add a column with a position (`FIRST` or `AFTER`) [#284](https://github.com/phalcon/migrations/issues/284)
- Fixed the rename of a column in the table morph on SQLite and PostgreSQL [#285](https://github.com/phalcon/migrations/issues/285)
- Fixed a SQLite primary key of more than one column losing the order of its columns [#286](https://github.com/phalcon/migrations/issues/286)

### Changed

- Changed the configuration and CLI names to one kebab-case name for each setting: `migrations`, `log-in-db`, `ts-based` and `export-data-from-tables`. The old names give a deprecation notice; 6.0 removes them [#82](https://github.com/phalcon/migrations/issues/82)
- Changed the CLI options to win over the configuration for each setting. A boolean option takes `=false` to turn off a value of the configuration [#82](https://github.com/phalcon/migrations/issues/82)
- Changed `generate` to create no version when no table changed [#16](https://github.com/phalcon/migrations/issues/16)
- Changed the table morph to compare the `onUpdate` of a column. Generate again the versions that did not run yet [#258](https://github.com/phalcon/migrations/issues/258)
- Changed the table morph to compare the `CURRENT_TIMESTAMP` defaults. Generate again the versions that did not run yet [#155](https://github.com/phalcon/migrations/issues/155)
- Changed the table morph to compare the column comment [#89](https://github.com/phalcon/migrations/issues/89)
- Changed the generated migration files to have `declare(strict_types=1)` and a `TABLE_NAME` class constant [#87](https://github.com/phalcon/migrations/issues/87), [#107](https://github.com/phalcon/migrations/issues/107)
- Changed the source and test files to import the global functions and constants that they use [#250](https://github.com/phalcon/migrations/issues/250)
- Changed CI to run php-cs-fixer (dry run) in the code style job on PHP 8.2 - 8.5 [#216](https://github.com/phalcon/migrations/issues/216)
- Changed the order of some versions to the order of their parts. Two versions with the same old order number, for example `1.0.10` and `1.1.0`, can stop `run` and `export` with an error [#269](https://github.com/phalcon/migrations/issues/269)
- Changed the generated migration files to return an object of an anonymous class, with no class name. Old files run as before [#87](https://github.com/phalcon/migrations/issues/87)
- Changed the file log: when no setting chooses the log, `run`, `list` and `clean` give a deprecation notice; 6.0 makes the database log the default. `Config::$logInDb` is `null` when the configuration does not set it [#59](https://github.com/phalcon/migrations/issues/59)
- Changed CI to send the coverage to SonarQube and octocov in place of Codecov, and added the Infection setup for local runs (`composer infection`) [#290](https://github.com/phalcon/migrations/issues/290)

## [4.0.1](https://github.com/phalcon/migrations/releases/tag/v4.0.1) (2026-11-13)

### Fixed

- Fixed versions being ordered as strings instead of naturally in the `.phalcon/migration-version` file and when reading the latest version from the migrations log table, so `1.0.10` was listed before `1.0.2` and `1.0.9` was reported as current over `1.0.10` [#181](https://github.com/phalcon/migrations/issues/181)
- Fixed migrations log table creation failing on MySQL servers with utf8mb4 and MyISAM or older InnoDB row formats by shrinking the `version` primary key column from `VARCHAR(255)` to `VARCHAR(191)` [#148](https://github.com/phalcon/migrations/issues/148)
- Fixed `generate` ignoring the `--ts-based` option and the `migrationsTsBased` config: it now creates a timestamp-based version without requiring `--descr`, and an empty `--descr` no longer produces an invalid version name [#144](https://github.com/phalcon/migrations/issues/144)

## [4.0.0](https://github.com/phalcon/migrations/releases/tag/v4.0.0) (2026-11-08)

### Added

- Added `@template-implements ArrayAccess<string, mixed>` annotation to `OptionStack` (psalm compliance) [#167](https://github.com/phalcon/migrations/issues/167)
- Added `Phalcon\Migrations\Db\Adapter\Mysql`, `Postgresql`, `Sqlite` - schema introspection (columns, indexes, foreign keys, table options) and full DDL generation per driver [#167](https://github.com/phalcon/migrations/issues/167)
- Added `Phalcon\Migrations\Db\Column`, `Index`, `Reference` value objects replacing their `Phalcon\Db` counterparts [#167](https://github.com/phalcon/migrations/issues/167)
- Added `Phalcon\Migrations\Db\Connection` - trimmed PDO wrapper covering all database operations [#167](https://github.com/phalcon/migrations/issues/167)
- Added `Phalcon\Migrations\Db\PhalconColumnBridge` for transparent backward compatibility: migration files using `Phalcon\Db\Column` continue to work without modification [#167](https://github.com/phalcon/migrations/issues/167)
- Added `Phalcon\Utils\Camelize` to be used instead of the one from Phalcon [#167](https://github.com/phalcon/migrations/issues/167)
- Added `migration migrate-files` CLI command to update existing migration files from `Phalcon\Db` to `Phalcon\Migrations\Db` namespace [#167](https://github.com/phalcon/migrations/issues/167)
- Added `tests/Fakes/` directory with `MigrationFake` and `MigrationCommandFake` test helpers; registered `Phalcon\Migrations\Tests\Fakes\` PSR-4 namespace in `composer.json` [#167](https://github.com/phalcon/migrations/issues/167)
- Added `tests/unit/Sqlite/AdapterTest.php` covering `tableExists()`, primary key handling, function defaults, and index listing against an in-memory SQLite database, plus `current_timestamp()` default tests for the `Mysql` and `Postgresql` adapters [#176](https://github.com/phalcon/migrations/issues/176)
- Added backwards-compatibility fixtures in `tests/_data/backcompat/old/` and `tests/_data/backcompat/new/` covering old-format (`Phalcon\Db\*`) and new-format (`Phalcon\Migrations\Db\*`) migrations across two versions each (create + alter column) [#167](https://github.com/phalcon/migrations/issues/167)
- Added migration script to migrate existing migrations to new references; provision for running either migrations (old/refactored) [#167](https://github.com/phalcon/migrations/issues/167)
- Added rollback tests exercising `DIRECTION_BACK` and `createPrevClassWithMorphMethod` to verify table structure is correctly restored when running migrations backwards [#167](https://github.com/phalcon/migrations/issues/167)
- Added support for PHP 8.6; CI now runs code style, static analysis and tests on PHP 8.2 - 8.6 [#198](https://github.com/phalcon/migrations/pull/198)

### Fixed
 
- Fixed PHPStan errors: removed dead `$map` property from `AdapterFactory`, corrected `@var SplFileInfo` annotation, removed `@method` annotations from `Migration` class docblock that caused `method_exists()` to always evaluate to true, removed redundant `@var Config` annotation that made an `instanceof` guard appear always-true [#167](https://github.com/phalcon/migrations/issues/167)
- Fixed Psalm errors: unused `$reference` and `$indexColumns` foreach values replaced with `$_`, unused `$description` in first loop of `printParameters()` replaced with `$_`, `realpath()` false return handled explicitly, implicit `__toString` casts made explicit with `(string)`, mixed int/float arithmetic in `IncrementalItem` made type-safe with `(int) pow()` and intermediate `$multiplier` variable, `addMinor()` string `+=` int fixed with explicit `(string)((int) $parts[0] + $number)` [#167](https://github.com/phalcon/migrations/issues/167)
- Fixed `Mysql` and `Postgresql` adapters quoting the MySQL/MariaDB-style `current_timestamp()` default spelling as a string literal; function-default recognition is now shared across all adapters via `AbstractAdapter::isCurrentTimestampDefault()`, PostgreSQL normalises the parenthesized spelling it does not accept and also applies function defaults in the `modifyColumn()` `SET DEFAULT` path [#176](https://github.com/phalcon/migrations/issues/176)
- Fixed `PhalconColumnBridge::fromPhalcon()` preserving an empty-string `getAfterPosition()` from `Phalcon\Db\Column` instead of normalising it to `null`; this caused `AFTER `` ` in the generated ALTER SQL when adding columns from old-format migrations [#167](https://github.com/phalcon/migrations/issues/167)
- Fixed `Sqlite::buildCreateTableSql()` silently dropping primary keys declared with the generated-migration `PRIMARY` index convention (name `PRIMARY` / type `PRIMARY`); a table-level `PRIMARY KEY` clause is now emitted unless a column already renders as `INTEGER PRIMARY KEY AUTOINCREMENT` [#176](https://github.com/phalcon/migrations/issues/176)
- Fixed `Sqlite::listIndexes()` reporting internal `sqlite_autoindex_*` entries, which the table morph then attempted (and failed) to drop [#176](https://github.com/phalcon/migrations/issues/176)
- Fixed `Sqlite` adapter failing with `near "PRIMARY": syntax error` during table morph; SQLite cannot add a primary key via `ALTER TABLE`, so `addPrimaryKey()` is now a no-op consistent with the other unsupported SQLite DDL operations [#176](https://github.com/phalcon/migrations/issues/176)
- Fixed `Sqlite` adapter inheriting the `information_schema.tables` based `tableExists()`, which made every migration run against SQLite fail with `no such table: information_schema.tables`; the existence check now queries `sqlite_master` [#176](https://github.com/phalcon/migrations/issues/176)
- Fixed `Sqlite` adapter storing function defaults as literal strings; `CURRENT_TIMESTAMP`, `CURRENT_TIMESTAMP()`, and `NOW()` are now emitted as the bare `CURRENT_TIMESTAMP` keyword [#176](https://github.com/phalcon/migrations/issues/176)
- Fixed `morphTable()` passing the original `$definition` array (containing unconverted `Phalcon\Db\Column`, `Index`, `Reference` objects) to `createTable()`; objects are now normalised to `Phalcon\Migrations\Db\*` types in-place during the column conversion loop, so old-format migration files work correctly on table creation [#167](https://github.com/phalcon/migrations/issues/167)
- Fixed four `\$this` syntax errors in `tests/unit/Cli/RunTest.php` that prevented the test suite from loading [#167](https://github.com/phalcon/migrations/issues/167)
- Fixed typo in `Generate::checkEntityExists()` error message: `'Migration entity is e,pty'` → `'Migration entity is empty'` [#167](https://github.com/phalcon/migrations/issues/167)
- Fixed `.phar` compilation after moving the CLI entry point to `bin/phalcon-migrations`; `box.json` no longer lists the removed root script and writes `phalcon-migrations.phar` to the project root as the release workflow expects [#199](https://github.com/phalcon/migrations/pull/199)

### Changed

- Added named static constructor methods to all exception classes returning `self`, eliminating raw `new ExceptionClass('literal string')` throw sites across the codebase [#167](https://github.com/phalcon/migrations/issues/167)
- Changed Config file loading (`.ini`, `.json`, `.yaml`) to now use native PHP functions (`parse_ini_file`, `json_decode`, `yaml_parse_file`) instead of `Phalcon\Config` adapters [#167](https://github.com/phalcon/migrations/issues/167)
- Changed `Observer/Profiler` and `Listeners/DbProfilerListener` without `Phalcon\Db` dependency; query timing output is unchanged [#167](https://github.com/phalcon/migrations/issues/167)
- Changed minimum PHP version to 8.2 [#167](https://github.com/phalcon/migrations/issues/167)
- Changed test suite from Codeception to PHPUnit 11.5; all tests moved to a single `unit` suite under `tests/unit/` [#167](https://github.com/phalcon/migrations/issues/167)
- Changed `vimeo/psalm` to `^7.1`, which supports PHP 8.6; Psalm 7 reports code reached only through the public API as unused, so `PossiblyUnusedProperty`, `UnusedProperty`, `UnusedMethod` and `UnusedConstructor` are suppressed alongside `PossiblyUnusedMethod` [#198](https://github.com/phalcon/migrations/pull/198)
- Configured PHPStan at level 5 (embedded in `phpstan.neon.dist`); zero errors [#167](https://github.com/phalcon/migrations/issues/167)
- Configured Psalm (`psalm.xml.dist`) with suppressions for `MissingOverrideAttribute` (PHP 8.3 only, project targets 8.2), `PossiblyUnusedMethod`/`UnusedClass` (library public API), `PossiblyNullArrayOffset` (`isset` is safe with null keys), `PossiblyInvalidCast` (Psalm cannot track the conditional `$storage` field type), and `RedundantCast` (Psalm contradicts itself on `pow()` return type narrowing) [#167](https://github.com/phalcon/migrations/issues/167)
- Expanded test suite from 91 to 342 tests; added test classes for `Utils\Config`, `Utils\Helper`, `Version\IncrementalItem`, `Version\ItemCollection`, `Version\TimestampedItem`, `Console\Color`, `Console\OptionStack`, `Console\Commands\MigrateFiles`, `Console\Commands\Migration`, `Generator\Snippet`, all `Exception` classes, `Observer\Profiler`, `Listeners\DbProfilerListener`, `Db\PhalconColumnBridge`, `Db\FieldDefinition`, `Db\Adapter\Mysql`, `Db\Adapter\Postgresql`, `Db\Connection`, `Migration\Action\Generate`, `Mvc\Model\Migration`, and `Mvc\Model\Migration\TableAware\ListTablesIterator` [#167](https://github.com/phalcon/migrations/issues/167)
- Moved CLI entry point from project root to `bin/phalcon-migrations` [#167](https://github.com/phalcon/migrations/issues/167)
- `TimestampedItem`, `ListTablesDb`, `ListTablesIterator`, `Connection`, and `AdapterFactory` now use the custom `Phalcon\Migrations\Exception\InvalidArgumentException` instead of the PHP built-in, giving the library a consistent exception hierarchy [#167](https://github.com/phalcon/migrations/issues/167)

### Removed

- Removed `Phalcon\Config\Config` dependency; replaced with `Phalcon\Migrations\Utils\Config` flat value object [#166](https://github.com/phalcon/migrations/issues/166)
- Removed `Phalcon\Db` dependency entirely; replaced with library-local `Phalcon\Migrations\Db` layer [#166](https://github.com/phalcon/migrations/issues/166)

## [3.0.1](https://github.com/phalcon/migrations/releases/tag/v3.0.1) (2023-05-03)
Supported Versions: 7.4, 8.0 and 8.1

- Changed from throw to message when migrations folder is empty [#141](https://github.com/phalcon/migrations/issues/141)

## [3.0.0](https://github.com/phalcon/migrations/releases/tag/v3.0.0) (2022-09-26)
Supported Versions: 7.4, 8.0 and 8.1

- Added support of Phalcon v5.0 [#128](https://github.com/phalcon/migrations/issues/128)

## [2.2.4](https://github.com/phalcon/migrations/releases/tag/v2.2.4) (2021-12-10)
- Changed column modification behavior during table morph [#126](https://github.com/phalcon/migrations/issues/126)

## [2.2.3](https://github.com/phalcon/migrations/releases/tag/v2.2.3) (2021-08-11)
- Changed column modification behavior during table morph [#97](https://github.com/phalcon/migrations/issues/97)
- Updated composer packages [#124](https://github.com/phalcon/migrations/pull/124)

## [2.2.2](https://github.com/phalcon/migrations/releases/tag/v2.2.2) (2021-08-08)
- Integrated nette/php-generator, changed algorithm of migrations generation [#90](https://github.com/phalcon/migrations/issues/90)

## [2.2.1](https://github.com/phalcon/migrations/releases/tag/v2.2.1) (2021-08-03)
- Fixed types and indexes definition on pgsql adapter [#111](https://github.com/phalcon/migrations/issues/111), [#112](https://github.com/phalcon/migrations/issues/112), [#118](https://github.com/phalcon/migrations/issues/118)

## [2.2.0](https://github.com/phalcon/migrations/releases/tag/v2.2.0) (2021-08-03)
Supported Versions: 7.3, 7.4, 8.0

- This release provides initial PHP 8 support.

## [2.1.6](https://github.com/phalcon/migrations/releases/tag/v2.1.6) (2021-03-22)
- Fixed duplicated table `phalcon_migrations` in PostgreSQL [#104](https://github.com/phalcon/migrations/issues/104)
- Fixed morphing when column attribute `unsiged` is changed [#109](https://github.com/phalcon/migrations/issues/109)


## [2.1.5](https://github.com/phalcon/migrations/releases/tag/v2.1.5) (2020-11-03)
- Enhanced error output during failed table morph [#99](https://github.com/phalcon/migrations/issues/94)


## [2.1.4](https://github.com/phalcon/migrations/releases/tag/v2.1.4) (2020-08-31)
- Fixed 'options' table definition [#94](https://github.com/phalcon/migrations/issues/94)


## [2.1.3](https://github.com/phalcon/migrations/releases/tag/v2.1.3) (2020-08-29)
- Improved tests codebase [#86](https://github.com/phalcon/migrations/issues/86)
- Fixed `.phar` compilation [#91](https://github.com/phalcon/migrations/issues/85)
- Added filter for column default value [65735c1](https://github.com/phalcon/migrations/commit/65735c1e894549ccb5d7dc56749bf6a929c8351f)


## [2.1.2](https://github.com/phalcon/migrations/releases/tag/v2.1.2) (2020-03-30)
Supported PHP versions: 7.2, 7.3, 7.4

- Added separate changelog document `CHANGELOG.md` [#85](https://github.com/phalcon/migrations/issues/85)
- Fixed long execution of data insertion during migration run (x14 faster) [#76](https://github.com/phalcon/migrations/issues/76)
- Added `README.md` inside tests folder [#78](https://github.com/phalcon/migrations/issues/78)


## [2.1.1](https://github.com/phalcon/migrations/releases/tag/v2.1.1) (2020-03-26)
Supported PHP versions: 7.2, 7.3, 7.4

- Added size for `DECIMAL` Column type (MySQL) [#77](https://github.com/phalcon/migrations/pull/77)
- Added possibility to specify options `no-auto-increment`, `skip-ref-schema` and `skip-foreign-checks` from config file [#80](https://github.com/phalcon/migrations/pull/80)


## [2.1.0](https://github.com/phalcon/migrations/releases/tag/v2.1.0) (2020-03-22)
Supported PHP versions: 7.2, 7.3, 7.4

- Added option to disable and enable foreign key [#11](https://github.com/phalcon/migrations/pull/11)
- Added config option to ignore reference schema [#68](https://github.com/phalcon/migrations/pull/68)
- Added more tests [38028e8](https://github.com/phalcon/migrations/commit/38028e879355d90b2e5f5203968886cb5bc355b6)
- Removed extended class of Phalcon PDO and Dialect [58c383b](https://github.com/phalcon/migrations/commit/58c383bee088c2a2bb950a4aeb1dd81a542ad6a4)


## [2.0.0](https://github.com/phalcon/migrations/releases/tag/v2.0.0) (2020-03-19)
- Integrated Phalcon CLI Options Parser (COP) [#20](https://github.com/phalcon/migrations/pull/20)
- Removed duplicated required 1st argument `migration` in CLI [#20](https://github.com/phalcon/migrations/pull/20)
- Rewrote all tests from PHPUnit to Codeception, also added CLI tests [#20](https://github.com/phalcon/migrations/pull/20), [2ede70c](https://github.com/phalcon/migrations/commit/2ede70c9aaf1ecc04e425eeeee54a5f8d818bd01)


## [1.2.2](https://github.com/phalcon/migrations/releases/tag/v1.2.2) (2020-03-18)
- Fixed references generation [d225f61](https://github.com/phalcon/migrations/commit/d225f6188a4ca648033203553dd13e26ef43bd00)


## [1.2.1](https://github.com/phalcon/migrations/releases/tag/v1.2.1) (2020-03-13)
- Fixed running migration that were added before the latest [#66](https://github.com/phalcon/migrations/issues/66)
- Refactored part of Migration file generation


## [1.2.0](https://github.com/phalcon/migrations/releases/tag/v1.2.0) (2020-03-12)
- Disabled AUTO_INCREMENT option in migrations by default [#57](https://github.com/phalcon/migrations/issues/57)
- Added PRIMARY KEY in table "phalcon_migrations" on column "version" [#58](https://github.com/phalcon/migrations/issues/58)
- Implement PHAR release for each new version [#12](https://github.com/phalcon/migrations/issues/12)
- Updated shivammathur/setup-php to v2 and add cache for extensions [5ce0c6a](https://github.com/phalcon/migrations/commit/5ce0c6adcffb04c863b9fb5a3244074a22e48129)


## [1.1.7](https://github.com/phalcon/migrations/releases/tag/v1.1.7) (2020-02-10)
- Added support of ENUM column type [#7](https://github.com/phalcon/migrations/issues/7)


## [1.1.6](https://github.com/phalcon/migrations/releases/tag/v1.1.6) (2020-02-06)
- Updated list of column types without `size` [#49](https://github.com/phalcon/migrations/issues/49)
- Fixed generation table columns with NULL definition [#51](https://github.com/phalcon/migrations/issues/51)
- Fixed running time based migrations [#53](https://github.com/phalcon/migrations/issues/53)


## [1.1.5](https://github.com/phalcon/migrations/releases/tag/v1.1.5) (2020-02-02)
- Fixed adding primary key in migration generation for PostgreSQL [#1](https://github.com/phalcon/migrations/issues/1)
- Added test cases in migrations to run `SET FOREIGN_KEY_CHECKS` [#2](https://github.com/phalcon/migrations/issues/2)
- Implemented workflows for PostgreSQL with new tests [#43](https://github.com/phalcon/migrations/issues/43)
- Added support of 'descr' option in config file [#39](https://github.com/phalcon/migrations/issues/39)
- Fixed PHP Notice in case if migrations directory(ies) was(were) not found [#40](https://github.com/phalcon/migrations/issues/40)
- Adapt code to PSR-12 format [#47](https://github.com/phalcon/migrations/issues/47)


## [1.1.4](https://github.com/phalcon/migrations/releases/tag/v1.1.4) (2020-01-29)
- Updated Github Actions to run tests with different PHP versions: 7.2, 7.3, 7.4 [#32](https://github.com/phalcon/migrations/issues/32)
- Updated minimum required version of Phalcon to `4.0.0` [b3e1a4a](https://github.com/phalcon/migrations/commit/b3e1a4aa3d31abe190fcb79c01e620e935b44d37)
- Reviewed support of MySQL `JSON` type [#3](https://github.com/phalcon/migrations/issues/3)
- Fixed adding foreign key during separate migrations [#29](https://github.com/phalcon/migrations/issues/29)


## [1.1.3](https://github.com/phalcon/migrations/releases/tag/v1.1.3) (2020-01-01)
- Added support of `TIME` datatype [#8](https://github.com/phalcon/migrations/issues/8)


## [1.1.2](https://github.com/phalcon/migrations/releases/tag/v1.1.2) (2019-12-30)
- Minor refactor [c7cf72a](https://github.com/phalcon/migrations/commit/c7cf72a665066ca5816fa03df0cc3b8eeeb58686)
- Fixed 2 argument type in `batchInsert()` method [63f5b33](https://github.com/phalcon/migrations/commit/63f5b335a101fb33be115576aacf6576ab3f91ef)


## [1.1.1](https://github.com/phalcon/migrations/releases/tag/v1.1.1) (2019-12-21)
- Added support of previous unexisted column types: BIGINT, MEDIUMINT, TINYINT, MEDIUMMEXT, LONGTEXT, TINYTEXT [#24](https://github.com/phalcon/migrations/issues/24)
- Fix size for DOUBLE column type [543a010](https://github.com/phalcon/migrations/commit/543a01006bb0e3d09f9edfd02fcf8051b403caac), [phalcon/phalcon-devtools#1399](https://github.com/phalcon/phalcon-devtools/issues/1399)


## [1.1.0](https://github.com/phalcon/migrations/releases/tag/v1.1.0) (2019-12-14)
- Refactored Migrations class [9603ab7](https://github.com/phalcon/migrations/commit/9603ab714df01bc2c0159c87434fc0caab6c77fc), [24a62fa](https://github.com/phalcon/migrations/commit/24a62facaa01236ba4a64d6e3681d0cc15643c9f)
- Implemented bin for CLI usage [#13](https://github.com/phalcon/migrations/issues/13)
- Fixed global installation of package [#15](https://github.com/phalcon/migrations/issues/15)
- Fixed `---log-in-db` parameter [#17](https://github.com/phalcon/migrations/issues/17)
- Fixed omitting size for DATE and DATETIME types [#22](https://github.com/phalcon/migrations/issues/22)


## [1.0.4](https://github.com/phalcon/migrations/releases/tag/v1.0.4) (2019-11-18)
- Fixed migrations run with 'migrationsDir' option as a string


## [1.0.3](https://github.com/phalcon/migrations/releases/tag/v1.0.3) (2019-11-18)
- Fixed passing 'migrationsDir' option as a string
- Fixed usage of correct [phalcon/ide-stubs:v4.0.0-rc.3](https://github.com/phalcon/ide-stubs/releases/tag/v4.0.0-rc.3) version


## [1.0.2](https://github.com/phalcon/migrations/releases/tag/v1.0.2) (2019-11-17)
- Removed ext-posix from composer requirements


## [1.0.1](https://github.com/phalcon/migrations/releases/tag/v1.0.1) (2019-11-17)
- Configured Github Actions
- Fixed passing third parameter to generateAll() method
- Refactored current Tests
- Implemented new Tests
- Enabled Codecov.io reports
- Small refactors in code
- Moved Phinx composer package to suggestions
- Bumped minimal Phalcon version to `4.0.0-RC.3`


## [1.0.0](https://github.com/phalcon/migrations/releases/tag/v1.0.0) (2019-10-31)
- First release, separated from devtools

[keep_a_changelog]: https://keepachangelog.com/en/1.1.0/
[semantic_versioning]: https://semver.org/spec/v2.0.0.html
[Unreleased]: https://github.com/phalcon/migrations/commits/master
