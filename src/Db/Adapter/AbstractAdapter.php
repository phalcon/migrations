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

namespace Phalcon\Migrations\Db\Adapter;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;

use function implode;
use function in_array;
use function is_string;
use function preg_match;
use function sprintf;
use function str_getcsv;
use function strtolower;
use function trim;

abstract class AbstractAdapter implements AdapterInterface
{
    protected const AUTO_INC_SQL = "''";

    protected const COMMENT_SQL = "''";

    protected const CURRENT_SCHEMA_SQL = '';

    /**
     * An SQL condition that is true when the default of the column "c" is an
     * expression, not a text (#402). The default: each default.
     */
    protected const DEFAULT_IS_EXPRESSION = '1';

    /**
     * @var class-string<DialectInterface> The dialect of the adapter: each adapter sets it
     */
    protected const DIALECT = DialectInterface::class;

    protected const EXTENDED_SQL = "''";

    protected const ON_UPDATE_SQL = 'NULL';

    protected const TABLE_EXISTS_SQL = "
            SELECT COUNT(*)
            FROM information_schema.tables
            WHERE table_schema = :schema
            AND   table_name   = :table
        ";

    protected const UNSIGNED_SQL = 'NULL';

    /**
     * The type tables and the normal form of the database (#342)
     */
    protected readonly DialectInterface $dialect;

    public function __construct(
        protected readonly Connection $connection
    ) {
        $dialect       = static::DIALECT;
        $this->dialect = new $dialect();
    }

    public function addColumn(string $table, string $schema, Column $column): void
    {
        $this->connection->execute($this->buildAddColumnSql($table, $schema, $column));
    }

    public function addForeignKey(string $table, string $schema, Reference $reference): void
    {
        $this->connection->execute($this->buildAddForeignKeySql($table, $schema, $reference));
    }

    public function addIndex(string $table, string $schema, Index $index): void
    {
        $this->connection->execute($this->buildAddIndexSql($table, $schema, $index));
    }

    public function addPrimaryKey(string $table, string $schema, Index $index): void
    {
        $this->connection->execute($this->buildAddPrimaryKeySql($table, $schema, $index));
    }

    /**
     * Only the files of PostgreSQL have the partition options (#443)
     */
    public function attachPartition(string $table, string $schema, string $parent, string $bound): void
    {
        $this->connection->execute($this->buildAttachPartitionSql($table, $schema, $parent, $bound));
    }

    public function begin(): void
    {
        $this->connection->begin();
    }

    public function commit(): void
    {
        $this->connection->commit();
    }

    /**
     * The CREATE TABLE has no foreign keys: they come after the table (#344)
     */
    public function createTable(string $table, string $schema, array $definition): void
    {
        $this->connection->execute($this->buildCreateTableSql($table, $schema, $definition));

        foreach ($definition['references'] ?? [] as $reference) {
            $this->addForeignKey($table, $schema, $reference);
        }
    }

    public function dropColumn(string $table, string $schema, string $column): void
    {
        $t = $this->qualifyTable($table, $schema);
        $c = $this->connection->quoteIdentifier($column);
        $this->connection->execute("ALTER TABLE {$t} DROP COLUMN {$c}");
    }

    public function dropForeignKey(string $table, string $schema, string $name): void
    {
        $this->connection->execute($this->buildDropForeignKeySql($table, $schema, $name));
    }

    public function dropTable(string $table, string $schema = ''): void
    {
        $t = $this->qualifyTable($table, $schema);
        $this->connection->execute("DROP TABLE IF EXISTS {$t}");
    }

    public function dropTables(array $tables, string $schema = ''): void
    {
        $this->withoutForeignKeyChecks(function () use ($tables, $schema): void {
            foreach ($tables as $table) {
                $this->dropTable($table, $schema);
            }
        });
    }

    public function emptyTables(array $tables, string $schema = ''): void
    {
        $this->withoutForeignKeyChecks(function () use ($tables, $schema): void {
            foreach ($tables as $table) {
                $this->connection->execute('DELETE FROM ' . $this->qualifyTable($table, $schema));
            }
        });
    }

    public function execute(string $sql, array $values = []): void
    {
        $this->connection->execute($sql, $values);
    }

    public function fetchAll(string $sql, array $values = []): array
    {
        return $this->connection->fetchAll($sql, $values);
    }

    public function fetchOne(string $sql, array $values = []): array
    {
        return $this->connection->fetchOne($sql, $values);
    }

    public function getConnection(): Connection
    {
        return $this->connection;
    }

