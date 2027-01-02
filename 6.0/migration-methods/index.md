---
title: "Migration Methods"
description: "The methods of a migration class: drop a table, the helper methods, custom SQL and the data."
version: "6.0"
---

> Documentation Index
> Fetch the complete documentation index at: https://migrations.phalcon.io/llms.txt
> Use this file to discover all available pages before exploring further.

# Migration Methods

Each migration file is for one table. Its class can have the methods below. The package calls each method that the class has. A method can contain any code.

The package calls the methods for each table, not one time for the run. In each version, it takes the tables in the alphabetical order of the file names, or in the order of `--table`. On PostgreSQL, when a version has the files of a partitioned table and of its partition, the partition comes after the partitioned table. The other tables keep their order.

**Running to up**

Before the tables of the version, the package calls `morph()` of each table to read its definition. In this call, `morphTable()` and `dropTable()` do not change the database. With these definitions, the package finds the tables that the version drops. Then, on MySQL and PostgreSQL, the package drops the foreign keys that the version drops or changes. Thus the methods below run after these drops, and a version can drop an index or a column and the foreign key that needs it, in any order of the table names. Code in `morph()` other than `morphTable()` and `dropTable()` runs two times, and the first time is before a table of the version changes: SQL there that needs a change of the version, for example a new column, fails and stops the version. Put that code in `up()` or `afterUp()`. An error in the first call of `morph()` stops the version before it changes a table.

