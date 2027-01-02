---
title: "Migration Files"
description: "The format of the migration files: the columns, the indexes, the foreign keys and the table options."
version: "6.0"
---

> Documentation Index
> Fetch the complete documentation index at: https://migrations.phalcon.io/llms.txt
> Use this file to discover all available pages before exploring further.

# Migration Files

Each version is a directory in the migrations directory. The version directory has one PHP file for each table. The name of the file is the table name, for example `users.php`. The extension is `.php` in small letters.

The name of an incremental version directory is only the full version, for example `1.0.0` or `1.0.0.1`. The package skips these directories:

* A directory with a version and other text in its name, for example the backup `1.0.0-old`, is not a version. The package shows a notice one time in each action:

    ```
    Info: The folder /var/www/shop/db/migrations/1.0.0-old is skipped: the name of a version folder is only its version (for example 1.0.0)
    ```

* A directory with no version in its name, for example `docs`, is not a version. The package shows no notice.

A directory with fewer than three parts in its name, for example `1.1`, stops `run`, `list`, `export` and `generate` before they change the database or write a file. Rename the directory:

```
The name of the version folder '1.1' (in '/var/www/shop/db/migrations') is not a full version. Rename the folder to '1.1.0'.
```

Each file returns an object of an anonymous class, which extends `Phalcon\Migrations\Mvc\Model\Migration`. The `TABLE_NAME` constant of the class has the table name. The methods use `self::TABLE_NAME` in place of the table name. Any table name works, also a name with a space or a quote. PostgreSQL keeps at most the first 63 bytes of a table name, and does not cut a character. A file with a longer name is for the table with the cut name, and two names with the same cut name are one table.

A generated file is similar to this (shortened) example:

```php
<?php

declare(strict_types=1);

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Mvc\Model\Migration;

// The migration of the table in TABLE_NAME
return new class extends Migration {
    public const TABLE_NAME = 'users';

    /**
     * Define the table structure
     *
     * @return void
     * @throws \Exception
     */
    public function morph(): void
    {
        $this->morphTable(self::TABLE_NAME, [
            'columns' => [
                new Column(
                    'id',
                    [
                        'type' => Column::TYPE_INTEGER,
                        'unsigned' => true,
                        'notNull' => true,
                        'autoIncrement' => true,
                        'first' => true
                    ]
                ),
                new Column(
                    'email',
                    [
                        'type' => Column::TYPE_VARCHAR,
                        'notNull' => true,
                        'size' => 255,
                        'comment' => "Login email",
                        'after' => 'id'
                    ]
                ),
                new Column(
                    'created_at',
                    [
                        'type' => Column::TYPE_TIMESTAMP,
                        'default' => "CURRENT_TIMESTAMP",
                        'notNull' => true,
                        'after' => 'email'
                    ]
                ),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], 'PRIMARY KEY'),
                new Index('users_email_uindex', ['email'], 'UNIQUE'),
            ],
            'references' => [],
            'options' => [
                'ENGINE' => 'InnoDB',
                'TABLE_COLLATION' => 'utf8mb4_unicode_ci',
            ],
        ]);
    }

    /**
     * Run the migrations
     *
     * @return void
     */
    public function up(): void
    {
    }

    /**
     * Reverse the migrations
     *
     * @return void
     */
    public function down(): void
    {
    }
};
```

