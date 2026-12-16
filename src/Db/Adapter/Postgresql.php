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
use Phalcon\Migrations\Db\Dialect\PostgresqlDialect;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;

use function array_map;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_string;
use function preg_match;
use function sprintf;
use function str_starts_with;
use function strtolower;
use function strtoupper;
use function trim;

class Postgresql extends AbstractAdapter
{
    /**
     * The table options of a partition and of a partitioned table (#443)
     */
    public const PARTITION_BOUND = 'PARTITION_BOUND';
    public const PARTITION_BY    = 'PARTITION_BY';
    public const PARTITION_OF    = 'PARTITION_OF';

    /**
     * A text default starts with a quote: 'text'::character varying (#402)
     */
    protected const DEFAULT_IS_EXPRESSION = "c.column_default NOT LIKE '''%'";

    protected const DIALECT = PostgresqlDialect::class;

    protected string $currentSchemaSql = 'SELECT CURRENT_SCHEMA';

    /**
     * The ADD COLUMN has no comment. Set the comment after the column.
     */
    public function addColumn(string $table, string $schema, Column $column): void
    {
        parent::addColumn($table, $schema, $column);

        if ($column->getComment() !== '') {
            $this->setColumnComment($table, $schema, $column);
        }
    }

    /**
     * The attach does not copy the column defaults of the partitioned table, for example the
     * nextval() of a serial key, as CREATE TABLE ... PARTITION OF does. Set each default that the
     * partition does not have. The default also goes to the partitions of the partition (#443).
     */
    public function attachPartition(string $table, string $schema, string $parent, string $bound): void
    {
        parent::attachPartition($table, $schema, $parent, $bound);

        $defaults = $this->connection->fetchPairs(
            "SELECT a.attname, pg_get_expr(d.adbin, d.adrelid)
             FROM   pg_catalog.pg_attribute a
             JOIN   pg_catalog.pg_attrdef d    ON d.adrelid = a.attrelid AND d.adnum = a.attnum
             JOIN   pg_catalog.pg_attribute p  ON p.attrelid = CAST(:partition AS regclass)
                                              AND p.attname  = a.attname
             LEFT JOIN pg_catalog.pg_attrdef pd ON pd.adrelid = p.attrelid AND pd.adnum = p.attnum
             WHERE  a.attrelid = CAST(:parent AS regclass)
             AND    pd.oid IS NULL",
            [
                'parent'    => $this->qualifyTable($parent, $schema),
                'partition' => $this->qualifyTable($table, $schema),
            ]
        );

        foreach ($defaults as $column => $default) {
            $this->connection->execute(
                'ALTER TABLE ' . $this->qualifyTable($table, $schema)
                . ' ALTER COLUMN ' . $this->connection->quoteIdentifier($column)
                . ' SET DEFAULT ' . $default
            );
        }
    }

    /**
     * The CREATE TABLE has only the primary key, no comments and no foreign
     * keys. Create the other indexes and set the column comments after the
     * table, then add the foreign keys: a foreign key can refer to a unique
     * index of the same table (#344).
     */
    public function createTable(string $table, string $schema, array $definition): void
    {
        $this->connection->execute($this->buildCreateTableSql($table, $schema, $definition));

        foreach ($definition['indexes'] ?? [] as $index) {
            if (!$this->isPrimaryIndex($index)) {
                $this->addIndex($table, $schema, $index);
            }
        }

        foreach ($definition['columns'] ?? [] as $column) {
            if ($column->getComment() !== '') {
                $this->setColumnComment($table, $schema, $column);
            }
        }

        foreach ($definition['references'] ?? [] as $reference) {
            $this->addForeignKey($table, $schema, $reference);
        }
    }

    public function dropIndex(string $table, string $schema, string $name): void
    {
        $n = $this->connection->quoteIdentifier($name);
        if ($schema !== '') {
            $n = $this->connection->quoteIdentifier($schema) . '.' . $n;
        }

        $this->connection->execute("DROP INDEX IF EXISTS {$n}");
    }

    /**
     * The name of the primary key is from the catalog: a renamed table keeps
     * the first name of its primary key (<old table>_pkey)
     */
    public function dropPrimaryKey(string $table, string $schema): void
    {
        $t    = $this->qualifyTable($table, $schema);
        $name = $this->connection->fetchValue(
            "SELECT conname FROM pg_catalog.pg_constraint WHERE conrelid = CAST(:table AS regclass) AND contype = 'p'",
            ['table' => $t]
        );
        if (!is_string($name)) {
            return;
        }

        $this->connection->execute("ALTER TABLE {$t} DROP CONSTRAINT " . $this->connection->quoteIdentifier($name));
    }