    public function getCreateTableSql(string $table, string $schema, array $definition): array
    {
        $sql = [
            'tables'     => [$this->buildCreateTableSql($table, $schema, $definition)],
            'indexes'    => [],
            'references' => [],
        ];
        foreach ($definition['references'] ?? [] as $reference) {
            $sql['references'][] = $this->buildAddForeignKeySql($table, $schema, $reference);
        }

        return $sql;
    }

    public function getCurrentSchema(): string
    {
        return (string) $this->connection->fetchValue(static::CURRENT_SCHEMA_SQL);
    }

    public function listColumns(string $schema, string $table): array
    {
        $rows    = $this->fetchColumnRows($schema, $table);
        $columns = [];
        $prev    = null;
        $isFirst = true;

        foreach ($rows as $row) {
            $col               = $this->buildColumn($row, $isFirst, $prev);
            $columns[$col->getName()] = $col;
            $prev              = $col->getName();
            $isFirst           = false;
        }

        return $this->processColumnInformation($schema, $table, $columns);
    }

    /**
     * MySQL and SQLite: the package reads no partitions (#443)
     *
     * @return array<string, string>
     */
    public function listPartitions(string $schema): array
    {
        return [];
    }

    public function quote(string $value): string
    {
        return $this->connection->quote($value);
    }

    public function rollback(): void
    {
        $this->connection->rollback();
    }

    public function tableExists(string $table, string $schema = ''): bool
    {
        $schema = $schema ?: $this->getCurrentSchema();

        return (bool) $this->connection->fetchValue(
            static::TABLE_EXISTS_SQL,
            ['schema' => $schema, 'table' => $table]
        );
    }

    protected function buildAddColumnSql(string $table, string $schema, Column $column): string
    {
        $t   = $this->qualifyTable($table, $schema);
        $def = $this->buildColumnDefinitionSql($column);
        $sql = "ALTER TABLE {$t} ADD COLUMN {$def}";

        if ($column->isFirst()) {
            $sql .= ' FIRST';
        } elseif ($column->getAfterPosition() !== null) {
            $sql .= ' AFTER ' . $this->connection->quoteIdentifier($column->getAfterPosition());
        }

        return $sql;
    }

    protected function buildAddForeignKeySql(string $table, string $schema, Reference $reference): string
    {
        $t  = $this->qualifyTable($table, $schema);
        $rt = $this->qualifyTable(
            $reference->getReferencedTable(),
            $reference->getReferencedSchema() ?? ''
        );

        return "ALTER TABLE {$t} ADD " . $this->buildForeignKeySql($reference, $rt);
    }

    protected function buildAddIndexSql(string $table, string $schema, Index $index): string
    {
        $t    = $this->qualifyTable($table, $schema);
        $name = $this->connection->quoteIdentifier($index->getName());
        $cols = $this->quoteColumns($index->getColumns());

        $unique = $index->isUnique() ? 'UNIQUE ' : '';

        return "ALTER TABLE {$t} ADD {$unique}INDEX {$name} ({$cols})";
    }

    protected function buildAddPrimaryKeySql(string $table, string $schema, Index $index): string
    {
        $t    = $this->qualifyTable($table, $schema);
        $cols = $this->quoteColumns($index->getColumns());

        return "ALTER TABLE {$t} ADD PRIMARY KEY ({$cols})";
    }

    protected function buildAttachPartitionSql(string $table, string $schema, string $parent, string $bound): string
    {
        return 'ALTER TABLE ' . $this->qualifyTable($parent, $schema)
            . ' ATTACH PARTITION ' . $this->qualifyTable($table, $schema)
            . ' ' . $bound;
    }

    protected function buildColumn(array $row, bool $isFirst, ?string $previous): Column
    {
        $type    = $this->mapType($row['type'], (string) ($row['extended'] ?? ''));
        $default = $this->processDefault($row['default_value'] ?? null, $row['type']);

        $definition = [
            'type'          => $type,
            'size'          => isset($row['size'])          ? (int) $row['size']          : null,
            'scale'         => isset($row['numeric_scale']) ? (int) $row['numeric_scale'] : null,
            'notNull'       => (bool) ($row['is_not_null']       ?? false),
            'unsigned'      => (bool) ($row['is_unsigned']       ?? false),
            'autoIncrement' => (bool) ($row['is_auto_increment'] ?? false),
            'primary'       => (bool) ($row['is_primary']        ?? false),
            'first'         => $isFirst,
            'after'         => $previous,
            'comment'       => (string) ($row['comment'] ?? ''),
        ];

        if ($default !== null) {
            $definition['default'] = $default;
            if ($this->isDefaultExpression($row['default_value'] ?? null)) {
                $definition['defaultExpression'] = true;
            }
        }

        // ON UPDATE (MySQL): CURRENT_TIMESTAMP, also with the precision of the column (#339)
        $onUpdate = $row['on_update'] ?? null;
        if (is_string($onUpdate) && $this->isCurrentTimestampDefault($onUpdate)) {
            $definition['onUpdate'] = $onUpdate;
        }

        // The values of an ENUM or a SET, for example enum('a','b,c','it''s')
        $extended = trim((string) ($row['extended'] ?? ''));
        if (preg_match('/^(?:enum|set)\((.*)\)$/is', $extended, $matches) === 1) {
            $definition['options'] = str_getcsv($matches[1], ',', "'", '');
        }

        return new Column((string) $row['name'], $definition);
    }

