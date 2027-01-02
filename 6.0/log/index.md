---
title: "Migrations Log"
description: "How the package records the versions that it applies: the file log and the database log."
version: "6.0"
---

> Documentation Index
> Fetch the complete documentation index at: https://migrations.phalcon.io/llms.txt
> Use this file to discover all available pages before exploring further.

# Migrations Log

The package records each version that it applies. It uses the log to find the versions to run, and to show the status in `list`.

`run` applies each version that is not in the log, also a version that is lower than the versions in the log, for example a version from another branch.

:::warning[WARNING]
The morph of such a version would run after the morphs of the higher versions in the log, and would change a table back to the definition of the version. It can drop columns and their data. So when the file of a table of the version has a `morph()`, and the file of that table of a higher version in the log also has a `morph()`, `run` stops before any change, with `MissedVersionSharesTables`. `run` compares the names of the files as the database compares table names: on SQLite, and on MySQL with `lower_case_table_names` other than 0, `Users.php` and `users.php` are files of one table. The error gives the version, its tables and the higher versions. Remove from the version the files of the tables that it does not change, or generate the version again above the highest version in the log. A version with only its own tables, or with no `morph()` for these tables (for example only `up()`), runs. To see the plan before a run, use `run --dry`.
:::

* **File**. Set `log-in-db` to `false`, or use `--log-in-db=false`. The log is the `.phalcon/migration-version` file in the project directory. To use a different file, set `log-path` or `--log-path`. If the directory of the file does not exist, the package creates it.
* **Database**. The default. The log is the `phalcon_migrations` table. To use a different table, set `log-table` or `--log-table`. If the table does not exist, the package creates it. The table has the columns `version`, `start_time` and `end_time`. When `generate` runs for all the tables, it skips the log table.

If you do not set `log-path`, and `.phalcon` in the project directory is a file, the file log cannot use the directory. The action stops with this error, and the file does not change:

```
The file log needs the folder '/var/www/shop/.phalcon', but it is a file. Move the file, or set the option log-path
```

:::warning[WARNING]
The file log and the database log are separate. Use the same log setting for all the `run`, `list` and `clean` commands of a project.
:::

:::info[NOTE]
The package compares the name of the log table as the database compares table names. On SQLite, and on MySQL with `lower_case_table_names` 1 or 2, the case of the letters does not count: `clean`, `generate` and the table checks of `import-log` and `run` skip each table with the name of the log table in any case, for example `migrations_log` and `MIGRATIONS_LOG`. On MySQL with `lower_case_table_names = 0` (the default on Linux) and on PostgreSQL, the package compares the exact name, so `--log-table=MIGRATIONS_LOG` and `--log-table=migrations_log` are two log tables. PostgreSQL cuts a name of more than 63 bytes, and the package compares the cut names. The log itself uses the exact name. Use the same case for the name of the log table in all the commands.
:::

## The default log

The database log is the default. In version 5, the file log was the default.

To keep the file log, use one of these settings:

* `log-in-db` in the configuration, `false`
* `--log-in-db=false` on the CLI
* `'migrationsInDb' => false` in a call to `Migrations::run()`, `Migrations::listAll()` or `Migrations::clean()`

A project that used the file log of version 5 with no setting now uses the database log. Its log table is empty, so `run` stops before it changes the database, and tells you to run `import-log`. `list` stops with the same error. See [Move the file log to the database](#move-the-file-log-to-the-database).

## The write of the file log

An action that changes the file log opens its file for a read and a write. `run` opens the file before each version that it applies or rolls back, and `clean` of all the tables opens it before the drop. When PHP cannot open the file, the action stops with `CannotWriteFile`, before this change of the database. The versions that the same `run` finished before stay in the database and in the log. `list`, a dry run, and a `run` that has nothing to do only read the file.

The package writes the file after the version changed the database. If this write fails, for example because the disk is full, the file keeps its versions, and the action stops with this message:

```
Version 1.0.1 changed the database, but the log does not have the change. Before you run again, correct the log: add the version after a run, or remove it after a rollback.
```

The file has one version on each line. If you edit the file, the spaces at the start and at the end of a line, an empty line, and a UTF-8 byte order mark (which some editors on Windows write) are not a part of a version. With no transaction (MySQL, or `--skip-transaction`), the same message can come for the database log.

## Move the file log to the database

The `import-log` action copies the versions of the file log into the log table of the database. It does this one time, for a new log table.

To move a project to the database log:

1. Set `log-in-db` to `true` in the configuration.
2. Run `import-log` for each database that the file log describes:

    ```
    vendor/bin/phalcon-migrations import-log --config=migrations.php
    ```

3. Run `list` and make sure that the versions are applied.
4. Delete the file log.

`import-log` uses the database of the configuration, and the file log and the log table of your settings (`log-path` and `log-table`, or the defaults). It puts all the versions in one transaction. If an insert fails, the log table does not change, and `import-log` stops with the error of that insert. The `start_time` and `end_time` values are the time of the import. The file log does not change.

`import-log` stops with an error, and changes nothing, in these conditions:

* The log table has a line.
* The database has no table other than the log table. The file log cannot describe an empty database.
* The file log does not exist, or has no version.

When you use the database log, `run` stops before it changes the database, and `list` stops before it shows the versions, if all these conditions are true:

* The log table is empty.
* The file log has versions.
* The database has a table other than the log table.

The error is:

```
The log table '<table>' is empty, but the file log '<file>' has <N> versions. If the file is the log of this database, run import-log, or set log-in-db to false (migrationsInDb in PHP) to keep the file log. If not, delete or rename the file.
```

This stops `run` from applying all the versions again on a database that already has the tables. On an empty database, `run` applies all the versions as usual. The empty database can be a new database, or a database after `clean --force`.

`Migrations::importLog()` does the same in PHP. It accepts the `config`, `directory`, `log-path` and `log-table` keys.

## Many databases

To keep the migrations of more than one database, use one configuration file for each database.

* With the file log, give each configuration its own `log-path`.
* With the database log, each database has its own log table.
* For two sets of migrations in one database, give each set its own `log-table`.

```
vendor/bin/phalcon-migrations run --config=config/main.php
vendor/bin/phalcon-migrations run --config=config/reports.php
```

:::warning[WARNING]
When the log table of a set of migrations is empty, `run` reads the file log at the `log-path` of that set. If a different set keeps its file log in the same project directory, give the first set a `--log-path` of its own. If you do not, `run` can stop with the error of the empty log table.
:::

Source: https://migrations.phalcon.io/6.0/log/index.mdx