    /**
     * One statement for all the tables, so that tables that refer to each
     * other can be dropped. A table that another table refers to stops it.
     */
    public function dropTables(array $tables, string $schema = ''): void
    {
        if ($tables !== []) {
            $this->connection->execute('DROP TABLE IF EXISTS ' . $this->qualifyTables($tables, $schema));
        }
    }

    /**
     * One statement for all the tables, so that tables that refer to each
     * other can be emptied. A table that another table refers to stops it.
     */
    public function emptyTables(array $tables, string $schema = ''): void
    {
        if ($tables !== []) {
            $this->connection->execute('TRUNCATE ' . $this->qualifyTables($tables, $schema));
        }
    }

    /**
     * The CREATE TABLE has only the primary key: the other indexes and the
     * column comments are extra statements (as in createTable())
     */
    public function getCreateTableSql(string $table, string $schema, array $definition): array
    {
        $sql = parent::getCreateTableSql($table, $schema, $definition);
        foreach ($definition['indexes'] ?? [] as $index) {
            if (!$this->isPrimaryIndex($index)) {
                $sql['indexes'][] = $this->buildAddIndexSql($table, $schema, $index);
            }
        }

        foreach ($definition['columns'] ?? [] as $column) {
            if ($column->getComment() !== '') {
                $sql['indexes'][] = $this->columnCommentSql($table, $schema, $column);
            }
        }

        // A partition: the attach comes after the tables and the indexes (#443)
        $options = $definition['options'] ?? [];
        if (isset($options[self::PARTITION_OF], $options[self::PARTITION_BOUND])) {
            $sql['partitions'][] = $this->buildAttachPartitionSql(
                $table,
                $schema,
                $options[self::PARTITION_OF],
                $options[self::PARTITION_BOUND]
            );
        }

        return $sql;
    }

    /**
     * The partition data of the table (#443): the key of a partitioned table
     * (PARTITION_BY), and for a partition, its partitioned table
     * (PARTITION_OF) and its bound (PARTITION_BOUND). A table with no
     * partition data has no options.
     */
    public function getTableOptions(string $schema, string $table): array
    {
        $row = $this->connection->fetchOne(
            "SELECT pg_get_partkeydef(c.oid)          AS partition_by,
                    p.relname                          AS partition_of,
                    pg_get_expr(c.relpartbound, c.oid) AS partition_bound
             FROM   pg_catalog.pg_class c
             JOIN   pg_catalog.pg_namespace n ON n.oid = c.relnamespace
             LEFT JOIN pg_catalog.pg_inherits i ON i.inhrelid = c.oid AND c.relispartition
             LEFT JOIN pg_catalog.pg_class p    ON p.oid = i.inhparent
             WHERE  n.nspname = :schema
             AND    c.relname = :table
             AND    c.relkind IN ('r', 'p')",
            ['schema' => $schema, 'table' => $table]
        );

        $options = [];
        foreach (
            [
                self::PARTITION_BY    => 'partition_by',
                self::PARTITION_OF    => 'partition_of',
                self::PARTITION_BOUND => 'partition_bound',
            ] as $key => $column
        ) {
            if (($row[$column] ?? null) !== null) {
                $options[$key] = $row[$column];
            }
        }

        return $options;
    }

