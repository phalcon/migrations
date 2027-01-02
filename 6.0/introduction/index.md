---
title: "Introduction"
description: "What Phalcon Migrations is, what it needs, and how to install it."
version: "6.0"
---

> Documentation Index
> Fetch the complete documentation index at: https://migrations.phalcon.io/llms.txt
> Use this file to discover all available pages before exploring further.

# Introduction

:::info[NOTE]
Phalcon migrations have been removed from DevTools and moved to a separate repository.
:::

## Package git repository

https://github.com/phalcon/migrations

## Requirements

* PHP >= 8.2
* The PDO extension and the PDO driver for your database: `pdo_mysql`, `pdo_pgsql` or `pdo_sqlite`
* The `mbstring` extension
* The `yaml` extension, only if you use a YAML configuration file
* The `posix` extension (optional, Linux and macOS). Without it, the output has no colors.

:::info[NOTE]
Since version 4.0.0, the package does not use the Phalcon extension. It has its own database layer, which uses PDO.
:::

## Supported databases

| Database   | `adapter` value | Notes                                                                                                   |
|------------|-----------------|---------------------------------------------------------------------------------------------------------|
| MySQL      | `mysql`         | Default port: `3306`. The connection uses the `charset` value of the configuration. Default: `utf8mb4`. |
| PostgreSQL | `postgresql`    | Version 11 or later. Default port: `5432`. Default schema: `public`.                                    |
| SQLite     | `sqlite`        | The `dbname` value is the path to the database file.                                                    |

The `adapter` value is not case-sensitive. The PDO name `pgsql` is an alias of `postgresql`.

For SQLite, the `dbname` value `:memory:` gives a database in memory, for example for the tests of an application. `run` uses one connection for the migrations and the database log, so the tables and the log are in the same database. After `Migrations::run()`, `Phalcon\Migrations\Mvc\Model\Migration::getAdapter()` returns the adapter of that connection. The database is lost when the connection closes.

:::warning[WARNING]
SQLite cannot do some changes with `ALTER TABLE`. When a migration changes an existing SQLite table, the package ignores these changes:

* Modify a column, for example its type, its size, `NOT NULL`, its default or the expression of a generated column. A rename of a column works. See [Renamed columns](https://migrations.phalcon.io/6.0/migration-files#renamed-columns).
* Add or drop a primary key
* Add or drop a foreign key

SQLite adds a new column at the end of the table. It ignores `first` and `after`.

Before SQLite drops a column, the package drops the indexes of the column, and the morph adds again the indexes of the migration file. Before the column changes, the morph drops each index with a part on an expression (for example `lower(email)`) or with a condition (a partial index) that the migration file does not have or changes. Such an index that is still in the file, or a view that uses the column, stops the drop with `FailedToDropColumn`, and the indexes of the column come back. SQLite cannot drop a column of the primary key, of a `UNIQUE` constraint or of a foreign key of the table, or a column that a foreign key of another table refers to: the morph stops with `MorphDropsKeyColumn` before it changes the table.

To make these changes, drop the table and create it again. A new SQLite table gets its primary key and its foreign keys in the `CREATE TABLE` statement. A primary key of more than one column keeps the order of the key.
:::

:::info[NOTE]
PostgreSQL partitioned tables (`PARTITION BY`) work in `generate` and `run`. The file of a partitioned table has the option `PARTITION_BY`. The file of a partition has the options `PARTITION_OF` and `PARTITION_BOUND`. See [Table options](https://migrations.phalcon.io/6.0/migration-files#table-options). These limits apply:

* The options apply only when the morph creates a table. The morph does not make a plain table a partition, or a partition a plain table.
* The partitioned table and its partitions are in the same schema.
* On a database without these tables, `run` creates each partition as a plain table. After all the tables of the version, it attaches each partition to its partitioned table, then it adds the foreign keys. Thus SQL in `morph()`, `afterCreateTable()`, `up()` or `afterUp()` that inserts rows into a new partitioned table runs before the table has partitions, and PostgreSQL rejects the rows.
* When a version has the files of a partitioned table and of its partition, the partition runs after the partitioned table. PostgreSQL makes some changes, for example a new column, only on the partitioned table, and then on each partition. `run` with `--table` and only the name of a partition cannot make such a change.

A foreign key from a plain table to a partitioned table works. PostgreSQL adds a foreign key for each partition. `generate` does not write these foreign keys, and the morph does not drop them.
:::

## Installing via Composer

```
composer require --dev phalcon/migrations
```

## Using the PHAR

Each release on GitHub has a `phalcon-migrations.phar` file. Download it from the [releases page](https://github.com/phalcon/migrations/releases). Run it with PHP:

```
php phalcon-migrations.phar list
```

The PHAR accepts the same arguments and options as `vendor/bin/phalcon-migrations`.

Source: https://migrations.phalcon.io/6.0/introduction/index.mdx
