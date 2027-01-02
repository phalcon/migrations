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
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;
use Throwable;

use function array_column;
use function array_filter;
use function array_map;
use function count;
use function in_array;
use function is_string;
use function str_replace;
use function strpbrk;
use function strtolower;
use function strtoupper;
use function trim;

/**
 * The normal form of a column, from the tables and the flags of a dialect.
 * The normal form removes only what the database does not store.
 *
 * @internal
 *
 * @see https://github.com/phalcon/migrations/issues/342
 */
abstract class AbstractDialect implements DialectInterface
{
    /**
     * The primary key column with an auto increment cannot hold a null, also
     * when the DDL writes no NOT NULL (SQLite)
     */
    protected const AUTO_INCREMENT_NOT_NULL = false;

    /**
     * The morph can drop and add a foreign key or the primary key of a table
     * that exists
     */
    protected const CHANGES_KEYS = true;

    /**
     * @var list<string> The types for which the DDL writes no size
     */
    protected const DDL_NO_SIZE = [];

    /**
     * @var array<string, string> Column::TYPE_* to the type of the DDL
     */
    protected const DDL_TYPES = [];

    protected const DDL_WRITES_SIZE = true;

    /**
     * The action of a foreign key with no action
     */
    protected const DEFAULT_ACTION = 'NO ACTION';

    /**
     * @var string The collation of an index part with no COLLATE, on a column with no collation of its own (#794)
     */
    protected const DEFAULT_COLLATION = '';

    /**
     * @var array<string, int> The size that the database gives to a type with no size
     */
    protected const DEFAULT_SIZES = [];

    /**
     * The DDL can be a part of a transaction: a version has a transaction (#350). The default is
     * false, not the value of most dialects: a new dialect has no version transaction until it
     * sets true.
     */
    protected const HAS_TRANSACTIONAL_DDL = false;

    /**
     * @var array<string, int> The size that a type has when the DDL writes none: the same
     *                         as no size (the precision of a time type, #339)
     */
    protected const IMPLIED_SIZES = [];

    protected const KEEPS_COMMENT = true;

    /**
     * The database keeps the index of a foreign key after the drop of the
     * foreign key
     */
    protected const KEEPS_FOREIGN_KEY_INDEX = false;

    protected const KEEPS_FOREIGN_KEY_NAMES = true;

    /**
     * The package writes and reads a generated column of the database (#525, #541, #542).
     */
    protected const KEEPS_GENERATED = true;

    protected const KEEPS_ON_UPDATE = true;

    protected const KEEPS_PRIMARY = true;

    protected const KEEPS_UNSIGNED = true;

    /**
     * The database lists a primary key of one column as an index
     */
    protected const LISTS_ONE_COLUMN_PRIMARY_KEY = true;

    /**
     * @var array<string, string> Column::TYPE_* to the type that the database stores; a type that
     *                            is not here is its own normal type
     */
    protected const NORMAL_TYPES = [];

    /**
     * The quote of an identifier
     */
    protected const QUOTE = '"';

    /**
     * @var array<string, string> The name of a type that the database gives to Column::TYPE_*
     */
    protected const READ_TYPES = [];

    /**
     * A foreign key has the schema of the referenced table
     */
    protected const REFERENCES_HAVE_SCHEMA = true;

    /**
     * @var list<string> The SQL that starts the read transaction of readSnapshot(): with no SQL,
     *                   PDO starts it (#345)
     */
    protected const SNAPSHOT_SQL = [];

    /**
     * @var list<string> The normal types whose size the database does not store
     */
    protected const STORED_NO_SIZE = [];

    protected const STORES_SIZE = true;

    /**
     * @var string The SQL of the name of a type, in the read of the types that the package does
     *             not know (#582)
     */
    protected const TYPE_NAME_SQL = 'data_type';

    public function changesKeys(): bool
    {
        return static::CHANGES_KEYS;
    }

    /**
     * A text: the database gives it the type of the column (#607)
     */
    public function dataLiteral(AdapterInterface $adapter, ?string $type, string $value): string
    {
        return $adapter->quote($value);
    }