    abstract protected function buildColumnDefinitionSql(Column $column): string;

    /**
     * The primary key from the flags of the columns, for a definition with no primary index
     */
    protected function buildColumnPrimaryKeySql(array $definition): ?string
    {
        foreach ($definition['indexes'] ?? [] as $index) {
            if ($index->isPrimary()) {
                return null;
            }
        }

        $names = [];
        foreach ($definition['columns'] ?? [] as $column) {
            if ($column->isPrimary()) {
                $names[] = $column->getName();
            }
        }

        return $names === [] ? null : 'PRIMARY KEY (' . $this->quoteColumns($names) . ')';
    }

    /**
     * The statement that adds an index with CREATE INDEX
     */
    protected function buildCreateIndexSql(
        string $table,
        string $schema,
        Index $index,
        bool $ifNotExists = false
    ): string {
        $name   = $this->connection->quoteIdentifier($index->getName());
        $t      = $this->qualifyTable($table, $schema);
        $cols   = $this->quoteColumns($index->getColumns());
        $unique = $index->isUnique() ? 'UNIQUE ' : '';
        $exists = $ifNotExists ? 'IF NOT EXISTS ' : '';

        return "CREATE {$unique}INDEX {$exists}{$name} ON {$t} ({$cols})";
    }

    protected function buildCreateTableSql(string $table, string $schema, array $definition): string
    {
        $t        = $this->qualifyTable($table, $schema);
        $parts    = [];

        foreach ($definition['columns'] ?? [] as $column) {
            $parts[] = '    ' . $this->buildColumnDefinitionSql($column);
        }

        $primaryKey = $this->buildColumnPrimaryKeySql($definition);
        if ($primaryKey !== null) {
            $parts[] = '    ' . $primaryKey;
        }

        foreach ($definition['indexes'] ?? [] as $index) {
            if ($index->isPrimary()) {
                $cols    = $this->quoteColumns($index->getColumns());
                $parts[] = "    PRIMARY KEY ({$cols})";
            } elseif ($index->isUnique()) {
                $name    = $this->connection->quoteIdentifier($index->getName());
                $cols    = $this->quoteColumns($index->getColumns());
                $parts[] = "    UNIQUE KEY {$name} ({$cols})";
            } else {
                $name    = $this->connection->quoteIdentifier($index->getName());
                $cols    = $this->quoteColumns($index->getColumns());
                $parts[] = "    KEY {$name} ({$cols})";
            }
        }

        $sql = "CREATE TABLE {$t} (\n" . implode(",\n", $parts) . "\n)";

        $options = $definition['options'] ?? [];
        $sql    .= $this->buildTableOptionsSql($options);

        return $sql;
    }

    protected function buildDropForeignKeySql(string $table, string $schema, string $name): string
    {
        $t    = $this->qualifyTable($table, $schema);
        $cname = $this->connection->quoteIdentifier($name);

        return "ALTER TABLE {$t} DROP FOREIGN KEY {$cname}";
    }

    /**
     * The foreign key clause. The caller gives the referenced table as it writes it.
     */
    protected function buildForeignKeySql(Reference $reference, string $referencedTable): string
    {
        $sql = '';
        if ($reference->getName() !== '') {
            $sql = 'CONSTRAINT ' . $this->connection->quoteIdentifier($reference->getName()) . ' ';
        }

        $sql .= 'FOREIGN KEY (' . $this->quoteColumns($reference->getColumns()) . ')'
            . " REFERENCES {$referencedTable}"
            . ' (' . $this->quoteColumns($reference->getReferencedColumns()) . ')';

        if ($reference->getOnDelete() !== '') {
            $sql .= ' ON DELETE ' . $reference->getOnDelete();
        }

        if ($reference->getOnUpdate() !== '') {
            $sql .= ' ON UPDATE ' . $reference->getOnUpdate();
        }

        return $sql;
    }

