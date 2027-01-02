<?php

/**
 * This file is part of the Phalcon Migrations.
 *
 * (c) Phalcon Team <team@phalcon.io>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Phalcon\Migrations\Db\Dialect;

use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Reference;

/**
 * The rules of one database: its type tables, and the form in which it
 * stores a column (the normal form)
 *
 * @internal
 */
interface DialectInterface
{
    /**
     * True when the morph can drop and add a foreign key or the primary key
     * of a table that exists (#393)
     */
    public function changesKeys(): bool;

    /**
     * The SQL literal of one value of a data file, for a column of the type (null: the field has
     * no column in the table) (#607)
     */
    public function dataLiteral(AdapterInterface $adapter, ?string $type, string $value): string;

    /**
     * True when the DDL of the type has a size
     */
    public function ddlHasSize(string $type): bool;

    /**
     * The type of the DDL for a Column::TYPE_* constant
     */
    public function ddlType(string $type): string;

    /**
     * The schema of a config with no schema (#343)
     */
    public function defaultSchema(string $dbname): ?string;

    /**
     * True when the data file has the rules of the column types: the export writes an empty value
     * of a numeric column as NULL, and the read gives false for an empty field of a boolean column
     * (#615)
     */
    public function hasDataTypeRules(): bool;

    /**
     * True when the DDL can be a part of a transaction: each version of a run
     * is then one transaction (#350)
     */
    public function hasTransactionalDdl(): bool;

    /**
     * The clause of the INSERT of a data file, between the columns and VALUES, with a space at the
     * start: the database then writes the values of an identity column. Empty when the database
     * needs no clause (#573).
     */
    public function insertOverride(): string;

    /**
     * Runs $callback in a session with the time zone UTC and gives its result, then puts back the
     * time zone of before, also after an error (#707). With no change of the session when the
     * dialect has no utcTypes().
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function inUtc(AdapterInterface $adapter, callable $callback): mixed;

    /**
     * True when the two names are one table on the database of the adapter.
     * With no adapter, the rule that needs no connection (#343).
     */
    public function isSameTableName(?AdapterInterface $adapter, string $first, string $second): bool;

    /**
     * True when the database shows the values of the column with only a part of their digits: the data export
     * reads them as a DOUBLE, which has all the digits (#784)
     */
    public function isShortFloat(Column $column): bool;

    /**
     * True when a value of the row of a data file is a moment in UTC, with the offset. False when
     * the time zone of the session gives the moment of a value. Null when no value of the row has a
     * moment: the row is correct in each time zone (#707).
     *
     * @param array<int, string> $types The type of the column at each position that has a column
     * @param list<?string>      $line
     */
    public function isUtcRow(array $types, array $line): ?bool;

    /**
     * True when the database keeps the index of a foreign key after the drop
     * of the foreign key (#393)
     */
    public function keepsForeignKeyIndex(): bool;

    /**
     * Moves each sequence of the table up to the highest value of its column, after the import of
     * a data file: the import writes the values, and does not use the sequence. A sequence never
     * goes back. A partition also moves the sequences of its partitioned tables. $table is the
     * name for the SQL, in quotes (#573).
     */
    public function moveSequences(AdapterInterface $adapter, string $table): void;

    /**
     * The form in which the database compares column names: two names with the same form are
     * one column (#578)
     */
    public function normalColumnName(string $name): string;

    /**
     * The text of an expression in one form for each session: the default, the expression of a
     * generated column, a part of an index (#717) or the condition of an index (#747)
     */
    public function normalExpression(string $expression): string;

    /**
     * The column in the form that the database stores it. The morph compares
     * two columns in this form. With the adapter, the form of its server: MariaDB
     * stores some defaults in another form (#571).
     */
    public function normalizeColumn(Column $column, ?AdapterInterface $adapter = null): Column;

    /**
     * The index in the form that the database gives back. Null for a primary
     * key that the database does not list as an index (#393).
     */
    public function normalizeIndex(Index $index): ?Index;

    /**
     * The foreign key in the form that the database gives back. $schema is
     * the schema of a foreign key with no referenced schema (#393).
     */
    public function normalizeReference(Reference $reference, string $schema): Reference;

    /**
     * The Column::TYPE_* constant that the database stores for a type. The name of the type can
     * have another letter case than the constant (#638).
     */
    public function normalType(string $type): string;

    /**
     * The name between the quotes of the database, with each quote in it
     * doubled (#343)
     */
    public function quoteIdentifier(string $name): string;

    /**
     * Runs $callback in one read transaction and gives its result: all the
     * reads of the callback are from one moment. After an error, a rollback
     * ends the transaction (#345).
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function readSnapshot(AdapterInterface $adapter, callable $callback): mixed;

    /**
     * The Column::TYPE_* constant for the name of a type that the database
     * gives
     */
    public function readType(string $databaseType): string;

    /**
     * The default of a column of a file, in the normal form and as the database stores it. The live column
     * is its column of the table. The adapter is for a query: the morph calls it only when the file and the
     * table have another text (#719).
     */
    public function storedDefault(Column $column, Column $live, AdapterInterface $adapter): mixed;

    /**
     * The columns of $columns that the database cannot drop with ALTER TABLE,
     * because a key uses them (#439). Only SQLite has such columns.
     *
     * @param string[] $columns
     *
     * @return list<string>
     */
    public function undroppableColumns(AdapterInterface $adapter, string $schema, string $table, array $columns): array;

    /**
     * The columns of the table with a type that the read does not know, with the type that the
     * database shows, in the order of the columns. generate stops on such a column (#582). PHP
     * gives a name of digits as an int key.
     *
     * @return array<array-key, string>
     */
    public function unknownColumnTypes(AdapterInterface $adapter, string $schema, string $table): array;

    /**
     * The Column::TYPE_* constants of the types that the database shows in the time zone of the
     * session, with no offset: the data file has their values in UTC (#707)
     *
     * @return list<string>
     */
    public function utcTypes(): array;

    /**
     * Runs $callback in a session that shows each float with all its digits and gives its result, then puts back
     * the setting of before, also after an error. With no change of the session when the database has no such
     * setting (#788).
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function withAllDigits(AdapterInterface $adapter, callable $callback): mixed;

    /**
     * Runs $callback with the foreign key checks off, then puts back the
     * value of before, also after an error (#343)
     */
    public function withoutForeignKeyChecks(AdapterInterface $adapter, callable $callback): void;
}