    public function ddlHasSize(string $type): bool
    {
        return static::DDL_WRITES_SIZE && !in_array($type, static::DDL_NO_SIZE, true);
    }

    /**
     * A type that the package does not know is in upper case. A text in quotes is a value or an exact
     * name, for example ENUM('A','b'): a type with quotes, also the $$ of PostgreSQL, stays as it is in
     * the file (#679).
     */
    public function ddlType(string $type): string
    {
        return static::DDL_TYPES[$type] ?? (strpbrk($type, '\'"`$') === false ? strtoupper($type) : $type);
    }

    /**
     * The data file has the rules of the column types: an empty value of a numeric column is NULL,
     * and an empty field of a boolean column is false (#615)
     */
    public function hasDataTypeRules(): bool
    {
        return true;
    }

    public function hasTransactionalDdl(): bool
    {
        return static::HAS_TRANSACTIONAL_DDL;
    }

    /**
     * No clause: MySQL and SQLite write each value (#573)
     */
    public function insertOverride(): string
    {
        return '';
    }

    /**
     * No change of the session: only MySQL has utcTypes() (#707)
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function inUtc(AdapterInterface $adapter, callable $callback): mixed
    {
        return $callback();
    }

    /**
     * SQLite shows each number with all its digits (#784), and PostgreSQL also in withAllDigits() (#788)
     */
    public function isShortFloat(Column $column): bool
    {
        return false;
    }

    public function isUtcRow(array $types, array $line): ?bool
    {
        return null;
    }

    public function keepsForeignKeyIndex(): bool
    {
        return static::KEEPS_FOREIGN_KEY_INDEX;
    }

    /**
     * No SQL: MySQL and SQLite move their counter with the insert (#573)
     */
    public function moveSequences(AdapterInterface $adapter, string $table): void
    {
    }

    /**
     * The name with no change: PostgreSQL compares column names exactly (#578)
     */
    public function normalColumnName(string $name): string
    {
        return $name;
    }

    /**
     * The text with no change: only PostgreSQL shows a text that is different for each session (#717)
     */
    public function normalExpression(string $expression): string
    {
        return $expression;
    }

    public function normalizeColumn(Column $column, ?AdapterInterface $adapter = null): Column
    {
        return new Column($column->getName(), $this->normalDefinition($column, $adapter));
    }

    /**
     * A primary key is PRIMARY of the type PRIMARY KEY: the name and the
     * type of the file are not part of it (#386). Another index keeps its
     * name, the order of its columns, its condition (#747), its NULLS NOT DISTINCT (#786) and its collations,
     * but not the default collation of the server (#794). Each index keeps its prefix lengths (#624) and its
     * INCLUDE columns (#786).
     */
    public function normalizeIndex(Index $index): ?Index
    {
        $columns = array_map(
            fn (string|IndexExpression $part): string|IndexExpression => $part instanceof IndexExpression
                ? new IndexExpression($this->normalIndexText($part->getText()))
                : $part,
            $index->getColumns()
        );
        $lengths = $index->getPrefixLengths();
        if (!$index->isPrimary()) {
            $type = $index->isUnique() ? Index::TYPE_UNIQUE : '';

            return new Index(
                $index->getName(),
                $columns,
                $type,
                $lengths,
                $this->normalExpression($index->getWhere()),
                $index->getInclude(),
                $index->isNullsNotDistinct(),
                array_filter(
                    array_map($this->normalCollation(...), $index->getCollations()),
                    static fn (string $collation): bool => $collation !== ''
                )
            );
        }

        if (!static::LISTS_ONE_COLUMN_PRIMARY_KEY && count($columns) === 1) {
            return null;
        }

        return new Index('PRIMARY', $columns, Index::TYPE_PRIMARY, $lengths, include: $index->getInclude());
    }