    /**
     * The size and the scale of the type of a column. Empty when the type or the column has no
     * size.
     */
    protected function buildSizeSql(Column $column): string
    {
        if (!$this->dialect->ddlHasSize($column->getType()) || $column->getSize() === null) {
            return '';
        }

        $sql = sprintf('(%s', $column->getSize());
        if ($column->getScale() !== null) {
            $sql .= sprintf(',%d', $column->getScale());
        }

        return $sql . ')';
    }

    protected function buildTableOptionsSql(array $options): string
    {
        return '';
    }

    protected function fetchColumnRows(string $schema, string $table): array
    {
        return $this->connection->fetchAll(
            $this->getListColumnSql(),
            ['schema' => $schema, 'table' => $table]
        );
    }

    protected function getListColumnSql(): string
    {
        $autoInc    = static::AUTO_INC_SQL;
        $comment    = static::COMMENT_SQL;
        $expression = static::DEFAULT_IS_EXPRESSION;
        $extended   = static::EXTENDED_SQL;
        $onUpdate   = static::ON_UPDATE_SQL;
        $unsigned   = static::UNSIGNED_SQL;

        // A CURRENT_TIMESTAMP default is read in its plain form and with a
        // precision, for example CURRENT_TIMESTAMP(6) (#339). An expression with
        // CURRENT_TIMESTAMP in it needs more than the default, so it stays out.
        // A text with CURRENT_TIMESTAMP in it is a default (#402).
        // The size of a time type is its precision (D1.4).
        // The join "pk" has only the columns of the primary key: a column in
        // other keys too must give one row.
        return "
            SELECT
                c.column_name    AS name,
                c.data_type      AS type,
                COALESCE(
                    c.character_maximum_length,
                    c.numeric_precision,
                    c.datetime_precision
                )                AS size,
                c.numeric_scale  AS numeric_scale,
                CASE
                    WHEN (
                        c.column_default IS NULL
                        OR c.column_default = 'NULL'
                        OR (
                            $expression
                            AND POSITION('CURRENT_TIMESTAMP' IN UPPER(c.column_default)) > 0
                            AND UPPER(c.column_default) NOT IN (
                                'CURRENT_TIMESTAMP', 'CURRENT_TIMESTAMP()', 'CURRENT_TIMESTAMP(0)',
                                'CURRENT_TIMESTAMP(1)', 'CURRENT_TIMESTAMP(2)', 'CURRENT_TIMESTAMP(3)',
                                'CURRENT_TIMESTAMP(4)', 'CURRENT_TIMESTAMP(5)', 'CURRENT_TIMESTAMP(6)'
                            )
                        )
                    ) THEN NULL
                    ELSE c.column_default
                END              AS default_value,
                CASE c.data_type
                    WHEN 'bigint'    THEN 1
                    WHEN 'decimal'   THEN 1
                    WHEN 'double'    THEN 1
                    WHEN 'float'     THEN 1
                    WHEN 'int'       THEN 1
                    WHEN 'integer'   THEN 1
                    WHEN 'mediumint' THEN 1
                    WHEN 'numeric'   THEN 1
                    WHEN 'real'      THEN 1
                    WHEN 'smallint'  THEN 1
                    WHEN 'tinyint'   THEN 1
                    ELSE 0
                END              AS is_numeric,
                CASE c.is_nullable
                    WHEN 'YES' THEN 0
                    ELSE 1
                END              AS is_not_null,
                $comment         AS comment,
                CASE c.ordinal_position WHEN 1 THEN 1 ELSE 0 END AS is_first,
                CASE
                    WHEN pk.column_name IS NULL THEN 0
                    ELSE 1
                END              AS is_primary,
                $unsigned        AS is_unsigned,
                $autoInc         AS is_auto_increment,
                $extended        AS extended,
                $onUpdate        AS on_update
            FROM information_schema.columns c
                LEFT JOIN (
                    SELECT kcu.table_schema, kcu.table_name, kcu.column_name
                    FROM information_schema.key_column_usage kcu
                        JOIN information_schema.table_constraints tc
                            ON  kcu.table_schema    = tc.table_schema
                            AND kcu.table_name      = tc.table_name
                            AND kcu.constraint_name = tc.constraint_name
                    WHERE tc.constraint_type = 'PRIMARY KEY'
                ) pk
                    ON  c.table_schema = pk.table_schema
                    AND c.table_name   = pk.table_name
                    AND c.column_name  = pk.column_name
            WHERE c.table_schema = :schema
            AND   c.table_name   = :table
            ORDER BY c.ordinal_position
        ";
    }

