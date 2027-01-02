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
use Phalcon\Migrations\Db\Columns;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Indexes;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\IndexOptionNotSupported;
use Phalcon\Migrations\Exception\IndexPrefixNotSupported;

use function implode;
use function in_array;
use function is_string;
use function preg_match;
use function sprintf;
use function str_contains;
use function strtolower;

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
     * The default of the column "c", NULL for no default (#671)
     */
    protected const DEFAULT_SQL = 'c.column_default';

    protected const EXTENDED_SQL = "''";

    /**
     * The expression of a generated column of "c", else NULL (#525)
     */
    protected const GENERATED_SQL = 'NULL';

    /**
     * The integer types, as information_schema shows them
     */
    protected const INTEGER_TYPES = ['bigint', 'int', 'integer', 'mediumint', 'smallint', 'tinyint'];

    protected const ON_UPDATE_SQL = 'NULL';

    /**
     * The database has prefix lengths of index parts (#624)
     */
    protected const PREFIX_LENGTHS = false;

    /**
     * An SQL condition that is true when the database keeps the value of the generated column
     * "c" (STORED) (#525)
     */
    protected const STORED_SQL = '0';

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
        $this->dialect = $connection->getDialect();
    }

    public function addColumn(string $table, string $schema, Column $column): void
    {
        $this->connection->executeDdl($this->buildAddColumnSql($table, $schema, $column));
    }

    public function addForeignKey(string $table, string $schema, Reference $reference): void
    {
        $this->connection->execute($this->buildAddForeignKeySql($table, $schema, $reference));
    }

    public function addIndex(string $table, string $schema, Index $index): void
    {
        $this->connection->executeDdl($this->buildAddIndexSql($table, $schema, $index));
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
        $this->connection->executeDdl($this->buildAttachPartitionSql($table, $schema, $parent, $bound));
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
     * Runs the statements of getCreateTableSql(). The foreign keys come last:
     * a foreign key can refer to a unique index of the same table (#344). No
     * attach of a partition: the model attaches it at the end of the version
     * (#443).
     */
    public function createTable(string $table, string $schema, array $definition): void
    {
        $sql = $this->getCreateTableSql($table, $schema, $definition);
        foreach ([...$sql['tables'], ...$sql['indexes'], ...$sql['references']] as $statement) {
            $this->connection->executeDdl($statement);
        }
    }

    public function dropColumn(string $table, string $schema, string $column): void
    {
        $t = $this->qualifyTable($table, $schema);
        $c = $this->connection->quoteIdentifier($column);
        $this->connection->execute("ALTER TABLE {$t} DROP COLUMN {$c}");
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

    /**
     * SQLite has no rights (#763)
     */
    public function hidesColumns(string $schema, string $table, int $visible): bool
    {
        return false;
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

        return $columns;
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

        return "ALTER TABLE {$t} ADD COLUMN {$def}";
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
        return $this->buildCreateIndexSql(
            $this->connection->quoteIdentifier($index->getName()),
            $this->qualifyTable($table, $schema),
            $index
        );
    }

    protected function buildAddPrimaryKeySql(string $table, string $schema, Index $index): string
    {
        $t    = $this->qualifyTable($table, $schema);
        $cols = $this->quoteColumns($index->getColumns(), $this->prefixLengths($index));

        return "ALTER TABLE {$t} ADD PRIMARY KEY ({$cols})" . $this->buildIndexOptionsSql($index);
    }

    protected function buildAttachPartitionSql(string $table, string $schema, string $parent, string $bound): string
    {
        return 'ALTER TABLE ' . $this->qualifyTable($parent, $schema)
            . ' ATTACH PARTITION ' . $this->qualifyTable($table, $schema)
            . ' ' . $bound;
    }

    protected function buildColumn(array $row, bool $isFirst, ?string $previous): Column
    {
        return new Column((string) $row['name'], $this->columnDefinition($row, $isFirst, $previous));
    }

    abstract protected function buildColumnDefinitionSql(Column $column): string;

    /**
     * The primary key from the flags of the columns, for a definition with no primary index
     */
    protected function buildColumnPrimaryKeySql(array $definition): ?string
    {
        if (Indexes::fromIterable($definition['indexes'] ?? [])->primary() !== null) {
            return null;
        }

        $names = Columns::fromIterable($definition['columns'] ?? [])->primaryNames();

        return $names === [] ? null : 'PRIMARY KEY (' . $this->quoteColumns($names) . ')';
    }

    /**
     * The statement that adds an index with CREATE INDEX. The caller gives the name of the index
     * (on SQLite, with IF NOT EXISTS) and the table as it writes them.
     */
    protected function buildCreateIndexSql(string $name, string $table, Index $index): string
    {
        $cols   = $this->quoteColumns($index->getColumns(), $this->prefixLengths($index), $index->getCollations());
        $unique = $index->isUnique() ? 'UNIQUE ' : '';
        $option = $this->buildIndexOptionsSql($index);
        $where  = $index->getWhere();
        if ($where !== '') {
            // The line end stops a comment, else the comment takes the semicolon of the export (#747)
            $where = ' WHERE ' . $where . (str_contains($where, '--') ? "\n" : '');
        }

        return "CREATE {$unique}INDEX {$name} ON {$table} ({$cols}){$option}{$where}";
    }

    abstract protected function buildCreateTableSql(string $table, string $schema, array $definition): string;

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
     * The SQL after the columns of an index: only PostgreSQL has INCLUDE columns and NULLS NOT DISTINCT. An
     * index with no such part has another rule: stop before the SQL (#786).
     *
     * @throws IndexOptionNotSupported
     */
    protected function buildIndexOptionsSql(Index $index): string
    {
        if ($index->getInclude() !== [] || $index->isNullsNotDistinct()) {
            throw new IndexOptionNotSupported($index->getName());
        }

        return '';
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

    /**
     * The definition of a column from a row of the column read, for the constructor of Column
     */
    protected function columnDefinition(array $row, bool $isFirst, ?string $previous): array
    {
        $type         = $this->mapType($row['type'], (string) ($row['extended'] ?? ''));
        $rawDefault   = $row['default_value'] ?? null;
        $isExpression = $this->isDefaultExpression($rawDefault);
        $default      = $this->processDefault($rawDefault, $row['type']);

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
            // An expression keeps its text: processDefault() casts the default of a number type (#508)
            $definition['default'] = $isExpression ? $rawDefault : $default;
            if ($isExpression) {
                $definition['defaultExpression'] = true;
            }
        }

        // A generated column: its expression and its kind (#525, #541)
        $generated = $row['generation_expression'] ?? null;
        if (is_string($generated)) {
            $definition['generated'] = $generated;
            $definition['stored']    = $row['is_stored'] ?? false;
        }

        return $definition;
    }

    protected function fetchColumnRows(string $schema, string $table): array
    {
        return $this->fetchAll(
            $this->getListColumnSql(),
            ['schema' => $schema, 'table' => $table]
        );
    }

    protected function getListColumnSql(): string
    {
        $autoInc    = static::AUTO_INC_SQL;
        $comment    = static::COMMENT_SQL;
        $default    = static::DEFAULT_SQL;
        $expression = static::DEFAULT_IS_EXPRESSION;
        $extended   = static::EXTENDED_SQL;
        $generated  = static::GENERATED_SQL;
        $onUpdate   = static::ON_UPDATE_SQL;
        $stored     = static::STORED_SQL;
        $unsigned   = static::UNSIGNED_SQL;

        // A default with CURRENT_TIMESTAMP in it is read in each form: plain,
        // with a precision, for example CURRENT_TIMESTAMP(6) (#339), in a text
        // (#402) and in an expression (#532, #583).
        // The flag of an expression default is for an adapter that cannot see it
        // in the text (#511).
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
                $default         AS default_value,
                $expression      AS is_default_expression,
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
                $onUpdate        AS on_update,
                $generated       AS generation_expression,
                $stored          AS is_stored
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
     * index gives its type, and on PostgreSQL its condition (#747) and its NULLS NOT DISTINCT (#786). A column
     * part can have a prefix length (MySQL, #624) or a collation (#794), or be an INCLUDE column (PostgreSQL, #786).
     *
     * @param list<array{
     *     name: string,
     *     part: string|IndexExpression,
     *     length?: int|null,
     *     collation?: string|null,
     *     primary: bool,
     *     unique: bool,
     *     where?: string,
     *     include?: bool,
     *     nullsNotDistinct?: bool
     * }> $parts
     *
     * @return array<int|string, Index>
     */
    protected function indexesFromParts(array $parts): array
    {
        $groups = [];
        foreach ($parts as $part) {
            $groups[$part['name']]['columns'] ??= [];
            $groups[$part['name']]['include'] ??= [];
            $groups[$part['name']]['lengths'] ??= [];
            $groups[$part['name']]['collations'] ??= [];
            $groups[$part['name']]['primary']   = $part['primary'];
            $groups[$part['name']]['unique']    = $part['unique'];
            $groups[$part['name']]['where']     = $part['where'] ?? '';
            $groups[$part['name']]['nulls']     = $part['nullsNotDistinct'] ?? false;
            if (is_string($part['part']) && ($part['include'] ?? false)) {
                $groups[$part['name']]['include'][] = $part['part'];
            } else {
                $groups[$part['name']]['columns'][] = $part['part'];
            }

            if (is_string($part['part']) && isset($part['length'])) {
                $groups[$part['name']]['lengths'][$part['part']] = $part['length'];
            }

            if (is_string($part['part']) && isset($part['collation'])) {
                $groups[$part['name']]['collations'][$part['part']] = $part['collation'];
            }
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

            // A name of digits is an int as an array key (#711)
            $indexes[$name] = new Index(
                (string) $name,
                $data['columns'],
                $type,
                $data['lengths'],
                $data['where'],
                $data['include'],
                $data['nulls'],
                $data['collations']
            );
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

    /**
     * The prefix lengths of the index. A database with no prefix length reads "v"(4) as a call
     * of the function v() and can make a wrong index with no error: stop before the SQL (#624).
     *
     * @return array<int|string, int>
     *
     * @throws IndexPrefixNotSupported
     */
    protected function prefixLengths(Index $index): array
    {
        $lengths = $index->getPrefixLengths();
        if ($lengths !== [] && !static::PREFIX_LENGTHS) {
            throw new IndexPrefixNotSupported($index->getName());
        }

        return $lengths;
    }

    protected function processDefault(mixed $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }

        // A decimal, numeric, float, double or real default stays the text of the database: a PHP
        // float does not keep each digit (#528, #529)
        if (
            !in_array(strtolower($type), self::INTEGER_TYPES, true)
            || preg_match('/\A(-?)0*(\d+)(?:\.0+)?\z/', (string) $value, $matches) !== 1
        ) {
            return $value;
        }

        // An integer that is too large for PHP stays a text, with no zeros of ZEROFILL (#751)
        $text    = $matches[1] . $matches[2];
        $integer = (int) $text;

        return $integer === 0 || (string) $integer === $text ? $integer : $text;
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
     * A column name in quotes, with its prefix length in parentheses (#624) and its collation (#794); an
     * expression in parentheses (#410)
     *
     * @param array<string|IndexExpression> $columns
     * @param array<int|string, int>        $prefixLengths
     * @param array<int|string, string>     $collations
     */
    protected function quoteColumns(array $columns, array $prefixLengths = [], array $collations = []): string
    {
        $quoted = [];
        foreach ($columns as $col) {
            if ($col instanceof IndexExpression) {
                $quoted[] = '(' . $col->getText() . ')';
            } else {
                $quoted[] = $this->connection->quoteIdentifier($col)
                    . (isset($prefixLengths[$col]) ? '(' . $prefixLengths[$col] . ')' : '')
                    . (isset($collations[$col]) ? ' COLLATE ' . $collations[$col] : '');
            }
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
     *     referencedColumn: string|null,
     *     onUpdate: string,
     *     onDelete: string
     * }> $columns
     *
     * @return array<int|string, Reference>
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
            $references[$name] = new Reference((string) $name, $data);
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