    public function normalizeReference(Reference $reference, string $schema): Reference
    {
        return new Reference(static::KEEPS_FOREIGN_KEY_NAMES ? $reference->getName() : '', [
            'referencedSchema'  => static::REFERENCES_HAVE_SCHEMA ? ($reference->getReferencedSchema() ?: $schema) : '',
            'referencedTable'   => $reference->getReferencedTable(),
            'columns'           => $reference->getColumns(),
            'referencedColumns' => $reference->getReferencedColumns(),
            'onDelete'          => $this->normalAction($reference->getOnDelete()),
            'onUpdate'          => $this->normalAction($reference->getOnUpdate()),
        ]);
    }

    public function normalType(string $type): string
    {
        $type = strtolower($type);

        return static::NORMAL_TYPES[$type] ?? $type;
    }

    public function quoteIdentifier(string $name): string
    {
        return static::QUOTE . str_replace(static::QUOTE, static::QUOTE . static::QUOTE, $name) . static::QUOTE;
    }

    /**
     * When the callback throws, an error of the rollback is ignored: the caller gets the first
     * error (#345)
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function readSnapshot(AdapterInterface $adapter, callable $callback): mixed
    {
        $connection = $adapter->getConnection();
        $connection->beginWith(static::SNAPSHOT_SQL);
        try {
            $result = $callback();
        } catch (Throwable $exception) {
            try {
                // The level goes to 0 also when the rollback fails
                $connection->rollbackAll();
            } catch (Throwable) {
                // The first error is the error that the caller gets
            }

            throw $exception;
        }

        $connection->commit();

        return $result;
    }

    public function readType(string $databaseType): string
    {
        return static::READ_TYPES[strtolower($databaseType)] ?? Column::TYPE_VARCHAR;
    }

    public function storedDefault(Column $column, Column $live, AdapterInterface $adapter): mixed
    {
        return $this->normalizeColumn($column, $adapter)->getDefault();
    }

    public function undroppableColumns(AdapterInterface $adapter, string $schema, string $table, array $columns): array
    {
        return [];
    }

    /**
     * The read gives VARCHAR for a type that is not in the list: a file with it changes the
     * column (#582)
     */
    public function unknownColumnTypes(AdapterInterface $adapter, string $schema, string $table): array
    {
        /** @var array<array-key, string> $types */
        $types = array_column(
            $adapter->fetchAll(
                'SELECT column_name AS name, ' . static::TYPE_NAME_SQL . ' AS type FROM information_schema.columns'
                . ' WHERE table_schema = :schema AND table_name = :table ORDER BY ordinal_position',
                ['schema' => $schema, 'table' => $table]
            ),
            'type',
            'name'
        );

        return array_filter(
            $types,
            static fn (string $type): bool => !isset(static::READ_TYPES[strtolower(trim($type))])
        );
    }

    /**
     * PostgreSQL shows a TIMESTAMPTZ value with its offset, SQLite has no such type (#707)
     */
    public function utcTypes(): array
    {
        return [];
    }

    /**
     * No change of the session: only PostgreSQL has this setting (#788)
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function withAllDigits(AdapterInterface $adapter, callable $callback): mixed
    {
        return $callback();
    }

    public function withoutForeignKeyChecks(AdapterInterface $adapter, callable $callback): void
    {
        $previous = $this->turnOffForeignKeyChecks($adapter);
        $this->putBackAfter(
            $callback,
            fn () => $this->putBackForeignKeyChecks($adapter, $previous)
        );
    }

    /**
     * An empty text for the default collation of the server (#794)
     */
    protected function normalCollation(string $collation): string
    {
        return $collation === static::DEFAULT_COLLATION ? '' : $collation;
    }

    /**
     * The value that the database shows for a default that is not an expression, in a column of
     * the normal type
     */
    protected function normalDefault(string $type, mixed $value): mixed
    {
        return $this->normalTime($type, $value);
    }

