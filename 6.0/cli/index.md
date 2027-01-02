---
title: "CLI Arguments and Options"
description: "The arguments and the options of the command line."
version: "6.0"
---

> Documentation Index
> Fetch the complete documentation index at: https://migrations.phalcon.io/llms.txt
> Use this file to discover all available pages before exploring further.

# CLI Arguments and Options

**Arguments**

| Argument        | Description                                                                                                              |
|-----------------|--------------------------------------------------------------------------------------------------------------------------|
| `generate`      | Generate a Migration. For each table of the migrations that the database does not have, it writes a drop file and prints the line `Version <version> drops the table <table>`. See [Drop a table](https://migrations.phalcon.io/6.0/migration-methods#drop-a-table). It stops before it writes a file when the name of a table has `/`, `\` or a NUL byte, or is `.` or `..`: rename the table, or give a list of the other tables. It also stops for a name of `--table` that is not a table of the database, for example a view, other than a table that gets its drop file. It writes no drop file when the database has no table other than the log table. It also stops for a table of the migrations that the user of the connection does not see. It also stops when the database can hide columns of a table from the user of the connection. See [Table options](https://migrations.phalcon.io/6.0/migration-files#table-options) |
| `run`           | Run a Migration                                                                                                          |
| `list`          | List all available migrations                                                                                            |
| `clean`         | Drop the tables, or delete their data. See [Clean the database](https://migrations.phalcon.io/6.0/other-actions#clean-the-database)                                     |
| `export`        | Show the SQL of the schema at a version. See [Export the schema](https://migrations.phalcon.io/6.0/other-actions#export-the-schema)                                     |
| `import-log`    | Copy the file log into the empty log table. See [Move the file log to the database](https://migrations.phalcon.io/6.0/log#move-the-file-log-to-the-database)  |
| `migrate-files` | Update migration files to use the `Phalcon\Migrations\Db` classes. See [Upgrade from 3.x to 4.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-3x-to-40) |
| `help`          | Shows the help                                                                                                           |

**Options**

| Action                        | Description                                                                                                                                               |
|-------------------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------|
| `--config=s`                  | Configuration file. A relative path starts in the project directory                                                                                       |
| `--migrations=s`              | Migrations directory. Use comma separated string to specify multiple directories                                                                          |
| `--directory=s`               | Directory where the project was created                                                                                                                   |
| `--table=s`                   | Table to migrate. Table name, comma-separated table names, or table prefix with an asterisk. Default: all. `clean` and `export` accept only table names   |
| `--version=s`                 | Version to generate, version to migrate to, or version to export                                                                                          |
| `--descr=s`                   | Migration description (used for timestamp-based migration). Use it with `--ts-based`                                                                      |
| `--data=s`                    | Export data ['always' or 'oncreate'] (Data is imported during migration run). Other values stop `generate` with an error                                  |
| `--export-data-from-tables=s` | Export data from specific tables, use comma-separated string. The name of a PostgreSQL partitioned table exports the data of its partitions               |
| `--truncate`                  | Empty each table before its data is imported (Running only). See [Export data](https://migrations.phalcon.io/6.0/migration-methods#export-data)                                                              |
| `--force`                     | Forces to overwrite existing migrations, or confirms the `clean` action                                                                                   |
| `--data-only`                 | Delete the data and keep the tables (`clean` only)                                                                                                        |
| `--ts-based`                  | Timestamp based migration version                                                                                                                         |
| `--log-in-db`                 | Keep migrations log in the database table (the default). `--log-in-db=false` keeps it in a file. See [Migrations log](https://migrations.phalcon.io/6.0/log)                    |
| `--log-path=s`                | Path of the log file. With the database log, `run` reads it when the log table is empty. Default: `.phalcon/migration-version`                            |
| `--log-table=s`               | Name of the log table (database log only). Default: `phalcon_migrations`                                                                                  |
| `--namespace=s`               | Namespace of the generated migration classes (Generating only)                                                                                            |
| `--dry`                       | Attempt requested operation without making changes to system (Generating and running only). `generate --dry` writes no files. `run --dry` prints the plan: the versions that `run` would apply or roll back, and the versions that it skips. It changes nothing. With a rollback, it reads the rows of the tables that the rollback drops, and runs the code of `morph()` to find these tables (see [Drop a table](https://migrations.phalcon.io/6.0/migration-methods#drop-a-table)) |
| `--dry-run`                   | Show the files to change, but do not change them (`migrate-files` only)                                                                                   |
| `--verbose`                   | Output of debugging information during operation (Generating and running only)                                                                            |
| `--no-auto-increment`         | Leave out the `AUTO_INCREMENT` value of the table (Generating only)                                                                                       |
| `--skip-ref-schema`           | Leave out the schema of the referenced table in the foreign keys (Generating only)                                                                        |
| `--skip-foreign-checks`       | Disable the foreign key checks during the run. MySQL: `SET FOREIGN_KEY_CHECKS`. PostgreSQL: `SET session_replication_role` (Running only)                 |
| `--skip-transaction`          | Run each version with no transaction, PostgreSQL and SQLite (Running only). See [The transaction of a version](https://migrations.phalcon.io/6.0/migration-methods#the-transaction-of-a-version) |
| `--skip-lock`                 | Take no run lock: a second run on the database does not stop (Running only). See [The run lock](#the-run-lock)                                            |
| `--lock-wait=s`               | Seconds to wait for the run lock of another run. Default: 0, stop at once (Running only). See [The run lock](#the-run-lock)                               |
| `--help`                      | Shows this help                                                                                                                                           |

An option with `=s` needs a value, for example `--table=users`. With no value, an action stops with an error before it changes anything. A value that starts with `-` needs the form with `=`: in `--table -x`, the option has no value. When an option is there two times, the value of the last one counts; an option with no value does not change an earlier value.

A boolean option takes `=false` to turn off a value of the configuration, for example `--log-in-db=false`. See [Application options](https://migrations.phalcon.io/6.0/configuration#application-options).

The command writes the banner `Phalcon Migrations` and the error messages to stderr. The output of the action goes to stdout.

With `--skip-foreign-checks`, the package turns off the foreign key checks before each version. After the version, it sets the value of before again, also after an error. On PostgreSQL and SQLite, the checks go off before the transaction of the version, and come back after its commit or rollback. Thus the checks of the connection are the same before and after the run. If the version fails, and the package cannot set the value of before again, `run` stops with the error of the version. The checks can then stay off on that connection.

A foreign key to a table of the same version does not need `--skip-foreign-checks`: on MySQL and PostgreSQL, `run` adds the foreign keys of a version after all its tables. A `morph()` that turns off the checks itself, for example with `SET FOREIGN_KEY_CHECKS=0` before `morphTable()` and `SET FOREIGN_KEY_CHECKS=1` after it, does not cover the foreign keys of its table. Its `SET FOREIGN_KEY_CHECKS=1` also turns on the checks for the foreign keys of the version, also with `--skip-foreign-checks`. Remove these `SET` statements from `morph()`, and use `--skip-foreign-checks`.

## The run lock

`run` takes a lock on the database before it reads the log, and keeps the lock until it ends. Thus two runs on one database, for example two deploy jobs, do not apply the same versions at the same time. The lock is the same with the database log and with the file log. Only `run` takes the lock.

| Database   | Lock                                                                                                                         |
|------------|------------------------------------------------------------------------------------------------------------------------------|
| MySQL      | `GET_LOCK()`                                                                                                                 |
| PostgreSQL | A session advisory lock (`pg_try_advisory_lock()`)                                                                           |
| SQLite     | `flock()` on the file `<database file>.<log table>.lock`, next to the database file. The file stays after the run. A database in memory (`:memory:`, or a `file:` URI in memory) takes no lock |

The name of the lock (MySQL, PostgreSQL) and the name of the lock file (SQLite) have the name of the log table. Thus two runs with a different log table do not stop each other.

- MySQL and PostgreSQL: the name of the lock also has the name of the database and the schema. With no schema in the configuration, the name has the default schema: `public` on PostgreSQL, the database on MySQL.
- MySQL: `GET_LOCK()` is for one server. Two runs on two servers of a cluster with more than one writer (for example Galera, or Group Replication in multi-primary mode) do not stop each other. Run the migrations on one server only.
- SQLite: the lock file has the name of the log table in lower case. It is next to the real database file, also for a symbolic link or a `file:` URI. A lock file that exists needs only read access, thus a lock file of another user does not stop `run`. A database in a folder that does not exist takes no lock: the connection gives its error.

When another run holds the lock, `run` stops at once with this error. It does not change the database:

```
Another run holds the migrations lock of the database 'shop'. Wait for it to end, or use --lock-wait or --skip-lock
```

- `--lock-wait=<seconds>`: `run` tries again each second, for that number of seconds. Then it stops with the same error. Default: `0`. A value that is not a whole number of 0 or more stops `run` with `LockWaitNotValid`.
- `--skip-lock`: `run` takes no lock and does not look for one. It prints no message about the lock, and `--lock-wait` has no effect. Use it only when no other run can start at the same time, for example:
  - a connection pool in transaction mode (for example PgBouncer), where a session lock does not stay with the run;
  - a SQLite database in a folder where `run` cannot write the lock file. Without `--skip-lock`, `run` stops with `CannotWriteFile`.

The database or the operating system ends the lock when the run ends, also when the run stops with an error or the process stops. Thus a lock does not stay after a crash.

With `--verbose`, the output shows the SQL of the first try of the lock on MySQL and PostgreSQL.

## Foreign key checks on PostgreSQL

On PostgreSQL, `--skip-foreign-checks` runs `SET session_replication_role = 'replica'` before each version. After the version, it sets the value of before again. The `SET` needs a superuser. On PostgreSQL 15 and later, a role that is not a superuser can get the privilege:

```sql
GRANT SET ON PARAMETER session_replication_role TO migrations_user;
```

Without the privilege, `run` stops before it changes a table, with the error `The option skip-foreign-checks on PostgreSQL needs a superuser, or on PostgreSQL 15 and later the SET privilege on session_replication_role`. The error also shows the PostgreSQL error.

Source: https://migrations.phalcon.io/6.0/cli/index.mdx