    public function listIndexes(string $schema, string $table): array
    {
        $rows = $this->connection->fetchAll(
            // Each part of the index, in the order of the index. The number of
            // a part on an expression is 0: it has no column, so the name is
            // null (#391), and the read takes the text of the part (#410). A
            // partitioned table has the relkind 'p' (#443).
            "SELECT
                 i.relname              AS key_name,
                 NOT ix.indisunique     AS non_unique,
                 ix.indisprimary        AS is_primary,
                 a.attname              AS column_name,
                 pg_get_indexdef(ix.indexrelid, k.position::int, true) AS expression
             FROM pg_class t
             JOIN pg_index ix  ON t.oid = ix.indrelid
             JOIN pg_class i   ON i.oid = ix.indexrelid
             JOIN pg_namespace n ON n.oid = t.relnamespace
             CROSS JOIN LATERAL unnest(ix.indkey::int2[]) WITH ORDINALITY AS k(attnum, position)
             LEFT JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = k.attnum
             WHERE t.relkind   IN ('r', 'p')
             AND   t.relname   = :table
             AND   n.nspname   = :schema
             ORDER BY i.relname, k.position",
            ['schema' => $schema, 'table' => $table]
        );

        $groups = [];
        foreach ($rows as $row) {
            $name = $row['key_name'];
            $groups[$name]['columns'][]   = $row['column_name'] ?? new IndexExpression((string) $row['expression']);
            $groups[$name]['non_unique']  = (bool) $row['non_unique'];
            $groups[$name]['is_primary']  = (bool) $row['is_primary'];
        }

        $indexes = [];
        foreach ($groups as $name => $data) {
            if ($data['is_primary']) {
                $type = Index::TYPE_PRIMARY;
            } elseif (!$data['non_unique']) {
                $type = Index::TYPE_UNIQUE;
            } else {
                $type = '';
            }

            $indexes[$name] = new Index($name, $data['columns'], $type);
        }

        return $indexes;
    }

    /**
     * The partitions of the schema, with their partitioned table (#443). An
     * index can be a partition too: the relkind keeps only the tables.
     *
     * @return array<string, string>
     */
    public function listPartitions(string $schema): array
    {
        $rows = $this->connection->fetchAll(
            "SELECT c.relname AS partition_name,
                    p.relname AS parent_name
             FROM   pg_catalog.pg_class c
             JOIN   pg_catalog.pg_namespace n ON n.oid = c.relnamespace
             JOIN   pg_catalog.pg_inherits i  ON i.inhrelid = c.oid
             JOIN   pg_catalog.pg_class p     ON p.oid = i.inhparent
             WHERE  n.nspname = :schema
             AND    c.relispartition
             AND    c.relkind IN ('r', 'p')
             ORDER BY c.relname",
            ['schema' => $schema]
        );

        $partitions = [];
        foreach ($rows as $row) {
            $partitions[$row['partition_name']] = $row['parent_name'];
        }

        return $partitions;
    }

    public function listReferences(string $schema, string $table): array
    {
        $rows = $this->connection->fetchAll(
            // Each column of the foreign key, with the referenced column at the
            // same position (also for a table in another schema). The catalog
            // has each foreign key, also a foreign key to a unique index, which
            // information_schema does not show (#435). A foreign key with a
            // parent is a copy that PostgreSQL makes and owns for a partition,
            // and the user cannot drop it (#437).
            "SELECT con.conname      AS constraint_name,
                    col.attname      AS column_name,
                    refns.nspname    AS referenced_schema,
                    ref.relname      AS referenced_table,
                    refcol.attname   AS referenced_column,
                    CASE con.confupdtype
                        WHEN 'r' THEN 'RESTRICT'
                        WHEN 'c' THEN 'CASCADE'
                        WHEN 'n' THEN 'SET NULL'
                        WHEN 'd' THEN 'SET DEFAULT'
                        ELSE 'NO ACTION'
                    END              AS update_rule,
                    CASE con.confdeltype
                        WHEN 'r' THEN 'RESTRICT'
                        WHEN 'c' THEN 'CASCADE'
                        WHEN 'n' THEN 'SET NULL'
                        WHEN 'd' THEN 'SET DEFAULT'
                        ELSE 'NO ACTION'
                    END              AS delete_rule
             FROM pg_catalog.pg_constraint con
             JOIN pg_catalog.pg_class tbl      ON tbl.oid = con.conrelid
             JOIN pg_catalog.pg_namespace ns   ON ns.oid = tbl.relnamespace
             JOIN pg_catalog.pg_class ref      ON ref.oid = con.confrelid
             JOIN pg_catalog.pg_namespace refns ON refns.oid = ref.relnamespace
             CROSS JOIN LATERAL unnest(con.conkey, con.confkey)
                  WITH ORDINALITY AS pair(attnum, refattnum, position)
             JOIN pg_catalog.pg_attribute col
                  ON  col.attrelid = con.conrelid
                  AND col.attnum   = pair.attnum
             JOIN pg_catalog.pg_attribute refcol
                  ON  refcol.attrelid = con.confrelid
                  AND refcol.attnum   = pair.refattnum
             WHERE con.contype  = 'f'
             AND   ns.nspname   = :schema
             AND   tbl.relname  = :table
             AND   con.conparentid = 0
             ORDER BY con.conname, pair.position",
            ['schema' => $schema, 'table' => $table]
        );

        $groups = [];
        foreach ($rows as $row) {
            $name = $row['constraint_name'];
            if (!isset($groups[$name])) {
                $groups[$name] = [
                    'referencedSchema'  => $row['referenced_schema'],
                    'referencedTable'   => $row['referenced_table'],
                    'onUpdate'          => $row['update_rule'],
                    'onDelete'          => $row['delete_rule'],
                    'columns'           => [],
                    'referencedColumns' => [],
                ];
            }

            $groups[$name]['columns'][]           = $row['column_name'];
            $groups[$name]['referencedColumns'][] = $row['referenced_column'];
        }

        $references = [];
        foreach ($groups as $name => $data) {
            $references[$name] = new Reference($name, $data);
        }

        return $references;
    }