    /**
     * The definition of the column in the form that the database stores it. The adapter is for
     * a rule of its server.
     *
     * @return array<string, mixed>
     */
    protected function normalDefinition(Column $column, ?AdapterInterface $adapter): array
    {
        [$type, $size, $scale] = $this->normalStorage($column);
        $generated             = static::KEEPS_GENERATED ? $column->getGenerated() : null;

        $definition = [
            'type'              => $type,
            'size'              => $size,
            'scale'             => $scale,
            'notNull'           => $column->isNotNull() || $this->isAutoIncrementKey($column),
            'unsigned'          => static::KEEPS_UNSIGNED && $column->isUnsigned(),
            'autoIncrement'     => $column->isAutoIncrement(),
            'primary'           => static::KEEPS_PRIMARY && $column->isPrimary(),
            'first'             => $column->isFirst(),
            'after'             => $column->getAfterPosition(),
            'comment'           => static::KEEPS_COMMENT ? $column->getComment() : '',
            'onUpdate'          => static::KEEPS_ON_UPDATE ? $this->normalTime($type, $column->getOnUpdate()) : null,
            'options'           => in_array($type, [Column::TYPE_ENUM, Column::TYPE_SET], true)
                ? $column->getOptions()
                : null,
            'defaultExpression' => $column->isDefaultExpression(),
            'generated'         => $generated === null ? null : $this->normalExpression($generated),
            'stored'            => $generated !== null && $column->isStored(),
        ];

        // A null default is no default: the database stores the same column
        $default = $column->getDefault();
        if ($column->hasDefault() && $default !== null) {
            $definition['default'] = match (true) {
                !$column->isDefaultExpression() => $this->normalDefault($type, $default),
                is_string($default)             => $this->normalExpression($default),
                default                         => $default,
            };
        }

        return $definition;
    }

    /**
     * The normal text of an expression that is a part of an index
     */
    protected function normalIndexText(string $text): string
    {
        return $this->normalExpression($text);
    }

    /**
     * The type, the size and the scale that the database stores for the column. The scale 0 is
     * no scale: DECIMAL(10) is DECIMAL(10,0) (#530).
     *
     * @return array{string, int|string|null, int|null}
     */
    protected function normalStorage(Column $column): array
    {
        $type = $this->normalType($column->getType());
        $size = $this->normalSize($type, $column->getSize());

        return [$type, $size, $size === null ? null : ($column->getScale() ?: null)];
    }

    /**
     * The text of the time function that the database shows, in a default or in ON UPDATE of a
     * column of the normal type. Another value does not change (#537).
     */
    protected function normalTime(string $type, mixed $value): mixed
    {
        return $value;
    }

    /**
     * Runs $callback, then $putBack, and gives the result of $callback. When the callback throws, an error of the
     * put-back is ignored: the caller gets the first error (#350)
     *
     * @template T
     *
     * @param callable(): T     $callback
     * @param callable(): mixed $putBack
     *
     * @return T
     */
    protected function putBackAfter(callable $callback, callable $putBack): mixed
    {
        try {
            $result = $callback();
        } catch (Throwable $exception) {
            try {
                $putBack();
            } catch (Throwable) {
                // The first error is the error that the caller gets
            }

            throw $exception;
        }

        $putBack();

        return $result;
    }

    /**
     * Puts back the value of the foreign key checks that
     * turnOffForeignKeyChecks() gave
     */
    abstract protected function putBackForeignKeyChecks(AdapterInterface $adapter, string $previous): void;

    /**
     * Turns off the foreign key checks and gives the value of before
     */
    abstract protected function turnOffForeignKeyChecks(AdapterInterface $adapter): string;

    private function isAutoIncrementKey(Column $column): bool
    {
        return static::AUTO_INCREMENT_NOT_NULL && $column->isPrimary() && $column->isAutoIncrement();
    }

    private function normalAction(string $action): string
    {
        return strtoupper($action) ?: static::DEFAULT_ACTION;
    }

    private function normalSize(string $type, int|string|null $size): int|string|null
    {
        if (!static::STORES_SIZE || in_array($type, static::STORED_NO_SIZE, true)) {
            return null;
        }

        $size ??= static::DEFAULT_SIZES[$type] ?? null;
        if ($size !== null && isset(static::IMPLIED_SIZES[$type]) && (int) $size === static::IMPLIED_SIZES[$type]) {
            return null;
        }

        return $size;
    }
}