For a table of the migrations that the database does not have, `generate` writes a drop file: a file with only a `morph()`, which calls `$this->dropTable(self::TABLE_NAME)`. See [Drop a table](https://migrations.phalcon.io/6.0/migration-methods#drop-a-table).

To put the generated classes in a namespace, use the `--namespace` option or the `namespace` key, for example `--namespace=App\Migrations`. The file then has a `namespace App\Migrations;` line. Files with a namespace and files with no namespace run together.

A migration file must not declare functions or named classes. The package can load a file more than one time in a run. A file that declares a named class is an old file (see below).

:::info[NOTE]
Since version 4.0.0, migration files use the `Phalcon\Migrations\Db\Column`, `Phalcon\Migrations\Db\Index` and `Phalcon\Migrations\Db\Reference` classes. The `Column::TYPE_*` constants of `Phalcon\Migrations\Db\Column` are strings, for example `Column::TYPE_INTEGER` is `'integer'`. To update files from earlier versions, see [Upgrade from 3.x to 4.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-3x-to-40).
:::

## Old migration files

In version 4.0.1 and earlier, each file has a named class. The class name is the table name in CamelCase, then `Migration_`, then the version stamp, for example `UsersMigration_100`. These files run as before, also next to new files of the same table. `migrate-files` does not change them. To get the new format for a table, run `generate` again. The first `generate` creates a version in the new format, also when no table changed. See [Generate migrations](https://migrations.phalcon.io/6.0/quick-start#generate-migrations).

A PHP process loads an old file one time. If an old file changes while the process runs, for example in a worker or in a test suite that runs the migrations more than one time, the process continues to use the class of the first load. To load the changed file, start a new process. A file in the new format loads again each time that the package uses it.

## Column types

The `type` option of a column takes one of the `Column::TYPE_*` constants of `Phalcon\Migrations\Db\Column`. The table shows the SQL type that each database gets.

| Constant                     | MySQL        | PostgreSQL          | SQLite       |
|------------------------------|--------------|---------------------|--------------|
| `Column::TYPE_BIGINTEGER`    | `BIGINT`     | `BIGINT`            | `INTEGER`    |
| `Column::TYPE_BINARY`        | `BINARY`     | No mapping          | No mapping   |
| `Column::TYPE_BIT`           | `BIT`        | `BIT`               | `INTEGER`    |
| `Column::TYPE_BLOB`          | `BLOB`       | `BYTEA`             | `BLOB`       |
| `Column::TYPE_BOOLEAN`       | `TINYINT(1)` | `BOOLEAN`           | `INTEGER`    |
| `Column::TYPE_CHAR`          | `CHAR`       | `CHARACTER`         | `CHARACTER`  |
| `Column::TYPE_DATE`          | `DATE`       | `DATE`              | `DATE`       |
| `Column::TYPE_DATETIME`      | `DATETIME`   | `TIMESTAMP`         | `DATETIME`   |
| `Column::TYPE_DECIMAL`       | `DECIMAL`    | `NUMERIC`           | `NUMERIC`    |
| `Column::TYPE_DOUBLE`        | `DOUBLE`     | `DOUBLE PRECISION`  | `REAL`       |
| `Column::TYPE_ENUM`          | `ENUM`       | `VARCHAR`           | `TEXT`       |
| `Column::TYPE_FLOAT`         | `FLOAT`      | `FLOAT` or `REAL`   | `REAL`       |
| `Column::TYPE_INTEGER`       | `INT`        | `INTEGER`           | `INTEGER`    |
| `Column::TYPE_JSON`          | `JSON`       | `JSON`              | `TEXT`       |
| `Column::TYPE_JSONB`         | `JSON`       | `JSONB`             | `TEXT`       |
| `Column::TYPE_LONGBLOB`      | `LONGBLOB`   | `BYTEA`             | `BLOB`       |
| `Column::TYPE_LONGTEXT`      | `LONGTEXT`   | `TEXT`              | `TEXT`       |
| `Column::TYPE_MEDIUMBLOB`    | `MEDIUMBLOB` | `BYTEA`             | `BLOB`       |
| `Column::TYPE_MEDIUMINTEGER` | `MEDIUMINT`  | `INTEGER`           | `INTEGER`    |
| `Column::TYPE_MEDIUMTEXT`    | `MEDIUMTEXT` | `TEXT`              | `TEXT`       |
| `Column::TYPE_SET`           | `SET`        | No mapping          | No mapping   |
| `Column::TYPE_SMALLINTEGER`  | `SMALLINT`   | `SMALLINT`          | `INTEGER`    |
| `Column::TYPE_TEXT`          | `TEXT`       | `TEXT`              | `TEXT`       |
| `Column::TYPE_TIME`          | `TIME`       | `TIME`              | `TEXT`       |
| `Column::TYPE_TIMESTAMP`     | `TIMESTAMP`  | `TIMESTAMP`         | `DATETIME`   |
| `Column::TYPE_TIMESTAMPTZ`   | No mapping   | `TIMESTAMPTZ`       | No mapping   |
| `Column::TYPE_TINYBLOB`      | `TINYBLOB`   | `BYTEA`             | `BLOB`       |
| `Column::TYPE_TINYINTEGER`   | `TINYINT`    | `SMALLINT`          | `INTEGER`    |
| `Column::TYPE_TINYTEXT`      | `TINYTEXT`   | `TEXT`              | `TEXT`       |
| `Column::TYPE_UUID`          | No mapping   | `UUID`              | No mapping   |
| `Column::TYPE_VARBINARY`     | `VARBINARY`  | No mapping          | No mapping   |
| `Column::TYPE_VARCHAR`       | `VARCHAR`    | `CHARACTER VARYING` | `TEXT`       |
| `Column::TYPE_YEAR`          | `YEAR`       | No mapping          | No mapping   |

*No mapping* means that the database has no type for the constant. Do not use the constant with that database.

PostgreSQL and SQLite create a `Column::TYPE_ENUM` column as a text column. They do not keep the list of values.

MySQL and MariaDB show `?` for a character of 4 bytes, for example an emoji, in a value of an `ENUM` or a `SET` and in a plain default. When such a text has a `?`, the package reads the real text from a temporary table. This works only when the `charset` of the connection is `utf8mb4` (the default). The user of the package then needs the privilege `CREATE TEMPORARY TABLES`. The server does not keep such a character in the comment of a column: do not use it there.

The `size` option applies to these types:

* MySQL: all the types, except the `BLOB` and `TEXT` types, `BOOLEAN`, `DATE`, `DOUBLE`, `FLOAT`, `JSON` and `YEAR`. For the integer types, the size is only a display width, but `Column::TYPE_TINYINTEGER` with the size 1 is the same column as `Column::TYPE_BOOLEAN`. For `DATETIME`, `TIME` and `TIMESTAMP`, the size is the precision.
* PostgreSQL: only `BIT`, `CHAR`, `DECIMAL`, `ENUM` and `VARCHAR`, `DATETIME`, `TIME`, `TIMESTAMP` and `TIMESTAMPTZ` with the precision as the size, and `FLOAT` with the size 24, which makes a `REAL` column. `FLOAT` with no size or with another size makes a `DOUBLE PRECISION` column. Thus a `run` of a file with `FLOAT` and the size 24 changes a `DOUBLE PRECISION` column to `REAL`: the values keep about 6 significant digits, and a value out of the range of `REAL` stops the `run`.
* SQLite: no type. The package does not write a size for SQLite.

Write the `size` as a number. A text with a number, for example `'20'`, `'020'` or `' 20'`, is the same as the number. A text with two numbers, for example `'10,2'`, is the size and the `scale`, when the column has no `scale`. On MySQL and MariaDB, the `size` of an `ENUM` or a `SET` can be the text of its values, for example `"'x','y'"`, when the column has no `options`: the morph compares these values with the values of the table. When a value in this text has a backslash, each `run` changes the column again: write such values in `options`. MySQL removes the spaces at the end of a value, so a value with such a space, also in `options`, changes the column at each `run`.

## Stored types

Some databases store a type as a different type. When the package reads a table, for example in `generate` and in the morph, it gets the stored type. The package does not show a message for these types. *Same* means that the database stores the type of the file.

| Constant                     | MySQL               | PostgreSQL                  | SQLite                  |
|------------------------------|---------------------|-----------------------------|-------------------------|
| `Column::TYPE_BIGINTEGER`    | Same                | Same                        | `Column::TYPE_INTEGER`  |
| `Column::TYPE_BIT`           | Same                | Same                        | `Column::TYPE_INTEGER`  |
| `Column::TYPE_BOOLEAN`       | Same                | Same                        | `Column::TYPE_INTEGER`  |
| `Column::TYPE_CHAR`          | Same                | Same                        | `Column::TYPE_TEXT`     |
| `Column::TYPE_DATETIME`      | Same                | `Column::TYPE_TIMESTAMP`    | Same                    |
| `Column::TYPE_DOUBLE`        | Same                | Same                        | `Column::TYPE_FLOAT`    |
| `Column::TYPE_ENUM`          | Same                | `Column::TYPE_VARCHAR`      | `Column::TYPE_TEXT`     |
| `Column::TYPE_FLOAT`         | Same                | `Column::TYPE_DOUBLE`       | Same                    |
| `Column::TYPE_JSON`          | Same                | Same                        | `Column::TYPE_TEXT`     |
| `Column::TYPE_JSONB`         | `Column::TYPE_JSON` | Same                        | `Column::TYPE_TEXT`     |
| `Column::TYPE_LONGBLOB`      | Same                | `Column::TYPE_BLOB`         | `Column::TYPE_BLOB`     |
| `Column::TYPE_LONGTEXT`      | Same                | `Column::TYPE_TEXT`         | `Column::TYPE_TEXT`     |
| `Column::TYPE_MEDIUMBLOB`    | Same                | `Column::TYPE_BLOB`         | `Column::TYPE_BLOB`     |
| `Column::TYPE_MEDIUMINTEGER` | Same                | `Column::TYPE_INTEGER`      | `Column::TYPE_INTEGER`  |
| `Column::TYPE_MEDIUMTEXT`    | Same                | `Column::TYPE_TEXT`         | `Column::TYPE_TEXT`     |
| `Column::TYPE_SMALLINTEGER`  | Same                | Same                        | `Column::TYPE_INTEGER`  |
| `Column::TYPE_TIME`          | Same                | Same                        | `Column::TYPE_TEXT`     |
| `Column::TYPE_TIMESTAMP`     | Same                | Same                        | `Column::TYPE_DATETIME` |
| `Column::TYPE_TINYBLOB`      | Same                | `Column::TYPE_BLOB`         | `Column::TYPE_BLOB`     |
| `Column::TYPE_TINYINTEGER`   | Same                | `Column::TYPE_SMALLINTEGER` | `Column::TYPE_INTEGER`  |
| `Column::TYPE_TINYTEXT`      | Same                | `Column::TYPE_TEXT`         | `Column::TYPE_TEXT`     |
| `Column::TYPE_VARCHAR`       | Same                | Same                        | `Column::TYPE_TEXT`     |

On PostgreSQL, `Column::TYPE_FLOAT` with `'size' => 24` is a `REAL` column, and the database stores the same type and size.

`generate` writes the stored type in the file. In a file that you write, also use the stored type. If the file has a constant that the database stores as a different type, the morph compares the stored types: the first run makes the column with the stored type, and the next runs find no change of the type.

For example, the first run makes a `Column::TYPE_TINYINTEGER` column `priority` of the PostgreSQL table `invoices` as a `SMALLINT` column. The next runs send no statement for this column.

On PostgreSQL, a file with `Column::TYPE_TIMESTAMP` or `Column::TYPE_DATETIME` does not remove the time zone of a live `TIMESTAMPTZ` column: `generate` of an earlier version wrote `Column::TYPE_TIMESTAMP` for such a column. The morph changes the other attributes of the column, for example its precision, and the column stays `TIMESTAMPTZ`. To remove the time zone, use SQL. A file with `Column::TYPE_TIMESTAMPTZ` changes a live `TIMESTAMP` column to `TIMESTAMPTZ`: PostgreSQL reads the values in the time zone of the session.

The name of a type has no letter case: `'type' => 'VARCHAR'` is the same as `Column::TYPE_VARCHAR`, in the compare and in the SQL. Only `'BLOB'`, `'FLOAT'` and `'TEXT'` with a `size` are different: their SQL has the size, but the SQL of the constant has no size. For example, MySQL makes a `DOUBLE` column from `'type' => 'FLOAT', 'size' => 53`. For these types, write the constant of the column that you want, for example `Column::TYPE_DOUBLE`.

The type can also be a text that is not the name of a constant, for example `'type' => 'geometry'`. When this text has quotes, for example `"ENUM('A','b')"`, it is in the SQL as it is in the file. The package does not know such a type, so on MySQL and PostgreSQL each `run` can change the column again. On PostgreSQL, a type with a `CHECK` or a `DEFAULT` in its text stops the second `run`. On MySQL, for an `ENUM` or a `SET`, write the constant and `options`.

On SQLite, the morph compares a `Column::TYPE_VARCHAR` column of the file as `Column::TYPE_TEXT` with no size. Thus a file from MySQL or PostgreSQL, or a file that you wrote, finds no change for this type, and a rename of the column works. See [Renamed columns](#renamed-columns).

On SQLite, a column can have a declared type that is not in the table above, or no type. The package reads such a column as the constant of its affinity, with the rules of SQLite in this order: a name with `INT` is `Column::TYPE_INTEGER`; a name with `CHAR`, `CLOB` or `TEXT` is `Column::TYPE_TEXT`; a name with `BLOB`, or no type, is `Column::TYPE_BLOB`; a name with `REAL`, `FLOA` or `DOUB` is `Column::TYPE_FLOAT`; another name is `Column::TYPE_DECIMAL`. For example, `generate` writes `Column::TYPE_INTEGER` for an `INT8` column, and a `run` makes an `INTEGER` column, which stores the values in the same way.

## Column options

The second argument of `new Column()` is an array of options:

| Option              | Type     | Default                | Description                                                                                                                                                     |
|---------------------|----------|------------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `type`              | `string` | `Column::TYPE_VARCHAR` | Type of the column. See [Column types](#column-types)                                                                                                           |
| `size`              | `int`    | None                   | Size of the column, for example `255` for `VARCHAR(255)`. See [Column types](#column-types)                                                                     |
| `scale`             | `int`    | None                   | Number of digits after the decimal point. Use it with `size`, for example `'size' => 10, 'scale' => 2` for `DECIMAL(10,2)`. No `scale` is the same as `0`       |
| `unsigned`          | `bool`   | `false`                | `true` - `UNSIGNED` (MySQL only)                                                                                                                                |
| `notNull`           | `bool`   | `true`                 | `true` - `NOT NULL`. `false` - the column accepts `NULL`                                                                                                        |
| `default`           | `mixed`  | None                   | Default value. `null` gives `DEFAULT NULL`. `CURRENT_TIMESTAMP` (also with `()` or `(6)`), `NOW()` and the MySQL names below have no quotes. The rest is a text |
| `defaultExpression` | `bool`   | `false`                | `true` - the `default` is an expression. PostgreSQL writes it with no quotes, MySQL and SQLite in parentheses                                                   |
| `onUpdate`          | `string` | None                   | `CURRENT_TIMESTAMP` gives `ON UPDATE CURRENT_TIMESTAMP` (MySQL only)                                                                                            |
| `generated`         | `string` | None                   | The expression of a generated column: `GENERATED ALWAYS AS (expression)`. The database calculates the value (MySQL, MariaDB, PostgreSQL and SQLite)             |
| `stored`            | `bool`   | `false`                | `true` - `STORED`: the database keeps the value. `false` - `VIRTUAL`: it calculates the value at each read. Use it with `generated`                             |
| `autoIncrement`     | `bool`   | `false`                | MySQL: `AUTO_INCREMENT`. PostgreSQL: `SMALLSERIAL`, `SERIAL` or `BIGSERIAL` by the type. SQLite: `INTEGER PRIMARY KEY AUTOINCREMENT`, with `primary`            |
| `primary`           | `bool`   | `false`                | The column is part of the primary key. When the morph creates the table and the `indexes` have no primary key, the primary key has the columns with this option |
| `first`             | `bool`   | `false`                | `true` - the morph adds the column as the first column of the table (MySQL only)                                                                                |
| `after`             | `string` | None                   | The morph adds the column after this column (MySQL only)                                                                                                        |
| `comment`           | `string` | `''`                   | Comment of the column (MySQL and PostgreSQL)                                                                                                                    |
| `options`           | `array`  | None                   | Values of a `Column::TYPE_ENUM` or `Column::TYPE_SET` column (MySQL only)                                                                                       |

:::warning[WARNING]
The default of `notNull` is `true`. A column with no `notNull` option is `NOT NULL`. To accept `NULL`, set `'notNull' => false`.
:::

For a `generated` column, the SQL of the package has no `default`, `onUpdate` or `autoIncrement`. In a file that you write, do not use these options with `generated`. MariaDB does not accept `NOT NULL` on a generated column (error 1064): on MariaDB, set `'notNull' => false`. A file that `generate` wrote has the correct options. MySQL and MariaDB cannot change a column to or from a `VIRTUAL` column: the run stops before it changes the column. Drop the column, then run again. They can change a plain column to a `STORED` column, but the run stops when the column has data (see [A morph that drops data](#a-morph-that-drops-data)). SQLite cannot add a `STORED` column to a table with rows: the run stops ("cannot add a STORED column"). When the morph renames a column, SQLite writes the new name in quotes in each expression that uses the column, for example `"a2" * 2`: the next `generate` writes the expression in this form. On PostgreSQL, a `STORED` column needs PostgreSQL 12 or later, a `VIRTUAL` column PostgreSQL 18, a change of the expression PostgreSQL 17, and a change of a `STORED` column to a plain column PostgreSQL 13. On an earlier version, the run stops with the error of the server. PostgreSQL cannot change the type of a column that a generated column uses (error 0A000). It also cannot change a plain column to a generated column, a `VIRTUAL` column to a plain column, or a `STORED` column to `VIRTUAL` or back: the run stops before it changes the column. Drop the column, then run again.

The morph adds the new columns of a table in the order of the file. Put a new generated column after the new columns that it uses. If not, the run stops (MySQL error 1054, PostgreSQL error 42703, SQLite "no such column").

The morph compares the `default` of each column with the default of the live column. It compares a numeric default by its value, so `'default' => '0'` and the default `0` of the table are the same. A PHP boolean is a number: `true` is `1` and `false` is `0`. Use it only for a `BOOLEAN`, a `BIT` or a number column. On a `BOOLEAN` column, the texts `'true'` and `'false'` are the same as the PHP boolean, on each server. On PostgreSQL, `1` is `true` and `0` is `false` there. A boolean of a `BOOLEAN` column is a value, also with `defaultExpression`. Do not use `1` or `0` with `defaultExpression` there: PostgreSQL refuses a number as the expression of a `BOOLEAN` column. If the file has no `default` for a column, the morph removes the default of the live column (MySQL and PostgreSQL). SQLite ignores a change of a column. See [Supported databases](https://migrations.phalcon.io/6.0/introduction#supported-databases).

On MySQL, a name of the time function, for example `CURRENT_TIMESTAMP` or `NOW()`, is the function only on a `TIMESTAMP` or `DATETIME` column. On another column, it is a text. MySQL shows the function as `CURRENT_TIMESTAMP` and MariaDB as `current_timestamp()`. Both servers store each name of the function in this form, also `NOW()`, `LOCALTIME`, `LOCALTIMESTAMP` and the precision 0. On such a column, the morph compares these forms as the same, in `default` and in `onUpdate`, in any case and with the same precision, for example `NOW(6)` and `current_timestamp(6)`. `generate` writes `CURRENT_TIMESTAMP`, also on MariaDB. The package writes each of these names in `default` with no quotes. Write `NOW` with its parentheses: with no parentheses, it is a text in quotes. Write the precision of the column, and the same `size`. MariaDB keeps a smaller precision (of 1 or more): on MySQL, which refuses it in the plain function, the package writes the expression, for example `DEFAULT (now(2))` for `CURRENT_TIMESTAMP(2)` on a `DATETIME(3)` column, and the morph compares the two as the same. For no precision and for a bigger precision, MySQL refuses the default, and MariaDB gives the function the precision of the column, so the file changes the column at each `run`. In an expression default (`defaultExpression`) that is only the function, MySQL shows each name of the function as `now()` and MariaDB as `current_timestamp()`, on each column type: the morph compares these forms as the same, with the same precision (the precision 0 is no precision), and `generate` writes `now()` or `now(n)`, also on MariaDB. Write the function with no spaces and no outer parentheses, for example `now(3)`: the morph compares another text as another expression. On MariaDB, such an expression on a `TIMESTAMP` or `DATETIME` column is the plain function, with the precision of the column for no precision and for a bigger precision. Thus a MySQL file with `now()` and `defaultExpression` changes no column on MariaDB. On MySQL, `DEFAULT (now())` and `DEFAULT CURRENT_TIMESTAMP` stay two different defaults: a MariaDB file with `CURRENT_TIMESTAMP` changes such a MySQL column one time. A larger expression with the function, for example `now() + interval 1 day`, is not part of this rule: a file of one server can change it at each `run` on the other server. On PostgreSQL, the morph compares the time function in the form that the server shows, on each column type: `NOW()` in any case is `now()`, `CURRENT_TIMESTAMP` in any case, with or without `()`, is `CURRENT_TIMESTAMP`, and `current_timestamp(n)` is `CURRENT_TIMESTAMP(n)`. `NOW()` and `CURRENT_TIMESTAMP` stay two different defaults. The morph compares a literal default of a `TIMESTAMPTZ` column by its moment, when the text has the date, the time with seconds, and an offset: `2026-01-02 07:00:00-05` and `2026-01-02 12:00:00+00` are the same, and `generate` writes the moment in UTC. It compares another text as it is, for example `2026-01-02 12:00:00`, `2026-01-02T12:00:00Z`, or a year with five digits or before 0001. On MySQL, `generate` writes a literal default of a `TIMESTAMP` column with no offset, as MySQL shows it. The time zone of the session that makes the table gives its moment: use for the `run` the time zone of the session that made the table. On MariaDB, `generate` writes such a default in UTC with the offset `+00:00`, for example `2026-01-02 12:00:00+00:00`, and a `run` gives the same moment in each time zone. MariaDB refuses a default that the time zone of the session cannot show as one moment (the second of the two same hours at the end of the summer time): set the time zone of the server to `+00:00` for such a `run`. You can write this form in a file for MySQL too. PostgreSQL ignores the offset in the default of a `TIMESTAMP` column, and SQLite keeps it in the text. Write a text default as a plain default, not as `'x'::text` with `defaultExpression`: the morph does not compare that cast as the plain text. The exception is a text with the name of the time function: PostgreSQL and SQLite can have the function on each column, so such a text is a literal with `defaultExpression`, for example `'default' => "'CURRENT_TIMESTAMP'::text"` (PostgreSQL) or `"'CURRENT_TIMESTAMP'"` (SQLite). On PostgreSQL, write the literal with its cast, as the server shows it: with no cast, each `run` changes the column again.

On MySQL and MariaDB, write the default of a `Column::TYPE_BIT` column as a bit literal, for example `'default' => "b'101'"`. The package writes the bit literal with no quotes. The morph compares a bit literal in the form that MySQL shows, with a small `b` and with no zeros at the start, so `B'0101'` and `b'101'` are the same. A number of 0 or more is also a correct default, for example `'default' => 5` or `'5'`: the package writes it with no quotes, and the morph compares it as the bit literal of its value, so `5` and `b'101'` are the same. `true` is `1` and `false` is `0`. Use decimal digits only: a text with a sign, a space, a decimal point or `0x`, for example `'-1'`, `'5.0'` or `'0x05'`, is a text in quotes in the SQL: MySQL uses the codes of its characters as the bits, or stops with 1067 when they do not fit.

On PostgreSQL, a column with a sequence default (`nextval(...)`) reads as `autoIncrement`, with no `default`. When the morph creates the table or adds the column, an `autoIncrement` column is `SMALLSERIAL` (`Column::TYPE_TINYINTEGER` or `Column::TYPE_SMALLINTEGER`), `SERIAL` (`Column::TYPE_MEDIUMINTEGER` or `Column::TYPE_INTEGER`) or `BIGSERIAL` (`Column::TYPE_BIGINTEGER`): it gets a sequence of its own, also when the column of the original table uses a sequence of another table or a shared sequence. When the morph creates the table, an `autoIncrement` key of another type is `SERIAL`. The morph ignores the `default` of such a column. A serial column that is not the key keeps `'notNull' => false`. When the table is there already and an integer column has no sequence, the morph adds one, with the name `<table>_<column>_seq` (cut to 63 bytes, and with a number when the name is taken). The next row gets the number after the highest value of the column. A partition gets no sequence of its own. When the morph changes the integer type of the column, the sequence that the column owns gets the new type. An identity column (`GENERATED ALWAYS AS IDENTITY` or `GENERATED BY DEFAULT AS IDENTITY`) also reads as `autoIncrement`, with no `default`. When the morph creates the table, the column is a serial column, not an identity column: it accepts a value in an insert, also for `GENERATED ALWAYS`, and it starts at 1: the options of the identity (for example `START WITH`) are not kept. A `run` of the file keeps a live identity column.

```php
<?php

declare(strict_types=1);

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Mvc\Model\Migration;

return new class extends Migration {
    public const TABLE_NAME = 'invoices';

    public function morph(): void
    {
        $this->morphTable(self::TABLE_NAME, [
            'columns' => [
                new Column('id', [
                    'type'          => Column::TYPE_INTEGER,
                    'unsigned'      => true,
                    'autoIncrement' => true,
                    'first'         => true,
                ]),
                new Column('total', [
                    'type'    => Column::TYPE_DECIMAL,
                    'size'    => 10,
                    'scale'   => 2,
                    'default' => '0.00',
                    'after'   => 'id',
                ]),
                new Column('status', [
                    'type'    => Column::TYPE_ENUM,
                    'options' => ['draft', 'sent', 'paid'],
                    'default' => 'draft',
                    'after'   => 'total',
                ]),
                new Column('paid_at', [
                    'type'    => Column::TYPE_DATETIME,
                    'notNull' => false,
                    'after'   => 'status',
                ]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], 'PRIMARY KEY'),
            ],
        ]);
    }
};
```

On MySQL, `export` shows this SQL for the file:

```sql
CREATE TABLE `invoices` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `total` DECIMAL(10,2) NOT NULL DEFAULT '0.00',
    `status` ENUM('draft', 'sent', 'paid') NOT NULL DEFAULT 'draft',
    `paid_at` DATETIME NULL,
    PRIMARY KEY (`id`)
);
```

## Columns

These rules apply to the column definitions of a generated file:

| Column                              | Rule                                                                                                                                                                                                                                                |
|-------------------------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Integer                             | On MySQL 8.0.19 and later, `generate` writes no `size`. On MariaDB, the `size` is the display width, for example `11`. The size of an integer is only a display width. The morph does not compare it                                                |
| `Column::TYPE_BOOLEAN`              | No `size`                                                                                                                                                                                                                                           |
| JSON and JSONB                      | No `size`                                                                                                                                                                                                                                           |
| `Column::TYPE_TIMESTAMPTZ`          | PostgreSQL `TIMESTAMPTZ` (`timestamp with time zone`). The `size` is the precision, as for `Column::TYPE_TIMESTAMP`. MySQL and SQLite have no mapping for this type                                                                                 |
| `Column::TYPE_UUID`                 | PostgreSQL `UUID`. No `size`. MySQL and SQLite have no mapping for this type                                                                                                                                                                        |
| `Column::TYPE_BINARY`               | MySQL `BINARY`, with the `size`. With no `size`, MySQL makes `BINARY(1)`. PostgreSQL and SQLite have no mapping for this type                                                                                                                       |
| `Column::TYPE_VARBINARY`            | MySQL `VARBINARY`, with the `size`. PostgreSQL and SQLite have no mapping for this type                                                                                                                                                             |
| `Column::TYPE_YEAR`                 | MySQL `YEAR`. No `size`: MySQL 8.0.19 and later make `YEAR(4)` as `YEAR`. PostgreSQL and SQLite have no mapping for this type                                                                                                                       |
| `Column::TYPE_SET`                  | MySQL `SET`. The values are in `'options' => [...]`, as for `Column::TYPE_ENUM`                                                                                                                                                                     |
| A type with no constant             | `generate` stops with `Db\UnknownColumnTypeException` and removes its version folder. The message has the table, the column and the type, for example `text[]`. See [the upgrade guide](https://migrations.phalcon.io/6.0/upgrade). SQLite gives each type its affinity          |
| A PostgreSQL domain                 | `generate` stops with `Db\UnknownColumnTypeException` for a PostgreSQL column of a domain, as for a type with no constant. The message has the domain, for example `public.price`. See [the upgrade guide](https://migrations.phalcon.io/6.0/upgrade)                            |
| `'comment'`                         | Part of the column. The morph applies a change of only the comment. If the file has no comment for a column, the morph clears the comment of the live column. PostgreSQL writes the comment with `COMMENT ON COLUMN`. SQLite has no column comments |
| `'default' => "CURRENT_TIMESTAMP"`  | `generate` writes a `CURRENT_TIMESTAMP` default, also with a precision, for example `CURRENT_TIMESTAMP(6)` (MySQL and PostgreSQL). An expression with `CURRENT_TIMESTAMP` in it has `defaultExpression`. MySQL shows the function as `now()`        |
| `'onUpdate' => "CURRENT_TIMESTAMP"` | MySQL `ON UPDATE CURRENT_TIMESTAMP`, also with a precision, for example `ON UPDATE CURRENT_TIMESTAMP(6)`. The morph compares it                                                                                                                     |
| `'defaultExpression' => true`       | The `default` is an expression, for example `gen_random_uuid()`. The SQL has it with no quotes on PostgreSQL, and in parentheses on MySQL and SQLite. `generate` sets it. The morph does not compare it                                             |
| `'generated'`, `'stored'`           | A generated column, with the expression as the database shows it. `'stored' => true` for `STORED`. The morph compares both. A change to or from `VIRTUAL` stops the run (MySQL, MariaDB, PostgreSQL). SQLite ignores a change                       |
| `'primary' => true`                 | Written on the primary key columns on PostgreSQL and SQLite                                                                                                                                                                                         |
| `'autoIncrement' => true`           | On SQLite, written for an `AUTOINCREMENT` column                                                                                                                                                                                                    |

The morph compares the text of an expression default and of the expression of a generated column. The database can keep an expression in another form: for example, MySQL keeps `FLOOR(RAND() * 10)` as `floor((rand() * 10))` and `a * 2` as ``(`a` * 2)``, and PostgreSQL keeps `now()::date` as `(now())::date`. Write an expression as `generate` writes it. If not, each run sends a change of the column. On PostgreSQL, `generate` writes a literal moment with the cast `::timestamp with time zone` in UTC, for example `'2026-01-02 12:00:00+00'::timestamp with time zone`, and the morph finds the same moment with another offset to be the same text.

On PostgreSQL, a date or time default in the file can have another form than PostgreSQL shows, for example `2026-01-02` for a `TIMESTAMP` column or `12:00` for a `TIME` column. When the two texts are different, the morph asks the server for its form of the default in the file, so the same value gives no change. The text `now` is another moment at each run, so each run sets the default again. PostgreSQL ignores the offset in the default of a `TIMESTAMP` column. A `Column::TYPE_TIMESTAMPTZ` default with no offset is a moment in the time zone of the session: write the offset. A default can be a literal of another date or time type than the column, for example `'2026-01-02'::date` for a `TIMESTAMPTZ` column: the time zone of the session of each insert then gives the moment. `generate` writes such a default with its cast and with `defaultExpression`.

On PostgreSQL, the default of an integer column can be a number that is not an integer, for example `5.6`. PostgreSQL rounds it at each insert, by the rule of its type: `2.5` gives 3, and `'2.5'::double precision` gives 2. `generate` writes such a default as PostgreSQL shows it, with `defaultExpression`. Write it in this form: with no `defaultExpression`, the SQL has quotes, and PostgreSQL refuses `'5.6'` for an integer column.

On MySQL and MariaDB, a date or time default in the file can have another form than the server shows, for example `2026-01-02` for a `DATETIME` column, `12:00` for a `TIME` column or `26` for a `YEAR` column. When the two texts are different, the morph asks the server for its form of the default in the file, so the same value gives no change. MySQL 8.0.19 and later change a default with an offset, for example `2026-01-02 12:00:00+02:00`, to the time zone of the session of the `run`. Write such a default with no offset: with the offset, each run sends a change of the column. MariaDB refuses such a default. The offset `+00:00` of a `TIMESTAMP` default that `generate` writes on MariaDB is correct on both servers: it gives no change.

On MySQL, `generate` writes the default of a `BINARY` or `VARBINARY` column as a hex literal, for example `'default' => "0x7879"` for `'xy'` and `'default' => "0x00FF"` for `0x00FF`. The SQL has it with no quotes. Write such a default in this form. If not, each run sends a change of the column. The letter case of the hex digits has no effect: the morph compares `"0xab"` and `"0xAB"` as the same. `information_schema` shows such a default only up to its first byte `0x00`, so the package reads it from `SHOW CREATE TABLE`. On MariaDB, the read of such a default does not change. A `BINARY` default has no bytes `0x00` at its end: `BINARY` adds them. A `BINARY` default with only bytes `0x00` is `''`. A file of an earlier version can have such a default cut at its first byte `0x00`, for example `"0x61"` for `0x6100FF`, or `"0x"`. A run of such a file stops with `BinaryDefaultCut` before it changes the table: run `generate` again for the table, or write the full default. The default `"0x"` also stops a run that makes the table or adds the column. A cut such as `"0x61"` does not stop such a run: it can be a real default.

On MariaDB, a `JSON` column is a `LONGTEXT` column with the column check `json_valid()` of the column. `generate` writes `Column::TYPE_JSON` with no size for such a column, also for a `LONGTEXT` column that you made with such a check: a run of the file makes a `JSON` column, with the collation `utf8mb4_bin`. A check of the table does not change the type. MariaDB adds no check `json_valid()` to a `JSON` column with a check of your own, for example `JSON CHECK (length(j) > 2)`: such a column stays `Column::TYPE_LONGTEXT`. A file of an earlier version has `Column::TYPE_LONGTEXT` for a column with the check `json_valid()`: a run or a rollback of such a file stops with `JsonColumnAsLongtext` before it changes the table, because the change to `LONGTEXT` removes the check. Run `generate` again for the table, or write `Column::TYPE_JSON` in the file. Before a rollback to a version with such a file, write `Column::TYPE_JSON` in the file of that version. To change such a column to `LONGTEXT`, use SQL (see [Custom SQL](https://migrations.phalcon.io/6.0/migration-methods#custom-sql)). The read uses the column `LEVEL` of `information_schema.CHECK_CONSTRAINTS`: on a MariaDB version with no such column, `generate` writes `Column::TYPE_LONGTEXT`.

On PostgreSQL, a change of the base type of a column, for example from `Column::TYPE_VARCHAR` to `Column::TYPE_INTEGER`, writes `ALTER COLUMN ... TYPE <type> USING <column>::<type>`. A value that PostgreSQL cannot cast, for example the text `abc` to `INTEGER`, stops the run. The cast has no size, so a value that is too long also stops the run, and is not cut. A cast that PostgreSQL does only on request works: for example, `INTEGER` to `BOOLEAN` gives `false` for 0 and `true` for each other value. The same statement removes the live default, and the morph then sets the default of the file. With `skip-transaction`, a stop after this statement leaves the column with no default: the next run sets it. A change of only the size, a generated column, and a type name that is not a type of the package (for example `'varchar(3)'`) have no `USING`. PostgreSQL has no cast from `INTEGER` to `BIT VARYING`, so `INTEGER` to `BIT` still stops: write this change with SQL (see [Custom SQL](https://migrations.phalcon.io/6.0/migration-methods#custom-sql)).

## Renamed columns

The morph renames a column of the table when the file has a column with a new name at the place of that column, and the two columns have the same stored type. The place is the column before it, or the column after it. The data of the column stays. MySQL, PostgreSQL and SQLite (3.25.0 and later) rename the column.

In the same version, you can change the other attributes of the column, for example its default, `notNull`, its size or its comment. MySQL and PostgreSQL rename the column and change it. SQLite renames the column, but it does not change the other attributes. See [Supported databases](https://migrations.phalcon.io/6.0/introduction#supported-databases).

```php
<?php

use Phalcon\Migrations\Db\Column;

// Version 1.0.0
$email = new Column('email', [
    'type'    => Column::TYPE_VARCHAR,
    'size'    => 255,
    'notNull' => true,
    'after'   => 'id',
]);

// Version 1.0.1: a new name and a default, with the same type.
// The morph renames email to login and sets the default.
$login = new Column('login', [
    'type'    => Column::TYPE_VARCHAR,
    'size'    => 255,
    'notNull' => true,
    'default' => 'guest',
    'after'   => 'id',
]);
```

The morph compares the stored types. A file that `generate` wrote has the stored types. In a file that you write, also use the stored type. See [Stored types](#stored-types).

A column of the table that the file has by name keeps its name. For example, the file adds the column `nickname` before the column `login`. The morph adds `nickname`, and `login` keeps its name and its data.

The morph does not find a rename in these cases:

* The stored type of the column changes in the same version.
* The names of the column before it and of the column after it are not in the table, for example for two renamed columns side by side at the end of the table.
* Two new columns of the file are at the place of one column of the table, for example when the file adds the column `nickname` and renames `name` to `full_name` next to it.

For two renamed columns side by side, rename one column in one version, and the other column in the next version.

To rename a column, rename it in your development database (`ALTER TABLE ... RENAME COLUMN`), then run `generate`.

### A morph that drops data

The morph stops before it changes the table in these cases. A column has data when a row has a value in it that is not `NULL`.

* The morph drops a column that has data and adds a column to the same table. The morph cannot tell a rename from a new column, and the drop deletes the data. A generated column does not count: it has no data of its own.
* The morph renames a column by its place and drops a column with data next to it. The morph cannot tell which of the two columns is the rename. For example, the table has the columns `first`, `middle`, `last` and `email`, and the file has `first`, `surname` and `email`. Here, a generated column with values counts.
* On MySQL and MariaDB, the morph changes a plain column that has data to a `STORED` generated column, with the same name or with a rename. The database writes the result of the expression over the data. To replace the column, drop it in one version and add the generated column in the next version.

The error names the columns. For example, the file renames `qty` to `quantity` and changes its type from `Column::TYPE_INTEGER` to `Column::TYPE_DECIMAL`:

```
The morph of the table 'orders' drops the column 'qty', which has data, and adds the column 'quantity'. The morph cannot tell a rename from a new column. To rename a column, keep its type and its place (see "Renamed columns"). To replace a column, drop it in one version and add the new column in the next version.
```

For the columns `middle` and `last` of the example above:

```
The morph of the table 'people' renames the column 'middle' to 'surname' and drops the column 'last' next to it, which has data. The morph cannot tell which of the two columns is the rename. Drop the column in one version, and do the rename in the next version.
```

Do one of these:

* To rename a column, keep its type and its place. Change the type in the next version.
* To replace a column, drop it in one version. Add the new column in the next version.
* To rename a column and drop a column next to it, drop the column in one version. Do the rename in the next version.

These do not stop the morph: an add with no drop, a drop with no add and no rename next to it, and a drop of a column with only `NULL` values.

The morph adds the new columns before it drops a column. On MySQL, when the database refuses the drop of a generated column, for example because another generated column uses it, the new columns stay in the table.

On SQLite and PostgreSQL, a new `NOT NULL` column with no default stops the run when the table has rows.

## UUID primary keys

The package does not make UUID values. Use one of these two methods for a UUID primary key.

**A default of the database.** On PostgreSQL, use `DEFAULT gen_random_uuid()`, or `uuid_generate_v4()` with the `uuid-ossp` extension. `generate` writes the column like this:

```php
<?php

use Phalcon\Migrations\Db\Column;

new Column(
    'id',
    [
        'type' => Column::TYPE_UUID,
        'default' => "gen_random_uuid()",
        'defaultExpression' => true,
        'primary' => true,
        'notNull' => true,
        'first' => true
    ]
);
```

**A value from the application.** Use [Phalcon\Encryption\Security\Uuid](https://docs.phalcon.io/latest/encryption-security#uuid). Set the value before the insert, for example in the `beforeValidationOnCreate()` method of the model. The column then needs no default. This works on MySQL, PostgreSQL and SQLite. `v7()` gives time-ordered values, which are better for indexes than the random values of `v4()`.

```php
<?php

use Phalcon\Encryption\Security\Uuid;
use Phalcon\Mvc\Model;

class Invoices extends Model
{
    public string $id;

    public function beforeValidationOnCreate(): void
    {
        $this->id = (string) (new Uuid())->v7();
    }
}
```

## Index definition

`new Index($name, $columns, $type)` defines an index in the `indexes` key of the definition. The `$type` argument gives the kind of index:

| Type                           | Index                                                               |
|--------------------------------|---------------------------------------------------------------------|
| `'PRIMARY KEY'` or `'PRIMARY'` | Primary key. An index with the name `PRIMARY` is also a primary key |
| `'UNIQUE'`                     | Unique index                                                        |
| `''`                           | Index. This is the default. Other values also give an index         |

```php
<?php

use Phalcon\Migrations\Db\Index;

$indexes = [
    new Index('PRIMARY', ['id'], 'PRIMARY KEY'),
    new Index('invoices_number_uindex', ['number'], 'UNIQUE'),
    new Index('invoices_customer_status_index', ['customer_id', 'status'], ''),
];
```

Each column name of an index must be a column of the table: a column in the `columns` key, or, with no `columns` key, a column of the table in the database. Else the morph of the file stops with `IndexColumnNotInTable` before it changes the table, in a `run` and in a rollback. The names compare as the database compares them: MySQL in any case, SQLite in any case of an ASCII letter only, and PostgreSQL exactly.

On SQLite, a direct call of `$this->getConnection()->addIndex()` or `$this->getConnection()->createTable()`, for example in `up()`, also stops with `IndexColumnNotInTable` for such a column. MySQL and PostgreSQL stop such a call with an error of the database.

A part of an index can be an expression: `new IndexExpression($text)`. An index can have column names and expressions:

```php
<?php

use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;

$indexes = [
    new Index('users_email_lower', [new IndexExpression('lower(`email`)')], 'UNIQUE'),
    new Index('orders_tenant_day', ['tenant_id', new IndexExpression('cast(`created_at` as date)')], ''),
];
```

The text is the SQL of the expression for the database of the file. The package writes each expression as `(text)`. `generate` writes the text that the database gives, for example ``lower(`email`)`` on MySQL and `lower(email::text)` on PostgreSQL. The morph compares the texts. On PostgreSQL, `generate` writes a literal moment with the cast `::timestamp with time zone` in UTC, for example `'2026-01-02 12:00:00+00'::timestamp with time zone`, and the morph finds the same moment with another offset to be the same text. When the database gives another text than the file, the morph makes the index again at each run, and prints this message:

```
The index <name> of the table <table>: the database gives the expression '<server text>' for '<file text>'. Write the text of the database in the migration file, else each run makes the index again.
```

The database can make an expression a part on a column, for example PostgreSQL for the text `email`. Then the morph prints this message:

```
The index <name> of the table <table>: the database makes the expression '<file text>' a part on the column '<column>'. Write the column name in the migration file, else each run makes the index again.
```

On SQLite, the text of an expression keeps its `ASC` or `DESC`, for example `lower(email) DESC`. SQLite refuses such a text in parentheses: the morph fails with a syntax error on a new database. Remove `ASC` or `DESC` from the text in the migration file.

On MySQL, a column part of an index can have a prefix length: the index has only the first characters of the column (the first bytes of a binary column), for example `KEY k (v(4))`. An index on a `TEXT` or `BLOB` column must have a prefix length. The fourth argument of `Index` gives the prefix length of each such column, by the column name:

```php
<?php

use Phalcon\Migrations\Db\Index;

$indexes = [
    new Index('users_name_prefix', ['name'], '', ['name' => 4]),
    new Index('posts_body_title', ['body', 'title'], 'UNIQUE', ['body' => 100]),
];
```

`generate` writes the prefix lengths that MySQL gives. The morph compares them: a new prefix length, or a prefix length that the file does not have, makes the index again. A prefix length is an integer above 0, for a column of the index. Else the morph of the file stops with `IndexPrefixNotValid`. MySQL makes a full index for a prefix length that is the length of the column, for example `10` on a `VARCHAR(10)` column: write no prefix length for such a column, else each run makes the index again. PostgreSQL and SQLite have no prefix length: the morph of such an index stops with `IndexPrefixNotSupported` before the SQL.

On PostgreSQL and SQLite, an index can have a condition (a partial index): the index has only the rows for which the condition is true. Thus a `UNIQUE` index is a rule for these rows only. The argument `where` of `Index` gives the condition, the SQL after the `WHERE`:

```php
<?php

use Phalcon\Migrations\Db\Index;

$indexes = [
    new Index('subs_one_active', ['user_id'], 'UNIQUE', where: 'state = 1'),
    new Index('subs_note', ['note'], where: 'note IS NOT NULL'),
];
```

`generate` writes the text that the database gives. The morph compares the texts: another condition, or a condition that the file does not have, makes the index again. SQLite keeps the text of the file. PostgreSQL can give another text than the file. Then the morph makes the index again at each run, and prints this message:

```
The index <name> of the table <table>: the database gives the condition '<server text>' for '<file text>'. Write the text of the database in the migration file, else each run makes the index again.
```

A primary key cannot have a condition: such a file stops with `IndexWhereNotValid`. MySQL has no partial indexes: the add of such an index stops with the message of `IndexWhereNotSupported`, before its SQL.

On PostgreSQL, an index can have columns that are not a part of its key (`INCLUDE`). The rule of a `UNIQUE` index or of a primary key is for the key columns only. From PostgreSQL 15, a `UNIQUE` index can also refuse two rows with `NULL` (`NULLS NOT DISTINCT`). The arguments `include` and `nullsNotDistinct` of `Index` give these parts, also together with `where`:

```php
<?php

use Phalcon\Migrations\Db\Index;

$indexes = [
    new Index('users_pkey', ['id'], 'PRIMARY KEY', include: ['email']),
    new Index('users_note', ['note'], 'UNIQUE', include: ['state'], nullsNotDistinct: true),
];
```

`generate` writes these parts, and the morph compares them: another list of `INCLUDE` columns, or another order, makes the index again. MySQL and SQLite have no such parts: the add of such an index stops with the message of `IndexOptionNotSupported`, before its SQL.

The package does not keep the other parts of an index. On PostgreSQL, these are for example the method (`USING hash`), the operator class, `COLLATE`, `DESC` and `NULLS FIRST`. On SQLite, these are `COLLATE` and `DESC` of a column.

## Foreign key definition

`new Reference($name, $definition)` defines a foreign key in the `references` key of the definition. The `$definition` argument has these keys:

| Key                 | Type     | Description                                                                         |
|---------------------|----------|-------------------------------------------------------------------------------------|
| `referencedTable`   | `string` | Table that the foreign key refers to (required)                                     |
| `columns`           | `array`  | Columns of this table (required)                                                    |
| `referencedColumns` | `array`  | Columns of the referenced table, in the same order as `columns` (required)          |
| `referencedSchema`  | `string` | Schema of the referenced table. Default: none, the database uses its current schema |
| `onDelete`          | `string` | Action on delete, for example `CASCADE`, `SET NULL` or `RESTRICT`                   |
| `onUpdate`          | `string` | Action on update, for example `CASCADE`, `SET NULL` or `RESTRICT`                   |

A foreign key can have more than one column. Put the columns in the same order in `columns` and `referencedColumns`.

`generate` writes a foreign key like this:

```php
<?php

use Phalcon\Migrations\Db\Reference;

$references = [
    new Reference(
        'invoices_customers_fk',
        [
            'referencedSchema' => 'shop',
            'referencedTable' => 'customers',
            'columns' => ['customer_id'],
            'referencedColumns' => ['id'],
            'onUpdate' => 'RESTRICT',
            'onDelete' => 'CASCADE'
        ]
    ),
];
```

When the morph adds this foreign key to the `invoices` table of the MySQL database `shop`, the SQL is:

```sql
ALTER TABLE `shop`.`invoices` ADD CONSTRAINT `invoices_customers_fk` FOREIGN KEY (`customer_id`) REFERENCES `shop`.`customers` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
```

On MySQL, the schema is the database name. If the database has a different name in each environment, use `--skip-ref-schema` (or `skip-ref-schema`) with `generate`. The file then has no `referencedSchema`, and the foreign key refers to the table in the current database.

SQLite creates a foreign key only with the table. See [Supported databases](https://migrations.phalcon.io/6.0/introduction#supported-databases). SQLite does not examine the columns of the referenced table, so `run` examines them for each new table, after all the tables of the version: it stops with `ReferencedColumnNotInTable` when the referenced table does not have such a column, and the changes of the version go back. With no transaction, only the new tables with such a foreign key go (see [The transaction of a version](https://migrations.phalcon.io/6.0/migration-methods#the-transaction-of-a-version)). When the referenced table does not exist, there is no check. MySQL and PostgreSQL stop with an error of the database.

## Indexes and foreign keys

A generated file always has the `indexes` and `references` keys, also when the lists are empty. The morph changes the indexes and the foreign keys only when the file has the key:

* With the key, the morph adds, changes and removes indexes or foreign keys, so that the table matches the file.
* With no key, for example in a file that you wrote, the morph does not change them.

Before the morph drops a column, it drops the foreign keys that use that column.

The morph drops the foreign keys of a table first. On MySQL and PostgreSQL, `run` drops the foreign keys of a version before all the tables of the version, and adds the foreign keys after all the tables of the version, also the foreign keys of a new table (see [Migration Methods](https://migrations.phalcon.io/6.0/migration-methods)). Thus a foreign key can refer to a table or a key that a table with a later name adds in the same version, and a version can drop an index or a column that a foreign key of another table needs, in any order of the table names.

On PostgreSQL, the files do not have the foreign keys that PostgreSQL adds for each partition of a partitioned table, and the morph does not drop them. See [Supported databases](https://migrations.phalcon.io/6.0/introduction#supported-databases).

The morph drops an index with a part on an expression, for example `lower(email)`, or with a condition (a partial index) that the file does not have (see [Index definition](#index-definition)). For each such index, the morph prints one of these messages:

```
The index <name> of the table <table> has a part on an expression and is not in the migration file: the morph drops it
The index <name> of the table <table> has a WHERE condition and is not in the migration file: the morph drops it
```

When the table has a partial index and the file has this index with no condition, the morph makes the index again and prints this message:

```
The index <name> of the table <table> has the condition '<condition>' and the migration file has no condition: the morph makes the index for all the rows
```

The morph drops these indexes, and the indexes on an expression or with a condition that the file changes, before the column changes: MySQL refuses to drop or to rename a column that an index on an expression uses, and SQLite refuses to drop a column that the condition of an index uses.

When the table has an index or a primary key with `INCLUDE` columns or with `NULLS NOT DISTINCT` (PostgreSQL), and the file has this index with no such part, the morph makes the index again and prints one of these messages. The new index can have a weaker rule:

```
The index <name> of the table <table> has INCLUDE columns and the index of the migration file does not: the morph makes the index of the file
The index <name> of the table <table> has NULLS NOT DISTINCT and the index of the migration file does not: the morph makes the index of the file
The index <name> of the table <table> has INCLUDE columns and NULLS NOT DISTINCT and the index of the migration file does not: the morph makes the index of the file
```

## Table options

`generate` writes the `options` of the table, for example `ENGINE`, `TABLE_COLLATION`, `AUTO_INCREMENT` and, if the MySQL table sets it, `ROW_FORMAT`. The options apply only when the morph creates the table. The morph does not change the options of a table that exists.

On MariaDB, the package does not support a system-versioned table (`WITH SYSTEM VERSIONING`): a migration file cannot make it again. `generate` stops with `SystemVersionedTable` for such a table, also for `@` and a prefix, before it writes a file, and removes the version folder that it made. Give `generate` a list of the other tables (`--table=a,b`), and write the migration of such a table with SQL. See [Custom SQL](https://migrations.phalcon.io/6.0/migration-methods#custom-sql).

PostgreSQL accepts a table with no column (`CREATE TABLE t ()`). The package does not support such a table: a migration file cannot make it. `generate` stops with `DatabaseTableHasNoColumns` for such a table, also for `@` and a prefix, before it writes a migration file, and removes the version folder that it made. Give `generate` a list of the other tables (`--table=a,b`), and write the migration of such a table with SQL. See [Custom SQL](https://migrations.phalcon.io/6.0/migration-methods#custom-sql).

On PostgreSQL and MySQL, a user with, for example, only the `DELETE` right on a table sees the table, but not its columns. `generate` then also stops with `DatabaseTableHasNoColumns`. Give the user the `SELECT` right on the table.

On PostgreSQL, MySQL and MariaDB, a user with a right on only some columns of a table does not see the other columns. `generate` then stops with `DatabaseColumnsNotVisible`, before it writes a file. Give the user the `SELECT` right on the table. On MariaDB, give the rights `SELECT` and `REFERENCES` on the database: with only `SELECT`, MariaDB does not show the rules of the foreign keys, and `generate` stops with `DatabaseReferencesNotVisible` for a table with a foreign key.

On PostgreSQL, `generate` writes these options for partitioned tables and partitions:

| Option            | Table               | Value                                                                    |
|-------------------|---------------------|--------------------------------------------------------------------------|
| `PARTITION_BY`    | A partitioned table | The partition key, for example `RANGE (id)`                              |
| `PARTITION_OF`    | A partition         | The name of its partitioned table                                        |
| `PARTITION_BOUND` | A partition         | The bound, for example `FOR VALUES FROM (0) TO (100)` or `DEFAULT`       |

A partition that is also a partitioned table has the three options. The file of a partition of the table `orders` has:

```php
'options' => [
    'PARTITION_OF'    => 'orders',
    'PARTITION_BOUND' => 'FOR VALUES FROM (0) TO (100)',
],
```

When the morph creates a partition, it creates a plain table. After all the tables of the version, `run` attaches the table to its partitioned table, before the foreign keys. Then the partition gets each column default of its partitioned table that it does not have, for example the `nextval()` of a serial key, as with `CREATE TABLE ... PARTITION OF`. See [Migration Methods](https://migrations.phalcon.io/6.0/migration-methods) and [Supported databases](https://migrations.phalcon.io/6.0/introduction#supported-databases).

## Files from version 4.0.1 or earlier

Some migration files from version 4.0.1 or earlier do not have all the data of the table. Generate again the versions that did not run yet in these conditions:

* The table has a PostgreSQL `uuid` column. The old file has `Column::TYPE_VARCHAR` with `'size' => 1`.
* The table has a `CURRENT_TIMESTAMP` default. The old file has no default, so its run removes the default from the live column.
* The table has a MySQL `ON UPDATE CURRENT_TIMESTAMP` column. The old file has no `onUpdate`, so its run removes it from the live column.
* The table has a PostgreSQL default that is an expression, for example `gen_random_uuid()`. The old file has no `defaultExpression`, so a new table gets the default as a text.
* The table is a SQLite table. The old file has no primary key, so a table that the file creates has no primary key.

## Files from version 5.0.0 or earlier

`generate` of version 5.0.0 and earlier wrote some tables with wrong data. Generate again the versions that did not run yet in these conditions:

* The PostgreSQL table has an index with the primary key column and other columns, for example `(id, name)`. The old file has the index without the primary key column, `(name)`. The old file also has no unique index on only the primary key column.
* The PostgreSQL table has an index of more than one column. The old file can have the columns in the order of the table, not in the order of the index. A table that the file creates then gets a different index.
* The PostgreSQL table has a text column with `DEFAULT NULL`. The old file has `'default' => "NULL"`, so a table that the file creates gets the text default `'NULL'`.
* The SQLite table has a text default with a quote, for example `it's`. The old file has `it''s`. A quote at the start or at the end of the default is not in the old file.
* The table has a MySQL or SQLite default that is an expression, for example `(FLOOR(RAND() * 10))`. The old file has no `defaultExpression` and a wrong default. See step 34 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a PostgreSQL default that is an expression but not one function call, for example `(1 + 2)` or `CURRENT_DATE`. The old file has no `defaultExpression` and a wrong default. See step 35 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a PostgreSQL text default with a quote or with `::` in it, for example `'it''s'`. The old file has a wrong default. See step 36 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a PostgreSQL `NUMERIC` or `REAL` column with the default `NaN`, `Infinity` or `-Infinity`. The old file has `"0"`. See step 37 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a MySQL `DECIMAL` or a PostgreSQL `NUMERIC` column with a default. The old file has the default as a float: a rounded value for 15 or more significant digits, no zeros at the end (for example `"1.5"` for `1.50`), or the exponent form (for example `"1.0E-5"` for `0.00001`). See step 38 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a MySQL `FLOAT` or `DOUBLE` column or a PostgreSQL `REAL` column with a default of 15 or more significant digits, for example `0.30000000000000004`. The old file has a rounded value, for example `"0.3"`. See step 52 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a PostgreSQL `REAL` column. The old file has `Column::TYPE_FLOAT` with no size, which makes a `DOUBLE PRECISION` column. See step 53 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a MySQL column with a text default in parentheses with `CURRENT_TIMESTAMP` in it, for example `DEFAULT ('CURRENT_TIMESTAMP')`. The old file has no default, so its run removes the default from the live column. See step 54 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a MySQL column with the text default `'NULL'`, for example `VARCHAR(10) DEFAULT 'NULL'`. The old file has no default, so its run removes the default from the live column. See step 83 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a PostgreSQL `TIMESTAMPTZ` column. The old file has `Column::TYPE_TIMESTAMP`, so a table that the file creates has a column with no time zone. See step 82 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The PostgreSQL table has a `DATE`, `TIMESTAMP` or `TIMESTAMPTZ` column, and the date style of the server did not start with `ISO`. The old file and its data file have the dates in this style, so a `run` on a server with another style reads other dates or stops. See step 86 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a MySQL or MariaDB `DECIMAL`, `FLOAT` or `DOUBLE` column that is `UNSIGNED`. A file of the versions 4.0.0 to 5.0.0 has no `unsigned`, so its run removes `UNSIGNED` from the live column. See step 85 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a MySQL or MariaDB column with a character of 4 bytes, for example an emoji, in a value of an `ENUM` or a `SET`, or in a default. The old file has `?`, so its run on a live table stops, and a table that the file creates has the `?`. On MariaDB, this is also so for a generated column. See step 87 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a PostgreSQL column with an expression default with `CURRENT_TIMESTAMP` in it, for example `DEFAULT (CURRENT_TIMESTAMP + INTERVAL '1 day')`. The old file has no default, so its run removes the default from the live column. See step 58 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a PostgreSQL `NUMERIC` column with a negative scale, for example `NUMERIC(10,-2)`. The old file has 2048 plus the scale, for example `'scale' => 2046`, so its run on the live table stops (error 22023). See step 59 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a PostgreSQL identity column, for example `id INTEGER GENERATED ALWAYS AS IDENTITY`. The old file has no `autoIncrement`, so a table that the file creates has a plain column with no sequence. See step 55 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a PostgreSQL or SQLite column with a text default that is the name of the time function, for example `'CURRENT_TIMESTAMP'` or `'now()'`. The old file has the name with no `defaultExpression`, which is the function. See step 39 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a MySQL or MariaDB generated column, for example `b INT AS (a * 2) VIRTUAL`. The old file has a plain column, and its data file has the values of the column. See step 43 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a SQLite generated column, for example `b INT AS (a * 2) VIRTUAL`. The old file has no such column, so a `run` of the old file drops it. See step 46 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a PostgreSQL generated column, for example `b INT GENERATED ALWAYS AS (a * 2) STORED`. The old file has a plain column, and its data file has the values of the column. See step 47 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).
* The table has a MariaDB column with a literal default that is not a number, or with an expression default, for example `'abc'` or `(a + 1)`. The old file has the default with its quotes, or an expression default with no `defaultExpression` and a wrong default. See step 45 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60).

For these tables, the first `generate` after the update creates a version, also when no table changed.

The `.dat` files of version 5.0.0 and earlier are not in a fixed order, and can have a boolean `false` as an empty field. These files import correctly when the sessions of `generate` and `run` have the same time zone, with no summer time (a MySQL or MariaDB `TIMESTAMP` column), and the same date style (PostgreSQL): see the steps 86 and 89 of the [upgrade from 5.0.0](https://migrations.phalcon.io/6.0/upgrade#upgrade-from-5x-to-60). A floating-point value can have fewer digits than the value of the table: see step 107. The next `generate` with data writes the rows in the order of the primary key. See [Export data](https://migrations.phalcon.io/6.0/migration-methods#export-data).

Source: https://migrations.phalcon.io/6.0/migration-files/index.mdx
