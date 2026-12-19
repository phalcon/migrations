---
title: "Migration Files"
description: "The format of the migration files: the columns, the indexes, the foreign keys and the table options."
version: "6.0"
---

> Documentation Index
> Fetch the complete documentation index at: https://migrations.phalcon.io/llms.txt
> Use this file to discover all available pages before exploring further.

# Migration Files

Each version is a directory in the migrations directory. The version directory has one PHP file for each table. The name of the file is the table name, for example `users.php`.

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

Each file returns an object of an anonymous class, which extends `Phalcon\Migrations\Mvc\Model\Migration`. The `TABLE_NAME` constant of the class has the table name. The methods use `self::TABLE_NAME` in place of the table name. Any table name works, also a name with a space or a quote.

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

For a table of the migrations that the database does not have, `generate` writes a drop file: a file with only a `morph()`, which calls `$this->dropTable(self::TABLE_NAME)`. See [Drop a table](/6.0/migration-methods#drop-a-table).

To put the generated classes in a namespace, use the `--namespace` option or the `namespace` key, for example `--namespace=App\Migrations`. The file then has a `namespace App\Migrations;` line. Files with a namespace and files with no namespace run together.

A migration file must not declare functions or named classes. The package can load a file more than one time in a run. A file that declares a named class is an old file (see below).

:::info[NOTE]
Since version 4.0.0, migration files use the `Phalcon\Migrations\Db\Column`, `Phalcon\Migrations\Db\Index` and `Phalcon\Migrations\Db\Reference` classes. The `Column::TYPE_*` constants of `Phalcon\Migrations\Db\Column` are strings, for example `Column::TYPE_INTEGER` is `'integer'`. To update files from earlier versions, see [Upgrade from 3.x to 4.0](/6.0/upgrade#upgrade-from-3x-to-40).
:::

## Old migration files

In version 4.0.1 and earlier, each file has a named class. The class name is the table name in CamelCase, then `Migration_`, then the version stamp, for example `UsersMigration_100`. These files run as before, also next to new files of the same table. `migrate-files` does not change them. To get the new format for a table, run `generate` again. The first `generate` creates a version in the new format, also when no table changed. See [Generate migrations](/6.0/quick-start#generate-migrations).

A PHP process loads an old file one time. If an old file changes while the process runs, for example in a worker or in a test suite that runs the migrations more than one time, the process continues to use the class of the first load. To load the changed file, start a new process. A file in the new format loads again each time that the package uses it.

## Column types

The `type` option of a column takes one of the `Column::TYPE_*` constants of `Phalcon\Migrations\Db\Column`. The table shows the SQL type that each database gets.

| Constant                     | MySQL        | PostgreSQL          | SQLite       |
|------------------------------|--------------|---------------------|--------------|
| `Column::TYPE_BIGINTEGER`    | `BIGINT`     | `BIGINT`            | `INTEGER`    |
| `Column::TYPE_BIT`           | `BIT`        | `BIT`               | `INTEGER`    |
| `Column::TYPE_BLOB`          | `BLOB`       | `BYTEA`             | `BLOB`       |
| `Column::TYPE_BOOLEAN`       | `TINYINT(1)` | `BOOLEAN`           | `INTEGER`    |
| `Column::TYPE_CHAR`          | `CHAR`       | `CHARACTER`         | `CHARACTER`  |
| `Column::TYPE_DATE`          | `DATE`       | `DATE`              | `DATE`       |
| `Column::TYPE_DATETIME`      | `DATETIME`   | `TIMESTAMP`         | `DATETIME`   |
| `Column::TYPE_DECIMAL`       | `DECIMAL`    | `NUMERIC`           | `NUMERIC`    |
| `Column::TYPE_DOUBLE`        | `DOUBLE`     | `DOUBLE PRECISION`  | `REAL`       |
| `Column::TYPE_ENUM`          | `ENUM`       | `VARCHAR`           | `TEXT`       |
| `Column::TYPE_FLOAT`         | `FLOAT`      | `FLOAT`             | `REAL`       |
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
| `Column::TYPE_TINYBLOB`      | `TINYBLOB`   | `BYTEA`             | `BLOB`       |
| `Column::TYPE_TINYINTEGER`   | `TINYINT`    | `SMALLINT`          | `INTEGER`    |
| `Column::TYPE_TINYTEXT`      | `TINYTEXT`   | `TEXT`              | `TEXT`       |
| `Column::TYPE_UUID`          | No mapping   | `UUID`              | No mapping   |
| `Column::TYPE_VARCHAR`       | `VARCHAR`    | `CHARACTER VARYING` | `TEXT`       |

*No mapping* means that the database has no type for the constant. Do not use the constant with that database.

PostgreSQL and SQLite create a `Column::TYPE_ENUM` column as a text column. They do not keep the list of values.

The `size` option applies to these types:

* MySQL: all the types, except the `BLOB` and `TEXT` types, `BOOLEAN`, `DATE`, `DATETIME`, `DOUBLE`, `FLOAT`, `JSON`, `TIME` and `TIMESTAMP`. For the integer types, the size is only a display width.
* PostgreSQL: only `BIT`, `CHAR`, `DECIMAL`, `ENUM` and `VARCHAR`.
* SQLite: no type. The package does not write a size for SQLite.

## Stored types

Some databases store a type as a different type. When the package reads a table, for example in `generate` and in the morph, it gets the stored type. The package does not show a message for these types. *Same* means that the database stores the type of the file.

| Constant                     | MySQL               | PostgreSQL                  | SQLite                  |
|------------------------------|---------------------|-----------------------------|-------------------------|
| `Column::TYPE_BIGINTEGER`    | Same                | Same                        | `Column::TYPE_INTEGER`  |
| `Column::TYPE_BIT`           | Same                | Same                        | `Column::TYPE_INTEGER`  |
| `Column::TYPE_BOOLEAN`       | Same                | Same                        | `Column::TYPE_INTEGER`  |
| `Column::TYPE_CHAR`          | Same                | Same                        | `Column::TYPE_VARCHAR`  |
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

`generate` writes the stored type in the file. In a file that you write, also use the stored type. If the file has a constant that the database stores as a different type, the morph finds a change of the column on each run:

* MySQL and PostgreSQL change the column again, to the same stored type.
* SQLite ignores the change. See [Supported databases](/6.0/introduction#supported-databases).

For example, a `Column::TYPE_TINYINTEGER` column `priority` of the PostgreSQL table `invoices` gets this statement on each run:

```sql
ALTER TABLE "public"."invoices" ALTER COLUMN "priority" TYPE SMALLINT
```

On SQLite, the morph compares a `Column::TYPE_VARCHAR` column of the file as `Column::TYPE_TEXT` with no size. Thus a file from MySQL or PostgreSQL, or a file that you wrote, finds no change for this type, and a rename of the column works. See [Renamed columns](#renamed-columns).

## Column options

The second argument of `new Column()` is an array of options:

| Option              | Type     | Default                | Description                                                                                                                                                     |
|---------------------|----------|------------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `type`              | `string` | `Column::TYPE_VARCHAR` | Type of the column. See [Column types](#column-types)                                                                                                           |
| `size`              | `int`    | None                   | Size of the column, for example `255` for `VARCHAR(255)`. See [Column types](#column-types)                                                                     |
| `scale`             | `int`    | None                   | Number of digits after the decimal point. Use it with `size`, for example `'size' => 10, 'scale' => 2` for `DECIMAL(10,2)`                                      |
| `unsigned`          | `bool`   | `false`                | `true` - `UNSIGNED` (MySQL only)                                                                                                                                |
| `notNull`           | `bool`   | `true`                 | `true` - `NOT NULL`. `false` - the column accepts `NULL`                                                                                                        |
| `default`           | `mixed`  | None                   | Default value. `null` gives `DEFAULT NULL`. `CURRENT_TIMESTAMP` (also with `()` or `(6)`) and `NOW()` have no quotes. Other values are texts in quotes          |
| `defaultExpression` | `bool`   | `false`                | `true` - the `default` is an expression. PostgreSQL writes it with no quotes, MySQL and SQLite in parentheses                                                   |
| `onUpdate`          | `string` | None                   | `CURRENT_TIMESTAMP` gives `ON UPDATE CURRENT_TIMESTAMP` (MySQL only)                                                                                            |
| `generated`         | `string` | None                   | The expression of a generated column: `GENERATED ALWAYS AS (expression)`. The database calculates the value (MySQL, MariaDB and SQLite)                         |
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

For a `generated` column, the SQL of the package has no `default`, `onUpdate` or `autoIncrement`. In a file that you write, do not use these options with `generated`. MariaDB does not accept `NOT NULL` on a generated column (error 1064): on MariaDB, set `'notNull' => false`. A file that `generate` wrote has the correct options. SQLite cannot add a `STORED` column to a table with rows: the run stops ("cannot add a STORED column"). When the morph renames a column, SQLite writes the new name in quotes in each expression that uses the column, for example `"a2" * 2`: the next `generate` writes the expression in this form.

The morph adds the new columns of a table in the order of the file. Put a new generated column after the new columns that it uses. If not, the run stops (MySQL error 1054, SQLite "no such column").

The morph compares the `default` of each column with the default of the live column. It compares a numeric default by its value, so `'default' => '0'` and the default `0` of the table are the same. If the file has no `default` for a column, the morph removes the default of the live column (MySQL and PostgreSQL). SQLite ignores a change of a column. See [Supported databases](/6.0/introduction#supported-databases).

On MySQL, `CURRENT_TIMESTAMP` and `NOW()` are the function only on a `TIMESTAMP` or `DATETIME` column. On another column, they are a text. PostgreSQL and SQLite can have the function on each column, so a text with this name is a literal with `defaultExpression`, for example `'default' => "'CURRENT_TIMESTAMP'::text"` (PostgreSQL) or `"'CURRENT_TIMESTAMP'"` (SQLite). On PostgreSQL, write the literal with its cast, as the server shows it: with no cast, each `run` changes the column again.

On PostgreSQL, a column with a sequence default (`nextval(...)`) reads as `autoIncrement`, with no `default`. When the morph creates the table or adds the column, an `autoIncrement` column is `SMALLSERIAL` (`Column::TYPE_TINYINTEGER` or `Column::TYPE_SMALLINTEGER`), `SERIAL` (`Column::TYPE_MEDIUMINTEGER` or `Column::TYPE_INTEGER`) or `BIGSERIAL` (`Column::TYPE_BIGINTEGER`): it gets a sequence of its own, also when the column of the original table uses a sequence of another table or a shared sequence. When the morph creates the table, an `autoIncrement` key of another type is `SERIAL`. The morph ignores the `default` of such a column. A serial column that is not the key keeps `'notNull' => false`. The morph does not add a sequence to a live column. An identity column (`GENERATED ... AS IDENTITY`) is not supported yet.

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
| `Column::TYPE_UUID`                 | PostgreSQL `UUID`. No `size`. MySQL and SQLite have no mapping for this type                                                                                                                                                                        |
| `Column::TYPE_SET`                  | MySQL `SET`. The values are in `'options' => [...]`, as for `Column::TYPE_ENUM`                                                                                                                                                                     |
| `'comment'`                         | Part of the column. The morph applies a change of only the comment. If the file has no comment for a column, the morph clears the comment of the live column. PostgreSQL writes the comment with `COMMENT ON COLUMN`. SQLite has no column comments |
| `'default' => "CURRENT_TIMESTAMP"`  | `generate` writes a `CURRENT_TIMESTAMP` default, also with a precision, for example `CURRENT_TIMESTAMP(6)` (MySQL and PostgreSQL). It does not write an expression that the server shows with `CURRENT_TIMESTAMP` in it (MySQL shows `now()`)       |
| `'onUpdate' => "CURRENT_TIMESTAMP"` | MySQL `ON UPDATE CURRENT_TIMESTAMP`, also with a precision, for example `ON UPDATE CURRENT_TIMESTAMP(6)`. The morph compares it                                                                                                                     |
| `'defaultExpression' => true`       | The `default` is an expression, for example `gen_random_uuid()`. The SQL has it with no quotes on PostgreSQL, and in parentheses on MySQL and SQLite. `generate` sets it. The morph does not compare it                                             |
| `'generated'`, `'stored'`           | A generated column, with the expression as the database shows it. `'stored' => true` for `STORED`. The morph compares both. A change to or from `VIRTUAL` stops the run (MySQL error 3106, MariaDB error 1907). SQLite ignores a change             |
| `'primary' => true`                 | Written on the primary key columns on PostgreSQL and SQLite                                                                                                                                                                                         |
| `'autoIncrement' => true`           | On SQLite, written for an `AUTOINCREMENT` column                                                                                                                                                                                                    |

The morph compares the text of an expression default and of the expression of a generated column. The database can keep an expression in another form: for example, MySQL keeps `FLOOR(RAND() * 10)` as `floor((rand() * 10))` and `a * 2` as ``(`a` * 2)``, and PostgreSQL keeps `now()::date` as `(now())::date`. Write an expression as `generate` writes it. If not, each run sends a change of the column.

## Renamed columns

The morph renames a column of the table when the file has a column with a new name at the place of that column, and the two columns have the same stored type. The place is the column before it, or the column after it. The data of the column stays. MySQL, PostgreSQL and SQLite (3.25.0 and later) rename the column.

In the same version, you can change the other attributes of the column, for example its default, `notNull`, its size or its comment. MySQL and PostgreSQL rename the column and change it. SQLite renames the column, but it does not change the other attributes. See [Supported databases](/6.0/introduction#supported-databases).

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

* The morph drops a column that has data and adds a column to the same table. The morph cannot tell a rename from a new column, and the drop deletes the data.
* The morph renames a column by its place and drops a column with data next to it. The morph cannot tell which of the two columns is the rename. For example, the table has the columns `first`, `middle`, `last` and `email`, and the file has `first`, `surname` and `email`.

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

The text is the SQL of the expression for the database of the file. The package writes each expression as `(text)`. `generate` writes the text that the database gives, for example ``lower(`email`)`` on MySQL and `lower(email::text)` on PostgreSQL. The morph compares the texts. When the database gives another text than the file, the morph makes the index again at each run, and prints this message:

```
The index <name> of the table <table>: the database gives the expression '<server text>' for '<file text>'. Write the text of the database in the migration file, else each run makes the index again.
```

The database can make an expression a part on a column, for example PostgreSQL for the text `email`. Then the morph prints this message:

```
The index <name> of the table <table>: the database makes the expression '<file text>' a part on the column '<column>'. Write the column name in the migration file, else each run makes the index again.
```

On SQLite, the text of an expression keeps its `ASC` or `DESC`, for example `lower(email) DESC`. SQLite refuses such a text in parentheses: the morph fails with a syntax error on a new database. Remove `ASC` or `DESC` from the text in the migration file.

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

SQLite creates a foreign key only with the table. See [Supported databases](/6.0/introduction#supported-databases).

## Indexes and foreign keys

A generated file always has the `indexes` and `references` keys, also when the lists are empty. The morph changes the indexes and the foreign keys only when the file has the key:

* With the key, the morph adds, changes and removes indexes or foreign keys, so that the table matches the file.
* With no key, for example in a file that you wrote, the morph does not change them.

Before the morph drops a column, it drops the foreign keys that use that column.

The morph drops the foreign keys of a table first. On MySQL and PostgreSQL, `run` drops the foreign keys of a version before all the tables of the version, and adds the foreign keys after all the tables of the version, also the foreign keys of a new table (see [Migration Methods](/6.0/migration-methods)). Thus a foreign key can refer to a table or a key that a table with a later name adds in the same version, and a version can drop an index or a column that a foreign key of another table needs, in any order of the table names.

On PostgreSQL, the files do not have the foreign keys that PostgreSQL adds for each partition of a partitioned table, and the morph does not drop them. See [Supported databases](/6.0/introduction#supported-databases).

The morph drops an index with a part on an expression, for example `lower(email)`, that the file does not have (see [Index definition](#index-definition)). For each such index, the morph prints this message:

```
The index <name> of the table <table> has a part on an expression and is not in the migration file: the morph drops it
```

The morph drops these indexes, and the indexes on an expression that the file changes, before the column changes: MySQL refuses to drop or to rename a column that such an index uses.

## Table options

`generate` writes the `options` of the table, for example `ENGINE`, `TABLE_COLLATION`, `AUTO_INCREMENT` and, if the MySQL table sets it, `ROW_FORMAT`. The options apply only when the morph creates the table. The morph does not change the options of a table that exists.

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

When the morph creates a partition, it creates a plain table. After all the tables of the version, `run` attaches the table to its partitioned table, before the foreign keys. Then the partition gets each column default of its partitioned table that it does not have, for example the `nextval()` of a serial key, as with `CREATE TABLE ... PARTITION OF`. See [Migration Methods](/6.0/migration-methods) and [Supported databases](/6.0/introduction#supported-databases).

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
* The table has a MySQL or SQLite default that is an expression, for example `(FLOOR(RAND() * 10))`. The old file has no `defaultExpression` and a wrong default. See step 34 of the [upgrade from 5.0.0](/6.0/upgrade#upgrade-from-500).
* The table has a PostgreSQL default that is an expression but not one function call, for example `(1 + 2)` or `CURRENT_DATE`. The old file has no `defaultExpression` and a wrong default. See step 35 of the [upgrade from 5.0.0](/6.0/upgrade#upgrade-from-500).
* The table has a PostgreSQL text default with a quote or with `::` in it, for example `'it''s'`. The old file has a wrong default. See step 36 of the [upgrade from 5.0.0](/6.0/upgrade#upgrade-from-500).
* The table has a PostgreSQL `NUMERIC` or `REAL` column with the default `NaN`, `Infinity` or `-Infinity`. The old file has `"0"`. See step 37 of the [upgrade from 5.0.0](/6.0/upgrade#upgrade-from-500).
* The table has a MySQL `DECIMAL` or a PostgreSQL `NUMERIC` column with a default. The old file has the default as a float: a rounded value for 15 or more significant digits, no zeros at the end (for example `"1.5"` for `1.50`), or the exponent form (for example `"1.0E-5"` for `0.00001`). See step 38 of the [upgrade from 5.0.0](/6.0/upgrade#upgrade-from-500).
* The table has a PostgreSQL or SQLite column with a text default that is the name of the time function, for example `'CURRENT_TIMESTAMP'` or `'now()'`. The old file has the name with no `defaultExpression`, which is the function. See step 39 of the [upgrade from 5.0.0](/6.0/upgrade#upgrade-from-500).
* The table has a MySQL or MariaDB generated column, for example `b INT AS (a * 2) VIRTUAL`. The old file has a plain column, and its data file has the values of the column. See step 43 of the [upgrade from 5.0.0](/6.0/upgrade#upgrade-from-500).
* The table has a SQLite generated column, for example `b INT AS (a * 2) VIRTUAL`. The old file has no such column, so a `run` of the old file drops it. See step 46 of the [upgrade from 5.0.0](/6.0/upgrade#upgrade-from-500).
* The table has a MariaDB column with a literal default that is not a number, or with an expression default, for example `'abc'` or `(a + 1)`. The old file has the default with its quotes, or an expression default with no `defaultExpression` and a wrong default. See step 45 of the [upgrade from 5.0.0](/6.0/upgrade#upgrade-from-500).

For these tables, the first `generate` after the update creates a version, also when no table changed.

The `.dat` files of version 5.0.0 and earlier are not in a fixed order, and can have a boolean `false` as an empty field. These files import correctly. The next `generate` with data writes the rows in the order of the primary key. See [Export data](/6.0/migration-methods#export-data).

Source: https://migrations.phalcon.io/6.0/migration-files/index.mdx
