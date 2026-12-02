# Round-trip tests

The round-trip tests check the contract of the morph (`Mvc\Model\Migration::morphTable()`) on
MySQL, PostgreSQL and SQLite (#341). Each case is a table as a user writes it in a migration file.

The normal form of a column is the form in which its database stores it
(`Phalcon\Migrations\Db\Dialect`, #342). The morph compares normal forms.

| Step | The test | It passes when |
|------|----------|----------------|
| S | `testSecondMorphSendsNoChange` | a second morph with the same definition sends no statement other than a read |
| G | `testGeneratedFileSendsNoChange` | the file that `generate` writes from the table sends no statement other than a read |
| R | `testRenameKeepsTheData` | a rename of the column under test keeps its value (column cases only) |
| N | `testReadEqualsTheFile` | the normal form of the file column equals the normal form of the read column, attribute by attribute except the name and the position, and the normal form is stable (column cases only; #342) |
| K | `testReadKeysEqualTheFile` | the normal form of each key of the file (the primary key, also of the column flags, the indexes and the foreign keys) equals the normal form of a key that the database gives back (#393) |

A read is a statement that starts with `SELECT` or `SHOW`, or with `PRAGMA` and has no `=`. A
logger on the connection records the statements.

## Files

- `RoundTripTrait.php`: the common cases, the steps, the read rule and the known-failure wrapper.
- `RoundTripCase.php`: one case (the tables, the column under test, the row of the step R, SQL
  before and after the steps).
- `RoundTripReport.php` and `report.php`: the record of each step and the report.
- `tests/unit/{Mysql,Postgresql,Sqlite}/RoundTripTest.php`: the cases of one database and the list
  of known failures of that database.

## Known failures

Each class has a list of the steps that fail today:

```php
'S:bit' => [
    'issues' => ['#342'],
    'text'   => 'CHANGE COLUMN `field` `field` BIT NOT NULL',
    'cause'  => 'The read gives the size 1 to a BIT with no size',
],
```

- The key is `<step>:<case>`.
- `issues`: one or more open issues. An entry with two causes has two issues (for example
  `['#342', '#340']`: a fold makes a false change, and the false change breaks the rename).
- `text`: a part of the failure message that names the cause. It can be on any line of the
  message. Use a part of a statement (`CHANGE COLUMN ...`, `ALTER COLUMN ...`, `DROP COLUMN ...`)
  or an error code (`SQLSTATE[42P16]`). Do not use a general text (`ALTER`, `Failed asserting
  that ...`) or a translated text of the server: a different failure of the same step can match it.
- `cause`: one short sentence.

The result of a step:

- It fails, it has an entry, and the message has the text: the test is skipped with
  `<issues>: <the line that has the text>`.
- It fails in a different way: the test fails.
- It passes, and it has an entry: the test fails with `<issues> now passes: remove <key> from the
  known failures`.

`testKnownFailuresNameRealCases` checks each entry: a real step and case, issues as `#<number>`, a
text and a cause.

## What the tests cannot see

- On SQLite, the add and the drop of a foreign key or a primary key send no SQL, and a change of a
  column sends SQL only for a rename. A false change on these paths sends nothing, so S and G pass.
  The SQLite results are a lower bound.
- The morph compares an index by its name and its set of columns, and a foreign key by its tables
  and its sets of columns (#393). S and G cannot see the order or the type of an index, the
  actions of a foreign key, or its referenced schema.

## Commands

- `composer test-round-trip`: runs the round-trip classes only. Each run of a class writes one
  JSON line for each step to `tests/_output/round-trip/<adapter>.jsonl` (the result, the full
  failure message, and the entry). A listed failure also keeps its full message.
- `composer round-trip-report`: reads these files and prints, for each database, the count of the
  steps and the changes that the list needs. The exit code is 1 when a list needs a change.
  - Remove: the step passes.
  - Correct: the text is not in the failure message (with a suggested text).
  - Add: a failure with no entry, as an entry with no issues and no cause.

A filtered run writes only the steps that ran: the count of the steps shows this.

## The steps for a fix of an issue

1. Fix the issue (a test first).
2. Run `composer test-round-trip`, then `composer round-trip-report`.
3. Remove each entry under "Remove". When a step still fails and the fix removes only one of the
   issues of its entry, remove that issue from `issues` by hand: the report cannot see this.
4. Correct each text under "Correct". Add each entry under "Add": write an open issue (or create a
   Bug issue for a new failure), a cause, and a text that names the cause (the suggested text is a
   start).
5. Run the two commands again: each database must show `no change`. Then run `composer test`.
6. Give the removed entries in the pull request: they are the proof of the fix.

## A new case

Add a common case to `columnCases()`, `indexCases()` or `foreignKeyCases()` of the trait, or a
case of one database to `databaseCases()` of its class (a case with the same name replaces the
common case). Each table has the prefix `rt_`. Use the `Column::TYPE_*` constant that a user
writes, not the type that the database stores. Then follow steps 2 to 5.