On all the databases, the tables that the version drops come first, before the other tables of the version. See [Drop a table](#drop-a-table).

For each table of the version, the package calls:

1. `morph()`. When `morphTable()` creates the table, it calls `afterCreateTable()`. It does not call `afterCreateTable()` for a table that exists.
2. `up()`.
3. `afterUp()`, only if the class has an `up()` method.

After all the tables of the version, on PostgreSQL, the package attaches each new partition to its partitioned table (see [Table options](https://migrations.phalcon.io/6.0/migration-files#table-options)). Then, on MySQL and PostgreSQL, it adds the foreign keys that the morphs of the version add. Thus the methods run before these foreign keys exist, and a foreign key can refer to a table of the version with a later name. SQLite keeps the foreign keys of a new table in its `CREATE TABLE`, and does not check the referenced table there. At this point, the package examines the referenced columns of the new SQLite tables (see [Foreign key definition](https://migrations.phalcon.io/6.0/migration-files#foreign-key-definition)). Then the package adds the version to the log. On PostgreSQL and SQLite, the tables, the foreign keys and the log row are one transaction (see [The transaction of a version](#the-transaction-of-a-version)).

A row that does not agree with a new foreign key stops the version at the add of that foreign key, with `FailedToAddForeignKey`. On MySQL, `--skip-foreign-checks` also turns off this check. On PostgreSQL, it does not.

SQL in `morph()` after `morphTable()`, in `afterCreateTable()`, `up()` or `afterUp()` that uses a new foreign key of the same version by its name, for example to change or drop it, runs before that foreign key exists. Move that SQL to the next version.

**Running to down**

Before the tables of the version, the package calls the `morph()` of step 3 below for each table to read its definition, as when running to up. Then, on MySQL and PostgreSQL, it drops the foreign keys that the rollback drops or changes. Thus `down()` and `afterDown()` run after these drops.

Before this read, the package reads the rows of each table that the rollback drops. To find these tables, it also calls the `morph()` of step 3. This call is before the transaction of the version: on PostgreSQL and SQLite, a change that the other code of `morph()` makes in this call stays when the rollback then fails. When a table has rows, the rollback stops before it changes the version. See [Drop a table](#drop-a-table).

For each table of the version that the package removes, it calls:

1. `down()` of the version that it removes.
2. `afterDown()`, only if the class has a `down()` method.
3. `morph()` of the newest version in the log before the version that it removes, that has a file for the table. The package looks in all the migrations directories. When no such file has a `morph()`, and the `morph()` of the version that it removes defines the table, the package drops the table.

The tables that the rollback drops come first. To find them, the package uses the definitions of step 3, and calls the `morph()` of the version that it removes for each table with no earlier file with a `morph()`. In these calls, `morphTable()` and `dropTable()` do not change the database, but the other code of `morph()` runs. Thus in a rollback, code in the `morph()` of step 3 other than `morphTable()` and `dropTable()` runs three times: for the rows check, for the read of the definitions, and in step 3.

A version directory that is not in the log, for example a directory from another branch, gives no file to a rollback. With `--version` at a version that is not in the log, the tables get the files of the newest version in the log before it.

After all the tables of the version, on PostgreSQL, the package attaches each new partition to its partitioned table. Then, on MySQL and PostgreSQL, it adds the foreign keys that the morphs of the previous version add. Then the package removes the version from the log.

:::info[NOTE]
The package cannot reset the models metadata of your application. After `run`, reset the metadata, for example with `$di->get('modelsMetadata')->reset()`, or delete the metadata cache directory. See [Models Metadata](https://docs.phalcon.io/latest/db-models-metadata).
:::

## The transaction of a version

The package runs each version in one transaction when the database can undo a table change:

* MySQL: no transaction. A `CREATE TABLE`, `ALTER TABLE` or `DROP TABLE` statement commits by itself.
* PostgreSQL: one transaction for each version.
* SQLite: one transaction for each version.

The transaction starts before the first table of the version. It ends after the log row of the version (database log). If a method fails, the package rolls back the transaction, and `run` stops with the error of the method. The version leaves no change: running up, the version is not in the log; running down, the version stays in the log. The versions before it stay applied. Correct the error and run again.

With the file log, the package writes the line of the version after the commit. A version that fails writes no line.

With `--skip-foreign-checks`, the package turns off the foreign key checks before the transaction and puts them back after the commit or the rollback.

### Transactions in a migration method

In the transaction of a version, `begin()`, `commit()` and `rollback()` of the adapter are savepoints. `batchInsert()` also uses a savepoint. A `rollback()` undoes the work after its `begin()`, and the version goes on.

A migration method must end each transaction that it starts. If it does not, the version fails:

* A `commit()` or a `rollback()` with no `begin()` of the method stops the version with the error `commit() or rollback() has no begin() before it. A migration method cannot end the transaction of the version.`
* A `begin()` with no `commit()` or `rollback()` stops the version with the error `A migration method of the version '1.0.1' called begin() with no commit() or rollback(). End each transaction that a migration method starts.`
* SQL that ends the transaction of the version, for example a `COMMIT` or a `ROLLBACK` that `execute()` sends, stops the version with the error `SQL ended the transaction of the version, for example a COMMIT that execute() sent. Some changes of the version can stay, and the version is not in the log. Use begin(), commit() and rollback() of the adapter.`

On PostgreSQL, after an SQL error in a transaction, the database refuses all the SQL until a rollback. A method that catches an SQL error with no `begin()` of its own cannot go on: the next statement of the version stops with the error `current transaction is aborted` (SQLSTATE `25P02`). Put the statement that can fail between `begin()` and `commit()`, and call `rollback()` in the `catch` block:

```php
<?php

declare(strict_types=1);

use Phalcon\Migrations\Mvc\Model\Migration;

return new class extends Migration {
    public const TABLE_NAME = 'invoices';

    public function up(): void
    {
        $connection = $this->getConnection();
        $connection->begin();
        try {
            // The index is optional: a role with no privilege for the extension goes on
            $connection->execute('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            $connection->execute('CREATE INDEX invoices_number_trgm ON invoices USING gin (number gin_trgm_ops)');
            $connection->commit();
        } catch (\PDOException $exception) {
            // Undo the work of this method only. The version goes on.
            $connection->rollback();
        }
    }
};
```

Do not send transaction SQL (`BEGIN`, `COMMIT`, `ROLLBACK`, `SAVEPOINT`) with `execute()`. A `COMMIT` or a `ROLLBACK` ends the transaction of the version, and the version stops with the error above. On SQLite, PHP 8.2 and 8.3 cannot find this SQL (PDO does not read the state of SQLite): there, the version does not stop with this error. Use `begin()`, `commit()` and `rollback()` of the adapter.

On SQLite, `PRAGMA foreign_keys` has no effect in a transaction. A method that sets it in the transaction of a version changes nothing.

### Run with no transaction

Some SQL cannot run in a transaction, for example `CREATE INDEX CONCURRENTLY` on PostgreSQL, or `VACUUM` on SQLite. For these, use `--skip-transaction` (or `skip-transaction` in the configuration) with `run`. Then each version of the run has no transaction. On MySQL, the option changes nothing.

With no transaction (MySQL, or `--skip-transaction`):

* If a method fails, the changes to the tables before it stay. Running up, the package does not add the version to the log. Running down, the version stays in the log. Before `run` stops with the error, it prints how to finish the version:

  ```
  Version 1.0.1 stopped with no transaction: the tables before the error are changed, and the version is not in the log. Correct the error and run again. If the version loads data, run again with --truncate.
  ```

  ```
  The rollback of version 1.0.1 stopped with no transaction: the tables before the error are changed, and the version is still in the log. Correct the error and run again.
  ```

* If the version stops, the package adds back each key that the version dropped and that the table does not have: the primary keys, then the indexes, then the foreign keys. Thus a failed change of a key keeps the old key. A key that the version changed before the error keeps its new form. On SQLite, only the indexes come back: the package does not drop a primary key or a foreign key there. On PostgreSQL, a primary key that comes back has the name `<table>_pkey`. For each key that comes back, `run` prints an info line. A foreign key to a table that the version dropped does not come back, and `run` prints an info line with the key, the table and the dropped table. If a key cannot come back for another cause (for example, the version dropped its column), `run` prints an error line with the key and the table. Then `run` stops with the first error:

  ```
  The index 'orders_code' of the table 'orders' came back
  The foreign key 'fk_orders_old_id' of the table 'orders' does not come back: the table 'old_orders' that it refers to does not exist
  The foreign key 'fk_orders_user_id' of the table 'orders' did not come back: <the database error>
  ```

  A key comes back as the package reads it from the database: its name, its columns with their prefix lengths, its type (`PRIMARY KEY`, `UNIQUE` or a plain index), its `WHERE` condition, its `INCLUDE` columns and its `NULLS NOT DISTINCT`, and for a foreign key, the referenced table and columns and the `ON UPDATE` and `ON DELETE` rules. Other parts of a key do not come back, for example the `FULLTEXT` or `SPATIAL` type (MySQL), or the index method, `DEFERRABLE` and `NOT VALID` (PostgreSQL).

* On SQLite, if the version stops, the package drops each new table of the version that has a foreign key to a column that the referenced table does not have (see [Foreign key definition](https://migrations.phalcon.io/6.0/migration-files#foreign-key-definition)). The next `run` makes the table again.

* On MySQL and PostgreSQL, the first step of the version drops the foreign keys that the version drops or changes (see Running to up). If the version stops after this step, also when the stop comes from a check of a table before the package changes that table (for example a morph that drops a column with data), the package adds these foreign keys back.
* If `morphTable()` creates a table, and the create or `afterCreateTable()` fails, the package drops the new table. Thus the next run creates the table and loads its rows again.
* If the version stops before the package attaches a new PostgreSQL partition, the package drops the new partition. Thus the next run creates the partition and attaches it again.

## Drop a table

To drop a table in a version, add a file for the table to the version, and call `dropTable()` in `morph()`. `generate` writes this file (see below):

```php
<?php

declare(strict_types=1);

use Phalcon\Migrations\Mvc\Model\Migration;

// Version 1.0.2, file invoice_notes.php: the version drops the table invoice_notes
return new class extends Migration {
    public const TABLE_NAME = 'invoice_notes';

    public function morph(): void
    {
        $this->dropTable(self::TABLE_NAME);
    }
};
```

`dropTable()` drops the table when it exists. When the table does not exist, it does nothing. The schema comes from the configuration, as for `morphTable()`.

Use `dropTable()` only for the table of the file, as in the example. The package does not find a `dropTable()` of another table as a drop: that drop does not come first in the version, and a rollback to that file does not read the rows of that table first.

**Generate**

A table of the migrations is a table that its newest file with a `morph()` defines, in all the version directories of all the migrations directories. For each table of the migrations that the database does not have, `generate` writes a drop file in the new version, and prints a line:

```
Version 1.0.2 drops the table invoice_notes
```

* The newest file of a dropped table is its drop file. Thus the next `generate` writes no drop for the table.
* `--table` with a list of tables: `generate` writes a drop for each table of the migrations in the list that the database does not have. For each other name that is not a table of the database, for example a view, or a table that an earlier version dropped, `generate` stops with `DatabaseTableNotFound` before it writes a file. Remove the name of a dropped table from the list after `generate` wrote its drop file.
* `--table` with a prefix, for example `--table=inv*`: `generate` writes a drop only for the tables with the prefix. When the database has no table with the prefix, `generate` stops with `TablePrefixNoMatch`. When the database has no table at all, it shows `No one table is created. You should create tables first.` To drop all the tables of a prefix, give a list of the tables. The database must have other tables.
* The user does not see the table: `generate` stops with `DatabaseTableNotVisible` before it writes a file, because the table can exist. Run `generate` with a user that has the `SELECT` right on the database (MySQL), the rights `SELECT` and `REFERENCES` on the database (MariaDB), or the `SELECT` right on all its tables (PostgreSQL). On MySQL and MariaDB, the server does not tell a user with rights only on tables if a table exists.
* `generate` does not write a drop for the log table.
* The database has no table other than the log table: `generate` writes no drop, because this is probably not the correct database. With no `--table`, it shows `Nothing to generate. You should create tables first.` With a list of tables, it stops with `DatabaseTableNotFound`. To drop the last table of a database, write the drop file by hand, as in the example.
* `generate --dry` prints the lines and writes no file.
* A dropped table has no data file.

Run `run` before `generate`. When the database does not have the tables of a version that did not run, for example a new version of a colleague, `generate` writes a drop for each of these tables. Read the printed lines before you keep the new version.

**The order in a version**

The tables that a version drops come first: after the foreign key drops (MySQL and PostgreSQL), and before the other tables of the version. Thus a version can drop a table and create a table that uses one of its names again, for example the name of an index (PostgreSQL and SQLite) or of a foreign key (MySQL). When a dropped table has a foreign key to another dropped table, the package drops it first.

**Rollback**

* A rollback of a drop: the `morph()` of the newest earlier file in the log creates the table again, with no rows. When that file loads its data on create (`afterCreateTable()`, from `--data=oncreate`), it loads its data file again.
* A rollback of a version that created a table: when no earlier file in the log has a `morph()` for the table, the rollback drops the table. When the newest earlier file is a drop file, its `morph()` drops the table.
* A file with no `morph()`, for example a file with only `up()` and `down()`, does not drop its table in a rollback.

A rollback drops only an empty table. Before it changes a version, a rollback reads the rows of each table that it drops in that version. When a table has rows, the rollback stops with `RollbackDropsTablesWithData`, and does not change the version:

```
The rollback of the version '1.0.1' drops the table 'audit_log', which has data. To roll back, delete its rows or drop the table, then run again.
```

The version stays in the log. In a rollback over more versions, the versions that the rollback removed before it stay removed. `run --dry` also reads the rows, and stops in the same way. To roll back, delete the rows of the table, or drop the table, then run again.

To find the tables that a rollback drops, `run --dry` calls `morph()` of the files, as a rollback does. In this call, `morphTable()` and `dropTable()` do not change the database, but the other code of `morph()` runs, also in a dry run.

The rows that the version loaded from its data file (`generate --data`) are rows too. The package reads the rows before `down()`, thus the `batchDelete()` of a generated `down()` does not delete them first.

When you apply a version, its drop files drop their tables also when the tables have rows.

**Drops in `up()` or `down()`**

A drop with `$this->getConnection()->dropTable()` in `up()` or `down()` still works. When a version created a table, its rollback reads the rows of the table before `down()`. Thus a `down()` that drops such a table with rows stops the rollback. Delete the rows first.

A drop in `up()` does not change the files: the older files with a `morph()` still define the table. Thus the next `generate` writes a drop file for the table, and that drop does nothing. A rollback to the version of that `up()` creates the table again from the older definition. Use `dropTable()` in `morph()`.

**Known limits**

* The package does not find a rename of a table. A rename in your development database gives a drop file for the old name and a file for the new name. `run` drops the old table with its rows, and creates the new table with no rows.
* MySQL and PostgreSQL: when a table outside the version has a foreign key to a table that the version drops, the database refuses the drop, and the version stops. Add the file of that table to the version, with no such foreign key: the version drops its foreign keys first.
* MySQL and PostgreSQL: a cycle of foreign keys between the tables that a version drops stops the version with the error of the database.
* MySQL and PostgreSQL: the rollback of a drop creates the table again with no rows. When rows of another table refer to the dropped table, the foreign key of that table cannot come back, and the rollback stops with `FailedToAddForeignKey`. The version stays in the log. On MySQL, the changes before the error stay (see [Run with no transaction](#run-with-no-transaction)). Delete or change these rows before the rollback.

## Helper methods

The `Phalcon\Migrations\Mvc\Model\Migration` class has these methods, which you can use in your migration methods:

| Method                                                                  | Description                                                                                                                                                                         |
|-------------------------------------------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `morphTable(string $tableName, array $definition): void`                | Creates the table, or changes the table to match the `columns`, `indexes`, `references` and `options` in the definition                                                             |
| `batchInsert(string $tableName, array $fields, int $size = 1024): void` | Inserts the rows of the `<table>.dat` file of the version, in one transaction (a savepoint in the transaction of the version). It inserts `$size` rows in each query. With `--truncate`, it first deletes all the rows of the table. If a query fails, it rolls back its changes and throws the error of that query, also when the database ended the transaction by itself |
| `batchDelete(string $tableName): void`                                  | Deletes all the rows of the table, if the `<table>.dat` file of the version exists                                                                                                  |
| `dropTable(string $tableName): void`                                    | Drops the table, when it exists. Call it in `morph()`. See [Drop a table](#drop-a-table)                                                                                            |
| `getConnection(): AdapterInterface`                                     | Returns the database adapter (`Phalcon\Migrations\Db\Adapter\AdapterInterface`)                                                                                                     |

## Custom SQL

To run SQL in a migration method, use the adapter that `getConnection()` returns. The adapter has these methods:

| Method                                                  | Description                                                                         |
|---------------------------------------------------------|-------------------------------------------------------------------------------------|
| `execute(string $sql, array $values = []): void`        | Runs a statement. `$values` has the values of the `?` placeholders, or named values |
| `fetchAll(string $sql, array $values = []): array`      | Returns all the rows. Each row is an array with the column names as keys            |
| `fetchOne(string $sql, array $values = []): array`      | Returns the first row, or an empty array                                            |
| `tableExists(string $table, string $schema = ''): bool` | Returns `true` if the table exists                                                  |
| `listTables(string $schema): array`                     | Returns the names of the tables of the schema                                       |
| `getCurrentSchema(): string`                            | Returns the current schema. SQLite gives `main`                                     |
| `begin()`, `commit()`, `rollback()`                     | Starts, commits or rolls back a transaction. In the transaction of a version, a savepoint. A method must end each transaction that it starts (see [Transactions in a migration method](#transactions-in-a-migration-method)) |

```php
<?php

declare(strict_types=1);

use Phalcon\Migrations\Mvc\Model\Migration;

return new class extends Migration {
    public const TABLE_NAME = 'invoices';

    public function up(): void
    {
        $this->getConnection()->execute(
            'UPDATE invoices SET status = ? WHERE status IS NULL',
            ['draft']
        );
    }
};
```

On PostgreSQL, the package sets the date style and, with a `schema` in the configuration, the search path of its connection. A `RESET ALL` in a migration removes these settings for the rest of the run, and a `SET` stays for the next versions of the run. To change a setting for one version only, use `SET LOCAL`. It has no effect with `--skip-transaction`.

## Export data

`generate` can export the data of a table. It writes the rows to a `<table>.dat` file (CSV format) in the version directory. The `--data` option controls how the migration imports the data:

| Value      | Generated code                                                                                    |
|------------|---------------------------------------------------------------------------------------------------|
| `oncreate` | `afterCreateTable()` calls `batchInsert()`. The data is imported only when the table is created   |
| `always`   | `up()` calls `batchInsert()` and `down()` calls `batchDelete()`. The data is imported on each run |

Other values stop `generate` with an error, and `generate` writes no files. For example, `--data=alway` gives:

```
The option data (exportData) accepts only always or oncreate, not 'alway'
```

The tables in `export-data-from-tables` (or `--export-data-from-tables`) get the same code as `always`, also with `--data=oncreate`. On SQLite, and on MySQL with `lower_case_table_names` other than 0, the case of a name in this list does not matter (on SQLite, only for the letters `a` to `z`). On PostgreSQL, and on MySQL with `lower_case_table_names=0`, the name must be exact. PostgreSQL cuts a name of more than 63 bytes, and the package compares the cut names.

A PostgreSQL partitioned table has no rows of its own: its partitions have the rows. `generate` writes no `.dat` file and no `batchInsert()` for a partitioned table. The name of a partitioned table in `export-data-from-tables` exports the data of its partitions, also of the partitions of a partition.

The `.dat` file has a field for each column that `batchInsert()` lists, also for a MySQL or MariaDB `INVISIBLE` column. On MySQL, MariaDB, PostgreSQL and SQLite, the database calculates the value of a generated column, and does not accept a value for it. The `.dat` file has no field for such a column, and `batchInsert()` does not list it. Thus a `.dat` file cannot keep the rows of a table with only generated columns: `generate` with the data of such a table stops with `TableHasOnlyGeneratedColumns`, and removes the version folder that it made, with the data files of the other tables. Give the other tables in `--export-data-from-tables`, with no `--data`: these tables get the code of `always`.

`generate` writes the rows in the order of the primary key, if the table has one. Thus two exports of the same data give the same file. On MySQL, `generate` reads the rows one at a time, so a large table does not have to fit in the memory of PHP.

With `always`, each version that has data inserts its rows. A later version then inserts the rows again, over the rows of an earlier version. To prevent this, use `--truncate` (or `truncate` in the configuration) with `run`. Before `batchInsert()` imports the data of a table, it deletes all the rows of the table with `DELETE FROM`, in the same transaction.

A version can also run again after a failure. On PostgreSQL and SQLite, a version that fails leaves no change, so it runs again from the start (see [The transaction of a version](#the-transaction-of-a-version)). On MySQL, and with `--skip-transaction`, the tables before the failure keep their changes. `batchInsert()` only inserts, so the table then gets the rows two times, or the insert fails on the primary key. With `--truncate`, a version that runs again gives the same rows.

`generate` reads the data of all the tables in one read transaction. Thus the data of all the tables is from one moment, also when the database changes during the export. On MySQL and PostgreSQL, the transaction is `REPEATABLE READ`, on PostgreSQL also `READ ONLY`, and a long export keeps the old versions of the changed rows until it ends. On MySQL, only the InnoDB tables are from that moment: the data of a table with another engine, for example MyISAM, is from the time that `generate` reads that table.

On MySQL and PostgreSQL, the read transaction keeps a lock on each table that it reads, until the export ends. Other connections can still read and change the rows. But a change of the structure of a table, for example `ALTER TABLE`, `DROP TABLE` or `TRUNCATE`, waits until the export ends. On MySQL, when another connection changes the structure of a table after the start of the export, the export can stop with the error 1412 (`Table definition has changed`). Then run `generate` again. On SQLite (not in WAL mode), another connection that writes to the database waits until the export ends. If its busy timeout ends first, it gets the error `database is locked`.

The `.dat` file is a CSV file. These values have a special form:

| Value in the table                                                      | Field in the `.dat` file                     | Value after the import     |
|-------------------------------------------------------------------------|----------------------------------------------|----------------------------|
| SQL `NULL`                                                              | `NULL`                                       | SQL `NULL`                 |
| An empty value in a numeric column (not on SQLite)                      | `NULL`                                       | SQL `NULL`                 |
| A text (also in a SQLite column with a numeric type)                    | The text, with the slashes of `addslashes()` | The same text              |
| The text `NULL`                                                         | `\NULL`                                      | The text `NULL`            |
| A boolean value                                                         | `1` or `0`                                   | `true` or `false`          |
| A value with a `0x00` byte in a SQLite text column                      | Its bytes, with `0x00` as `\0`               | A text with the same bytes |
| A value with a `0x00` byte or not valid UTF-8, in another SQLite column | Its bytes, with `0x00` as `\0`               | A blob with the same bytes |
| A value of a PostgreSQL `BYTEA` column                                  | Its bytes, with `0x00` as `\0`               | The same bytes             |
| A MySQL or MariaDB `TIMESTAMP` value                                    | The value in UTC, with `+00:00`              | The same moment            |
| A MySQL or MariaDB `BIT` value                                          | The number in decimal digits                 | The same number            |
| A floating-point value, for example of a `DOUBLE` column                | The number, with all its digits              | The same number            |

On SQLite, the import writes a value of a text column with a `0x00` byte as a text with all its bytes (`CAST(X'...' AS TEXT)`). A text column is a column that the package reads as `Column::TYPE_TEXT`: a declared type with `CHAR`, `CLOB` or `TEXT` in its name, and `TIME` (see [Stored types](https://migrations.phalcon.io/6.0/migration-files#stored-types)). This needs a database with the UTF-8 encoding, which is the default of SQLite. The import writes a value of another column (for example a `BLOB` column, a column with no type, or a `DATE`, `JSON` or `BINARY(16)` column) as a blob (`X'...'`) when the value has a `0x00` byte or bytes that are not valid UTF-8. Thus a text with such bytes in such a column also comes back as a blob. The import writes each other value as a text: the `.dat` file does not keep the storage class of a value. Thus a blob with only valid UTF-8 bytes, for example `X'616263'` or an empty blob, comes back as a text with the same bytes, and a number in a `BLOB` column or a column with no type comes back as a text.

A MySQL or MariaDB `TIMESTAMP` value is a moment, and the server shows it in the time zone of the session. `generate` reads the rows of a table with such a column in the time zone UTC, and writes the offset, for example `2026-01-02 12:00:00+00:00`. The import inserts these rows in the time zone UTC, then puts back the time zone of the session. Thus the time zones of the two servers have no effect. A trigger, a stored generated column and a default of the table also use UTC during this import. A row with no offset in its `TIMESTAMP` values, for example in a file of an older version or in a row that you write, is in the time zone of the session of `run`. Do not use the two forms in one row. A `DATETIME` value has no time zone: it does not change. PostgreSQL ignores the offset in a `TIMESTAMP` column, and SQLite keeps it in the text.

On MySQL and MariaDB, a field of a `BIT` column with only decimal digits is the decimal number, not the bits: write `5`, not `101`. From another text, the server takes the codes of the characters.

MySQL and MariaDB show a value of a `FLOAT` column with 6 digits, but not of a `FLOAT(M,D)` column. When these digits are not the same value, `generate` writes all the digits of the stored value, for example `3.1415927410125732` for `3.14159274`.

On SQLite, an infinite number is `INF` or `-INF` in the `.dat` file. The import writes such a field of a numeric column as a number that is out of the range (`9e999`), which SQLite stores as the infinite number. Thus a text `INF` in a numeric column also comes back as the number. For SQLite, a column with a declared type such as `STRING`, `JSON`, `UUID` or `ENUM` is also numeric. In a text column, the text `INF` stays a text. In a `DATE`, `DATETIME`, `TIMESTAMP`, `TIME` or `BLOB` column, and in a column with no type, an infinite number comes back as the text `INF`.

PostgreSQL 11, and a later version with the setting `extra_float_digits` of 0 or less, shows a `DOUBLE PRECISION` value with no more than 15 digits and a `REAL` value with no more than 6. `generate` reads the values and the defaults of such columns, and the bounds of the partitions, with the setting 3, which shows all the digits, and then puts back the setting of the session. PostgreSQL 11 can then show more digits than the value needs, for example `0.100000000000000006` for `0.1`, which is the same value. A number in quotes in an expression, for example in the condition of an index (`d > '0.30000000000000004'`), keeps only the digits that the server shows: write such a number in the SQL with no quotes.

On PostgreSQL, the import writes each value of a `BYTEA` column as a hex literal (`E'\\x...'::bytea`), with `standard_conforming_strings` on or off.

On PostgreSQL, the dates and times in the `.dat` file have the ISO form, for example `2026-02-01 12:00:00`, also when the server has another `DateStyle`.

On PostgreSQL, the import writes the values of the `.dat` file into a sequence column (a serial or an identity column, or an integer column with the default `nextval(...)`), also when the column is `GENERATED ALWAYS AS IDENTITY`. Then it moves the sequence of the column up to the highest value of the column in the table, also when that value is not from the `.dat` file. Thus the next row with no value for the column gets the next number. The import does not move a sequence that is ahead of the values, or a descending sequence. The rows of a partition move the sequence of its partitioned table. For a new partition, this occurs after the version attaches the partition.

PostgreSQL does not put a sequence back in a rollback. Thus, after a version that fails, the numbers can have a gap. Do not insert rows from another connection during the import: the sequence can then go back. The role of the connection must have the `SELECT` and `UPDATE` rights on the sequence (the owner of the sequence has them), or the `run` stops with an SQL error. MySQL and SQLite move their counter with the insert.

A `.dat` file from an earlier version of the package has the text `NULL` as `NULL`. That field imports as SQL `NULL`. The file can also have a boolean `false` as an empty field. That field imports as `false`, but on SQLite as an empty text.

On SQLite, a column of each type can hold a text. Thus the `.dat` file has an empty value of each column as an empty field, and the import gives it back as an empty text, also in a column with a numeric or a boolean type.

An empty line in a `.dat` file is a row with one empty field. Thus, in a table with one data column, an empty line imports as an empty text (or as `false` in a boolean column, but not on SQLite), not as SQL `NULL`. In a file that you write by hand, write `NULL` for SQL `NULL`, and do not put an empty line at the end of the file.

`batchInsert()` puts each column name in quotes. Thus a column name that is a reserved word, for example `order`, or a PostgreSQL name with upper case letters, for example `userId`, works. A name in quotes in a file that you wrote does not change.

:::warning[WARNING]
The `DELETE` of a table that other tables refer to fails. With `ON DELETE CASCADE`, it also deletes the rows of the other tables. On MySQL and PostgreSQL, `--skip-foreign-checks` turns off the foreign key checks for the run.
:::

Source: https://migrations.phalcon.io/6.0/migration-methods/index.mdx