    /**
     * The indexes of a read, from the parts of each index in their order. The last part of an
     * index gives its type.
     *
     * @param list<array{name: string, part: string|IndexExpression, primary: bool, unique: bool}> $parts
     *
     * @return array<string, Index>
     */
    protected function indexesFromParts(array $parts): array
    {
        $groups = [];
        foreach ($parts as $part) {
            $groups[$part['name']]['columns'][] = $part['part'];
            $groups[$part['name']]['primary']   = $part['primary'];
            $groups[$part['name']]['unique']    = $part['unique'];
        }

        $indexes = [];
        foreach ($groups as $name => $data) {
            if ($data['primary']) {
                $type = Index::TYPE_PRIMARY;
            } elseif ($data['unique']) {
                $type = Index::TYPE_UNIQUE;
            } else {
                $type = '';
            }

            $indexes[$name] = new Index($name, $data['columns'], $type);
        }

        return $indexes;
    }

    protected function isCurrentTimestampDefault(mixed $default): bool
    {
        // Also with a precision: CURRENT_TIMESTAMP(3) (#339)
        return is_string($default)
            && preg_match('/^(?:CURRENT_TIMESTAMP(?:\(\d?\))?|NOW\(\))$/i', $default) === 1;
    }

    /**
     * The default of the database (before processDefault()) is an expression
     */
    protected function isDefaultExpression(mixed $default): bool
    {
        return false;
    }

    abstract protected function mapType(string $infoType, string $extended): string;

    /** @param Column[] $columns */
    protected function processColumnInformation(string $schema, string $table, array $columns): array
    {
        return $columns;
    }

    protected function processDefault(mixed $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }

        $type       = strtolower($type);
        $intTypes   = ['bigint', 'int', 'integer', 'mediumint', 'smallint', 'tinyint'];
        $floatTypes = ['decimal', 'double', 'float', 'numeric', 'real'];

        return match (true) {
            in_array($type, $intTypes, true)   => (int) $value,
            in_array($type, $floatTypes, true) => (float) $value,
            default                            => $value,
        };
    }

    protected function qualifyTable(string $table, string $schema): string
    {
        $t = $this->connection->quoteIdentifier($table);
        if ($schema !== '') {
            return $this->connection->quoteIdentifier($schema) . '.' . $t;
        }

        return $t;
    }

    /**
     * A column name in quotes, an expression in parentheses (#410)
     *
     * @param array<string|IndexExpression> $columns
     */
    protected function quoteColumns(array $columns): string
    {
        $quoted = [];
        foreach ($columns as $col) {
            $quoted[] = $col instanceof IndexExpression
                ? '(' . $col->getText() . ')'
                : $this->connection->quoteIdentifier($col);
        }

        return implode(', ', $quoted);
    }

    /**
     * The foreign keys of a read, from the columns of each foreign key in their order. The first
     * column of a foreign key gives its referenced schema, its referenced table and its actions.
     *
     * @param list<array{
     *     name: string,
     *     column: string,
     *     referencedSchema: string,
     *     referencedTable: string,
     *     referencedColumn: string,
     *     onUpdate: string,
     *     onDelete: string
     * }> $columns
     *
     * @return array<string, Reference>
     */
    protected function referencesFromColumns(array $columns): array
    {
        $groups = [];
        foreach ($columns as $column) {
            $name = $column['name'];
            if (!isset($groups[$name])) {
                $groups[$name] = [
                    'referencedSchema'  => $column['referencedSchema'],
                    'referencedTable'   => $column['referencedTable'],
                    'onUpdate'          => $column['onUpdate'],
                    'onDelete'          => $column['onDelete'],
                    'columns'           => [],
                    'referencedColumns' => [],
                ];
            }

            $groups[$name]['columns'][]           = $column['column'];
            $groups[$name]['referencedColumns'][] = $column['referencedColumn'];
        }

        $references = [];
        foreach ($groups as $name => $data) {
            $references[$name] = new Reference($name, $data);
        }

        return $references;
    }

    /**
     * The indexes of the definition that are not the primary key, in their order
     *
     * @return list<Index>
     */
    protected function secondaryIndexes(array $definition): array
    {
        $indexes = [];
        foreach ($definition['indexes'] ?? [] as $index) {
            if (!$index->isPrimary()) {
                $indexes[] = $index;
            }
        }

        return $indexes;
    }

    /**
     * Runs $callback with the foreign key checks off, then puts back the value
     * of before: a rule of the dialect (#343)
     */
    protected function withoutForeignKeyChecks(callable $callback): void
    {
        $this->dialect->withoutForeignKeyChecks($this, $callback);
    }
}