    public function listTables(string $schema): array
    {
        // Not the tables of an extension (for example spatial_ref_sys of PostGIS)
        return $this->connection->fetchColumn(
            "SELECT t.table_name
             FROM   information_schema.tables t
             WHERE  t.table_schema = :schema
             AND    UPPER(t.table_type) = 'BASE TABLE'
             AND    NOT EXISTS (
                        SELECT 1
                        FROM   pg_catalog.pg_depend d
                        JOIN   pg_catalog.pg_class c ON c.oid = d.objid
                        JOIN   pg_catalog.pg_namespace n ON n.oid = c.relnamespace
                        WHERE  d.classid = 'pg_catalog.pg_class'::regclass
                        AND    d.deptype = 'e'
                        AND    n.nspname = t.table_schema
                        AND    c.relname = t.table_name
                    )
             ORDER BY t.table_name",
            ['schema' => $schema]
        );
    }

    public function modifyColumn(string $table, string $schema, Column $new, Column $current): void
    {
        $t       = $this->qualifyTable($table, $schema);
        $newName = $this->connection->quoteIdentifier($new->getName());
        $oldName = $this->connection->quoteIdentifier($current->getName());
        $ddlType = $this->dialect->ddlType($new->getType());

        if ($this->dialect->ddlHasSize($new->getType()) && $new->getSize() !== null) {
            $ddlType .= sprintf('(%s', $new->getSize());
            if ($new->getScale() !== null) {
                $ddlType .= sprintf(',%d', $new->getScale());
            }

            $ddlType .= ')';
        }

        $this->connection->execute(
            "ALTER TABLE {$t} ALTER COLUMN {$oldName} TYPE {$ddlType}"
        );

        // The rename first: the changes below use the new name
        if ($new->getName() !== $current->getName()) {
            $this->connection->execute(
                "ALTER TABLE {$t} RENAME COLUMN {$oldName} TO {$newName}"
            );
        }

        if ($new->isNotNull() !== $current->isNotNull()) {
            $constraint = $new->isNotNull() ? 'SET NOT NULL' : 'DROP NOT NULL';
            $this->connection->execute("ALTER TABLE {$t} ALTER COLUMN {$newName} {$constraint}");
        }

        if ($new->hasDefault()) {
            $default = $new->getDefault();
            if ($default === null) {
                $this->connection->execute("ALTER TABLE {$t} ALTER COLUMN {$newName} DROP DEFAULT");
            } elseif ($new->isDefaultExpression()) {
                $this->connection->execute("ALTER TABLE {$t} ALTER COLUMN {$newName} SET DEFAULT " . $default);
            } elseif ($this->isCurrentTimestampDefault($default)) {
                $this->connection->execute(
                    "ALTER TABLE {$t} ALTER COLUMN {$newName} SET DEFAULT "
                    . $this->functionDefaultSql((string) $default)
                );
            } else {
                $this->connection->execute(
                    "ALTER TABLE {$t} ALTER COLUMN {$newName} SET DEFAULT "
                    . $this->connection->quote((string) $default)
                );
            }
        } elseif ($current->hasDefault()) {
            // The file is the truth: no default in the file removes the default
            $this->connection->execute("ALTER TABLE {$t} ALTER COLUMN {$newName} DROP DEFAULT");
        }

        if ($new->getComment() !== $current->getComment()) {
            $this->setColumnComment($table, $schema, $new);
        }
    }

    protected function buildAddColumnSql(string $table, string $schema, Column $column): string
    {
        $t   = $this->qualifyTable($table, $schema);
        $def = $this->buildColumnDefinitionSql($column);

        return "ALTER TABLE {$t} ADD COLUMN {$def}";
    }

