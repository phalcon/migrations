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

On MySQL and PostgreSQL, before the tables of the version, the package calls `morph()` of each table to read its definition. In this call, `morphTable()` does not change the database. Then the package drops the foreign keys that the version drops or changes. Thus the methods below run after these drops, and a version can drop an index or a column and the foreign key that needs it, in any order of the table names. Code in `morph()` other than `morphTable()` runs two times, and the first time is before a table of the version changes: SQL there that needs a change of the version, for example a new column, fails and stops the version. Put that code in `up()` or `afterUp()`. An error in the first call of `morph()` stops the version before it changes a table.

For each table of the version, the package calls:

1. `morph()`. When `morphTable()` creates the table, it calls `afterCreateTable()`. It does not call `afterCreateTable()` for a table that exists.
2. `up()`.
3. `afterUp()`, only if the class has an `up()` method.

After all the tables of the version, on PostgreSQL, the package attaches each new partition to its partitioned table (see [Table options](/6.0/migration-files#table-options)). Then, on MySQL and PostgreSQL, it adds the foreign keys that the morphs of the version add. Thus the methods run before these foreign keys exist, and a foreign key can refer to a table of the version with a later name. SQLite keeps the foreign keys of a new table in its `CREATE TABLE`, and does not check the referenced table there. Then the package adds the version to the log. On PostgreSQL and SQLite, the tables, the foreign keys and the log row are one transaction (see [The transaction of a version](#the-transaction-of-a-version)).

A row that does not agree with a new foreign key stops the version at the add of that foreign key, with `FailedToAddForeignKey`. On MySQL, `--skip-foreign-checks` also turns off this check. On PostgreSQL, it does not.

SQL in `morph()` after `morphTable()`, in `afterCreateTable()`, `up()` or `afterUp()` that uses a new foreign key of the same version by its name, for example to change or drop it, runs before that foreign key exists. Move that SQL to the next version.

**Running to down**

On MySQL and PostgreSQL, before the tables of the version, the package calls the `morph()` of step 3 below for each table to read its definition, and drops the foreign keys that the rollback drops or changes, as when running to up. Thus `down()` and `afterDown()` run after these drops.

For each table of the version that the package removes, it calls:

1. `down()` of the version that it removes.
2. `afterDown()`, only if the class has a `down()` method.
3. `morph()` of the previous version. If the previous version has no file for the table, the package uses the newest earlier version that has one, in all the migrations directories.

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

* On MySQL and PostgreSQL, the first step of the version drops the foreign keys that the version drops or changes (see Running to up). If the version stops after this step, these foreign keys stay dropped, also when the stop comes from a check of a table before the package changes that table, for example a morph that drops a column with data. The next run of the version adds the foreign keys of the files again.
* If `morphTable()` creates a table, and the create or `afterCreateTable()` fails, the package drops the new table. Thus the next run creates the table and loads its rows again.
* If the version stops before the package attaches a new PostgreSQL partition, the package drops the new partition. Thus the next run creates the partition and attaches it again.

## Drop a table

The morph does not drop a table. Thus:

* A rollback does not drop a table that the version created. The earlier versions have no file for the table, so no `morph()` runs for it.
* `generate` does not write the drop of a table. When you drop a table in your development database, and no other table changed, `generate` shows `Nothing to generate: no table changed since the last version`.

Write the drops in the migration methods. In the version that creates a table, drop the table in `down()`:

```php
<?php

declare(strict_types=1);

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Mvc\Model\Migration;

// Version 1.0.1, file audit_log.php: the version creates the table audit_log
return new class extends Migration {
    public const TABLE_NAME = 'audit_log';

    public function morph(): void
    {
        $this->morphTable(self::TABLE_NAME, [
            'columns' => [
                new Column('id', [
                    'type'          => Column::TYPE_INTEGER,
                    'unsigned'      => true,
                    'autoIncrement' => true,
                    'primary'       => true,
                ]),
                new Column('action', [
                    'type' => Column::TYPE_VARCHAR,
                    'size' => 64,
                ]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], 'PRIMARY KEY'),
            ],
        ]);
    }

    public function down(): void
    {
        $this->getConnection()->dropTable(self::TABLE_NAME);
    }
};
```

To drop a table in a new version, add a file for the table to the version, and drop the table in `up()`:

```php
<?php

declare(strict_types=1);

use Phalcon\Migrations\Mvc\Model\Migration;

// Version 1.0.2, file invoice_notes.php: the version drops the table invoice_notes
return new class extends Migration {
    public const TABLE_NAME = 'invoice_notes';

    public function up(): void
    {
        $this->getConnection()->dropTable(self::TABLE_NAME);
    }
};
```

A rollback of version 1.0.2 calls the `morph()` of the newest earlier version that has a file for `invoice_notes`. That morph creates the table again. The rows that the table had are lost.

## Helper methods

The `Phalcon\Migrations\Mvc\Model\Migration` class has these methods, which you can use in your migration methods:

| Method                                                                  | Description                                                                                                                                                                         |
|-------------------------------------------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `morphTable(string $tableName, array $definition): void`                | Creates the table, or changes the table to match the `columns`, `indexes`, `references` and `options` in the definition                                                             |
| `batchInsert(string $tableName, array $fields, int $size = 1024): void` | Inserts the rows of the `<table>.dat` file of the version, in one transaction (a savepoint in the transaction of the version). It inserts `$size` rows in each query. With `--truncate`, it first deletes all the rows of the table. If a query fails, it rolls back its changes and throws the error of that query, also when the database ended the transaction by itself |
| `batchDelete(string $tableName): void`                                  | Deletes all the rows of the table, if the `<table>.dat` file of the version exists                                                                                                  |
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

The tables in `export-data-from-tables` (or `--export-data-from-tables`) get the same code as `always`.

A PostgreSQL partitioned table has no rows of its own: its partitions have the rows. `generate` writes no `.dat` file and no `batchInsert()` for a partitioned table. The name of a partitioned table in `export-data-from-tables` exports the data of its partitions, also of the partitions of a partition.

`generate` writes the rows in the order of the primary key, if the table has one. Thus two exports of the same data give the same file. On MySQL, `generate` reads the rows one at a time, so a large table does not have to fit in the memory of PHP.

With `always`, each version that has data inserts its rows. A later version then inserts the rows again, over the rows of an earlier version. To prevent this, use `--truncate` (or `truncate` in the configuration) with `run`. Before `batchInsert()` imports the data of a table, it deletes all the rows of the table with `DELETE FROM`, in the same transaction.

A version can also run again after a failure. On PostgreSQL and SQLite, a version that fails leaves no change, so it runs again from the start (see [The transaction of a version](#the-transaction-of-a-version)). On MySQL, and with `--skip-transaction`, the tables before the failure keep their changes. `batchInsert()` only inserts, so the table then gets the rows two times, or the insert fails on the primary key. With `--truncate`, a version that runs again gives the same rows.

`generate` reads the data of each table in a separate query, with no transaction. If the database changes during the export, the data of two tables can be from different times, and the foreign keys between them can be wrong. Export the data from a database that does not change during the export.

The `.dat` file is a CSV file. These values have a special form:

| Value in the table                 | Field in the `.dat` file | Value after the import |
|------------------------------------|--------------------------|------------------------|
| SQL `NULL`                         | `NULL`                   | SQL `NULL`             |
| An empty value in a numeric column | `NULL`                   | SQL `NULL`             |
| The text `NULL`                    | `\NULL`                  | The text `NULL`        |
| A boolean value                    | `1` or `0`               | `true` or `false`      |

A `.dat` file from an earlier version of the package has the text `NULL` as `NULL`. That field imports as SQL `NULL`. The file can also have a boolean `false` as an empty field. That field imports as `false`.

`batchInsert()` puts each column name in quotes. Thus a column name that is a reserved word, for example `order`, or a PostgreSQL name with upper case letters, for example `userId`, works. A name in quotes in a file that you wrote does not change.

:::warning[WARNING]
The `DELETE` of a table that other tables refer to fails. With `ON DELETE CASCADE`, it also deletes the rows of the other tables. On MySQL and PostgreSQL, `--skip-foreign-checks` turns off the foreign key checks for the run.
:::

Source: https://migrations.phalcon.io/6.0/migration-methods/index.mdx
