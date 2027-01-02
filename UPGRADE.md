# Upgrade

This document lists the changes of behavior between the versions of Phalcon Migrations, and the
steps for an upgrade. The newest version is first. The [CHANGELOG](CHANGELOG.md) lists each change.

Each section has:

- **Steps**: what you must do before or after the upgrade.
- **Changes you can see**: changes that need no step, but that you can see in the output, in the
  files of `generate`, or in the PHP API.

## Upgrade from 5.0.0

The next version after 5.0.0 changes some behavior of version 5.0.0.

### Steps

1. Rename each incremental version folder with fewer than three parts in its name, for example `1.1`
   to `1.1.0`. For such a folder, `run`, `list`, `export` and `generate` stop with an error
   ([#314](https://github.com/phalcon/migrations/issues/314)).
2. Examine the folders with a version and other text in their name, for example `1.0.0-old`.
   Version 5.0.0 ran them as versions. Now they are skipped with a notice. If such a folder is a
   version, rename it to its version ([#335](https://github.com/phalcon/migrations/issues/335)).
3. Add `--ts-based` (or `ts-based`) to each `generate` with a description. In version 5.0.0,
   `--descr` alone made a timestamp based version that `run`, `list` and `export` did not see. Now
   it stops with an error ([#333](https://github.com/phalcon/migrations/issues/333)).
4. Examine your descriptions and your `--data` values. `generate` stops with an error for a
   description that is not in the form of the example `create_users`, and for a `--data` value
   other than `always` or `oncreate`. In version 5.0.0, a wrong `--data` value made a version with
   no data ([#334](https://github.com/phalcon/migrations/issues/334)).
5. PostgreSQL: make sure that your migration files have the defaults of the columns. The morph now
   removes a default of the live column that the file does not have, as on MySQL
   ([#320](https://github.com/phalcon/migrations/issues/320)).
6. If the project folder has a file with the name `.phalcon`, move the file, or set `log-path`. In
   version 5.0.0, the file log deleted the file. Now the action stops with an error
   ([#336](https://github.com/phalcon/migrations/issues/336)).
7. Generate again the versions that did not run yet, if their files have the wrong data of some
   PostgreSQL and SQLite tables ([#304](https://github.com/phalcon/migrations/issues/304),
   [#305](https://github.com/phalcon/migrations/issues/305),
   [#306](https://github.com/phalcon/migrations/issues/306),
   [#308](https://github.com/phalcon/migrations/issues/308)).
8. If your code catches the exception for a `config` value that is not a `Config` object, catch
   `Phalcon\Migrations\Exception\ConfigMustBeInstance`. The new message is `The option config must
   be an object of Phalcon\Migrations\Utils\Config (Config::fromArray())`. `Migrations::generate()`
   now also throws this exception ([#334](https://github.com/phalcon/migrations/issues/334),
   [#420](https://github.com/phalcon/migrations/issues/420)).
9. If your PHP code reads the size of a time column from `listColumns()`, expect the precision:
   the size of a `TIMESTAMP`, `DATETIME` or `TIME` column is now its precision, for example `0` on
   MySQL and `6` on PostgreSQL for a column with no precision
   ([#339](https://github.com/phalcon/migrations/issues/339)).
10. Before the first `run`, compare the keys of your migration files with the database, for example
    with `generate` to another folder. The morph now applies each difference of the column order
    or the type of an index, and of the actions or the referenced schema of a foreign key. Version
    5.0.0 did not see these differences ([#393](https://github.com/phalcon/migrations/issues/393)). Generate again the PostgreSQL files that
    version 5.0.0 or earlier made for tables with indexes of more than one column: the column order
    of such an index can be wrong in the file ([#308](https://github.com/phalcon/migrations/issues/308)).
11. If your PHP code reads the columns of an index from `listIndexes()`, expect an
    `IndexExpression` object for a part of the index on an expression (for example
    `lower(email)`), not `null`; `getText()` gives its text, and `Index::hasExpression()` tells
    you ([#410](https://github.com/phalcon/migrations/issues/410)). On PostgreSQL, an index on an expression is now in the list ([#391](https://github.com/phalcon/migrations/issues/391)).
12. Use the new names of the configuration keys (`migrations`, `log-in-db`, `ts-based`,
    `export-data-from-tables`) and the CLI option `--export-data-from-tables`. Version 5.0.0 gave a
    PHP deprecation notice for an old name (`migrationsDir`, `logInDb`, `migrationsTsBased`,
    `exportDataFromTables`, `--exportDataFromTables`). Now an old name stops the action with an
    error that names the new name ([#415](https://github.com/phalcon/migrations/issues/415)).
13. Choose the migrations log. With no `log-in-db` setting, version 5.0.0 used the file log and gave
    a PHP deprecation notice. Now the actions use the database log. To move to the database log,
    set `log-in-db` to `true` and run `import-log`. To keep the file log, set `log-in-db` to
    `false` (`--log-in-db=false` on the CLI, `'migrationsInDb' => false` in PHP). With no setting,
    `run` (before it changes the database) and `list` stop with an error when the log table is
    empty, the file log has versions and the database has other tables ([#415](https://github.com/phalcon/migrations/issues/415)).
14. PostgreSQL and SQLite: examine the migration methods that run SQL. Each version is now one
    transaction. SQL that cannot run in a transaction (for example `CREATE INDEX CONCURRENTLY` on
    PostgreSQL, or `VACUUM` on SQLite) stops the version: run such a version with
    `--skip-transaction` (or `skip-transaction` in the configuration). A migration method must end
    each transaction that it starts: a `begin()` with no `commit()` or `rollback()`, or a
    `commit()` or `rollback()` with no `begin()` of the method, stops the version with an error.
    On PostgreSQL, a method that catches an SQL error with no `begin()` of its own and goes on now
    stops the version: the next statement gets the error `current transaction is aborted`. Put
    such a statement between `begin()` and `commit()`, and call `rollback()` in the `catch` block.
    Do not send `BEGIN`, `COMMIT` or `ROLLBACK` with `execute()`: a `COMMIT` or a `ROLLBACK` now
    stops the version with an error (on SQLite, from PHP 8.4). Use `begin()`, `commit()` and
    `rollback()` of the adapter. On SQLite, a `PRAGMA foreign_keys` of a migration method has no
    effect in the transaction of the version ([#350](https://github.com/phalcon/migrations/issues/350)).
15. If your code throws an exception of the package, use the class of the error. The static methods
    of the exceptions are removed, for example `RuntimeException::cannotWriteFile()` and
    `UnknownColumnTypeException::forColumn()`. Each error is a class now, for example `throw new
    CannotWriteFile($path)` ([#420](https://github.com/phalcon/migrations/issues/420)).
16. Examine each `catch` of `\InvalidArgumentException` or `\LogicException`. The package
    `RuntimeException` now extends `\RuntimeException`. In version 5.0.0, it extended
    `\InvalidArgumentException`. Thus a `catch (\InvalidArgumentException $exception)` does not get
    the runtime errors of the package now
    ([#420](https://github.com/phalcon/migrations/issues/420)).
17. Examine each `catch` of an error that has a new parent
    ([#420](https://github.com/phalcon/migrations/issues/420)):
    - `RuntimeException` to `InvalidArgumentException`: `ConfigMustBeInstance`,
      `DatabaseAdapterNotSet`, `DescrNeedsTsBased`, `DescrNotValid`, `ExportDataNotValid`,
      `MigrationsDirectoryNotDefined`, `RemovedOption`, `UnknownOption`, `TableHasNoColumns` and
      `ColumnNotValid`;
    - `RuntimeException` to `LogicException`: `MigrationEntityEmpty`, `TransactionEndsVersion` and
      `TransactionLeftOpen`;
    - `InvalidArgumentException` to `RuntimeException`: `TablePrefixNoMatch`;
    - `\LogicException` to `RuntimeException`: `VersionAlreadyExists` for a `version` option of
      `generate` that exists.
18. Remove each use of `Phalcon\Migrations\Console\Commands\CommandsException` and
    `Phalcon\Migrations\Script\ScriptException`. The package removes them. The errors of the CLI are
    children of `InvalidArgumentException`, and `ConfigNotFound` and `DirectoryNotFound` are
    children of `RuntimeException`. The package did not throw `ScriptException`
    ([#420](https://github.com/phalcon/migrations/issues/420)).
19. To catch all the errors of the package, catch
    `Phalcon\Migrations\Contracts\Exceptions\MigrationsThrowable`. It also gets `DatabaseError`, the
    error of the database ([#420](https://github.com/phalcon/migrations/issues/420)).
20. If a class of your code extends `Phalcon\Migrations\Observer\Profiler` and overrides `end()`,
    remove the `$sql` parameter: `end(float $startTime, float $endTime)`. PHP does not load the
    class with the old signature ([#425](https://github.com/phalcon/migrations/issues/425)).
21. Change `'verbose' => true` to `'dry' => true` in each call of `Migrations::generate()` that is a
    dry run. In 6.0, `verbose` shows the SQL, and `generate` writes the files
    ([#427](https://github.com/phalcon/migrations/issues/427)).
22. PostgreSQL: use PostgreSQL 11 or later. `listReferences()` reads the column `conparentid` of
    `pg_constraint`, which PostgreSQL 10 and earlier do not have
    ([#437](https://github.com/phalcon/migrations/issues/437)).
23. If a class of your code implements `Phalcon\Migrations\Db\Adapter\AdapterInterface` and does
    not extend `AbstractAdapter`, add the methods
    `attachPartition(string $table, string $schema, string $parent, string $bound): void` and
    `listPartitions(string $schema): array`. PHP does not load the class without them
    ([#443](https://github.com/phalcon/migrations/issues/443)).
24. If a migration class of your code has its own `dropTable()` method, rename it. `Migration` now
    has the public method `dropTable(string $tableName): void`. PHP does not load a class whose
    `dropTable()` has another signature, and a method with the same signature replaces the drop of
    the package ([#347](https://github.com/phalcon/migrations/issues/347)).
25. Update the package on each system that runs your migrations before you add a drop file of
    `generate`. Version 5.0 cannot run a drop file: its `Migration` has no `dropTable()` method
    ([#347](https://github.com/phalcon/migrations/issues/347)).
26. Examine the rollbacks of the versions that create a table, for example a version with a
    `down()` that drops the table, or with a data file (`generate --data`). The rollback of such a
    version now reads the rows of the table before `down()`, and stops with
    `RollbackDropsTablesWithData` when the table has rows, also the rows that the version loaded.
    A rollback with a direct call of `Migration::migrate()` also reads the rows of its table first:
    it calls the `morph()` of the earlier file of the table one more time (two times in all).
    Delete the rows before the rollback ([#347](https://github.com/phalcon/migrations/issues/347)).
27. Examine the `morph()` methods with code other than `morphTable()` and `dropTable()`. On
    SQLite, `run` now calls `morph()` of each table two times in a version, as on MySQL and
    PostgreSQL, and the first time is before a table of the version changes. SQL there that needs
    a change of the version, for example a new column, now fails and stops the version. SQL there
    that does not fail runs two times: for example, an `INSERT` adds its rows two times. In a
    rollback, on all the databases, the `morph()` of the earlier file of each table runs three
    times: for the rows check (on PostgreSQL and SQLite, before the transaction of the version),
    for the read of the definitions, and for the change. Put that code in `up()` or `afterUp()`
    ([#347](https://github.com/phalcon/migrations/issues/347)).
28. Before the first `run` of 6.0, run `generate` for each table with an index on an expression
    (for example `lower(email)`), and use the new files. The morph now drops an index on an
    expression that the file does not have. On MySQL and SQLite, version 5.0.0 also dropped it.
    On PostgreSQL, version 5.0.0 kept it. PostgreSQL: a file of version 5.0.0 has an index on a
    column and an expression with its columns only. The morph now makes this index again on these
    columns: a `UNIQUE` index then fails on rows with the same values (the version stops), or
    becomes stricter. Version 5.x cannot load a file with `IndexExpression`
    ([#410](https://github.com/phalcon/migrations/issues/410)).
29. If a class of your code extends `Phalcon\Migrations\Db\Adapter\AbstractAdapter`, `Mysql`,
    `Postgresql`, `Sqlite` or `Phalcon\Migrations\Migration\Action\Generate`, examine its use of
    their protected members. They are not a public API: version 6.0 and each later 6.x version can
    change or remove them with no upgrade step. A class of your code that overrides a removed
    method, or sets a removed property, still loads, but the package does not call that method or
    read that property. There are two exceptions. On PHP 8.3 and later, an override of a removed
    method with the attribute `#[\Override]` stops with a fatal error when the class loads. A class
    that sets the removed property `$currentSchemaSql`, and does not declare it, gets the
    deprecation "Creation of dynamic property" on PHP 8.2 and later. The public methods and
    `AdapterInterface` are the API ([#461](https://github.com/phalcon/migrations/issues/461)).
    `createTable()` does not call the public `addIndex()` or `addForeignKey()` of the adapter: an
    override of them does not change a new table
    ([#482](https://github.com/phalcon/migrations/issues/482)).
30. Examine the files that `generate` of version 5.x or earlier made with `--data=oncreate` for a
    table in `export-data-from-tables`. Such a file calls `batchInsert()` in `afterCreateTable()`
    and in `up()`: a version that creates the table loads the rows two times, or stops on a primary
    key or a unique index. Remove `afterCreateTable()` from such a file. Now `generate` writes the
    code of `always` for such a table
    ([#493](https://github.com/phalcon/migrations/issues/493)).
31. PostgreSQL: examine the files that `generate` of an earlier version made for a column with a
    function default. In such a file, the column has `'defaultExpression' => true` and a wrong
    default: `"0"` for a number column (for example `INTEGER DEFAULT pg_backend_pid()`), or the
    text before the cast when the server shows the function with one cast (for example
    `"timezone('utc"` for `timezone('utc'::text, now())`). The read now keeps the function. Thus a
    `run` of such a file changes the default of a number column to `0`, and stops with an SQL error
    for the text before the cast. Generate the files of such tables again, or write the function in
    the default of the file ([#508](https://github.com/phalcon/migrations/issues/508)).
32. MySQL: examine the files that `generate` of an earlier version made for an `ENUM` or `SET`
    column with a new line, a carriage return, a NUL or a backslash in a value. In such a file, the
    value has the escape of MySQL in place of the character: a backslash and the letter `n` in place
    of a new line (`'a\\nb'` in the file), or two backslashes in place of one (`'c\\\\d'` in the
    file, where the correct text is `'c\\d'`). The read now gives the real value. Thus a `run` of
    such a file changes the values of the column to the text of the escape. With the default SQL
    mode of MySQL, the version stops when a row has such a value. With an SQL mode that is not
    strict, the version does not stop, and such a row gets an empty value. Generate the files of
    such tables again. If a `run` of such a file made the table, the table has the text of the
    escape as its value, and the new files keep it: change the column first if the value must have
    the real character ([#509](https://github.com/phalcon/migrations/issues/509)).
33. MySQL: examine the files that `generate` of an earlier version made for a column with
    `ON UPDATE` and `INVISIBLE` (MySQL 8.0.23 and later) or `NOT SECONDARY`. Such a file has no
    `onUpdate` for the column. The read now gives the `ON UPDATE`. Thus a `run` of such a file
    removes the `ON UPDATE` of the column, and the column also loses `INVISIBLE` or
    `NOT SECONDARY`, because the package does not support them. A visible column is in the result
    of `SELECT *`, and an `INSERT` with no list of columns must give a value for it. Generate the
    files of such tables again. The new files also do not have `INVISIBLE` or `NOT SECONDARY`: a
    `run` of them changes no column of a table, but a table that a `run` creates has the column
    with neither of them ([#510](https://github.com/phalcon/migrations/issues/510)).
34. MySQL and SQLite: examine the files that `generate` of an earlier version made for a column
    with an expression default (for example `DEFAULT (FLOOR(RAND() * 10))`). In such a file, the
    column has no `'defaultExpression' => true` and a wrong default. On MySQL, the default is `"0"`
    for a number column, or the text that MySQL shows for another column: with a backslash before
    each quote (for example `"_utf8mb4\\'abc\\'"` for `DEFAULT ('abc')`), and with each byte of a
    non-ASCII character as one character (for example `Ã©` for `é`). On SQLite, the default is the
    expression as a text, with no first and last quote when the expression starts and ends with a
    quote (for example `"a' || 'b"` for `DEFAULT ('a' || 'b')`). The read now keeps the
    expression. Thus on MySQL, a `run` of such a file changes the default of the column to the
    value of the file, or stops with an SQL error when MySQL does not accept this value (for
    example for a `TEXT`, `BLOB` or `JSON` column). When the value of the file is the text of the
    expression (for example `"uuid()"`), a `run` does not change the column. On SQLite, a `run`
    changes no column of a table. On both, a table that a `run` creates has the value of the file
    as a text default, and on MySQL the create can stop with an SQL error. Generate the files of
    such tables again. If a `run` of such a file changed the column or made the table, the column
    has the default of the file, and the new files keep it: change the column first if the default
    must be the expression ([#511](https://github.com/phalcon/migrations/issues/511)).
35. PostgreSQL: examine the files that `generate` of an earlier version made for a column with an
    expression default that is not one function call (for example `DEFAULT (1 + 2)`,
    `DEFAULT 5::bigint`, `DEFAULT now()::date` or `DEFAULT CURRENT_DATE`). In such a file, the
    column has no `'defaultExpression' => true`, and the default is `"0"` for a number column, the
    text before the cast when the server shows the expression with one cast (for example
    `"(now())"` for `(now())::date`), or else the expression as a text (for example
    `"CURRENT_DATE"`). The read now keeps the expression. Thus a `run` of such a file changes the
    default of the column to the value of the file: `0` for a number column, and the date of the
    run for `"(now())"`, because PostgreSQL reads this text as the date of today. When PostgreSQL
    does not accept the value for the type of the column, the `run` stops with an SQL error. When
    the value of the file is the text of the expression (for example `"CURRENT_DATE"`), a `run`
    does not change the column, but a table that a `run` creates has the value as a text default,
    or the create stops with an SQL error (for example `"CURRENT_DATE"` for a `DATE` column).
    Generate the files of such tables again. If a `run` of such a file changed the column or made
    the table, the column has the default of the file, and the new files keep it: change the column
    first if the default must be the expression
    ([#512](https://github.com/phalcon/migrations/issues/512)).
36. PostgreSQL: examine the files that `generate` of an earlier version made for a column with a
    text default with a quote or with `::` in it (for example `DEFAULT 'it''s'` or
    `DEFAULT 'a::b'`). In such a file, the default has two quotes for each quote (`"it''s"`), or is
    the full literal of the server (`"'a::b'::text"`). A quote at the start or at the end of the
    text is not in the file (for example `""` for `DEFAULT ''''`, the text `'`). The read now gives
    the real text. Thus a `run` of such a file changes the default of the column to the text of
    the file: `it''s`, `'a::b'::text`, or the text with no quote at its start and end. Generate the
    files of such tables again. If a `run` of such a file changed the column or made the table, the
    column has the default of the file, and the new files keep it: change the column first if the
    default must be the real text ([#517](https://github.com/phalcon/migrations/issues/517)).
37. PostgreSQL: examine the files that `generate` of an earlier version made for a `NUMERIC` or
    `REAL` column with the default `NaN`, `Infinity` or `-Infinity`. In such a file, the default is
    `"0"`. The read now gives the value of the server. Thus a `run` of such a file changes the
    default of the column to `0`. Generate the files of such tables again. If a `run` of such a
    file changed the column or made the table, the column has the default `0`, and the new files
    keep it: change the column first if the default must be the special value
    ([#518](https://github.com/phalcon/migrations/issues/518)).
38. MySQL and PostgreSQL: examine the files that `generate` of an earlier version made for a
    `DECIMAL` or `NUMERIC` column with a default of 15 or more significant digits. In such a file,
    the default is rounded, for example `"1.2345678901235E+19"` for
    `12345678901234567890.123456789`, or `"INF"` for a default over the range of a float. The read
    now gives each digit. Thus a `run` of such a file changes the default of the column to the
    rounded value (PostgreSQL makes `INF` the value `Infinity`; on MySQL the `run` stops when the
    column cannot hold the value). Generate the files of such tables again. If a `run` of such a
    file changed the column or made the table, the column has the rounded default, and the new
    files keep it: change the column first if the default must have each digit. In a file that you
    write yourself, write such a default as a text (for example `"123456789012.3456"`): a float
    keeps only 14 significant digits, and the `run` sets that value. Also, if your PHP code reads
    the default of a `DECIMAL` or `NUMERIC` column from `listColumns()`, expect the text of the
    database (a string, for example `'1.50'`), not a float
    ([#528](https://github.com/phalcon/migrations/issues/528)).
39. PostgreSQL and SQLite: examine the files that `generate` of an earlier version made for a
    column with a text default that is the name of the time function, for example
    `'CURRENT_TIMESTAMP'`, `'now()'` or `'CURRENT_TIMESTAMP(3)'`. In such a file, the default has
    no `defaultExpression`, and with no flag the default is the function. Thus a `run` of such a
    file makes the function the default of the column (on SQLite, when the `run` makes the table),
    and a new row gets the time. Generate the files of such tables again: the new file has the
    text in quotes with the flag, for example `'default' => "'CURRENT_TIMESTAMP'::text"`
    (PostgreSQL) or `"'CURRENT_TIMESTAMP'"` (SQLite). MySQL: the files do not change, and a `run`
    of such a file now makes the text (before, the `run` stopped). For an expression default such
    as `DEFAULT (now())` on MySQL, see step 34. Also, if your PHP code reads the default of such a
    PostgreSQL or SQLite column from `listColumns()`, expect the text in quotes (for example
    `'CURRENT_TIMESTAMP'::text`) and `isDefaultExpression()` true, not `CURRENT_TIMESTAMP`
    ([#526](https://github.com/phalcon/migrations/issues/526)).
40. PostgreSQL: examine the tables that a `run` of an earlier version made from a table with a
    sequence column. In such a table, a column that is not the key (`SERIAL`, `SMALLSERIAL`, or a
    default `nextval(...)`) has no default: an insert with no value for the column stops or gives
    `NULL`. Also, a `BIGSERIAL` or `SMALLSERIAL` key (or a key of `Column::TYPE_TINYINTEGER`) is
    an `integer` key in such a table. A `run` of a file with `'autoIncrement' => true` for the
    column now adds the missing sequence, and changes the type of the column and of its sequence.
    One case needs SQL: if a `run` of an earlier version changed the type of the column already,
    the sequence keeps the range of `integer`. Change it, for example for the column `id` of the
    table `t`, with `ALTER SEQUENCE t_id_seq AS bigint;` (or `AS smallint`). A table that a `run`
    makes now has each sequence column with a sequence of its own, also for a column that uses a
    shared sequence ([#522](https://github.com/phalcon/migrations/issues/522),
    [#534](https://github.com/phalcon/migrations/issues/534)).
41. MariaDB: examine the files that `generate` of an earlier version made for a column with
    `ON UPDATE` and `INVISIBLE` (MariaDB 10.3.3 and later). Such a file has no `onUpdate` for the
    column, and the read now gives the `ON UPDATE`: a `run` of the file removes it, and the column
    also loses `INVISIBLE` (see step 33). Generate the files of such tables again
    ([#524](https://github.com/phalcon/migrations/issues/524)).
42. Examine the files that `generate` of an earlier version made for a table with a text that has
    a new line, a carriage return, a tab, a control character or a Unicode line end: a default
    (also an expression default with new lines, for example each PostgreSQL `CASE` default), a
    comment, an index expression or a PostgreSQL partition option. In such a file the text is not
    the text of the database: it has spaces after each new line and in place of a tab, no spaces
    before a new line, a new line in place of a carriage return or a Unicode line end, and no
    control character. With ext-intl, a text that is not in the normal form NFC is also changed.
    Thus a `run` of such a file changes the default or the comment, and a new row gets the changed
    default. The index expression or the partition option of such a file also has the changed
    text. Generate the files of such tables again
    ([#523](https://github.com/phalcon/migrations/issues/523)).
43. MySQL and MariaDB: examine the files that `generate` of an earlier version made for a table
    with a generated column (`AS (...) VIRTUAL` or `STORED`). Such a file has a plain column, and
    its data file has the values of the column. A table that a `run` of such a file made has a
    plain column, with no value in a new row. The read now gives the generated column: a `run` of
    such a file changes a `STORED` column to a plain column, and stops with
    `GeneratedColumnChangeNotSupported` before it changes a `VIRTUAL` column (MySQL and MariaDB
    have no `ALTER TABLE` for this change). A `run` of a new file stops on such a plain column:
    for a `VIRTUAL` column with `GeneratedColumnChangeNotSupported`, and for a `STORED` column
    with `MorphReplacesColumnData` when the plain column has data. Drop the column, then run
    again. Generate the files and the data files of such tables again
    ([#525](https://github.com/phalcon/migrations/issues/525),
    [#543](https://github.com/phalcon/migrations/issues/543),
    [#655](https://github.com/phalcon/migrations/issues/655)).
44. Examine the data files that `generate` of an earlier version made for a MySQL or MariaDB
    table with an `INVISIBLE` column (MySQL 8.0.23 and later, MariaDB 10.3.3 and later), or for
    a SQLite table with a generated column. Such a data file has no value for the `INVISIBLE`
    column, or it has the values of the generated column. A `run` that loads such a data file
    can stop with an error (MySQL and MariaDB error 1136). Generate the data files of such tables
    again ([#545](https://github.com/phalcon/migrations/issues/545)).
45. MariaDB: examine the files that `generate` of an earlier version made for a column with a
    literal default that is not a number (for example a text, a time or an `ENUM` value), or with
    an expression default. In such a file, a literal default has its quotes (for example `"'abc'"`
    for `DEFAULT 'abc'`), and an expression default has no `'defaultExpression' => true` and a
    wrong default (for example `"0"` for `DEFAULT (a + 1)` or `DEFAULT (NOW())` on a number
    column). Thus a `run` of such a file changes the default of the column, and each new
    `generate` and `run` adds quotes. For `DEFAULT (NOW())` on a column that is not `DATETIME` or
    `TIMESTAMP`, such a file has `"current_timestamp()"` with no flag: a `run` makes this text the
    default of a text column, and stops with an SQL error (1067) on another column, for example
    `DATE` ([#571](https://github.com/phalcon/migrations/issues/571)). Generate the files of such
    tables again. If a `run` of such a file changed the column or made the table, the column has
    the default of the file, and the new files keep it: change the column first if the default
    must be the real text or the expression. MariaDB 10.2.6 and earlier show a literal default
    with no quotes, and the read takes such a default as an expression: use MariaDB 10.2.7 or
    later
    ([#544](https://github.com/phalcon/migrations/issues/544),
    [#549](https://github.com/phalcon/migrations/issues/549)).
46. SQLite: examine the files that `generate` of an earlier version made for a table with a
    generated column (`AS (...) VIRTUAL` or `STORED`). Such a file has no such column, and a table
    that a `run` of such a file made has no such column. The read now gives the generated column:
    a `run` of such a file drops the generated columns of the table, also when the file adds a
    column. The `run` stops when such a column is in a `UNIQUE` constraint, in a foreign key or in
    an index of the file (step 60), or when a `CHECK`, a view or the `WHERE` of an index uses it.
    Generate the files of such tables again before the first `run` of 6.0
    ([#542](https://github.com/phalcon/migrations/issues/542),
    [#340](https://github.com/phalcon/migrations/issues/340)).
47. PostgreSQL: examine the files that `generate` of an earlier version made for a table with a
    generated column (`GENERATED ALWAYS AS (...) STORED`, or `VIRTUAL` on PostgreSQL 18). Such a
    file has a plain column, and its data file has the values of the column. A table that a `run`
    of such a file made has a plain column, with no value in a new row. The read now gives the
    generated column: a `run` of such a file changes a `STORED` column to a plain column, and
    stops with `GeneratedColumnChangeNotSupported` before it changes a `VIRTUAL` column
    (PostgreSQL has no `ALTER TABLE` for this change). A `run` of a new file stops on such a
    plain column: drop the column, then run again. Generate the files and the data files of such
    tables again ([#541](https://github.com/phalcon/migrations/issues/541)).
48. Examine the files that `generate` of an earlier version made for a table with a name that has
    a new line, a carriage return, a tab, a control character or a Unicode line end, or, with
    ext-intl, a name that is not in the normal form NFC: the name of a column, an index or a
    reference, or the schema, the table or a column that a reference uses. In such a file the name
    is not the name of the database. Thus a `run` of such a file renames the column, drops the
    index or the reference and makes it again with the changed name, or stops with an error. A
    name that is not UTF-8 stopped `generate` with an error. Generate the files of such tables
    again ([#539](https://github.com/phalcon/migrations/issues/539)).
49. Examine the files that `generate` of an earlier version made for a table with `/*(n*/`,
    `/*(c*/` or `/*(f*/` (the tag of a name of the printer of `nette/php-generator`) before a
    letter, a digit, `_`, a backslash or a byte from `0x7F`, in a name or a text: the name of the
    table, of a column, an index or a reference, the schema, the table or a column that a
    reference uses, a default, a comment, a generated expression, an index expression, a value of
    an `ENUM` or `SET`, or a table option. In such a file the tag and the backslashes after it are
    not there, and a class name after it can be shorter (for example `Column` for
    `Phalcon\Migrations\Db\Column`). Thus a `run` of such a file uses another table, renames the
    column, changes the text, or drops the index or the reference and makes it again with the
    changed name. When a quote came after such a backslash, a part of the name or of the text is
    PHP code in the file, and a `run` of the file runs this code. Generate the files of such
    tables again ([#554](https://github.com/phalcon/migrations/issues/554)).
50. If the `composer.json` of your application limits `nette/php-generator` to a version before
    4.2.5, change the limit. The package now requires 4.2.5 or later, with the fix of the
    advisory GHSA-mp5c-9gfw-hcpj ([#554](https://github.com/phalcon/migrations/issues/554)).
51. If the name of a table has `/` or `\`, examine the folders around your migrations folder.
    `generate` of an earlier version made the path of a file from the name of the table, for
    example `<migrations>/1.0.0/../../t.php` (and `t.dat` with data) for the table `../../t`.
    Remove such files. `generate` now stops before it writes a file when the name of a table has
    `/`, `\` or a NUL byte, or is `.` or `..`. Rename the table, or give `generate` a list of the
    other tables (`--table=a,b`): `@` and a prefix do not leave out a table
    ([#558](https://github.com/phalcon/migrations/issues/558)).
52. MySQL and PostgreSQL: examine the files that `generate` of an earlier version made for a
    MySQL `FLOAT` or `DOUBLE` column or a PostgreSQL `REAL` column with a default of 15 or more
    significant digits. In such a file, the default is rounded, for example `"0.3"` for
    `0.30000000000000004`. The read now gives each digit. Thus a `run` of such a file changes the
    default of the column to the rounded value (for a PostgreSQL `REAL` column, the value of a new
    row does not change). Generate the files of such tables again. If a `run` of such a file
    changed the column or made the table, the column has the rounded default, and the new files
    keep it: change the column first if the default must have each digit. Also, if your PHP code
    reads the default of a MySQL `FLOAT` or `DOUBLE` column or of a PostgreSQL `REAL` column from
    `listColumns()`, expect the text of the database (a string, for example `'2.5'`), not a float
    ([#529](https://github.com/phalcon/migrations/issues/529)).
53. PostgreSQL: examine the files that `generate` of an earlier version made for a `REAL` column.
    In such a file, the column is `Column::TYPE_FLOAT` with no size, which makes a
    `DOUBLE PRECISION` column. Thus a table that `run` made from such a file has a
    `DOUBLE PRECISION` column, and a `run` of such a file now changes a `REAL` column to
    `DOUBLE PRECISION` one time (no data is lost). When a view uses the column, PostgreSQL does
    not change its type, and the `run` stops with an error. When such a file also renames the
    column, the `run` adds a new column and drops the old column (it stops when the table has
    data). `generate` now writes `'size' => 24` for a `REAL` column, and `run` makes a `REAL`
    column. Generate the files of such tables again before the next `run`. If a `run` of such a
    file changed the column or made the table, the column is `DOUBLE PRECISION`, and the new files
    keep it: change the column first if it must be `REAL`. Also examine the files that you wrote:
    `Column::TYPE_FLOAT` with `'size' => 24` now makes a `REAL` column, so a `run` changes a
    `DOUBLE PRECISION` column to `REAL` (the values keep about 6 significant digits, and a value
    out of the range of `REAL` stops the `run`)
    ([#527](https://github.com/phalcon/migrations/issues/527)).
54. MySQL: examine the files that `generate` of an earlier version made for a column with a text
    default in parentheses with `CURRENT_TIMESTAMP` in it, for example
    `DEFAULT ('CURRENT_TIMESTAMP')` or `DEFAULT ('Not CURRENT_TIMESTAMP')`. Such a file has no
    default for the column. The read now gives the default as an expression. Thus a `run` of such
    a file removes the default of the column. Generate the files of such tables again. If a `run`
    of such a file made the table, the column has no default, and the new files have no default
    for it: change the column first if it must have the default
    ([#532](https://github.com/phalcon/migrations/issues/532)).
55. PostgreSQL: examine the files that `generate` of an earlier version made for a table with an
    identity column (`GENERATED ALWAYS AS IDENTITY` or `GENERATED BY DEFAULT AS IDENTITY`). Such a
    file has no `autoIncrement` for the column. Thus a table that `run` made from such a file has
    a plain column with no sequence: an insert with no value for the column stops on `NOT NULL`.
    `generate` now writes `'autoIncrement' => true`, and a table that `run` makes has a serial
    column (`SERIAL`, `BIGSERIAL` or `SMALLSERIAL`), not an identity column: a column that was
    `GENERATED ALWAYS` then accepts a value in an insert. The serial column starts at 1: the
    options of the identity (for example `START WITH`) are not kept. A `run` of the new file keeps
    a live identity column. Generate the files of such tables again. A `run` of the new file adds
    a serial sequence to a table that a `run` of an earlier version made. If you want an identity
    column in such a table, add the identity with SQL before the `run`, for example for the column
    `id` of the table `t`: `ALTER TABLE t ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY;`
    and
    `SELECT setval(pg_get_serial_sequence('t', 'id'), COALESCE(MAX(id), 0) + 1, false) FROM t;`.
    On a partitioned table, run this SQL on the partitioned table: PostgreSQL does not add an
    identity to a column of a partition. Write a table name with capital letters in double quotes,
    also in the text of `pg_get_serial_sequence()`, for example `'"T"'`
    ([#535](https://github.com/phalcon/migrations/issues/535)).
56. MySQL, MariaDB and PostgreSQL: if a table has only generated columns (for example
    `g INT AS (1) VIRTUAL`), examine your `generate` commands with the data. `generate` of an
    earlier version wrote such a column as a plain column, with its values in the data file (steps
    43 and 47). A data file has no field of a generated column, so it cannot keep the rows of such
    a table: `generate` with the data of such a table now stops with
    `TableHasOnlyGeneratedColumns`, and removes the version folder that it made, with the data
    files of the other tables. Give the other tables in `--export-data-from-tables`, with no
    `--data`: these tables get the code of `always`
    ([#547](https://github.com/phalcon/migrations/issues/547)).
57. SQLite: examine the files that `generate` of an earlier version made for a table with an
    `AUTOINCREMENT` column, if the `CREATE TABLE` text of the table has a text in quotes of 8192
    bytes or more (for example a long default text; with `pcre.jit` on, the default of PHP).
    Such a file has no `'autoIncrement' => true` and no `'notNull' => true` for the column. A
    `run` of such a file keeps the table, but a table that a `run` of such a file made has no
    `AUTOINCREMENT`, and the files that `generate` writes for it also have none. Generate the
    files of such tables again. A `run` of the new file does not add `AUTOINCREMENT` to a table
    that a `run` of an old file made: to add it, make the table again with SQL (a new table with
    `AUTOINCREMENT`, then copy the rows)
    ([#579](https://github.com/phalcon/migrations/issues/579)).
58. PostgreSQL: examine the files that `generate` of an earlier version made for a column with an
    expression default with `CURRENT_TIMESTAMP` in it, for example
    `DEFAULT (CURRENT_TIMESTAMP + INTERVAL '1 day')`. Such a file has no default for the column.
    The read now gives the default as an expression. Thus a `run` of such a file removes the
    default of the column. Generate the files of such tables again. If a `run` of such a file made
    the table, the column has no default, and the new files have no default for it: change the
    column first if it must have the default. Also, if your PHP code reads the default of such a
    column from `listColumns()`, expect the expression and `isDefaultExpression()` true, not no
    default ([#583](https://github.com/phalcon/migrations/issues/583)).
59. PostgreSQL: examine the files that `generate` of an earlier version made for a `NUMERIC`
    column with a negative scale, for example `NUMERIC(10,-2)` (PostgreSQL 15 and later). Such a
    file has the scale as `information_schema` shows it, 2048 plus the scale, for example
    `'scale' => 2046`. A `run` of such a file cannot make the table. The read now gives the
    negative scale, so a `run` of such a file on the live table stops (error 22023). Generate the
    files of such tables again, or subtract 2048 from the scale in the file, for example
    `'scale' => -2`. Also, if your PHP code reads the scale of such a column from
    `listColumns()`, expect the negative scale, for example -2, not 2046
    ([#581](https://github.com/phalcon/migrations/issues/581)).
60. SQLite: examine the indexes in your migration files. An index can have a column that its
    table does not have, for example a name with a typing error, or a column that the file drops.
    SQLite made such an index on the text of the name, with no error. A `run` or a rollback with
    such a file now stops with `IndexColumnNotInTable` before it changes the table. Correct the
    name of the column in the index, or remove it from the index. MySQL and PostgreSQL stopped on
    such an index before, with an error of the database (`FailedToCreateTable`,
    `FailedToAddIndex` or `FailedToAddPrimaryKey`); now they also stop with
    `IndexColumnNotInTable`, before a change of the table
    ([#578](https://github.com/phalcon/migrations/issues/578)).
61. MySQL: examine the files that `generate` of an earlier version made and that the database
    has not run yet. Such a file has `Column::TYPE_VARCHAR` for a `BINARY`, `VARBINARY` or `YEAR`
    column. The read now gives `Column::TYPE_BINARY`, `Column::TYPE_VARBINARY` and
    `Column::TYPE_YEAR`. Thus a `run` or a rollback with such a file now changes a `BINARY` or
    `VARBINARY` column to `VARCHAR`, or stops (1366) when a value is not a valid text. For a
    `YEAR` column, it stops (1064). Write the new constant in such a file, or generate the files
    of such tables again. SQLite: the read of a column with a declared type that is not a known
    name, for example `INT8`, or with no type, now gives the constant of its affinity, for
    example `Column::TYPE_INTEGER` for `INT8`, not `Column::TYPE_TEXT`. A `run` or a rollback
    with a file of an earlier version does not change such a live column. Also, if your PHP code
    reads the type of such a column from `listColumns()`, expect the new constant, not
    `Column::TYPE_VARCHAR` or `Column::TYPE_TEXT`
    ([#582](https://github.com/phalcon/migrations/issues/582)).
62. MySQL and PostgreSQL: `generate` now stops with `Db\UnknownColumnTypeException` for a column
    of a type that has no constant, for example a PostgreSQL array, enum, `inet` or `interval`
    column, or a MySQL spatial column. The message has the table, the column and the type.
    Before, the file had `Column::TYPE_VARCHAR` for such a column, and a `run` on a new database
    made a `VARCHAR` column. `generate` removes the version folder that it made. `@` and a prefix
    do not leave out a table: give `generate` a list of the other tables (`--table=a,b`), and
    write the migration of such a table with SQL (see "Custom SQL" in the docs)
    ([#582](https://github.com/phalcon/migrations/issues/582)).
63. SQLite: examine the files that `generate` of an earlier version made for a table whose
    `CREATE TABLE` text has a single quote before `AUTOINCREMENT` in a name, in a comment or in
    a text in double quotes, back quotes or brackets, or the word `AUTOINCREMENT` in a name or
    in a comment. In the first case, the file can have no `'autoIncrement' => true` and no
    `'notNull' => true` for the key column. In the second case, the table has no `AUTOINCREMENT`,
    but the file has them. A `run` of such a file keeps the live table, but a table that a `run` of
    such a file made is not the same as the live table. Generate the files of such tables again. A
    `run` does not add or remove `AUTOINCREMENT` on a live table: to change it, make the table
    again with SQL
    ([#586](https://github.com/phalcon/migrations/issues/586)).
64. SQLite: examine the data files of tables with a `BLOB` column or a column with no type. A
    `run` now loads a value of such a column with a `0x00` byte, or with bytes that are not
    valid UTF-8, as a blob with all its bytes. Before, such a value came back as a text: a value
    with a `0x00` byte was cut at that byte (PHP 8.4 and earlier), or the `run` stopped (PHP 8.5
    and later). A compare of such a value with a text now does not find it. Another value of
    such a column comes back as a text, as before
    ([#607](https://github.com/phalcon/migrations/issues/607)).
65. PostgreSQL: generate the data files of tables with a `BYTEA` column again. A data file of an
    earlier version has the text `Resource id #N` for each value of such a column that is not
    `NULL`, and a `run` of it stores that text. The data file now has the bytes, and a `run` gives
    them back. Also examine the data files that you wrote by hand. Before, PostgreSQL decoded a
    field of a `BYTEA` column in its hex format (for example `\\xDEADBEEF` in the file) or in its
    escape format. Now the `run` stores the characters of the field. Generate such a data file
    from a table that has the values
    ([#609](https://github.com/phalcon/migrations/issues/609)).
66. SQLite: examine the tables that a `run` of an earlier version loaded from a data file. A
    value with a `0x00` byte in a text column was cut at that byte (PHP 8.4 and earlier), or the
    `run` stopped (PHP 8.5 and later). In a column of another type that is not a `BLOB` type (for
    example `BINARY(16)`), such a value was cut in the same way, and a blob with bytes that are
    not valid UTF-8 came back as a text. A `run` now gives such a text back as a text, and such a
    blob as a blob, with all their bytes: the data files have the bytes. A text in such a column
    (for example a `DATE`, `DATETIME` or `JSON` column) with a `0x00` byte, or with bytes that
    are not valid UTF-8, also comes back as a blob: the data file does not keep the storage
    class. A compare of such a value with a text then does not find it. Also generate again the
    data files of tables with a text in an integer or a decimal column (for example `INTEGER`,
    `INT` or `NUMERIC`). Such a file has the text with no slashes: a backslash in it is lost, the
    text `NULL` comes back as SQL `NULL`, and a text that ends with a backslash stops the `run`
    ([#611](https://github.com/phalcon/migrations/issues/611)).
67. SQLite: examine the tables that a `run` of an earlier version loaded from a data file. An
    empty text or an empty blob in an integer or a decimal column (for example `INTEGER`,
    `NUMERIC` or `DECIMAL`) came back as SQL `NULL`, and in a `NOT NULL` column the `run`
    stopped. Generate the data files of such tables again: a data file of SQLite now has an
    empty value of each column as an empty field, and a `run` gives it back as an empty text. On
    SQLite, an empty field of a boolean column loads as an empty text, as before: the rule that
    such a field is `false` is only for MySQL and PostgreSQL. A data file from PostgreSQL of an
    earlier version must have `0` for `false` before a `run` on SQLite
    ([#615](https://github.com/phalcon/migrations/issues/615)).
68. PostgreSQL: find the migration files that use the column class of Phalcon
    (`Phalcon\Db\Column`) with `Column::TYPE_UUID`. A `run` of an earlier version made such a
    column as `CHARACTER VARYING`, and changed a live `UUID` column to `CHARACTER VARYING`. A
    `run` now makes a `UUID` column, and changes a column that an earlier `run` changed back to
    `UUID` with `USING` ([#622](https://github.com/phalcon/migrations/issues/622)). The `run`
    stops when a row has a text that is not a UUID (for example an empty text): correct such
    rows first. MySQL and SQLite have no type for `Column::TYPE_UUID`: in a file for these
    databases, change the type to `Column::TYPE_CHAR` or `Column::TYPE_VARCHAR` with a size
    ([#617](https://github.com/phalcon/migrations/issues/617)).
69. Find the migration files that use the column class of Phalcon (`Phalcon\Db\Column`) with
    `Column::TYPE_BYTEA`, or with another type that the package does not have, for example
    `Column::TYPE_INET`, a PostgreSQL range type or a MySQL spatial type such as
    `Column::TYPE_POINT`. A `run` of an earlier version gave such a column the type `VARCHAR`
    (on PostgreSQL `CHARACTER VARYING`), and changed a live column of such a type to it. On
    MySQL, this is only for a column with a size in the file: with no size, the `run` stopped on
    a new database (1064), and did not change a live column. Now `Column::TYPE_BYTEA` makes a
    `BYTEA` column (MySQL and SQLite: a `BLOB` column). For each other such type, a `run` and a
    rollback stop with `Db\UnknownColumnTypeException` before they change a table of the
    version. `export` stops in the same way, and `generate` too when the database does not have
    the table of such a file. The message has the table, the column and the number of the type.
    Write the migration of such a table with SQL (see "Custom SQL" in the docs). PostgreSQL: a
    `run` of an earlier version changed a live `BYTEA` column to `CHARACTER VARYING`, and the
    bytes became a text, for example `\xdeadbeef`. A `run` now changes such a column back to
    `BYTEA` with `USING`, and this gives back the bytes
    ([#622](https://github.com/phalcon/migrations/issues/622)). The `run` stops when a row has
    a text with a backslash that is not in the form of PostgreSQL for `BYTEA`, and it keeps each
    other text as its bytes: correct such rows first. A live column
    of another such type that an earlier `run` changed stays `CHARACTER VARYING`: change it back
    with SQL, for example
    `ALTER TABLE <table> ALTER COLUMN <column> TYPE INET USING <column>::inet`
    ([#619](https://github.com/phalcon/migrations/issues/619)).
70. MySQL: find the indexes and the primary keys on a prefix of a column, for example
    `KEY k (v(4))` or `PRIMARY KEY (v(8))` (the rows of `information_schema.STATISTICS` with
    `SUB_PART IS NOT NULL`). A migration file of an earlier version has no prefix length for
    such an index, and a `run` of it now drops the index and makes it on the full column. On a
    `TEXT` or `BLOB` column, or on a `VARCHAR` column that is too long for a full index, MySQL
    refuses the new index after the drop: the old index comes back and the `run` stops. Before
    the first `run`, run `generate` again for such a table, or add the prefix lengths to the file
    as the fourth argument of `Index`, for example `new Index('k', ['v'], '', ['v' => 4])`
    ([#624](https://github.com/phalcon/migrations/issues/624)).
71. MySQL (not MariaDB): find the `BINARY` and `VARBINARY` columns with a default that has a
    byte `0x00`, for example `DEFAULT 0x00FF`, `DEFAULT 0x6100FF` or `BINARY(3) DEFAULT ''`
    (`SHOW CREATE TABLE` shows `0x...` or `'\0...'`). `generate` of an earlier version wrote such
    a default cut at its first byte `0x00`, for example `"0x"` or `"0x61"`. A `run` of such a
    file now stops with `BinaryDefaultCut` before it changes the table. Run `generate` again for
    such a table before the first `run`. A `run` that makes the table or adds the column also
    stops for the default `"0x"`, but not for a cut such as `"0x61"`. Write the full default in
    each migration file with such a default, also in the files of earlier versions: a `run` on
    a new database runs them. A database that such a file made has a wrong default (the text
    `0x`, or the bytes before the cut): correct such a default with SQL
    ([#626](https://github.com/phalcon/migrations/issues/626)).
72. MySQL and MariaDB: find the `Column::TYPE_BIT` columns with a number default in the
    migration files, for example `'default' => '5'`, `5` or `true`. An earlier version wrote
    such a default in quotes, so the live default is the code of the characters (`'5'` is
    `b'110101'`, 53), or the `run` stopped with 1067 on a column with too few bits for the
    characters (fewer than 8 for one digit). Now the default is the number (`b'101'`): the
    `run` of a version with such a file changes such a live column one time. To keep the old
    value, write it as a bit literal in the file, for example `'default' => "b'110101'"`. The
    rows that the old default made keep their values: correct them with SQL if necessary
    ([#603](https://github.com/phalcon/migrations/issues/603)).
73. MariaDB: find the text defaults of 8191 bytes or more. `generate` of an earlier version can
    have written such a default in quotes, with `'defaultExpression' => true`, for example
    `'default' => "'xx...x'"`. Now the read gives the text, so a `run` of a version with such a
    file sends `CHANGE COLUMN` with `DEFAULT ('xx...x')`. The default and the rows do not change.
    Generate the files of such tables again, or write the text with no quotes and with no
    `'defaultExpression'` ([#588](https://github.com/phalcon/migrations/issues/588)).
74. MariaDB: find the columns with a column check `json_valid()` of the column: the `JSON`
    columns with no check of your own, and the `LONGTEXT` columns with such a check (the rows
    of `information_schema.CHECK_CONSTRAINTS` with `LEVEL = 'Column'` and a `CHECK_CLAUSE` such
    as ``json_valid(`j`)``). `generate` of an earlier version wrote `Column::TYPE_LONGTEXT` for
    such a column. The read now gives `Column::TYPE_JSON`, and a `run` of a version with such a
    file stops with `JsonColumnAsLongtext` before it changes the table: the change to
    `LONGTEXT` removes the check, and the collation `utf8mb4_bin` of a `JSON` column. Before
    the first `run`, run `generate` again for such a table, or write `Column::TYPE_JSON` in the
    file. A rollback to a version with such a file also stops: write `Column::TYPE_JSON` in the
    file of that version. A `run` that makes the table from such a file makes a `LONGTEXT`
    column with no check, as before. To change such a column to `LONGTEXT`, use SQL
    ([#602](https://github.com/phalcon/migrations/issues/602)).
75. MariaDB: `generate` now stops with `SystemVersionedTable` for a system-versioned table
    (`WITH SYSTEM VERSIONING`, the rows of `information_schema.TABLES` with
    `TABLE_TYPE = 'SYSTEM VERSIONED'`), and removes the version folder that it made. The package
    does not support such a table: a migration file cannot make it again. `@` and a prefix do
    not leave out a table: give `generate` a list of the other tables (`--table=a,b`), and write
    the migration of such a table with SQL. Examine the files of such tables that `generate` of
    an earlier version made: a `run` of such a file on a new database can stop with an SQL
    error, or make the table with no system versioning. `clean` now also drops such a table,
    also with `--table`, and `clean --data-only` deletes its rows: the history rows of such a
    table stay. Before, `clean` left such a table out
    ([#587](https://github.com/phalcon/migrations/issues/587)).
76. PostgreSQL: find the tables with a sequence column (a serial or an identity column) that a
    `run` of an earlier version filled from a data file. The sequence of such a table can be
    behind the values: an insert with no value for the column then stops on the primary key, or
    gives a number that is in the table already. Move the sequence with SQL, for example for the
    column `id` of the table `t`: `SELECT setval('t_id_seq', MAX(id)) FROM t
    HAVING MAX(id) >= (SELECT last_value FROM t_id_seq);`. A `run` now moves the sequence after
    the import of a data file. If the role of the connection does not own the sequences, give it
    the `SELECT` and `UPDATE` rights on them, or the `run` stops
    ([#573](https://github.com/phalcon/migrations/issues/573)).
77. PostgreSQL: `generate` now stops with `DatabaseTableHasNoColumns` for a table with no column
    (`CREATE TABLE t ()`), and removes the version folder that it made. The package does not
    support such a table: a migration file cannot make it. `@` and a prefix do not leave out a
    table: give `generate` a list of the other tables (`--table=a,b`), and write the migration of
    such a table with SQL. Find the files of such tables that `generate` of an earlier version
    made: their `morph()` has no `'columns'`. A `run` of such a file on a new database makes no
    table, loads no row, and says "Success". Replace such a file with a migration that makes the
    table with SQL. On PostgreSQL and MySQL, `generate` also stops when the user of the connection
    sees the table but not its columns: give the user the `SELECT` right on the table
    ([#576](https://github.com/phalcon/migrations/issues/576)).
78. PostgreSQL: `generate` now stops with `Db\UnknownColumnTypeException` for a column of a domain
    (`CREATE DOMAIN`), and removes the version folder that it made. The message has the table, the
    column and the domain. Before, the file had the base type of the domain, for example
    `Column::TYPE_DECIMAL`, or `Column::TYPE_VARCHAR` for a domain over an array, an enum or
    another domain. So a `run` on a new database made the column with no domain: its `CHECK` and
    its `DEFAULT` were lost. `@` and a prefix do not leave out a table: give `generate` a list of
    the other tables (`--table=a,b`), and write the migration of such a table with SQL. Find the
    columns of a domain (the rows of `information_schema.columns` with `domain_name IS NOT NULL`),
    and examine the files of their tables. A `run` of such a file does not change a live column of
    a domain, but makes a new table with no domain: replace the file with a migration that makes
    the table with SQL ([#604](https://github.com/phalcon/migrations/issues/604)).
79. SQLite: examine the calls of `$this->getConnection()->addIndex()` and
    `$this->getConnection()->createTable()` in your migration files, for example in `up()`. For an
    index on a column that the table does not have, SQLite made the index on the text of the name,
    with no error. With a `UNIQUE` index of only this column, the table takes only one row. Such a
    call now stops with `IndexColumnNotInTable` before it makes the index or the table.
    `createTable()` also stops for a primary key index with such a column. Correct the name of the
    column. To find an index on a text that an earlier `run` made, use
    `PRAGMA index_xinfo('<index>')`: a row with the `cid` -2 is a text or an expression. Drop such
    an index with `$this->getConnection()->dropIndex()` in a new migration, and then add the correct
    index: while an index with the same name exists, `addIndex()` makes no index
    ([#605](https://github.com/phalcon/migrations/issues/605),
    [#669](https://github.com/phalcon/migrations/issues/669)).
80. SQLite: examine the foreign keys in your migration files. A foreign key can refer to a column
    that the referenced table does not have, for example a name with a typing error. SQLite made
    the table with such a foreign key, with no error. A `run` or a rollback that makes the table
    now stops with `ReferencedColumnNotInTable`, and the changes of the version go back (with
    `--skip-transaction`, only the new tables with such a foreign key go). Correct the name in
    `referencedColumns`. When the referenced table does not exist, there is no check. A table that
    an earlier `run` made keeps its wrong foreign key. With `PRAGMA foreign_keys = ON`, an insert
    in the table stops with `foreign key mismatch`. To find the foreign key, use
    `PRAGMA foreign_key_list('<table>')`: the value of `to` is not a column of the referenced
    table. SQLite cannot change a foreign key, and a corrected file does not change the table: make
    the table again with SQL in a new migration
    ([#606](https://github.com/phalcon/migrations/issues/606)).
81. Examine the `--table` lists of your `generate` commands, for example in a script. `generate` now
    stops with `DatabaseTableNotFound` for a name that the database does not have, and removes the
    version folder that it made. When the database has other tables, a table that the migrations
    define still gets its drop file, one time: remove its name from the list after that. Remove also
    a comma at the end of the list. Before, `generate` wrote a file with no `'columns'` for such a
    name, for example for a name with a typing error, and said "Success"; with `--data`, it stopped
    with an SQL error. A `run` of such a file makes no table. Find these files: their `morph()`
    calls `morphTable()` with no `'columns'`. Remove the ones of versions that did not run yet. Keep
    the drop files: their `morph()` calls `dropTable()`
    ([#661](https://github.com/phalcon/migrations/issues/661)).
82. PostgreSQL: find the tables with a `TIMESTAMPTZ` column (`timestamp with time zone`). `generate`
    now writes `Column::TYPE_TIMESTAMPTZ` for such a column, so it makes one new version for these
    tables. Before, the file had `Column::TYPE_TIMESTAMP`, with no message: a `run` on a new
    database made a column with no time zone, and the data load ignored the offset of each value. An
    old file does not remove the time zone of a live column. In the old files, change
    `Column::TYPE_TIMESTAMP` to `Column::TYPE_TIMESTAMPTZ` for such a column before a `run` on a new
    database: the versions with data then load the correct moments. On a database where a `run` of
    an old file made the column, the new version changes the column to `TIMESTAMPTZ`. PostgreSQL
    then reads the values in the time zone of the session. If the values are of another time zone,
    first change the column with SQL in an earlier version, for example `ALTER TABLE invoices ALTER
    COLUMN created_at TYPE TIMESTAMPTZ USING created_at AT TIME ZONE 'UTC'`. When a view or a
    generated column uses the column, PostgreSQL does not change its type, and the `run` stops
    (0A000): drop the view or the generated column first, and make it again after the change.
    Examine the `modifyColumn()` calls in your migrations: a call with `Column::TYPE_TIMESTAMP` for
    a live `TIMESTAMPTZ` column now removes the time zone. MySQL and SQLite have no type for
    `Column::TYPE_TIMESTAMPTZ`: in a file for these databases, use `Column::TYPE_TIMESTAMP`. Also,
    if your PHP code reads the type of such a column from `listColumns()`, expect the new constant
    ([#667](https://github.com/phalcon/migrations/issues/667)).
83. MySQL: examine the files that `generate` of an earlier version made for a column with the text
    default `'NULL'` (the four letters, also with spaces at the end), for example
    `state VARCHAR(10) NOT NULL DEFAULT 'NULL'`. Such a file has no default for the column. The read
    now gives the text as the default. Thus a `run` of such a file removes the default of the
    column. Generate the files of such tables again. If a `run` of such a file made the table, the
    column has no default, and the new files have no default for it: change the column first if it
    must have the default. Also, if your PHP code reads the default of such a column from
    `listColumns()`, expect the text `NULL` and `hasDefault()` true, not no default. A column with
    `DEFAULT NULL` or with no default does not change, and MariaDB does not change
    ([#671](https://github.com/phalcon/migrations/issues/671)).
84. Make sure that your PHP has the `mbstring` extension. The package calls its functions, and
    `composer.json` now requires it. On a PHP with no `mbstring`, Composer stops the update and
    names the extension. There is one exception: when your project has the package
    `symfony/polyfill-mbstring`, Composer does not stop. That package does not have `mb_strcut()`,
    which the PostgreSQL adapter calls, and some of its results are different, so install the
    extension there too. Before, Composer installed the package, and the package stopped with the
    error "Call to undefined function". `composer.json` now also requires the PDO extension
    (`ext-pdo`), which the package uses for each connection to a database: before, this was only in
    `require-dev` ([#673](https://github.com/phalcon/migrations/issues/673),
    [#697](https://github.com/phalcon/migrations/issues/697)).
85. MySQL and MariaDB: find the tables with a `DECIMAL`, `FLOAT` or `DOUBLE` column that is
    `UNSIGNED`, for example with `SELECT table_name, column_name FROM information_schema.columns
    WHERE table_schema = DATABASE() AND data_type IN ('decimal', 'float', 'double') AND column_type
    LIKE '%unsigned%'` (a view in the result needs no change). `generate` of the versions 4.0.0 to
    5.0.0 wrote no `'unsigned' => true` for such a column, with no message. The read now gives
    `UNSIGNED`, as for an integer column. Thus a `run` or a rollback with such an old file removes
    `UNSIGNED` from the live column, and the column then accepts negative values. It also removes
    `ZEROFILL`, and the size of a `FLOAT` or `DOUBLE` column, for example of `DOUBLE(10,2)`. The
    stored values do not change, but the server can show them in another form: `5.125` for
    `00005.125`, or `1234.57` for `1234.568` in a `FLOAT(7,3)` column. When a foreign key uses the
    column, the `run` stops with an error of the server, for example 1833. Before the next `run` or
    rollback, add `'unsigned' => true` to such a column in the old files, and generate the files of
    these tables again. If a `run` of an old file made the table, the column has no `UNSIGNED`:
    change the column first if it must have it. In the strict SQL mode, a change to `UNSIGNED` stops
    with 1264 when the column has a negative value. Also, if your PHP code reads such a column from
    `listColumns()`, expect `isUnsigned()` true
    ([#695](https://github.com/phalcon/migrations/issues/695)).
86. PostgreSQL: look at the date style of the server with `SHOW DateStyle`, as the user of the
    package. The environment variable `PGDATESTYLE` of the PHP process also sets the style. The
    package now sets the style `ISO` on each connection (`SET DateStyle TO ISO`), and keeps the
    order of the day and the month of the server. Before, the files had the dates in the style of
    the server. A `run` on a server with another style then read other dates, with no error:
    `01/02/2026` is 1 February with `SQL, DMY` and 2 January with `ISO, MDY`. If the style starts
    with `ISO`, change nothing. If not, generate the files of the tables with a `DATE`, `TIMESTAMP`
    or `TIMESTAMPTZ` column again, with the data when they have a data file. Also examine the dates
    in each database where a `run` used another style. Before the next `run` or rollback, change the
    dates in the PHP code of the old files to the ISO form, for example `2026-02-01`. If you do not,
    a `run` or a rollback that applies such a file to a live table sets the default of the column
    again. With the order `DMY` or `MDY`, this is the same date, but with `German, MDY` it is
    another date, with no error. With the order `YMD`, the `run` stops with the error 22008. A short
    name of a time zone in the file, for example `IST`, can also give another time. If a migration
    reads a date as text on such a server, expect the ISO form
    ([#699](https://github.com/phalcon/migrations/issues/699)).
87. MySQL and MariaDB: find the columns with a `?` in a value of an `ENUM` or a `SET`, in a default
    or in the expression of a generated column, for example with `SELECT table_name, column_name
    FROM information_schema.columns WHERE table_schema = DATABASE() AND (column_type LIKE '%?%' OR
    column_default LIKE '%?%' OR generation_expression LIKE '%?%')`. The server also shows `?` there
    for a character of 4 bytes, for example an emoji (MariaDB shows `????` in an expression), and
    `generate` wrote this `?` in the file, with no message. A `run` of such a file on a new database
    makes a column with `?`, and the rows with the character do not load (error 1265). The package
    now reads the real text, when the `charset` of the connection is `utf8mb4` (the default). For
    the values and for a plain default, it uses a temporary table, so the user of the package needs
    the privilege `CREATE TEMPORARY TABLES` when a table has such a `?`, also a real one. With no
    such privilege, `generate` and `run` stop with `TemporaryTableNeedsPrivilege`. If the text of a
    column has such a character, generate the file of the table again, and write the character in
    the old files also: a `run` on a new database runs them. A `run` or a rollback that applies an
    old file with the `?` to a live table with the character stops with `FourByteTextLost` before it
    changes the table. If you want the real `?` in the live column, change the column with SQL
    before the `run`. If a `run` of an old file made a table, correct the column and its rows with
    SQL ([#703](https://github.com/phalcon/migrations/issues/703)).
88. If your PHP code calls `Phalcon\Migrations\Mvc\Model\Migration` or
    `Phalcon\Migrations\Migration\Action\Generate`, look for the members that the package did not
    use. `Migration::isSameTable()`, `Migration::resolveDbSchema()` and
    `Generate::getPrimaryColumnName()` are removed, and `Generate::getQuoteWrappedColumns()` is
    private. In place of `resolveDbSchema()`, call `Migration::getSchema()` after
    `Migration::setup()`. In place of `isSameTable()`, compare the names in your code. In place of
    `getPrimaryColumnName()`, take the name of the last column for which `isPrimary()` is true. In
    place of `getQuoteWrappedColumns()`, call `wrapWithQuotes()` with the name of each column.
    `Generate::addMorph()` has no parameter `$snippet`: remove the first argument.
    `Generate::addUp()` and `Generate::addDown()` have no parameter `$shouldExportDataFromTable`:
    give `'always'` as `$exportData` in place of `true` as the third argument. PHP gives no error
    for a third argument by position, and the file then has no `batchInsert()` and no
    `batchDelete()` call. A migration file needs no change
    ([#705](https://github.com/phalcon/migrations/issues/705)).
89. MySQL and MariaDB: find the data files (`.dat`) of the tables with a `TIMESTAMP` column.
    `generate` wrote the values in the time zone of its session, with no offset. A `run` in a
    session with another time zone loaded other moments, with no message. `generate` now writes each
    `TIMESTAMP` value in UTC with the offset `+00:00`, for example `2026-01-02 12:00:00+00:00`, and
    a `run` loads the same moment in each time zone. An old file loads as before: the time zone of
    the session of the `run` gives the moments. If this is not the time zone of the old `generate`,
    or if this time zone has summer time, export the data again from a database with the correct
    rows. The `run` inserts the rows with the offset in a session with the time zone UTC: a trigger,
    a stored generated column and a default of the table also use UTC then. If you load a new MySQL
    data file into another database: PostgreSQL ignores the offset in a `TIMESTAMP` column, so the
    value is the time in UTC, and SQLite keeps the offset in the text
    ([#707](https://github.com/phalcon/migrations/issues/707)).
90. PostgreSQL: find the columns with a default that is a literal of another date or time type than
    the column, for example `'2026-01-02 12:00:00+00'::timestamptz` or `'2026-01-02
    12:00:00'::timestamp(0)` on a `TIMESTAMP` column: `SELECT table_schema, table_name, column_name,
    data_type, column_default FROM information_schema.columns WHERE column_default ~
    '^''[^'']+''::(date|interval|time(stamp)?(\(\d\))? with(out)? time zone)($|[ (])' AND
    column_default NOT LIKE '%::' || data_type AND data_type <> 'interval'`. `generate` wrote only
    the text of such a default, with no cast. A table that a `run` made from the file has another
    default, with no message, or the `run` stopped (an `INTERVAL` literal of more than 24 hours on a
    `TIME` column). `generate` now writes the default with its cast and `'defaultExpression' =>
    true`, so it makes one new version for these tables. A `run` of this version corrects the
    default of a table that an old file made. The rows of such a table do not change: correct them
    with SQL. A `run` of an old file on the first table does not change the default, when the column
    has no other change. With another change of the column, for example a new comment, the `run`
    sets the default of the file: run `generate` again before you change such a column
    ([#721](https://github.com/phalcon/migrations/issues/721)).
91. MariaDB: find the `TIMESTAMP` columns with a literal default: `SELECT table_name, column_name,
    column_default FROM information_schema.columns WHERE table_schema = DATABASE() AND data_type =
    'timestamp' AND column_default LIKE '''%' AND column_default NOT LIKE '''0000%'`. MariaDB shows
    such a default in the time zone of the session, and `generate` wrote this text with no offset. A
    `run` in another time zone gave the column another default, with no message. `generate` now
    writes the default in UTC with the offset `+00:00`, for example `2026-01-02 12:00:00+00:00`, so
    it makes one new version for these tables. A `run` gives the same moment in each time zone. In a
    named time zone, for example `America/New_York`, one hour comes two times at the end of the
    summer time. For a default in the second of these hours, MariaDB stops the `run` with `Invalid
    default value`: set the time zone of the server to `+00:00` for this `run`. An old file works as
    before: the time zone of the session of the `run` gives the moment. If this was not the time
    zone of the old `generate`, the table has a wrong default: run `generate` on a database with the
    correct default, and a `run` of the new version corrects it. The rows of the table do not
    change: correct them with SQL. MySQL has no such change: it shows the default as you wrote it
    ([#725](https://github.com/phalcon/migrations/issues/725)).
92. Examine the `--table` lists of your `run` commands, for example in a script. `run` now stops
    with `TableNotInMigrations` for a name that is in no migration file, and with
    `TablePrefixNoMatch` for a prefix that is in no migration file. It then changes no table and
    writes no version in the log. A comma at the end of the list (`--table=roles,`) gives an empty
    name, and a prefix in a list (`--table=roles,us*`) is not supported: `run` also stops. Before,
    `run` changed no table for such a name, said "was successfully migrated", and wrote the versions
    in the log. If a database has versions in the log, but not their tables, remove these versions
    from the log and run them again with the correct name. `run` now compares the names as the
    database does: on SQLite, and on MySQL with `lower_case_table_names` other than 0,
    `--table=users` runs the file `Users.php` (before: no file). A name that is two times in the
    list runs its file one time ([#731](https://github.com/phalcon/migrations/issues/731)).
93. Examine the scripts that call the command with an option that needs a value. The command now
    stops with `OptionNeedsValue`, before it changes anything, when such an option has no value: for
    example `--log-table` at the end of the command, or `--table $TABLE` with an empty shell
    variable. Before, the command used `true` as the value. `run --log-table` made a new log table
    with the name `1` and ran all the versions again. With the file log, `run --log-path` made a log
    file with the name `1`, with the same result. `list` and `clean` also used the log table `1`. If
    your database has such a table, examine your data for rows that are there two times, and drop
    the table. In the PHP API, `clean()`, `export()`, `generate()` and `run()` now stop with
    `TableNameNotValid` when `tableName` cannot be a name: `true`, an array or a float. The key
    `export-data-from-tables` (`exportDataFromTables` in the PHP API) with a value that is not a
    list of names, for example `123` or `true`, stops with `ExportTablesNotValid`
    ([#737](https://github.com/phalcon/migrations/issues/737)).
94. PostgreSQL and SQLite: find the partial indexes (the indexes with a `WHERE`). On PostgreSQL, use
    `SELECT indexrelid::regclass, pg_get_expr(indpred, indrelid, true) FROM pg_index WHERE indpred
    IS NOT NULL`. On SQLite, use `SELECT name, sql FROM sqlite_master WHERE type = 'index' AND sql
    LIKE '%WHERE%'`. A migration file of an earlier version has no condition for such an index, and
    a `run` or a rollback of it now drops the index and makes it for all the rows, and prints a
    line. Before, the index of the table did not change. When two rows have the same value, the
    database refuses such a `UNIQUE` index, and the `run` stops. PostgreSQL refuses the drop of the
    index of an `EXCLUDE` constraint, and the `run` stops with `FailedToDropIndex`. Before the first
    `run`, run `generate` again for such a table, or add the condition to the file as the argument
    `where` of `Index`, for example `new Index('subs_one_active', ['user_id'], 'UNIQUE', where:
    'state = 1')`. A new database that a `run` of an old file made has the index for all the rows: a
    new version with the condition makes the partial index
    ([#747](https://github.com/phalcon/migrations/issues/747)).
95. PostgreSQL, MySQL and MariaDB: find the integer columns with a default that `generate` changed.
    On PostgreSQL, this is a number with digits after the point, for example `5.6`: `SELECT
    table_schema, table_name, column_name, column_default FROM information_schema.columns WHERE
    data_type IN ('bigint', 'integer', 'smallint') AND column_default ~
    '^''?-?\d+\.\d*[1-9]\d*(''::|$)'`. On MySQL and MariaDB, this is a `BIGINT UNSIGNED` default of
    more than `9223372036854775807`: `SELECT table_schema, table_name, column_name, column_default
    FROM information_schema.columns WHERE column_type LIKE 'bigint%unsigned%' AND
    CAST(column_default AS UNSIGNED) > 9223372036854775807`. `generate` wrote `"5"` for `5.6` and
    `"9223372036854775807"` for `18446744073709551615`, with no message. In a table that a `run`
    made from such a file, an insert can give another value. `generate` now writes the default of
    the table, so it makes one new version for these tables. A `run` of this version corrects the
    default of a table that an old file made. The rows of such a table do not change: correct them
    with SQL. A `run` or a rollback of an old file now sets the default of the file, also in the
    first database. Before, it did not change this default. Before the first `run`, run `generate`
    again for such a table. On PostgreSQL, the query does not find these rare defaults, for which
    `generate` also makes one new version: a number with an exponent, for example `'1e+16'::double
    precision` (the value is the same), a number above the range of `BIGINT` (was
    `"9223372036854775807"`), and `'NaN'::numeric` or `'Infinity'::double precision` (a `run` of an
    old file stops with `FailedToModifyColumn`)
    ([#751](https://github.com/phalcon/migrations/issues/751)).
96. Examine the `--table` lists of your `generate` commands, for example in a script. `generate` now
    stops with `DatabaseTableNotFound` for a name that is not a table: a view, a foreign table or a
    table of an extension (PostgreSQL), a sequence (MariaDB), or an internal table of SQLite, for
    example `sqlite_master`. Remove such a name from the list. To make a view, use SQL in a
    migration. Before, `generate` wrote a table file for each of these names, and the next
    `generate` wrote a drop file. It still writes this drop file when the old table file is there.
    Before the next `generate` or `run`, find the files with such a name, and remove the table file,
    the data file and the drop file from all the versions. To list the views, use `SELECT
    table_schema, table_name FROM information_schema.views`, or on SQLite `SELECT name FROM
    sqlite_master WHERE type = 'view'`. For a view, a `run` of the table file on a new database
    makes a table in place of the view. On the database with the view, it stops on SQLite. On the
    other databases, a `run` of a table file with a data file writes the rows into the table of the
    view, or stops with an error for a duplicate key. A `run` of the drop file of a view stops on
    PostgreSQL. If a `run` made a table in place of a view, drop the table and make the view with
    SQL ([#757](https://github.com/phalcon/migrations/issues/757)).
97. In your migrations folder, find the files whose extension `php` is not in small letters, for
    example `users.PHP`: `find . -iname '*.php' ! -name '*.php' ! -type d`. `run` and `export` now
    stop with `FileExtensionNotValid` for such a file, before `run` changes a table. Before, `run`
    did not run the file, said "was successfully migrated", and wrote the version in the log. Only
    `run --table=users` on a file system that ignores the letter case (Windows, macOS) ran it.
    Change the extension to `.php`. A database that has the version in its log does not run the file
    after this change. For such a database, look at the later versions. If no later version has a
    file for the table, move the file, and its data file (`.dat`), to a new version. If a later
    version has a file for the table, do not move the file: a `morph()` with an old definition drops
    the newer columns. A later file with a `morph()` has the full definition of the table, so the
    table is correct. If the later files have only an `up()`, add the missing change to a new
    version ([#761](https://github.com/phalcon/migrations/issues/761)).
98. PostgreSQL, MySQL and MariaDB: examine the rights of the user that runs `generate`. The database
    shows only the columns on which the user has a right. `generate` wrote a file with only these
    columns, with no message, and a `run` of this file dropped the other columns with their data.
    `generate` now stops with `DatabaseColumnsNotVisible` before it writes a file. Give the user the
    `SELECT` right on the table. On MariaDB, give the rights `SELECT` and `REFERENCES` on the
    database: with only `SELECT`, MariaDB does not show the rules of the foreign keys (see step
    104). On MySQL and MariaDB, `generate` also stops when the user has the right on each column,
    but not on the table: the server does not tell that the user sees all the columns. To find the
    tables with a right on a column, use an administrator. On MySQL and MariaDB, use `SELECT
    DISTINCT grantee, table_schema, table_name FROM information_schema.column_privileges`. On
    PostgreSQL, use `SELECT DISTINCT attrelid::regclass FROM pg_attribute WHERE attacl IS NOT NULL
    AND attrelid >= 16384` in each database. The result can also have a view, or a role in place of
    the user. If such a user generated files for one of these tables, examine the files before the
    next `run`: the columns, the primary key, the indexes and the foreign keys can be incomplete. To
    get the full definition, run `generate` for the table with a user that has all the rights, in an
    empty folder, and add the missing parts to the old files. If a `run` dropped columns from a
    database, restore them and their data from a backup
    ([#763](https://github.com/phalcon/migrations/issues/763)).
99. If a class of your code implements `Phalcon\Migrations\Db\Adapter\AdapterInterface` and does not
    extend `AbstractAdapter`, add the method `hidesColumns(string $schema, string $table, int
    $visible): bool`. PHP does not load the class without it. If the database has no rights on
    columns, return `false`. Return `false` also for a table that does not exist
    ([#763](https://github.com/phalcon/migrations/issues/763)).
100. MySQL and MariaDB: find the tables with a `BIT` column whose rows a `run` loaded from a data
     file (`generate --data`). To list the `BIT` columns, use `SELECT table_schema, table_name,
     column_name FROM information_schema.columns WHERE data_type = 'bit'`. An earlier version loaded
     the number of the data file as a text. Thus the row has the codes of the characters (`5` gave
     53), or the `run` stopped with error 1406. With a `sql_mode` that is not strict, the row has
     all its bits set in place of this error. The load now writes the number. The rows that an
     earlier version loaded keep their values: compare them with the data file, and correct them
     with SQL. For a column `v`, the condition `HEX(v) REGEXP '^(3[0-9])+$'` finds the rows that can
     have such codes. A data file that `generate` made from wrong rows also has the wrong numbers:
     correct it. If you wrote a number in a data file to get the codes of its characters, write the
     value of these codes, for example `53` in place of `5`, or `12594` in place of `12`
     ([#765](https://github.com/phalcon/migrations/issues/765)).
101. PostgreSQL, MySQL and MariaDB: examine the drop files in your migrations folder. To list them,
     use `grep -rl 'dropTable(' .` in this folder. The database does not show a table on which the
     user has no right. `generate` wrote a drop file for such a table, and a `run` of this file
     dropped the table with its rows. If a table must stay, remove its drop file before the next
     `run`. If a `run` dropped a table, restore it from a backup. `generate` now stops with
     `DatabaseTableNotVisible`, before it writes a file, for a table of the migrations that can
     exist, but that the user does not see. Run `generate` with a user that has the `SELECT` right
     on the database (MySQL), the rights `SELECT` and `REFERENCES` on the database (MariaDB), or the
     `SELECT` right on all its tables (PostgreSQL). On MySQL and MariaDB, `generate` also stops for
     a table that was dropped when the user has rights only on tables: the server does not tell such
     a user if a table exists ([#767](https://github.com/phalcon/migrations/issues/767)).
102. PostgreSQL: find the migration files for a table name of more than 63 bytes. To list them, use
     `find . -name '*.php' | LC_ALL=C awk -F/ 'length($NF) > 67'` in your migrations folder. The
     database keeps at most the first 63 bytes of such a name, but `generate` compared the full
     name. It wrote a drop file for the long name, and a `run` of this file dropped the live table
     with its rows, with no error. If the table must stay, remove the drop file (a file with
     `dropTable(`) before the next `run`. If a `run` dropped the rows, restore them from a backup.
     The package now compares the names as the database does. The new file of `generate` has the
     name that the database shows, and the older files with the long name can stay. `run`, `export`
     and `clean` also compare the names in this way. Thus `clean --table` with the long name now
     drops the table, `clean --data-only` no longer empties a log table with a long name, and `run`
     can stop with `MissedVersionSharesTables` for a missed version with such a name. If two of the
     names have the same first 63 bytes, they are one table in the database: give one of the tables
     another name ([#774](https://github.com/phalcon/migrations/issues/774)).
103. MySQL and MariaDB: if your configuration has an empty `schema` (`'schema' => ''`), for example
     from an environment variable with no value, examine the drop files in your migrations folder.
     To list them, use `grep -rl 'dropTable(' .` in this folder. The package looked for the tables
     in a schema with no name. Thus `generate --table=users` wrote a drop file for the table `users`
     of the migrations, although the table exists, and a `run` of this file dropped the table with
     its rows. If a table must stay, remove its drop file before the next `run`. If a `run` dropped
     a table, restore it from a backup. Version 5.0.0 wrote a file with no `'columns'` for such a
     table: see step 81. An empty `schema` is now the same as no `schema`: the package uses the
     default schema. Thus `clean --force` now drops the tables of this schema: before, it dropped no
     table, but made the log empty. An empty `schema` now also works for PostgreSQL, where each
     connection stopped with a syntax error. If your tables are not in the default schema, always
     give the name of their schema: with an empty `schema`, `generate` writes a drop file for each
     table of the migrations that the default schema does not have, when this schema has other
     tables ([#776](https://github.com/phalcon/migrations/issues/776)).
104. MariaDB: examine the files that a user with only the `SELECT` right generated, also together
     with a right such as `LOCK TABLES` or `EXECUTE`. MariaDB does not show the rules (`ON UPDATE`
     and `ON DELETE`) of the foreign keys to such a user. `generate` wrote a file with no foreign
     key, with no message, and a `run` of this file dropped the foreign keys of the table.
     `generate` now stops with `DatabaseReferencesNotVisible` before it writes a file. A `run` or a
     rollback by such a user also stops with this exception when the version has a file for a table
     with a foreign key, also if the file does not change the table. Give the user the rights
     `SELECT` and `REFERENCES` on the database. Then run `generate` for these tables in an empty
     folder, and add the missing foreign keys to the old files before the next `run`. If a `run`
     dropped foreign keys from a database, correct the rows that have no parent row, and add the
     foreign keys again with a new version
     ([#778](https://github.com/phalcon/migrations/issues/778)).
105. MariaDB: find the foreign keys that have the same name for the server. To list them, use
     `SELECT GROUP_CONCAT(constraint_schema, '.', table_name, '.', constraint_name) FROM
     information_schema.referential_constraints GROUP BY constraint_schema, constraint_name HAVING
     COUNT(*) > 1`. MariaDB 12.1 and later gives the names `1`, `2` to the foreign keys that have no
     name in the SQL, in each table. Each MariaDB also compares a letter and the same letter with an
     accent as equal, for example `fk_e` and `fk_é`. `generate` could write the rules (`ON UPDATE`
     and `ON DELETE`) of another foreign key of the list, with no message, and a `run` of this file
     changed the live foreign key. For each table of the list, compare the rules in your files and
     in the database (`SHOW CREATE TABLE`) with the rules that you want. Correct the files before
     the next `run`. If a `run` changed the rules in a database, correct them with a new version.
     MySQL and an earlier MariaDB refuse the same name in two tables, so a `run` of such files stops
     there: give each foreign key its own name
     ([#780](https://github.com/phalcon/migrations/issues/780)).
106. Examine the drop files in your migrations folder. To list them, use `grep -rl 'dropTable(' .`
     in this folder. When the database had no table other than the log table, for example because
     the configuration had the name of another database or schema, `generate --table=users` wrote a
     drop file for the table `users` of the migrations. A `run` of this file with the correct
     configuration dropped the table with its rows. If a table must stay, remove its drop file
     before the next `run`. If a `run` dropped a table, restore it from a backup. Version 5.0.0
     wrote a file with no `'columns'` for such a table: see step 81. With a list of tables,
     `generate` now stops with `DatabaseTableNotFound` for such a database, before it writes a file.
     To drop the last table of a database, write its drop file by hand
     ([#782](https://github.com/phalcon/migrations/issues/782)).
107. Examine the data files (`.dat`) of the tables with a `DOUBLE`, `FLOAT` or `REAL` column. On
     SQLite, also examine the other tables with a floating-point number, for example in a `DECIMAL`
     column. `generate --data` wrote such a value with no more than 14 digits (the default of the PHP
     setting `precision`), for example `0.3` for `0.30000000000000004`. On PostgreSQL, this was only
     with PHP 8.4 and later. MySQL and MariaDB also gave only 6 digits of a `FLOAT` value, for
     example `16777200` for `16777216`. A `run` of such a file stored the value with fewer digits,
     with no message. Generate the data files of such tables again from a database that has the
     correct values. If a `run` filled a database from such a file, compare the values with the
     correct database, and correct them. The data file now has all the digits that the value needs,
     and a value that was complete keeps its text. For PostgreSQL 11, see also step 109
     ([#784](https://github.com/phalcon/migrations/issues/784)).
108. PostgreSQL: find the indexes, the `UNIQUE` constraints and the primary keys with `INCLUDE`
     columns or with `NULLS NOT DISTINCT`. To list them, use `SELECT indexrelid::regclass,
     pg_get_indexdef(indexrelid) FROM pg_index WHERE pg_get_indexdef(indexrelid) ~
     'INCLUDE|NULLS NOT DISTINCT'`. A migration file of an earlier version has the `INCLUDE`
     columns as usual columns of the index, and no `NULLS NOT DISTINCT`. Thus a database that a
     `run` of such a file made has a weaker rule. For example, for `PRIMARY KEY (id) INCLUDE (state)` it has `PRIMARY KEY
     (id, state)`, and accepts the same `id` two times. A `run` or a rollback of such a file now
     also changes a table that has the correct index: it makes the index of the file, and prints a
     line. Before, the index of this table did not change. A `UNIQUE` constraint becomes a unique
     index. PostgreSQL refuses the drop of an index or a key that a foreign key uses,
     and of some indexes of a partition. Then the `run` stops with `FailedToDropIndex` or
     `FailedToDropPrimaryKey`. It stops with `FailedToAddPrimaryKey` when an included column of the
     primary key has `NULL`. Before the first `run`, run `generate` again for such a table, or
     correct the file, for example `new Index('users_note', ['note'], 'UNIQUE', include: ['state'])`
     or `new Index('users_note', ['note'], 'UNIQUE', nullsNotDistinct: true)`. In a database that a
     `run` of an old file made, find and correct the rows that the correct rule refuses. Then a new
     version with the correct index makes the index again. The old file also made each included
     column of a primary key `NOT NULL`. If such a column must accept `NULL`, also set
     `'notNull' => false` for it in the new version
     ([#786](https://github.com/phalcon/migrations/issues/786),
     [#792](https://github.com/phalcon/migrations/issues/792)).
109. PostgreSQL 11, and a later version with the setting `extra_float_digits` of 0 or less
     (`SHOW extra_float_digits`): examine the files that `generate` wrote for the tables with a
     `DOUBLE PRECISION` or `REAL` column. Such a server showed a number of these types with no more
     than 15 digits, or 6 for a `REAL`, for example `0.3` for `0.30000000000000004` or `16777200`
     for `16777216`. The data files (`.dat`) had only these digits, and also the `default` of such a
     column in the migration file, when the default has quotes in the database. The
     `PARTITION_BOUND` of a partition also had only these digits, when the key of its table has such
     a column: a `run` made the partition with another bound, or stopped with
     `FailedToAttachPartition`. A `run` on a new database stored these other values, with no
     message. A `run` of such a migration file now also changes the default of a table that has the
     correct default: before, it did not change. Before the first `run`, generate the files of such
     tables again from a database that has the correct values, or correct the `default` and the
     `PARTITION_BOUND` in the file. If a `run` filled a database from such a file, compare the
     values and the defaults with the correct database, and correct them. SQLite: find the numeric
     columns with the text `INF` or `-INF`, for example with
     `SELECT * FROM prices WHERE amount IN ('INF', '-INF')`. A `run` stored this text for an
     infinite number of a data file. To correct it, use
     `UPDATE prices SET amount = 9e999 WHERE amount = 'INF'` and
     `UPDATE prices SET amount = -9e999 WHERE amount = '-INF'`. A `run` now stores the number, also
     from a data file of an earlier version
     ([#788](https://github.com/phalcon/migrations/issues/788)).
110. MariaDB: find the versions that remove a column from the primary key and let it accept `NULL`
     (`'notNull' => false` in the file of the new version). A `run` of such a version said
     "Success", but the column stayed `NOT NULL`. A rollback of a version that adds such a column
     to the primary key had the same effect. Compare such a column with
     `SHOW CREATE TABLE users`, with your table. To correct it, write a new version with the same
     file, or use SQL, for example `ALTER TABLE users MODIFY state INT NULL`, with the full
     definition of the column. Before this, do not run `generate` on such a database: it writes
     `'notNull' => true`. A `run` on a new database now makes the correct column
     ([#792](https://github.com/phalcon/migrations/issues/792)).
111. PostgreSQL and SQLite: find the indexes with a `COLLATE`. On PostgreSQL, use
     `SELECT indexdef FROM pg_indexes WHERE indexdef LIKE '% COLLATE %'`. On SQLite, use
     `SELECT name, sql FROM sqlite_master WHERE type = 'index' AND sql LIKE '%COLLATE%'`. A
     migration file of an earlier version does not have the `COLLATE` of a column of the index,
     and on PostgreSQL also not the `COLLATE` of an expression. Thus a database that a `run` of
     such a file made can have another rule. For example, for a `UNIQUE` index on
     `email COLLATE NOCASE`, it accepts `a@example.com` and `A@example.com`. A `run` or a
     rollback of such a file now also changes a table that has the correct index: it makes the
     index of the file, and prints a line. Before, the index of this table did not change.
     PostgreSQL refuses the drop of an index that a foreign key uses, of the index of an
     `EXCLUDE` constraint, and of some indexes of a partition. Then the `run` stops
     with `FailedToDropIndex`. It stops with `FailedToAddIndex` when the table has rows that the
     `UNIQUE` index of the file refuses. Before the first `run`, run `generate` again for such a
     table, or correct the file, for example
     `new Index('users_email', ['email'], 'UNIQUE', collations: ['email' => 'NOCASE'])`. In a
     database that a `run` of an old file made, find and correct the rows that the correct rule
     refuses. Then a new version with the correct index makes the index again
     ([#794](https://github.com/phalcon/migrations/issues/794)).
112. PostgreSQL: find the `EXCLUDE` constraints. To list them, use
     `SELECT conrelid::regclass, conname, pg_get_constraintdef(oid) FROM pg_constraint WHERE contype = 'x'`.
     A migration file of an earlier version has a plain index in place of such a constraint. Thus
     a database that a `run` of such a file made accepts rows that the constraint refuses. Now
     `generate` does not write this index, and prints the SQL that adds the constraint. In a
     database that a `run` of an old file made, find and correct the rows that the constraint
     refuses. Then run `generate` again for such a table, and put two statements in the method
     `up()` of the new version: `ALTER TABLE <table> DROP CONSTRAINT IF EXISTS <name>`, and then
     the SQL of `generate`. Thus each database gets the constraint: a new one, one that an old
     file made, and one that has the constraint. Do not use the method `afterCreateTable()` of
     the new version: it does not run, because the old version makes the table
     ([#796](https://github.com/phalcon/migrations/issues/796)).
113. PostgreSQL: find the columns in your files that have `??` in a `default` or in `generated`, which you
     wrote for the JSONB operator `?` (also `??|` and `??&`). Write one `?`: the package now sends the
     text of the file with no change, also when a version adds or changes a column. In the SQL that you
     send with `getConnection()->execute()`, `??` stays necessary. With PHP 8.2 or 8.3, also find the
     texts that a `run` changed: defaults, comments, the expressions of generated columns and the bounds
     of partitions. This occurred when the SQL had a backslash before a quote (also a backslash at the
     end of a text) and a later `?`, `??` or `:name`. In a new table, the two can be in different
     columns. The database then has `$1` or a higher number in place of a `?` or a `:name`, and `?` in
     place of `??`, with no message. To find the defaults and the expressions, use
     `SELECT adrelid::regclass, adnum, pg_get_expr(adbin, adrelid) FROM pg_attrdef WHERE pg_get_expr(adbin, adrelid) ~ '\$[0-9]'`.
     To find the comments, use
     `SELECT objoid::regclass, objsubid, description FROM pg_description WHERE classoid = 'pg_class'::regclass AND description ~ '\$[0-9]'`.
     To find the bounds, use
     `SELECT oid::regclass, pg_get_expr(relpartbound, oid) FROM pg_class WHERE pg_get_expr(relpartbound, oid) ~ '\$[0-9]'`.
     Compare each result with your file. The queries do not find a `??` that became `?`: for this, find
     `??` in the texts of your files. To correct a default or a comment, write a new version with the
     same file. Correct the other texts with SQL, for example with `psql`. In the SQL of a migration,
     write the backslash as `\x5c` in an `E` text, for example `E'a\x5c''s ? b'` (in a PHP string with
     double quotes, `\\x5c`). Do not run `generate` on such a database before: it writes the wrong text
     in the file ([#798](https://github.com/phalcon/migrations/issues/798)).
114. SQLite: make sure that your configuration always has a `dbname`. With an empty text or with no
     `dbname`, for example from an environment variable that is not set, a command that connects to
     the database now stops with `DatabaseNameNotSet`. Before, a `run` said "Success", but it used a
     temporary database and kept no table. With the database log, each `run` said this again. With
     the file log, the default of version 5.0.0, the next `run` said "Everything is up to date". If
     you keep the file log (`log-in-db` is `false`) and only such runs wrote it, delete the log file
     (`.phalcon/migration-version`, or the file of `log-path`) before the first `run` with the
     correct `dbname`. If you do not, this `run` makes no tables. For a temporary database, for
     example for `export`, use `:memory:` ([#802](https://github.com/phalcon/migrations/issues/802)).
115. PostgreSQL: if your configuration reads `schema` or `port` from an environment variable, make
     sure that the variable is set. An empty text or `false` stopped each command before. Now it is
     no value: the package uses the schema `public` and the port 5432. Thus `clean --force` now drops
     the tables of `public`. MySQL and MariaDB: `false` for `schema` also stopped each command before.
     Now the package uses the database of `dbname`
     ([#802](https://github.com/phalcon/migrations/issues/802)).
116. Examine the scripts that call the command. An option that the command does not have now stops
     each action with `UnknownOption`, before it changes anything. Before, it had no effect and gave
     no message: `clean --force --tables=users` dropped all the tables, `run --dry-run` ran the
     migrations, and `generate --dry-run` wrote the files (the correct options are `--table` and
     `--dry`). `migrate-files` accepts only `--migrations`, `--dry-run` and `--help`. An empty text
     for an option that needs a value, for example `--table="$TABLE"` with an empty shell variable,
     now stops with `OptionNeedsValue`. Before, `run --table=` took all the tables, `run --version=`
     rolled back each version after the first one, and `generate --version=` wrote a version `0.0.0`.
     To use the default or the value of the configuration, leave out the option. To generate with no
     namespace when the configuration has one, use `--namespace='\'`. To generate with no
     description, remove `descr` from the configuration. `--help` and `-h` after an action now show
     the help and do nothing else: before, `clean --force --help` dropped all the tables. If your
     configuration file reads its own option from the command line, for example `--env=prod`, use an
     environment variable. If your application extends
     `Phalcon\Migrations\Console\Commands\Migration` with its own options, give them in
     `getPossibleParams()`. `migrate-files` does not accept them
     ([#804](https://github.com/phalcon/migrations/issues/804)).
117. Examine the `--table` lists of your `clean` and `export` commands, for example in a script.
     The two actions now stop with an error for a name that finds no table, before they drop,
     delete or print anything. `clean` stops with `DatabaseTableNotFound` for a name that is not
     a table of the database. Thus a second `clean --force --table=users` stops, because the first
     one dropped the table. `export` stops with `TableNotInMigrations` for a name that is in no
     migration file. Before, the actions gave no message for such a name. Remove from the list the
     name of the log table, a table of a PostgreSQL extension, an internal table of SQLite, a
     prefix (`us*`) and a comma at the end. In PHP, an empty text for `tableName` of
     `Migrations::clean()` and `Migrations::export()` also stops the action. Before, it did
     nothing. For all the tables, use `@`
     ([#806](https://github.com/phalcon/migrations/issues/806)).

### Changes you can see

- The morph compares the form in which the database stores each column. A type that the database
  stores as another type, a size that it does not keep, or an attribute that it does not store
  (for example `unsigned` on PostgreSQL) gives no change at each run, and a rename of such a column
  keeps its data ([#342](https://github.com/phalcon/migrations/issues/342)).
- A `DECIMAL` or `NUMERIC` column with the scale 0 (for example `DECIMAL(10,0)`) gives no change
  at each run when the file has no `scale`, as `generate` writes it. Before, each `run` changed
  the column again ([#530](https://github.com/phalcon/migrations/issues/530)).
- MySQL: a `DECIMAL` column with no size in the file (MySQL makes `DECIMAL(10,0)`) gives no
  change at each run. Before, each `run` changed the column again
  ([#595](https://github.com/phalcon/migrations/issues/595)).
- MySQL and MariaDB: a `size` that is the text of an integer, for example `'size' => '20'`, is the
  same as the integer and gives no change at each run. Before, each `run` changed the column again
  ([#657](https://github.com/phalcon/migrations/issues/657)).
- MySQL, MariaDB and PostgreSQL: more texts in `size` give no change at each run: a number with
  zeros or spaces, for example `'020'` or `' 20'`, and a size with its scale, for example `'10,2'`.
  On MySQL and MariaDB, also the values of an `ENUM` or a `SET`, for example `"'x','y'"`. Before,
  each `run` changed the column again (on PostgreSQL, not for `'10,2'`). `Column::getSize()` and
  `Column::getScale()` now give the numbers 10 and 2 for `'10,2'`, not the text and `null`
  ([#675](https://github.com/phalcon/migrations/issues/675)).
- MySQL and MariaDB: `Column::TYPE_TINYINTEGER` with the `size` 1 is the same column as
  `Column::TYPE_BOOLEAN`, `TINYINT(1)`, and gives no change at each run. Before, each `run` changed
  such a column again. For an `unsigned` column, this was so for `Column::TYPE_BOOLEAN` on MySQL,
  and for the `size` 1 on MariaDB. A `run` of a file with the `size` 1 now changes a `TINYINT`
  column of another display width to `TINYINT(1)` one time (on MySQL, not an `unsigned` column: it
  has no display width). The values do not change. When the same version also gives such a column a
  new name, the `run` stops if the column has data: change the name and the `size` in two versions
  ([#677](https://github.com/phalcon/migrations/issues/677)).
- MySQL and MariaDB: a `DECIMAL`, `FLOAT` or `DOUBLE` column with `'unsigned' => true` in the file
  gives no change at each run. Before, each `run` changed the column again
  ([#695](https://github.com/phalcon/migrations/issues/695)).
- PostgreSQL: the same moment in another time zone is the same literal default of a `TIMESTAMPTZ`
  column, for example `2026-01-02 07:00:00-05` in the file and `2026-01-02 12:00:00+00` in the
  database. It gives no change at each run. Before, each `run` in a session with another time zone
  set the default again ([#701](https://github.com/phalcon/migrations/issues/701)).
- PostgreSQL: the same moment in another time zone is also the same expression, for example
  `'2026-01-02 07:00:00-05'::timestamp with time zone` in the file and `'2026-01-02
  12:00:00+00'::timestamp with time zone` in the database. This is for an expression default, a
  generated column and an index on an expression. It gives no change at each run. Before, each `run`
  in a session with another time zone set the default again, wrote the table with the generated
  column again, or made the index again ([#717](https://github.com/phalcon/migrations/issues/717)).
- PostgreSQL: a date or time default in another form than PostgreSQL shows, for example `2026-01-02`
  for a `TIMESTAMP` column (PostgreSQL shows `2026-01-02 00:00:00`) or `12:00` for a `TIME` column,
  gives no change at each run. Before, each `run` set the default again
  ([#719](https://github.com/phalcon/migrations/issues/719)).
- MySQL and MariaDB: a date or time default in another form than the server shows, for example
  `2026-01-02` for a `DATETIME` column (the server shows `2026-01-02 00:00:00`), `12:00` for a
  `TIME` column or `26` for a `YEAR` column, gives no change at each run. Before, each `run` changed
  the column again ([#749](https://github.com/phalcon/migrations/issues/749)).
- The type of a column in a file has no letter case: `'type' => 'DATETIME'` is the same as
  `Column::TYPE_DATETIME`, also in the SQL. Before, the SQL did not have the rules of the type. On
  MySQL, `'DATETIME'` with the default `CURRENT_TIMESTAMP` stopped the `run` with 1067, and
  `'VARBINARY'` with the default `0xAB` had this text as its default. The next `run` corrects such a
  default, also for `'BINARY'`, and for `'BIT'` with a number as its default. The rows do not change.
  A `run` that makes a `'VARBINARY'` or `'BINARY'` column with the default `0x` now stops, as it does
  for the constant. `'BLOB'`, `'FLOAT'` and `'TEXT'` with a `size` stay as before: the SQL has the
  size ([#659](https://github.com/phalcon/migrations/issues/659)).
- A column type with quotes in a file, for example `"ENUM('A','b')"` or `'"Status"'`, is in the SQL
  as it is in the file. Before, the SQL had it in upper case: MySQL made `ENUM('A','B')`, SQLite
  made a `CHECK` with other values, and PostgreSQL stopped, because the type `"STATUS"` does not
  exist. When the name in the database is in upper case, write it in upper case in the file:
  PostgreSQL now stops for another letter case. On MySQL, the next `run` corrects the values of the
  column, and the rows get the value of the file. **Examine the collation of the table before this
  `run`.** With a collation that has a letter case (for example `utf8mb4_bin`), the value `B` of a
  row is not the value `b` of the file. In the strict SQL mode, MySQL stops the `run` with 1265, and
  the rows do not change. In another SQL mode, MySQL replaces such a value with an empty text, with
  no message. For such a table, correct the column and the rows with SQL first. On SQLite, the
  `CHECK` of a table that exists does not change
  ([#679](https://github.com/phalcon/migrations/issues/679)).
- SQLite: the package finds a table in each letter case of an ASCII letter, as SQLite does: with the
  table `users`, a file `Users.php` is a file of this table. Before, the package did not find the
  table. A `run` of such a file stopped with `table "Users" already exists`, and a rollback dropped
  the table with its rows, with no message. Now the `run` changes the table as it does for
  `users.php`: for example, it drops a column that the file does not have. The rollback of a version
  that made the table stops with `RollbackDropsTablesWithData` when the table has rows. The same
  rule is for the log table, and its lock file now has the name in lower case. A foreign key that
  has the name of the table in another letter case, for example `REFERENCES USERS (code)`, now also
  stops the drop of the column that it refers to
  ([#681](https://github.com/phalcon/migrations/issues/681)).
- A PHP boolean in `default` is a number on each server: `true` is `1` and `false` is `0`. Before,
  `false` was the empty text: MySQL stopped the `run` with 1067 and PostgreSQL with 22P02 for a
  number or a `BOOLEAN` column, and SQLite made the default `''` with no message. With `true`, each
  `run` on MySQL and PostgreSQL changed the column again. On a text column with `false`, the next
  `run` on MySQL and PostgreSQL changes the default from `''` to `0`: to keep the empty text, write
  `'default' => ''`. On MySQL, `false` on a `SET` or an `ENUM` column that does not have the value
  `0` stops the `run` with 1067: write a value of the column, or `''` for an empty `SET`. SQLite
  cannot change a default: for a table with the wrong default `''`, make the table again with SQL,
  and correct the rows that have the empty text. `Column::getDefault()` gives the number. On
  PostgreSQL, the default of a `BOOLEAN` column compares by its value: `1`, `'t'`, `'yes'` and
  `'on'` are the same as `'true'`, and `0`, `'f'`, `'no'` and `'off'` are the same as `'false'`.
  Before, each `run` changed such a column again
  ([#683](https://github.com/phalcon/migrations/issues/683)).
- SQLite: the statements of an index use the schema (`main`, or the name of an attached database).
  Before, `addIndex()` and `createTable()` with an index, and a `run` that added an index with
  `'schema' => 'main'` in the configuration, stopped with `near ".": syntax error`. `dropIndex()`
  did not use the schema: with an index of the same name in two databases, it dropped the first one
  that SQLite found, for example the index of `main`, with no message. With no schema, the SQL does
  not change ([#685](https://github.com/phalcon/migrations/issues/685)).
- On a `BOOLEAN` column, the text `true` or `false` in `default` is `1` or `0` on each server, in
  each letter case. Before, `generate` on PostgreSQL wrote this text, and a `run` of the file on
  MySQL stopped with 1067. On SQLite, the default was the text `'true'` or `'false'`, with no
  message, and a new row had this text: PHP reads the text `'false'` as true. For such a SQLite
  table, make the table again with SQL, and correct the rows. `generate` on PostgreSQL now writes
  `"1"` and `"0"`; a file with `"true"` or `"false"` stays correct. On a `BOOLEAN` column, a boolean
  is a value, also with `defaultExpression`: before, PostgreSQL stopped with 42804 for the PHP value
  `true` there. For a SQLite table that has `BOOLEAN DEFAULT 'true'`, `generate` also writes `"1"`:
  a new table then has the number ([#687](https://github.com/phalcon/migrations/issues/687)).
- SQLite: `generate` writes a foreign key with no referenced column (`REFERENCES other`) with the
  columns of the primary key of the other table, for example `'referencedColumns' => ['id']`.
  Before, it stopped with a PHP `TypeError`. When the other table does not exist, has no primary
  key, or its primary key does not have the same number of columns, `generate` stops with
  `ReferencedColumnsUnknown`: correct the tables with SQL
  ([#689](https://github.com/phalcon/migrations/issues/689)).
- MySQL and MariaDB, and PostgreSQL with `skip-transaction`: a `run` that stops with
  `GeneratedColumnChangeNotSupported` stops before it changes a column of the table. Before, the
  table kept the changes that came before the generated column, for example a new column
  ([#691](https://github.com/phalcon/migrations/issues/691)).
- `generate` with data writes the data files into the version folder only after it read all the
  tables. During the read, they are in the hidden folder `.generate-<version>` of the migrations
  folder, so the migrations folder must be writable, also with `--force`. When `generate` stops
  during the read, the version folder is the same as before, also with `--force` and after an SQL
  error. Before, the stop left new `.dat` files next to the old `.php` files. If
  `generate --force` of an earlier version of the package stopped, generate that migration version
  again. `generate` first deletes a folder that has the name of its hidden folder. When the process
  of `generate` was killed, its hidden folder can stay: delete it
  ([#663](https://github.com/phalcon/migrations/issues/663)).
- `generate` with data stops with `CannotWriteFile` when the disk does not take a row of a data
  file, for example when it is full. The version folder is then the same as before. Before, PHP
  showed the notice `fputcsv(): Write of ... bytes failed`, `generate` said "Success", and the data
  file had only a part of the rows. If you find this notice in the PHP log, generate that migration
  version again ([#727](https://github.com/phalcon/migrations/issues/727)).
- `generate` and `migrate-files` stop with `CannotWriteFile` when they cannot write a migration
  file, for example when the disk is full. `generate` now writes each file to the hidden folder
  `.generate-<version>` first, also with no data, and then moves the files into the version folder.
  With `--force`, the migrations folder and the version folder must be writable. When the write to
  the hidden folder fails, the version folder is the same as before. When a move fails, the version
  folder can have new and old files: correct the cause, then run `generate --force` again. A move
  fails, for example, when a folder has the name of the file, or when the version folder is a link
  to another disk that is full. Before, `generate` gave only a PHP warning or notice with exit code
  0, and the version had an empty file, a part of a file, or no file for the table. If you find an
  empty `.php` file in a version folder, generate that migration version again. With `--force`,
  `generate` now replaces the old file: it also replaces a file that has no write permission, it
  replaces a link and not its target, and the file gets the permissions of a new file.
  `migrate-files` does not change the file that it cannot write. Before, it said `Updated` for this
  file, and with a full disk the file lost its end
  ([#753](https://github.com/phalcon/migrations/issues/753)).
- PostgreSQL: the default of a `DOUBLE PRECISION` column in a file compares by its value, for
  example `"1.50"` is the same as `1.5`. Before, another form of the same value changed the
  default at each run ([#529](https://github.com/phalcon/migrations/issues/529)).
- MySQL and MariaDB: the time function in `default` and `onUpdate` of a `DATETIME` or
  `TIMESTAMP` column compares in one form: for example `CURRENT_TIMESTAMP`, `current_timestamp()`,
  `NOW()`, `LOCALTIMESTAMP` and `CURRENT_TIMESTAMP(0)` are the same. Before, a file with the form
  of the other server changed the column at each run
  ([#537](https://github.com/phalcon/migrations/issues/537)).
- MySQL and MariaDB: an expression default with only the time function compares in one form, on
  each column type: for example `current_timestamp()`, `LOCALTIME()` and `now(0)` are the same as
  `now()`, and `current_timestamp(3)` is the same as `now(3)`. On MariaDB, such an expression on a
  `DATETIME` or `TIMESTAMP` column is the plain function, with the precision that MariaDB gives
  it. Before, a file of the other server changed the column at each run. On MySQL,
  `DEFAULT (now())` and `DEFAULT CURRENT_TIMESTAMP` stay two different defaults
  ([#571](https://github.com/phalcon/migrations/issues/571)).
- MySQL: a `CURRENT_TIMESTAMP(n)` default with a smaller precision than the column, which a file
  of a MariaDB table can have, is now the expression `DEFAULT (now(n))`, for example for
  `CURRENT_TIMESTAMP(2)` on a `DATETIME(3)` column. Before, the `run` stopped with 1067. Each
  other precision that is not the precision of the column still stops the `run`
  ([#636](https://github.com/phalcon/migrations/issues/636)).
- MySQL and MariaDB: `NOW(n)`, `LOCALTIME` and `LOCALTIMESTAMP` in `default` of a `DATETIME` or
  `TIMESTAMP` column are now the time function in the SQL too, for example `DEFAULT NOW(3)`.
  Before, the SQL had the name as a text in quotes, and the `run` stopped with 1067. Write the
  precision of the column as its `size`: a file with no `size` changes a `DATETIME(6)` column to
  `DATETIME`, and the values lose their fraction. On MariaDB, this is now also true for a file
  with `NOW(6)`, as for `CURRENT_TIMESTAMP(6)`. MySQL refuses these two defaults with no `size`
  ([#653](https://github.com/phalcon/migrations/issues/653)).
- PostgreSQL: the time function in `default` of each column type compares in the form PostgreSQL
  shows: `NOW()` is `now()`, `CURRENT_TIMESTAMP` with or without `()` is `CURRENT_TIMESTAMP`, and
  `current_timestamp(n)` is `CURRENT_TIMESTAMP(n)`. Before, a file with `NOW()` changed the column
  at each run ([#594](https://github.com/phalcon/migrations/issues/594)).
- PostgreSQL: a change of the base type of a column writes `USING <column>::<type>`, as the hint
  of PostgreSQL says. A cast that PostgreSQL does only on request now works, for example
  `CHARACTER VARYING` to `INTEGER`, or `INTEGER` to `BOOLEAN` (0 is `false`, each other value is
  `true`). Before, such a `run` stopped with 42804 ("cannot be cast automatically"). A value that
  PostgreSQL cannot cast, or a value that is too long, still stops the `run`: the cast has no
  size. The same statement removes the live default, and the morph then sets the default of the
  file. A change of only the size, a generated column, and a type name that is not a type of the
  package (for example `'varchar(3)'`) have no `USING`. `INTEGER` to `BIT` still stops: write
  this change with SQL ([#622](https://github.com/phalcon/migrations/issues/622)).
- PostgreSQL: a `run` adds the missing sequence to an integer column of a live table that has
  `'autoIncrement' => true` in the file, for example the sequence `t_n_seq` for the column `n` of
  the table `t`. The next row gets the number after the highest value of the column. A row with
  `NULL` keeps it. Before, the `run` added no sequence and gave no message. The role of the
  connection must own the table, or be a member of its owner, and the owner needs the `CREATE`
  right on the schema: if not, the `run` stops. Another role that inserts rows needs a right on
  the new sequence, for example `GRANT USAGE ON SEQUENCE t_n_seq TO <role>;`. A partition gets no
  sequence of its own. Also, when the `run` changes the integer type of such a column, the
  sequence that the column owns gets the new type. Before, the sequence of a key that became
  `bigint` stopped at 2147483647. A sequence with a number that is too high for the new type stops
  the `run`. The morph ignores the `default` of such a column, but not in a partition: before, the
  `run` replaced the sequence with this default
  ([#522](https://github.com/phalcon/migrations/issues/522)).
- The files of `generate` can change one time. `generate` then writes one new version for each
  changed table:
  - PostgreSQL: a `FLOAT` or `DOUBLE PRECISION` column is `TYPE_DOUBLE` (was `TYPE_FLOAT`), and a
    `VARCHAR` with no length has no size (was `1`)
    ([#389](https://github.com/phalcon/migrations/issues/389),
    [#390](https://github.com/phalcon/migrations/issues/390));
  - PostgreSQL: a `REAL` column is `TYPE_FLOAT` with `'size' => 24` (was `TYPE_FLOAT` with no
    size), and a table that `run` makes from the file has a `REAL` column (was
    `DOUBLE PRECISION`) ([#527](https://github.com/phalcon/migrations/issues/527));
  - PostgreSQL: a `TIMESTAMPTZ` column is `TYPE_TIMESTAMPTZ` (was `TYPE_TIMESTAMP`), and a table
    that `run` makes from the file has a `TIMESTAMPTZ` column (was `TIMESTAMP`)
    ([#667](https://github.com/phalcon/migrations/issues/667));
  - PostgreSQL: a literal default of a `TIMESTAMPTZ` column is in UTC, for example `2026-01-02
    12:00:00+00` (was in the time zone of the session), so `generate` in another time zone makes no
    new version for it ([#701](https://github.com/phalcon/migrations/issues/701));
  - PostgreSQL: a literal moment with the cast `::timestamp with time zone` in an expression (a
    default, a generated column, a part of an index, the key of a partitioned table) and a moment in
    the bound of a partition are in UTC (were in the time zone of the session), so `generate` in
    another time zone makes no new version for them. The bound does not change when the key of the
    partitioned table has an expression, or a column that is not a boolean, a number, or a date or
    time. A moment in the literal of an array or of a range, with a year of five digits, or before
    Christ also does not change ([#717](https://github.com/phalcon/migrations/issues/717));
  - PostgreSQL: a default that is a literal of another date or time type than the column has its
    cast and `'defaultExpression' => true`, for example `'default' => "'2026-01-02'::date"` for a
    `TIMESTAMPTZ` column (was the text `"2026-01-02"`)
    ([#721](https://github.com/phalcon/migrations/issues/721));
  - an integer column has the default of the table. PostgreSQL: `'default' => "5.6"` with
    `'defaultExpression' => true` (was `"5"`), also with a cast, for example `"'5.5'::double
    precision"`. MySQL and MariaDB: `"18446744073709551615"` for a `BIGINT UNSIGNED` column (was
    `"9223372036854775807"`) ([#751](https://github.com/phalcon/migrations/issues/751));
  - MariaDB: a literal default of a `TIMESTAMP` column is in UTC with its offset, for example
    `2026-01-02 12:00:00+00:00` (was in the time zone of the session, with no offset), so `generate`
    in another time zone makes no new version for it
    ([#725](https://github.com/phalcon/migrations/issues/725));
  - PostgreSQL, MySQL and SQLite: the default `true` or `false` of a `BOOLEAN` column is `"1"` or
    `"0"`, with no flag (was `"true"` or `"false"` on PostgreSQL and for a text on SQLite, and this
    text with `'defaultExpression' => true` for `DEFAULT (true)` on MySQL and `DEFAULT true` on
    SQLite) ([#687](https://github.com/phalcon/migrations/issues/687));
  - SQLite: each column has the type that SQLite stores, with no size (for example `TYPE_TEXT` for
    `VARCHAR` and `CHARACTER`, `TYPE_INTEGER` for `BIGINT` and `TINYINT`, `TYPE_DATETIME` for
    `TIMESTAMP`) ([#342](https://github.com/phalcon/migrations/issues/342));
  - MySQL and PostgreSQL: a time column with a precision has its `size`, and a
    `CURRENT_TIMESTAMP(n)` default or a MySQL `ON UPDATE CURRENT_TIMESTAMP(n)` is in the file
    ([#339](https://github.com/phalcon/migrations/issues/339));
  - PostgreSQL: a column with a comment and a default that is an expression has
    `'defaultExpression' => true` ([#398](https://github.com/phalcon/migrations/issues/398));
  - MySQL and PostgreSQL: a text default with `CURRENT_TIMESTAMP` in it (for example
    `'Not CURRENT_TIMESTAMP'`) is in the file
    ([#402](https://github.com/phalcon/migrations/issues/402));
  - MySQL: a text default in parentheses with `CURRENT_TIMESTAMP` in it is in the file as an
    expression, for example `'default' => "_utf8mb4'CURRENT_TIMESTAMP'"` with
    `'defaultExpression' => true` (was no default)
    ([#532](https://github.com/phalcon/migrations/issues/532));
  - PostgreSQL: an expression default with `CURRENT_TIMESTAMP` in it is in the file, for example
    `'default' => "(CURRENT_TIMESTAMP + '1 day'::interval)"` with `'defaultExpression' => true`
    (was no default) ([#583](https://github.com/phalcon/migrations/issues/583));
  - PostgreSQL: the negative scale of a `NUMERIC` column is in the file, for example
    `'scale' => -2` (was `'scale' => 2046`)
    ([#581](https://github.com/phalcon/migrations/issues/581));
  - MariaDB: the time function of a `DATETIME` or `TIMESTAMP` column is `CURRENT_TIMESTAMP` or
    `CURRENT_TIMESTAMP(n)` in `default` and `onUpdate` (was `current_timestamp()` or
    `current_timestamp(n)`) ([#537](https://github.com/phalcon/migrations/issues/537));
  - PostgreSQL: an identity column has `'autoIncrement' => true` (was no flag), and a table that
    `run` makes from the file has a serial column (was a plain column with no sequence)
    ([#535](https://github.com/phalcon/migrations/issues/535));
  - PostgreSQL: a column with a function default has the function, for example
    `'default' => "pg_backend_pid()"` (was `"0"` for a number column, or the text before the cast,
    for example `"timezone('utc"`) ([#508](https://github.com/phalcon/migrations/issues/508));
  - MySQL: a value of an `ENUM` or `SET` with a new line, a carriage return, a NUL or a backslash
    has the real character (was the escape of MySQL, for example `'a\\nb'`). A control character
    (for example a new line or a tab) or a Unicode line end is an escape in double quotes, for
    example `"a\nb"`
    ([#509](https://github.com/phalcon/migrations/issues/509));
  - MySQL and MariaDB: a character of 4 bytes, for example an emoji, is in the values of an `ENUM`
    or a `SET` and in a default (was `?`), and on MariaDB also in an expression (was `????`)
    ([#703](https://github.com/phalcon/migrations/issues/703));
  - MySQL and MariaDB: a `TIMESTAMP` value in a data file is in UTC, with the offset `+00:00` (was
    in the time zone of the session, with no offset)
    ([#707](https://github.com/phalcon/migrations/issues/707));
  - A floating-point value in a data file, for example of a `DOUBLE` column, has all its digits (was
    14 digits or fewer, and 6 for a MySQL or MariaDB `FLOAT`)
    ([#784](https://github.com/phalcon/migrations/issues/784));
  - PostgreSQL 11, and a later version with the setting `extra_float_digits` of 0 or less: a value
    and a default of a `DOUBLE PRECISION` or `REAL` column, and the bound of a partition with such
    a key, have all their digits (was 15 digits or fewer, and 6 for a `REAL`)
    ([#788](https://github.com/phalcon/migrations/issues/788));
  - A default, a comment, an index expression or a table option with a new line, a tab, a
    control character or a Unicode line end has an escape for each such character in double
    quotes, for example `'default' => "a\nb"`. A text that is not UTF-8 (`generate` stopped with
    an error) and, with ext-intl, a text that is not in NFC have an escape for each byte from
    `0x80`, for example `"e\xCC\x81"`
    ([#523](https://github.com/phalcon/migrations/issues/523));
  - The same for a name: the name of a column (also in `'after'`, in an index, in a reference
    and in the call of `batchInsert()`), of an index or of a reference, and the schema, the table
    and the columns that a reference uses, for example `new Column("cafe\xCC\x81", [...])`. Each
    other name stays in single quotes
    ([#539](https://github.com/phalcon/migrations/issues/539));
  - A text or a name with the tag of a name of the printer (`/*(n*/`, `/*(c*/` or `/*(f*/`) is in
    double quotes, with an escape for the first `*` of the tag, for example
    `'comment' => "see /\x2A(n*/Foo"`. The same for a table name in `TABLE_NAME`
    ([#554](https://github.com/phalcon/migrations/issues/554));
  - MySQL: a column with `ON UPDATE` and `INVISIBLE` or `NOT SECONDARY` has its `onUpdate`, for
    example `'onUpdate' => "CURRENT_TIMESTAMP"` (was none)
    ([#510](https://github.com/phalcon/migrations/issues/510));
  - MariaDB: a column with `ON UPDATE` and `INVISIBLE` has its `onUpdate`, for example
    `'onUpdate' => "current_timestamp()"` (was none)
    ([#524](https://github.com/phalcon/migrations/issues/524));
  - MySQL and SQLite: a column with an expression default has the expression and
    `'defaultExpression' => true`, for example `'default' => "floor((rand() * 10))"` (was `"0"` for
    a number column, or the expression as a text with no flag). On MySQL, this is also a `now()`
    default of a column that is not `DATETIME` or `TIMESTAMP`, and a non-ASCII character in the
    expression is correct ([#511](https://github.com/phalcon/migrations/issues/511));
  - SQLite: a default that is a name in double quotes, back quotes or brackets (for example
    `DEFAULT "abc"`) is the text with no quotes (was the name with its quotes)
    ([#511](https://github.com/phalcon/migrations/issues/511));
  - SQLite: a text default of 8190 bytes or more (with `pcre.jit` on, the default of PHP)
    is the text with no quotes and no flag (was the text in quotes with
    `'defaultExpression' => true`). A `run` of an old file keeps the live table, and a table
    that it makes has the same default value
    ([#585](https://github.com/phalcon/migrations/issues/585));
  - PostgreSQL: a column with an expression default that is not one function call has the
    expression and `'defaultExpression' => true`, for example `'default' => "(1 + 2)"` or
    `"CURRENT_DATE"` (was `"0"` for a number column, or a text with no flag)
    ([#512](https://github.com/phalcon/migrations/issues/512));
  - PostgreSQL: a text default with a quote or with `::` in it is the real text, for example
    `'default' => "it's"` (was `"it''s"`) or `"a::b"` (was `"'a::b'::text"`)
    ([#517](https://github.com/phalcon/migrations/issues/517));
  - PostgreSQL: the default `NaN`, `Infinity` or `-Infinity` of a `NUMERIC` or `REAL` column is
    the value of the server, for example `'default' => "NaN"` (was `"0"`)
    ([#518](https://github.com/phalcon/migrations/issues/518));
  - MySQL and PostgreSQL: the default of a `DECIMAL` or `NUMERIC` column is the text of the
    database, with each digit, for example `'default' => "1.50"` on MySQL (was `"1.5"`) or
    `"12345678901234567890.123456789"` (was `"1.2345678901235E+19"`)
    ([#528](https://github.com/phalcon/migrations/issues/528));
  - MySQL and PostgreSQL: the default of a MySQL `FLOAT` or `DOUBLE` column or of a PostgreSQL
    `REAL` column is the text of the database, with each digit, for example
    `'default' => "0.30000000000000004"` (was `"0.3"`) or `"1e20"` (was `"1.0E+20"`)
    ([#529](https://github.com/phalcon/migrations/issues/529));
  - PostgreSQL and SQLite: a text default that is the name of the time function is the text in
    quotes with `defaultExpression`, for example `'default' => "'CURRENT_TIMESTAMP'::text"` (was
    `"CURRENT_TIMESTAMP"`) ([#526](https://github.com/phalcon/migrations/issues/526));
  - MySQL and MariaDB: a generated column has its expression as the server shows it, for example
    ``'generated' => "(`a` * 2)"``, and a `STORED` column also has `'stored' => true` (was a plain
    column). The data file and the `batchInsert()` of the file have no field for it
    ([#525](https://github.com/phalcon/migrations/issues/525),
    [#543](https://github.com/phalcon/migrations/issues/543));
  - MariaDB: a literal default that is not a number is the value with no quotes, for example
    `'default' => "it's"` (was `"'it''s'"`), and an expression default has the expression and
    `'defaultExpression' => true`, for example `'default' => "uuid()"` (was the expression as a
    text with no flag, or `"0"` for a number column). This is also `"now()"` for
    `DEFAULT (NOW())` on a column that is not `DATETIME` or `TIMESTAMP`
    ([#544](https://github.com/phalcon/migrations/issues/544),
    [#549](https://github.com/phalcon/migrations/issues/549),
    [#571](https://github.com/phalcon/migrations/issues/571));
  - SQLite: a generated column has its expression as the `CREATE TABLE` has it, for example
    `'generated' => "a * 2"`, and a `STORED` column also has `'stored' => true` (was no column)
    ([#542](https://github.com/phalcon/migrations/issues/542));
  - MySQL: an index on a prefix of a column has the prefix length, for example
    `new Index('k', ['v'], '', ['v' => 4])` (was `new Index('k', ['v'], '')`). A `run` of the
    file makes the prefix index (was an index on the full column, or a stop on a `TEXT` or
    `BLOB` column) ([#624](https://github.com/phalcon/migrations/issues/624));
  - PostgreSQL and SQLite: a partial index has its condition, for example `new
    Index('subs_one_active', ['user_id'], 'UNIQUE', where: 'state = 1')` (was `new
    Index('subs_one_active', ['user_id'], 'UNIQUE')`). A `run` of the file makes the partial index
    (was an index for all the rows) ([#747](https://github.com/phalcon/migrations/issues/747));
  - PostgreSQL: an index has its `INCLUDE` columns and its `NULLS NOT DISTINCT`, for example `new
    Index('users_note', ['note'], 'UNIQUE', include: ['state'])` (was `new Index('users_note',
    ['note', 'state'], 'UNIQUE')`). A `run` of the file makes the same index (was an index with a
    weaker rule) ([#786](https://github.com/phalcon/migrations/issues/786));
  - PostgreSQL and SQLite: an index has the collations of its columns, for example `new
    Index('users_email', ['email'], 'UNIQUE', collations: ['email' => 'NOCASE'])` (was `new
    Index('users_email', ['email'], 'UNIQUE')`). On PostgreSQL, the text of an expression also
    has its `COLLATE`. A `run` of the file makes the same index (was an index with another
    rule) ([#794](https://github.com/phalcon/migrations/issues/794));
  - PostgreSQL: no index for an `EXCLUDE` constraint (was a plain index, which has no such rule).
    `generate` prints the SQL that adds the constraint
    ([#796](https://github.com/phalcon/migrations/issues/796));
  - MySQL (not MariaDB): a `BINARY` or `VARBINARY` default with a byte `0x00` has each byte, for
    example `'default' => "0x00FF"` (was `"0x"`), and a `BINARY` default with only bytes `0x00`
    is `""` (was `"0x"`) ([#626](https://github.com/phalcon/migrations/issues/626));
  - MariaDB: a text default of 8191 bytes or more is the text, for example
    `'default' => "xx...x"` (was, for some of them, the text in quotes with
    `'defaultExpression' => true`) ([#588](https://github.com/phalcon/migrations/issues/588));
  - MariaDB: a column with the column check `json_valid()` of the column (a `JSON` column with
    no check of your own, or a `LONGTEXT` column with such a check) is `TYPE_JSON` with no size
    (was `TYPE_LONGTEXT`). A `run` of the file makes a `JSON` column, with the collation
    `utf8mb4_bin` (was a `LONGTEXT` column with no check)
    ([#602](https://github.com/phalcon/migrations/issues/602));
  - MySQL and MariaDB: a `DECIMAL`, `FLOAT` or `DOUBLE` column that is `UNSIGNED` has `'unsigned' =>
    true` (was no `unsigned`), and a table that `run` makes from the file has an `UNSIGNED` column
    (was a column that accepts negative values)
    ([#695](https://github.com/phalcon/migrations/issues/695));
  - PostgreSQL: a generated column has its expression as the server shows it, for example
    `'generated' => "(a * 2)"`, and a `STORED` column also has `'stored' => true` (was a plain
    column). The data file and the `batchInsert()` of the file have no field for it
    ([#541](https://github.com/phalcon/migrations/issues/541)).
- The data files (`.dat`) of `generate --data` can change one time: the rows are in the order of
  the primary key ([#329](https://github.com/phalcon/migrations/issues/329)), a boolean is `1` or
  `0` ([#327](https://github.com/phalcon/migrations/issues/327)), and the text `NULL` is `\NULL`
  ([#328](https://github.com/phalcon/migrations/issues/328)). The older files load as before,
  with one exception: in a table with one data column, an empty line now loads as an empty text,
  or as `false` in a boolean column but not on SQLite (before: SQL `NULL`). A file that you
  write by hand must have `NULL` for SQL `NULL`
  ([#613](https://github.com/phalcon/migrations/issues/613)).
  A MySQL or MariaDB table with an `INVISIBLE` column also has the field of that column, and a
  SQLite table with a generated column has no field of that column (see step 44,
  [#545](https://github.com/phalcon/migrations/issues/545)).
- With `--verbose`, the SQL of the database log is also printed
  ([#332](https://github.com/phalcon/migrations/issues/332)).
- MySQL with `lower_case_table_names=0` (the default on Linux): the compare of two table names keeps
  the case. A table `Phalcon_Migrations` is not the log table `phalcon_migrations`
  ([#343](https://github.com/phalcon/migrations/issues/343)).
- SQLite, and MySQL with `lower_case_table_names` other than 0: `clean --table` compares the names
  with the case of the letters not counted, as the database does. `--table=users` drops the table
  `Users`. Before, a name in another case dropped nothing and printed nothing
  ([#489](https://github.com/phalcon/migrations/issues/489)).
- SQLite, and MySQL with `lower_case_table_names` other than 0: `export --table` and
  `export-data-from-tables` compare the names with the case of the letters not counted, as the
  database does. `export --table=users` prints the SQL of the table `Users`, and
  `export-data-from-tables=users` exports its data. Before, a name in another case gave no SQL and
  no data, with no message. On each database, an integer in the array of `export-data-from-tables`,
  for example `123`, is also the name of a table (before: no data)
  ([#709](https://github.com/phalcon/migrations/issues/709)).
- SQLite, and MySQL with `lower_case_table_names` other than 0: the files `Users.php` and
  `users.php` are files of one table, as in the database. `generate` writes the migration file and
  the data file with the name of the table in the database, also with `--table=users` (was the name
  of the option). With `--force`, these files take the place of the files with the other name in the
  version. A name that is different only in the letter case makes no new version. `export` prints
  one `CREATE TABLE`, from the newest file (was one for each name). A rollback finds the older file
  with the other name. Before, it did not find this file, and dropped the table. On PostgreSQL, and
  on MySQL with `lower_case_table_names` 0, these files are two tables. If the migrations also run
  there, give all the files of a table the name that the table has in the database, also in
  `TABLE_NAME` ([#729](https://github.com/phalcon/migrations/issues/729)).
- A prefix in `--table`, for example `--table=user*`, compares as the database compares table names.
  On SQLite, and on MySQL with `lower_case_table_names` other than 0, `generate --table=user*` now
  also writes the table `Users`, or its drop file, and `run --table=user*` also runs, or rolls back,
  the file `Users.php`. On all databases, `run` compares the prefix with the full name of a table,
  with no extension: `--table=user*` now also runs a file with a dot in its name, for example
  `user.old.php`, and `--table=users.*` does not run `users.php`. The files run in the order of
  their names. Before, when another table had the prefix, `generate` and `run` left out the table
  `Users`, and `run` left out `user.old`, with no message. If such a table is missing in a database,
  remove its versions from the log and run them again. In PHP,
  `ListTablesIterator::listTablesForPrefix()` now needs `Migration::setup()` first, as
  `ListTablesDb` does ([#733](https://github.com/phalcon/migrations/issues/733)).
- `generate` removes the spaces, tabs and new lines at the start and at the end of each name in an
  `export-data-from-tables` array, and in the option `exportDataFromTables` of the PHP API, as it
  does for a text: `'users '` is always the table `users`. Before, `generate` found no table `users`
  with such a name, and wrote no data file for it, with no message. A version that you generate now
  has the data. A table whose name in the database has a space at its start or at its end cannot be
  in this list now. To export its data, use `--data=always`
  ([#735](https://github.com/phalcon/migrations/issues/735)).
- The file log: `run` and `clean` stop with `CannotWriteFile` when PHP cannot open the log file for
  a read and a write, before the change of the database. Before, they gave only a PHP warning and a
  success message, and the log did not have the change: the next `run` ran the version again. A
  `log-path` that is a folder also stops them. Before, it was an empty log, and each `run` ran all
  the versions. When the disk is full, the log keeps its versions, and the action stops with a
  message that tells you to correct the log. Before, such a write removed versions from the log,
  with no error ([#741](https://github.com/phalcon/migrations/issues/741)).
- SQLite: `--skip-foreign-checks` turns off `PRAGMA foreign_keys` during the migration, and then
  puts back the value of before ([#343](https://github.com/phalcon/migrations/issues/343)).
- The morph applies a change of the column order or the type of an index, and of the actions or
  the referenced schema of a foreign key. It drops the foreign keys first and adds them last, so
  the order of the statements with `--verbose` changes ([#393](https://github.com/phalcon/migrations/issues/393)).
- PostgreSQL: a primary key index with the name `PRIMARY` in the file is the primary key
  `<table>_pkey` of the table. A second morph changes nothing ([#386](https://github.com/phalcon/migrations/issues/386)).
- MySQL: the morph keeps the index that MySQL made for a foreign key, also when the file does not
  list it ([#405](https://github.com/phalcon/migrations/issues/405)), and it changes the columns of a foreign key ([#361](https://github.com/phalcon/migrations/issues/361)).
- MySQL and MariaDB: the morph changes an index or a primary key that a foreign key needs, for
  example to another name or to more columns. It also changes a primary key with an
  `AUTO_INCREMENT` column. When the server refuses the drop of the old key, the morph drops the old
  keys and adds the new keys in one `ALTER TABLE`, which copies the table on MariaDB. Before, the
  `run` stopped with `FailedToDropIndex` or `FailedToDropPrimaryKey`
  ([#790](https://github.com/phalcon/migrations/issues/790)).
- MySQL, MariaDB and PostgreSQL: a version can remove a column from the primary key and let it
  accept `NULL`. The morph changes the key first, then the `NULL` of the column. Before, the `run`
  stopped with `FailedToModifyColumn`, and on MariaDB the column stayed `NOT NULL` with no message:
  see step 110. On a table that exists, `'notNull' => false` has no effect for a column of the
  primary key of the file. Before, each `run` of such a file stopped on PostgreSQL and MySQL
  ([#792](https://github.com/phalcon/migrations/issues/792)).
- PostgreSQL: the morph changes or removes the index of a `UNIQUE` constraint: it drops the
  constraint. The new index is a unique index with no constraint, as in each table that a `run`
  makes. An `ON CONFLICT ON CONSTRAINT` of your SQL needs the constraint: use the columns, for
  example `ON CONFLICT (email)`. Before, the `run` stopped with `FailedToDropIndex`
  ([#792](https://github.com/phalcon/migrations/issues/792)).
- When the table has a `UNIQUE` index and the file has this index with no `UNIQUE` type, the
  morph prints a line before it makes the index of the file. The table then accepts duplicate
  values. Before, the morph did this with no message. For a `UNIQUE` constraint of PostgreSQL, the
  `run` stopped ([#792](https://github.com/phalcon/migrations/issues/792)).
- PostgreSQL and SQLite: the morph compares the collations of an index. It prints a line before it
  makes the index of the file, when a column or an expression has a collation in the table and no
  collation in the file. Before, the morph did not find this difference: see step 111
  ([#794](https://github.com/phalcon/migrations/issues/794)).
- PostgreSQL: the morph keeps an `EXCLUDE` constraint that the file does not have. Before, the
  `run` stopped with `FailedToDropIndex`. When a version drops a column of the constraint,
  PostgreSQL drops the constraint with it, also when the constraint has a condition. Before, a
  `run` with such a condition stopped ([#796](https://github.com/phalcon/migrations/issues/796)).
- PostgreSQL: a version can add or change a column with the JSONB operators `?`, `?|` and `?&` in
  its default or in its expression, and attach a partition with them in its bound. Before, the
  `run` stopped with a syntax error at `$1`. With PHP 8.2 and 8.3, a default, a comment, an
  expression and the bound of a partition keep each `?`: see step 113
  ([#798](https://github.com/phalcon/migrations/issues/798)).
- MySQL and MariaDB with the SQL mode `NO_BACKSLASH_ESCAPES`: a version that adds or changes a
  column keeps a default or a comment that has a backslash before a quote and a later `?` or
  `:name`. Before, a text with a `?` and a `:name` stopped the `run` with `HY093`, and with PHP 8.2
  and 8.3 a `??` became `?` ([#798](https://github.com/phalcon/migrations/issues/798)).
- In the `database` block of the configuration, an empty text or `false`, for example from
  `getenv()`, is the same as no value. Before, an empty `port` stopped a `run` on PostgreSQL, and an
  empty `charset` stopped it on MySQL. For each key but `port`, `false` stopped it with a PHP
  `TypeError` ([#802](https://github.com/phalcon/migrations/issues/802)).
- The primary key of the column flags (`'primary' => true`) stays when the file also has a list of
  indexes ([#406](https://github.com/phalcon/migrations/issues/406)).
- `generate` writes an index with a part on an expression (for example `lower(email)`) with
  `IndexExpression`. The morph drops such an index that the file does not have, with an info
  line, and prints an info line when the database gives another text for an expression of the
  file ([#410](https://github.com/phalcon/migrations/issues/410)).
- `generate` with a `migrationsDir` list that has a folder that does not exist finds the next
  version in the other folders. Before, it stopped with an error ([#364](https://github.com/phalcon/migrations/issues/364)).
- A key of the `application` block that is 2 changes or fewer from a known key, when the case of
  the letters, `-` and `_` do not count, stops the action with an error, for example
  `Unknown option 'migratons'. Did you mean 'migrations'?`. A key near an old name gives the new
  name, for example `Unknown option 'migrations-dir'. Did you mean 'migrations'?`. The package
  ignores the other keys, as before. If a key of your application is near an option, rename the
  key, or give the migrations their own configuration file with `--config` ([#415](https://github.com/phalcon/migrations/issues/415)).
- `Config::$logInDb` is a `bool`, and `true` when the configuration does not set `log-in-db`. In
  version 5.0.0, it was `null` ([#415](https://github.com/phalcon/migrations/issues/415)).
- `ItemInterface::getStamp()` is removed, also from `IncrementalItem` and `TimestampedItem`. The
  protected method `IncrementalItem::regenerateVersionStamp()` is also removed. The
  migration files of version 4.0.1 and earlier load as before ([#415](https://github.com/phalcon/migrations/issues/415)).
- `Generate::createEntity()` has no `$className` parameter:
  `createEntity(bool $recreate = false, string $namespace = '')` ([#415](https://github.com/phalcon/migrations/issues/415)).
- A rename of a column keeps the data when the stored type stays the same. The other attributes of
  the column can change in the same version (SQLite only renames the column). Before, the morph
  added the new column and dropped the old column with its data
  ([#340](https://github.com/phalcon/migrations/issues/340)).
- A new column with the same stored type at the place of a dropped column is now a rename: it gets
  the data of the dropped column. Before, the morph added the new column and dropped the old column.
  To replace a column, drop it in one version and add the new column in the next version
  ([#340](https://github.com/phalcon/migrations/issues/340)).
- A morph that drops a column with data and adds a column to the same table stops before it changes
  the table, with an error that names the columns. Before, the data of the dropped column was lost.
  To replace a column, drop it in one version and add the new column in the next version. A
  generated column does not count here: it has no data of its own
  ([#340](https://github.com/phalcon/migrations/issues/340)).
- A morph that renames a column by its place and drops a column with data next to it stops before it
  changes the table. Before, the morph could rename the wrong column, or drop the data. Drop the
  column in one version, and do the rename in the next version. Here, a generated column with
  values counts
  ([#340](https://github.com/phalcon/migrations/issues/340)).
- A new column before a column with the same definition is a new column. Before, the morph renamed
  that column to the new name when the file also had it by name
  ([#340](https://github.com/phalcon/migrations/issues/340)).
- `run` applies a missed version that is lower than all the versions in the log, for example a
  version from another branch. Before, `run` added the version to the log, but its morph did not
  run. The morph of the missed version would run after the morphs of the higher versions, and
  would change a table back to the definition of the missed version. So when the file of a table
  of the missed version has a `morph()`, and the file of that table of a higher version in the log
  also has a `morph()`, `run` stops before any change, with `MissedVersionSharesTables`. Remove
  from the missed version the files of the tables that it does not change, or generate the version
  again above the highest version in the log. A missed version with only its own tables, or with
  no `morph()` for these tables (for example only `up()`), runs. A version that an earlier `run`
  logged in this way stays in the
  log. To apply it, remove it from the log (the row of the log table, or the line of the log file),
  then run again ([#383](https://github.com/phalcon/migrations/issues/383),
  [#346](https://github.com/phalcon/migrations/issues/346)).
- A version directory that is the same version as `0.0.0`, for example `0.0.0.0`, stops `run` with
  an error. Before, `run` added the version to the log, but its morph did not run. If `0.0.0` is
  in the log, remove it from the log. Then rename the directory to a higher version: its morph
  runs as a missed version (see the item before). If the higher versions already make the tables
  of the directory, remove the directory, and do not rename it
  ([#383](https://github.com/phalcon/migrations/issues/383)).
- A rollback uses only the files of the versions in the log. Before, a rollback used the files of a
  version directory that is not in the log, for example a directory from another branch that came
  after the run, and the tables got the definition of a version that never ran. With `--version`
  at a version that is not in the log, the tables now get the files of the newest version in the
  log before it. The next `run` applies the versions that are not in the log. If the log does not
  have the earlier versions, a rollback drops the tables that the version created, when they are
  empty ([#315](https://github.com/phalcon/migrations/issues/315),
  [#347](https://github.com/phalcon/migrations/issues/347)).
- `run --dry` shows the plan and changes nothing. In 5.0, it stopped with an error
  ([#346](https://github.com/phalcon/migrations/issues/346)).
- `run` takes a lock on the database before it reads the log: MySQL `GET_LOCK()`, a PostgreSQL
  advisory lock, or the file `<database file>.<log table>.lock` next to a SQLite database (the file
  stays after the run). A second `run` on one database now stops at once with `RunLockTaken`, and
  changes nothing. Before, two runs applied the same versions at the same time. To wait for the
  other run, use `--lock-wait=<seconds>` (or `lock-wait` in the configuration). To take no lock,
  for example with a connection pool in transaction mode, use `--skip-lock` (or `skip-lock` in the
  configuration). In the PHP API, `skip-lock` accepts only `true` or `false`
  ([#348](https://github.com/phalcon/migrations/issues/348)).
- PostgreSQL and SQLite: a version that fails leaves no change. The package rolls back the changes
  of the tables of the version and its log row, and `run` stops with the error of the method.
  Before, the tables before the failure kept their changes. In a migration method, `begin()`,
  `commit()` and `rollback()` are savepoints in the transaction of the version. With the file log,
  the line of a version comes after the commit
  ([#350](https://github.com/phalcon/migrations/issues/350)).
- MySQL, and `--skip-transaction`: a version that fails prints how to finish it before `run`
  stops. A new table whose create or `afterCreateTable()` fails is dropped, so the next run creates
  it and loads its rows again. Before, the table stayed with no rows, and the next run did not load
  them ([#350](https://github.com/phalcon/migrations/issues/350)).
- `--skip-foreign-checks` turns off the foreign key checks one time for each version, not for each
  table. On PostgreSQL and SQLite, the checks go off before the transaction of the version
  ([#350](https://github.com/phalcon/migrations/issues/350)).
- When the database ends a transaction by itself, for example with a SQLite trigger that uses
  `RAISE(ROLLBACK)`, `batchInsert()` and `import-log` stop with the error of the statement that
  failed. Before, the error of their rollback replaced it
  ([#350](https://github.com/phalcon/migrations/issues/350)).
- Each error of the package is a class, with a parent for its kind. These messages are new
  ([#420](https://github.com/phalcon/migrations/issues/420)):
  - No `adapter` in the `database` block: `The configuration has no database adapter. Set 'adapter'
    in the 'database' block to mysql, pgsql, postgresql or sqlite.` In version 5.0.0, the messages
    were `Cannot load database configuration` and `Unspecified database Adapter in your
    configuration!`;
  - A table definition with an empty `columns` list: `The definition of the table '<table>' has no
    columns.` An item of `columns` that is not a `Column` object: `The item '<key>' of the columns
    of the table '<table>' is not a Column object.` In version 5.0.0, the message of the two errors
    was `Table must have at least one column`;
  - An item of `indexes` or `references` that is not an `Index` or `Reference` object stops the
    morph before it changes the database, for example with `The item '<key>' of the indexes of the
    table '<table>' is not an Index object.` The check also runs for a definition with no `columns`
    key;
  - A configuration file with no extension, or with an extension that the package cannot read: `The
    config file '<file>' must have one of these extensions: php, ini, json, yaml, yml.` In version
    5.0.0, the messages were `Config file extension not found.` and `Builder can't locate the
    configuration file.`
- A configuration file that PHP cannot read as its format stops the command with `The config file
  '<file>' is not valid <format>.`, for example a PHP file that does not return an array. A YAML
  file stops with `The config file '<file>' is YAML. To read it, PHP needs the yaml extension.` when
  PHP does not have the `yaml` extension. In version 5.0.0, the command stopped with the error of
  the missing adapter, or with a PHP error
  ([#420](https://github.com/phalcon/migrations/issues/420)).
- The CLI shows the errors with these prefixes: `DB Error: ` for an error of the database, `Runtime
  Error: ` for a child of `RuntimeException`, and `Error: ` for the other errors of the package.
  These prefixes change ([#420](https://github.com/phalcon/migrations/issues/420)):
  - The errors of the CLI: `Exception Error: ` to `Error: `, or to `Runtime Error: ` for
    `ConfigNotFound` and `DirectoryNotFound`;
  - The errors that move from `RuntimeException` to `InvalidArgumentException` or `LogicException`:
    `Runtime Error: ` to `Error: `;
  - The other children of `InvalidArgumentException`, and `UnknownVersionType`: `Fatal Error: ` to
    `Error: `;
  - `TablePrefixNoMatch`, and `VersionAlreadyExists` for a `version` option of `generate`: `Fatal
    Error: ` to `Runtime Error: `.
- An error of the database is a `Phalcon\Migrations\Exception\DatabaseError`. In version 5.0.0, it
  was a `\PDOException`. `DatabaseError` extends `\PDOException`, thus a `catch (\PDOException
  $exception)` gets it as before. The message, the code and `errorInfo` do not change.
  `getPrevious()` gives the error of PDO ([#420](https://github.com/phalcon/migrations/issues/420)).
- `generate --verbose` shows the SQL that the package sends, as `run --verbose` does
  ([#427](https://github.com/phalcon/migrations/issues/427)).
- `run` adds the foreign keys of a version after all the tables of the version (MySQL and
  PostgreSQL). The `CREATE TABLE` of a new table has no foreign keys, and an `ALTER TABLE ... ADD
  CONSTRAINT` statement comes after the last table of the version, also with `--verbose`. A foreign
  key can refer to a table of the version with a later name. Before, the version stopped with an
  error of the database, for example `1824 Failed to open the referenced table` on MySQL. A row that
  does not agree with a new foreign key stops the version at that statement, with
  `FailedToAddForeignKey`. On PostgreSQL, this is also true with `--skip-foreign-checks`. A
  `morph()` that turns off the foreign key checks itself does not cover the foreign keys of its
  table, and a `SET` that turns them on again turns them on for the foreign keys of the version,
  also with `--skip-foreign-checks`: remove these `SET` statements from `morph()`, and use
  `--skip-foreign-checks`. SQL in `morph()` after `morphTable()`, in `afterCreateTable()`, `up()` or
  `afterUp()` that uses a new foreign key of the same version by its name, for example to change or
  drop it, runs before that foreign key exists. Move that SQL to the next version
  ([#344](https://github.com/phalcon/migrations/issues/344)).
- `AdapterInterface::createTable()` on MySQL and PostgreSQL sends the foreign keys as `ALTER TABLE
  ... ADD CONSTRAINT` statements after the `CREATE TABLE`. On PostgreSQL, they come after the
  indexes and the column comments. These are separate statements: if a foreign key fails, the table
  stays ([#344](https://github.com/phalcon/migrations/issues/344)).
- On PostgreSQL, `generate` writes a foreign key that refers to a unique index, and the morph sees
  it. A migration file that `generate` wrote before has no such foreign key: the morph of that file
  now drops the foreign key. Add the foreign key to the file, or generate the version again
  ([#435](https://github.com/phalcon/migrations/issues/435)).
- On PostgreSQL, `generate` does not write the foreign keys that PostgreSQL adds for each partition
  of a partitioned table, and the morph does not see them. A migration file that `generate` wrote
  before can have such foreign keys: a foreign key to a partition, with the name of the foreign key
  of the table and a number (for example `fk_orders_user_id_1`), or, in the file of a partition, the
  foreign key of its partitioned table. For a table that became a partition with `ATTACH PARTITION`,
  this can be its own foreign key, with its own name. The morph of that file now stops with
  `FailedToAddForeignKey`. Remove these foreign keys from the file, or generate the table again
  ([#437](https://github.com/phalcon/migrations/issues/437)).
- On PostgreSQL, `generate` writes the indexes and the column comments of a partitioned table, and
  the options `PARTITION_BY`, `PARTITION_OF` and `PARTITION_BOUND` of the partitioned tables and the
  partitions. `run` creates the partitioned tables and attaches the partitions. A file of a
  partitioned table that `generate` wrote before has `'indexes' => []` and no column comments: the
  morph of that file now drops the indexes of the table, other than the primary key, and the column
  comments. Generate the files of the partitioned tables and the partitions again
  ([#443](https://github.com/phalcon/migrations/issues/443)).
- `run` drops the foreign keys of a version before all the tables of the version (MySQL and
  PostgreSQL). For this, it first calls `morph()` of each table to read its definition. In this
  call, `morphTable()` does not change the database. Code in `morph()` other than `morphTable()` now
  runs two times, and the first time is before a table of the version changes. SQL there that needs
  a change of the version, for example a new column, now fails and stops the version, also in the
  next runs: put that code in `up()` or `afterUp()`. A version can drop an index or a column and
  the foreign key of another table that needs it, in any order of the table names. Before, the
  version stopped with an error of the database when the table of the index or the column came
  first by name, for example `1553` or `1829` on MySQL and `2BP01` on PostgreSQL. A file with no
  `references` key does not change the foreign keys of its table, as before
  ([#438](https://github.com/phalcon/migrations/issues/438)).
- An error in the first call of `morph()`, for example an exception of its code, stops the version
  before it changes a table. Before, the version stopped at the morph of that table
  ([#438](https://github.com/phalcon/migrations/issues/438)).
- `up()` and `afterUp()` of each table run after the foreign key drops of all the tables of the
  version. Before, they ran after the drops of their own table and of the tables with an earlier
  name only. `down()` and `afterDown()` run after the foreign key drops of the version. Before, they
  ran before the drops of their own table and of the tables with a later name
  ([#438](https://github.com/phalcon/migrations/issues/438)).
- With `--verbose`, the `DROP FOREIGN KEY` (MySQL) or `DROP CONSTRAINT` (PostgreSQL) statements of
  the version come first ([#438](https://github.com/phalcon/migrations/issues/438)).
- A version that fails with no transaction (MySQL, or `--skip-transaction`) adds back the keys
  that it dropped and that the table does not have. On MySQL and PostgreSQL, these are the primary
  keys, the indexes and the foreign keys, also the foreign keys of the first step of the version.
  On SQLite, these are the indexes. Before, a failed change of a key left the table with no such
  key. A key that comes back gives an info line, and a key that cannot come back gives an error
  line ([#318](https://github.com/phalcon/migrations/issues/318)). A foreign key to a table that
  the version dropped does not come back, and gives an info line
  ([#347](https://github.com/phalcon/migrations/issues/347)).
- On SQLite, a version that drops a column of the primary key, of a `UNIQUE` constraint or of a
  foreign key of its table, or a column that a foreign key of another table refers to, stops with
  `MorphDropsKeyColumn` before it changes the table. Before, it stopped with `FailedToDropColumn`
  after the adds and the changes of the columns of the table; with `--skip-transaction`, these
  changes stayed. To drop such a column, drop the table and create it again
  ([#439](https://github.com/phalcon/migrations/issues/439)).
- `generate` with data (`--data`, or `export-data-from-tables`) reads all the tables in one read
  transaction, so the data of all the tables is from one moment. On MySQL and PostgreSQL, a
  change of the structure of an exported table (for example `ALTER TABLE`) waits until the export
  ends. On SQLite (not in WAL mode), another connection that writes to the database waits until
  the export ends ([#345](https://github.com/phalcon/migrations/issues/345)).
- `Generate::createDumpFiles()`, `Generate::getNumericColumns()` and the protected properties
  `Generate::$numericColumns` and `Generate::$numericColumnTypes` are removed: `generate` writes
  the data files ([#345](https://github.com/phalcon/migrations/issues/345)).
- A rollback of a version that created a table drops the table when it is empty. When a table that
  a rollback drops has rows, the rollback stops before it changes the version, with
  `RollbackDropsTablesWithData`. Before, the table stayed
  ([#347](https://github.com/phalcon/migrations/issues/347)).
- `generate` writes a drop file for each table of the migrations that the database does not have,
  and prints `Version <version> drops the table <table>` for each. Before, `generate` wrote no
  drop, and showed `Nothing to generate: no table changed since the last version` when no other
  table changed. `run` drops the tables of a version before its other tables
  ([#347](https://github.com/phalcon/migrations/issues/347)).
- `Migrations::listAll()` reads `tsBased` as `run()` and `export()` do: a value that is not empty,
  for example `1` or `'1'`, lists the timestamped versions. Before, only `true` did, and `list`
  showed the incremental versions while `run` applied the timestamped versions
  ([#464](https://github.com/phalcon/migrations/issues/464)).