    // -------------------------------------------------------------------------
    // DDL overrides — PostgreSQL uses CREATE INDEX instead of ALTER TABLE ADD INDEX
    // -------------------------------------------------------------------------

    protected function buildAddIndexSql(string $table, string $schema, Index $index): string
    {
        $name   = $this->connection->quoteIdentifier($index->getName());
        $t      = $this->qualifyTable($table, $schema);
        $cols   = $this->quoteColumns($index->getColumns());
        $unique = strtolower($index->getType()) === 'unique' ? 'UNIQUE ' : '';

        return "CREATE {$unique}INDEX {$name} ON {$t} ({$cols})";
    }

    protected function buildColumnDefinitionSql(Column $column): string
    {
        $name    = $this->connection->quoteIdentifier($column->getName());
        $type    = $column->getType();
        $ddlType = $this->dialect->ddlType($type);

        if ($this->dialect->ddlHasSize($type) && $column->getSize() !== null) {
            $ddlType .= sprintf('(%s', $column->getSize());
            if ($column->getScale() !== null) {
                $ddlType .= sprintf(',%d', $column->getScale());
            }

            $ddlType .= ')';
        }

        $sql = "{$name} {$ddlType}";

        if ($column->isNotNull()) {
            $sql .= ' NOT NULL';
        }

        if ($column->hasDefault()) {
            $default = $column->getDefault();
            $sql     .= ' DEFAULT ' . match (true) {
                $default === null                          => 'NULL',
                $column->isDefaultExpression()             => $default,
                $this->isCurrentTimestampDefault($default) => $this->functionDefaultSql((string) $default),
                default                                    => $this->connection->quote((string) $default),
            };
        }

        return $sql;
    }

    protected function buildCreateTableSql(string $table, string $schema, array $definition): string
    {
        $t     = $this->qualifyTable($table, $schema);
        $parts = [];

        // A new partition gets the default of a serial key from its partitioned table at the
        // attach, not a sequence of its own (#443)
        $serial = !isset($definition['options'][self::PARTITION_OF]);
        foreach ($definition['columns'] ?? [] as $column) {
            $col = $this->buildColumnDefinitionSql($column);
            if ($serial && $column->isPrimary() && $column->isAutoIncrement()) {
                $col = $this->connection->quoteIdentifier($column->getName()) . ' SERIAL';
            }

            $parts[] = '    ' . $col;
        }

        $hasPrimaryIndex = false;
        foreach ($definition['indexes'] ?? [] as $index) {
            if ($this->isPrimaryIndex($index)) {
                $hasPrimaryIndex = true;
                break;
            }
        }

        if (!$hasPrimaryIndex) {
            $pkCols = [];
            foreach ($definition['columns'] ?? [] as $column) {
                if ($column->isPrimary()) {
                    $pkCols[] = $column->getName();
                }
            }
            if ($pkCols !== []) {
                $parts[] = '    PRIMARY KEY (' . $this->quoteColumns($pkCols) . ')';
            }
        }

        foreach ($definition['indexes'] ?? [] as $index) {
            if ($this->isPrimaryIndex($index)) {
                $cols    = $this->quoteColumns($index->getColumns());
                $parts[] = "    PRIMARY KEY ({$cols})";
            }
        }

        return "CREATE TABLE {$t} (\n" . implode(",\n", $parts) . "\n)"
            . $this->buildTableOptionsSql($definition['options'] ?? []);
    }

    protected function buildDropForeignKeySql(string $table, string $schema, string $name): string
    {
        $t = $this->qualifyTable($table, $schema);
        $n = $this->connection->quoteIdentifier($name);

        return "ALTER TABLE {$t} DROP CONSTRAINT IF EXISTS {$n}";
    }

    // -------------------------------------------------------------------------
    // Driver-specific SQL fragments
    // -------------------------------------------------------------------------

    /**
     * A partitioned table: PARTITION BY and its key (#443). The other options
     * of a partition give no SQL in the CREATE TABLE.
     */
    protected function buildTableOptionsSql(array $options): string
    {
        if (!isset($options[self::PARTITION_BY])) {
            return '';
        }

        return ' PARTITION BY ' . $options[self::PARTITION_BY];
    }

