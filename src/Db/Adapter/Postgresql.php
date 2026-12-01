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
use Phalcon\Migrations\Db\Index;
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
    private const DDL_TYPE_MAP = [
        Column::TYPE_BIGINTEGER   => 'BIGINT',
        Column::TYPE_BIT          => 'BIT',
        Column::TYPE_BLOB         => 'BYTEA',
        Column::TYPE_BOOLEAN      => 'BOOLEAN',
        Column::TYPE_CHAR         => 'CHARACTER',
        Column::TYPE_DATE         => 'DATE',
        Column::TYPE_DATETIME     => 'TIMESTAMP',
        Column::TYPE_DECIMAL      => 'NUMERIC',
        Column::TYPE_DOUBLE       => 'DOUBLE PRECISION',
        Column::TYPE_ENUM         => 'VARCHAR',
        Column::TYPE_FLOAT        => 'FLOAT',
        Column::TYPE_INTEGER      => 'INTEGER',
        Column::TYPE_JSON         => 'JSON',
        Column::TYPE_JSONB        => 'JSONB',
        Column::TYPE_LONGBLOB     => 'BYTEA',
        Column::TYPE_LONGTEXT     => 'TEXT',
        Column::TYPE_MEDIUMBLOB   => 'BYTEA',
        Column::TYPE_MEDIUMINTEGER => 'INTEGER',
        Column::TYPE_MEDIUMTEXT   => 'TEXT',
        Column::TYPE_SMALLINTEGER => 'SMALLINT',
        Column::TYPE_TEXT         => 'TEXT',
        Column::TYPE_TIME         => 'TIME',
        Column::TYPE_TIMESTAMP    => 'TIMESTAMP',
        Column::TYPE_TINYBLOB     => 'BYTEA',
        Column::TYPE_TINYINTEGER  => 'SMALLINT',
        Column::TYPE_TINYTEXT     => 'TEXT',
        Column::TYPE_UUID         => 'UUID',
        Column::TYPE_VARCHAR      => 'CHARACTER VARYING',
    ];

    private const NO_SIZE_TYPES = [
        Column::TYPE_BIGINTEGER,
        Column::TYPE_BLOB,
        Column::TYPE_BOOLEAN,
        Column::TYPE_DATE,
        Column::TYPE_DATETIME,
        Column::TYPE_DOUBLE,
        Column::TYPE_FLOAT,
        Column::TYPE_INTEGER,
        Column::TYPE_JSON,
        Column::TYPE_JSONB,
        Column::TYPE_LONGBLOB,
        Column::TYPE_LONGTEXT,
        Column::TYPE_MEDIUMBLOB,
        Column::TYPE_MEDIUMINTEGER,
        Column::TYPE_MEDIUMTEXT,
        Column::TYPE_SMALLINTEGER,
        Column::TYPE_TEXT,
        Column::TYPE_TIME,
        Column::TYPE_TIMESTAMP,
        Column::TYPE_TINYBLOB,
        Column::TYPE_TINYINTEGER,
        Column::TYPE_TINYTEXT,
        Column::TYPE_UUID,
    ];

    private const TYPE_MAP = [
        'bigint'                    => Column::TYPE_BIGINTEGER,
        'bit'                       => Column::TYPE_BIT,
        'boolean'                   => Column::TYPE_BOOLEAN,
        'bytea'                     => Column::TYPE_BLOB,
        'character'                 => Column::TYPE_CHAR,
        'character varying'         => Column::TYPE_VARCHAR,
        'date'                      => Column::TYPE_DATE,
        'double precision'          => Column::TYPE_DOUBLE,
        'float'                     => Column::TYPE_FLOAT,
        'integer'                   => Column::TYPE_INTEGER,
        'json'                      => Column::TYPE_JSON,
        'jsonb'                     => Column::TYPE_JSONB,
        'numeric'                   => Column::TYPE_DECIMAL,
        'real'                      => Column::TYPE_FLOAT,
        'smallint'                  => Column::TYPE_SMALLINTEGER,
        'text'                      => Column::TYPE_TEXT,
        'time'                      => Column::TYPE_TIME,
        'time without time zone'    => Column::TYPE_TIME,
        'timestamp'                 => Column::TYPE_TIMESTAMP,
        'timestamp without time zone' => Column::TYPE_TIMESTAMP,
        'timestamp with time zone'  => Column::TYPE_TIMESTAMP,
        'uuid'                      => Column::TYPE_UUID,
    ];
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
     * The CREATE TABLE has only the primary key and no comments. Create the
     * other indexes and set the column comments after the table.
     */
    public function createTable(string $table, string $schema, array $definition): void
    {
        parent::createTable($table, $schema, $definition);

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

        return $sql;
    }

    public function getTableOptions(string $schema, string $table): array
    {
        return [];
    }

    public function listIndexes(string $schema, string $table): array
    {
        $rows = $this->connection->fetchAll(
            "SELECT
                 i.relname              AS key_name,
                 NOT ix.indisunique     AS non_unique,
                 ix.indisprimary        AS is_primary,
                 a.attname              AS column_name
             FROM pg_class t
             JOIN pg_index ix  ON t.oid = ix.indrelid
             JOIN pg_class i   ON i.oid = ix.indexrelid
             JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = ANY(ix.indkey)
             JOIN pg_namespace n ON n.oid = t.relnamespace
             WHERE t.relkind   = 'r'
             AND   t.relname   = :table
             AND   n.nspname   = :schema
             ORDER BY i.relname, array_position(ix.indkey::int2[], a.attnum)",
            ['schema' => $schema, 'table' => $table]
        );

        $groups = [];
        foreach ($rows as $row) {
            $name = $row['key_name'];
            $groups[$name]['columns'][]   = $row['column_name'];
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

    public function listReferences(string $schema, string $table): array
    {
        $rows = $this->connection->fetchAll(
            // Each column of the foreign key, with the column of the referenced
            // key at the same position (also for a table in another schema)
            "SELECT kcu.constraint_name  AS constraint_name,
                    kcu.column_name      AS column_name,
                    ref.table_schema     AS referenced_schema,
                    ref.table_name       AS referenced_table,
                    ref.column_name      AS referenced_column,
                    rc.update_rule       AS update_rule,
                    rc.delete_rule       AS delete_rule
             FROM information_schema.referential_constraints rc
             JOIN information_schema.key_column_usage kcu
                  ON  kcu.constraint_schema = rc.constraint_schema
                  AND kcu.constraint_name   = rc.constraint_name
             JOIN information_schema.key_column_usage ref
                  ON  ref.constraint_schema = rc.unique_constraint_schema
                  AND ref.constraint_name   = rc.unique_constraint_name
                  AND ref.ordinal_position  = kcu.position_in_unique_constraint
             WHERE kcu.table_schema = :schema
             AND   kcu.table_name   = :table
             ORDER BY kcu.constraint_name, kcu.ordinal_position",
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
        $ddlType = self::DDL_TYPE_MAP[$new->getType()] ?? strtoupper($new->getType());

        if (!in_array($new->getType(), self::NO_SIZE_TYPES, true) && $new->getSize() !== null) {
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
        $ddlType = self::DDL_TYPE_MAP[$type] ?? strtoupper($type);

        if (!in_array($type, self::NO_SIZE_TYPES, true) && $column->getSize() !== null) {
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

        foreach ($definition['columns'] ?? [] as $column) {
            $col = $this->buildColumnDefinitionSql($column);
            if ($column->isPrimary() && $column->isAutoIncrement()) {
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

        foreach ($definition['references'] ?? [] as $ref) {
            $cols  = $this->quoteColumns($ref->getColumns());
            $rt    = $this->qualifyTable($ref->getReferencedTable(), $ref->getReferencedSchema() ?? '');
            $rcols = $this->quoteColumns($ref->getReferencedColumns());
            $cname = $ref->getName() !== ''
                ? 'CONSTRAINT ' . $this->connection->quoteIdentifier($ref->getName()) . ' '
                : '';

            $fk = "    {$cname}FOREIGN KEY ({$cols}) REFERENCES {$rt} ({$rcols})";
            if ($ref->getOnDelete() !== '') {
                $fk .= ' ON DELETE ' . $ref->getOnDelete();
            }
            if ($ref->getOnUpdate() !== '') {
                $fk .= ' ON UPDATE ' . $ref->getOnUpdate();
            }

            $parts[] = $fk;
        }

        return "CREATE TABLE {$t} (\n" . implode(",\n", $parts) . "\n)";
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
        $base = strtolower(trim($infoType));

        return self::TYPE_MAP[$base] ?? Column::TYPE_VARCHAR;
    }

    /** @param Column[] $columns */
    protected function processColumnInformation(string $schema, string $table, array $columns): array
    {
        $comments = $this->connection->fetchPairs(
            "SELECT i.column_name, d.description
             FROM pg_catalog.pg_statio_all_tables s
             JOIN pg_catalog.pg_description d       ON d.objoid     = s.relid
             JOIN information_schema.columns i       ON d.objsubid  = i.ordinal_position
                                                    AND i.table_schema = s.schemaname
                                                    AND i.table_name   = s.relname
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
            'type'          => $col->getType(),
            'size'          => $col->getSize(),
            'scale'         => $col->getScale(),
            'notNull'       => $col->isNotNull(),
            'unsigned'      => $col->isUnsigned(),
            'autoIncrement' => $col->isAutoIncrement(),
            'primary'       => $col->isPrimary(),
            'first'         => $col->isFirst(),
            'after'         => $col->getAfterPosition(),
            'comment'       => $col->getComment(),
            'options'       => $col->getOptions(),
        ];

        if ($col->hasDefault()) {
            $def['default'] = $col->getDefault();
        }

        return $def;
    }

    private function functionDefaultSql(string $default): string
    {
        // PostgreSQL rejects the parenthesized CURRENT_TIMESTAMP() spelling
        return strtoupper($default) === 'NOW()' ? 'NOW()' : 'CURRENT_TIMESTAMP';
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