    protected function getAutoIncSql(): string
    {
        return "CASE SUBSTRING(c.column_default FROM 1 FOR 7)"
            . " WHEN 'nextval' THEN 1 ELSE 0 END";
    }

    /**
     * A function call with no quotes, for example gen_random_uuid(). A text
     * has quotes ('foo()'::character varying). CURRENT_TIMESTAMP has its own
     * handling.
     */
    protected function isDefaultExpression(mixed $default): bool
    {
        return is_string($default)
            && preg_match('/^[a-z_][a-z0-9_.]*\(.*\)$/is', $default) === 1
            && !$this->isCurrentTimestampDefault($default);
    }

    protected function mapType(string $infoType, string $extended): string
    {
        return $this->dialect->readType(trim($infoType));
    }

    /** @param Column[] $columns */
    protected function processColumnInformation(string $schema, string $table, array $columns): array
    {
        // pg_class, not pg_statio_all_tables: the view does not list a partitioned table (#443)
        $comments = $this->connection->fetchPairs(
            "SELECT i.column_name, d.description
             FROM pg_catalog.pg_class c
             JOIN pg_catalog.pg_namespace n         ON n.oid        = c.relnamespace
             JOIN pg_catalog.pg_description d       ON d.objoid     = c.oid
             JOIN information_schema.columns i       ON d.objsubid  = i.ordinal_position
                                                    AND i.table_schema = n.nspname
                                                    AND i.table_name   = c.relname
             WHERE i.table_schema = :schema
             AND   i.table_name   = :table",
            ['schema' => $schema, 'table' => $table]
        );

        foreach ($comments as $colName => $comment) {
            if (isset($columns[$colName])) {
                $old        = $columns[$colName];
                $definition = $this->columnToDefinition($old);
                $definition['comment'] = $comment;
                $columns[$colName]     = new Column($colName, $definition);
            }
        }

        return $columns;
    }

    protected function processDefault(mixed $value, string $type): mixed
    {
        // A serial column: the auto increment flag covers nextval('...'::regclass)
        if (is_string($value) && str_starts_with(strtolower($value), 'nextval(')) {
            return null;
        }

        if (is_string($value)) {
            $parts = explode('::', $value);
            if (count($parts) === 2) {
                // A NULL with a cast (NULL::character varying) is no default. The
                // text 'NULL' has quotes.
                if (strtoupper($parts[0]) === 'NULL') {
                    return null;
                }

                $value = trim($parts[0], "'");
            }
        }

        return parent::processDefault($value, $type);
    }

    /**
     * An empty comment removes the comment of the column
     */
    private function columnCommentSql(string $table, string $schema, Column $column): string
    {
        $comment = $column->getComment() !== '' ? $this->connection->quote($column->getComment()) : 'NULL';

        return sprintf(
            'COMMENT ON COLUMN %s.%s IS %s',
            $this->qualifyTable($table, $schema),
            $this->connection->quoteIdentifier($column->getName()),
            $comment
        );
    }

    private function columnToDefinition(Column $col): array
    {
        $def = [
            'type'              => $col->getType(),
            'size'              => $col->getSize(),
            'scale'             => $col->getScale(),
            'notNull'           => $col->isNotNull(),
            'unsigned'          => $col->isUnsigned(),
            'autoIncrement'     => $col->isAutoIncrement(),
            'primary'           => $col->isPrimary(),
            'first'             => $col->isFirst(),
            'after'             => $col->getAfterPosition(),
            'comment'           => $col->getComment(),
            'options'           => $col->getOptions(),
            'defaultExpression' => $col->isDefaultExpression(),
        ];

        if ($col->hasDefault()) {
            $def['default'] = $col->getDefault();
        }

        return $def;
    }

    private function functionDefaultSql(string $default): string
    {
        // PostgreSQL rejects the parenthesized CURRENT_TIMESTAMP() spelling; a
        // precision stays (#339)
        $default = strtoupper($default);
        if ($default === 'NOW()' || preg_match('/^CURRENT_TIMESTAMP\(\d\)$/', $default) === 1) {
            return $default;
        }

        return 'CURRENT_TIMESTAMP';
    }

    private function qualifyTables(array $tables, string $schema): string
    {
        return implode(', ', array_map(fn(string $table) => $this->qualifyTable($table, $schema), $tables));
    }

    private function setColumnComment(string $table, string $schema, Column $column): void
    {
        $this->connection->execute($this->columnCommentSql($table, $schema, $column));
    }
}
