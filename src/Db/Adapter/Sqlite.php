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

use function array_values;
use function count;
use function implode;
use function ksort;
use function preg_match;
use function preg_replace;
use function str_contains;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strpos;
use function strtolower;
use function strtoupper;
use function substr;
use function trim;

class Sqlite extends AbstractAdapter
{
    private const DDL_TYPE_MAP = [
        Column::TYPE_BIGINTEGER   => 'INTEGER',
        Column::TYPE_BIT          => 'INTEGER',
        Column::TYPE_BLOB         => 'BLOB',
        Column::TYPE_BOOLEAN      => 'INTEGER',
        Column::TYPE_CHAR         => 'CHARACTER',
        Column::TYPE_DATE         => 'DATE',
        Column::TYPE_DATETIME     => 'DATETIME',
        Column::TYPE_DECIMAL      => 'NUMERIC',
        Column::TYPE_DOUBLE       => 'REAL',
        Column::TYPE_ENUM         => 'TEXT',
        Column::TYPE_FLOAT        => 'REAL',
        Column::TYPE_INTEGER      => 'INTEGER',
        Column::TYPE_JSON         => 'TEXT',
        Column::TYPE_JSONB        => 'TEXT',
        Column::TYPE_LONGBLOB     => 'BLOB',
        Column::TYPE_LONGTEXT     => 'TEXT',
        Column::TYPE_MEDIUMBLOB   => 'BLOB',
        Column::TYPE_MEDIUMINTEGER => 'INTEGER',
        Column::TYPE_MEDIUMTEXT   => 'TEXT',
        Column::TYPE_SMALLINTEGER => 'INTEGER',
        Column::TYPE_TEXT         => 'TEXT',
        Column::TYPE_TIME         => 'TEXT',
        Column::TYPE_TIMESTAMP    => 'DATETIME',
        Column::TYPE_TINYBLOB     => 'BLOB',
        Column::TYPE_TINYINTEGER  => 'INTEGER',
        Column::TYPE_TINYTEXT     => 'TEXT',
        Column::TYPE_VARCHAR      => 'TEXT',
    ];
    private const TYPE_MAP = [
        'bigint'   => Column::TYPE_BIGINTEGER,
        'blob'     => Column::TYPE_BLOB,
        'boolean'  => Column::TYPE_BOOLEAN,
        'char'     => Column::TYPE_CHAR,
        'date'     => Column::TYPE_DATE,
        'datetime' => Column::TYPE_DATETIME,
        'decimal'  => Column::TYPE_DECIMAL,
        'double'   => Column::TYPE_DOUBLE,
        'float'    => Column::TYPE_FLOAT,
        'integer'  => Column::TYPE_INTEGER,
        'int'      => Column::TYPE_INTEGER,
        'longtext' => Column::TYPE_LONGTEXT,
        'numeric'  => Column::TYPE_DECIMAL,
        'real'     => Column::TYPE_FLOAT,
        'smallint' => Column::TYPE_SMALLINTEGER,
        'text'     => Column::TYPE_TEXT,
        'time'     => Column::TYPE_TIME,
        'timestamp' => Column::TYPE_TIMESTAMP,
        'tinyint'  => Column::TYPE_TINYINTEGER,
        'varchar'  => Column::TYPE_VARCHAR,
    ];

    public function addForeignKey(string $table, string $schema, Reference $reference): void
    {
        // SQLite foreign keys are defined at table creation only.
    }

    public function addPrimaryKey(string $table, string $schema, Index $index): void
    {
        // SQLite does not support adding a primary key without recreating the table.
    }

    /**
     * The CREATE TABLE has only the primary key. Create the other indexes
     * after the table.
     */
    public function createTable(string $table, string $schema, array $definition): void
    {
        parent::createTable($table, $schema, $definition);

        foreach ($definition['indexes'] ?? [] as $index) {
            if (!$this->isPrimaryIndex($index)) {
                $this->addIndex($table, $schema, $index);
            }
        }
    }

    public function dropForeignKey(string $table, string $schema, string $name): void
    {
        // SQLite does not support dropping foreign keys without recreating the table.
    }

    public function dropIndex(string $table, string $schema, string $name): void
    {
        $n = $this->connection->quoteIdentifier($name);
        $this->connection->execute("DROP INDEX IF EXISTS {$n}");
    }

    public function dropPrimaryKey(string $table, string $schema): void
    {
        // SQLite does not support dropping a primary key without recreating the table.
    }

    /**
     * SQLite has the foreign keys in the CREATE TABLE (it does not check the
     * referenced table there), and the other indexes as extra statements
     */
    public function getCreateTableSql(string $table, string $schema, array $definition): array
    {
        $sql = [
            'tables'     => [$this->buildCreateTableSql($table, $schema, $definition)],
            'indexes'    => [],
            'references' => [],
        ];
        foreach ($definition['indexes'] ?? [] as $index) {
            if (!$this->isPrimaryIndex($index)) {
                $sql['indexes'][] = $this->buildAddIndexSql($table, $schema, $index);
            }
        }

        return $sql;
    }

    public function getCurrentSchema(): string
    {
        return 'main';
    }

    public function getTableOptions(string $schema, string $table): array
    {
        return [];
    }

    // -------------------------------------------------------------------------
    // Introspection — SQLite uses PRAGMA, not information_schema
    // -------------------------------------------------------------------------

    public function listColumns(string $schema, string $table): array
    {
        $s       = $this->quoteName($schema ?: 'main');
        $t       = $this->quoteName($table);
        $rows    = $this->connection->fetchAll("PRAGMA {$s}.table_info({$t})");
        $createSql = $this->getTableSql($schema ?: 'main', $table);

        // SQLite allows AUTOINCREMENT only on the INTEGER PRIMARY KEY column, so
        // the keyword marks the one primary key column. Text in quotes does not count.
        $autoIncrement = preg_match(
            '/\bAUTOINCREMENT\b/i',
            (string) preg_replace("/'(?:[^']|'')*'/", "''", $createSql)
        ) === 1;
        $primaryCount  = 0;
        foreach ($rows as $row) {
            if ((int) $row['pk'] > 0) {
                $primaryCount++;
            }
        }

        $columns = [];
        $prev    = null;
        foreach ($rows as $i => $row) {
            $rawType  = strtolower(trim((string) $row['type']));
            $size     = null;
            $scale    = null;

            if (str_contains($rawType, '(') && preg_match('#\((\d+)(?:,\s*(\d+))?\)#', $rawType, $m)) {
                $size  = (int) $m[1];
                $scale = isset($m[2]) ? (int) $m[2] : null;
            }

            $pos = strpos($rawType, '(');
            $baseType = $pos !== false ? substr($rawType, 0, $pos) : $rawType;
            $type     = self::TYPE_MAP[$baseType] ?? Column::TYPE_VARCHAR;

            $defaultRaw = $row['dflt_value'];
            $default    = null;
            $hasDefault = false;
            if ($defaultRaw !== null && strtolower($defaultRaw) !== 'null') {
                $default    = $defaultRaw;
                $hasDefault = true;
                // A text in quotes, with a quote in it as two quotes: 'it''s'
                if (strlen($default) >= 2 && str_starts_with($default, "'") && str_ends_with($default, "'")) {
                    $default = str_replace("''", "'", substr($default, 1, -1));
                }
            }

            $definition = [
                'type'          => $type,
                'size'          => $size,
                'scale'         => $scale,
                'notNull'       => (bool) $row['notnull'],
                'unsigned'      => false,
                'autoIncrement' => $autoIncrement && $primaryCount === 1 && (int) $row['pk'] === 1,
                'primary'       => (bool) $row['pk'],
                'first'         => ($i === 0),
                'after'         => $prev,
                'comment'       => '',
            ];

            if ($hasDefault) {
                $definition['default'] = $default;
            }

            $col                   = new Column((string) $row['name'], $definition);
            $columns[$col->getName()] = $col;
            $prev                  = $col->getName();
        }

        return $columns;
    }

    public function listIndexes(string $schema, string $table): array
    {
        $s       = $this->quoteName($schema ?: 'main');
        $t       = $this->quoteName($table);
        $list    = $this->connection->fetchAll("PRAGMA {$s}.index_list({$t})");
        $indexes = [];

        foreach ($list as $idx) {
            $name = $idx['name'];
            if (str_starts_with($name, 'sqlite_autoindex_')) {
                // Internal constraint-backed indexes cannot be dropped or recreated
                continue;
            }

            $unique = (bool) $idx['unique'];
            $cols   = $this->connection->fetchColumn(
                "PRAGMA {$s}.index_info({$this->quoteName($name)})",
                [],
                2
            );

            $type         = $unique ? Index::TYPE_UNIQUE : '';
            $indexes[$name] = new Index($name, $cols, $type);
        }

        // SQLite gives no index for the primary key. A key of more than one
        // column needs the order of the key: the pk value of table_info.
        $primary = [];
        foreach ($this->connection->fetchAll("PRAGMA {$s}.table_info({$t})") as $column) {
            if ((int) $column['pk'] > 0) {
                $primary[(int) $column['pk']] = $column['name'];
            }
        }

        if (count($primary) > 1) {
            ksort($primary);
            $indexes['PRIMARY'] = new Index('PRIMARY', array_values($primary), Index::TYPE_PRIMARY);
        }

        return $indexes;
    }

    public function listReferences(string $schema, string $table): array
    {
        $s    = $this->quoteName($schema ?: 'main');
        $t    = $this->quoteName($table);
        $rows = $this->connection->fetchAll("PRAGMA {$s}.foreign_key_list({$t})");

        $groups = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            if (!isset($groups[$id])) {
                $groups[$id] = [
                    'referencedSchema'  => '',
                    'referencedTable'   => $row['table'],
                    'onUpdate'          => $row['on_update'],
                    'onDelete'          => $row['on_delete'],
                    'columns'           => [],
                    'referencedColumns' => [],
                ];
            }

            $groups[$id]['columns'][]           = $row['from'];
            $groups[$id]['referencedColumns'][] = $row['to'];
        }

        $references = [];
        foreach ($groups as $id => $data) {
            $name              = 'fk_' . $table . '_' . $id;
            $references[$name] = new Reference($name, $data);
        }

        return $references;
    }

    public function listTables(string $schema): array
    {
        $s = $this->quoteName($schema ?: 'main');

        // The sqlite_ tables are internal (for example sqlite_sequence of AUTOINCREMENT)
        return $this->connection->fetchColumn(
            "SELECT name FROM {$s}.sqlite_master
             WHERE type = 'table' AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\'
             ORDER BY name"
        );
    }

    public function modifyColumn(string $table, string $schema, Column $new, Column $current): void
    {
        // SQLite has no ALTER COLUMN — the full table-rebuild approach is outside
        // the scope of this migration library's morph() workflow for SQLite.
        // morphTable() only adds/drops columns at the SQLite level, not modifies.
        // A rename is possible (SQLite 3.25.0 and later).
        if ($new->getName() !== $current->getName()) {
            $this->connection->execute(
                'ALTER TABLE ' . $this->qualifyTable($table, $schema)
                . ' RENAME COLUMN ' . $this->connection->quoteIdentifier($current->getName())
                . ' TO ' . $this->connection->quoteIdentifier($new->getName())
            );
        }
    }

    public function tableExists(string $table, string $schema = ''): bool
    {
        $s = $this->quoteName($schema ?: 'main');

        return (bool) $this->connection->fetchValue(
            "SELECT COUNT(*) FROM {$s}.sqlite_master WHERE type = 'table' AND name = :table",
            ['table' => $table]
        );
    }

    /**
     * SQLite adds a column at the end of the table: it has no FIRST or AFTER.
     * With no size, SQLite takes the words after the type as the type name.
     */
    protected function buildAddColumnSql(string $table, string $schema, Column $column): string
    {
        return 'ALTER TABLE ' . $this->qualifyTable($table, $schema)
            . ' ADD COLUMN ' . $this->buildColumnDefinitionSql($column);
    }

    protected function buildAddIndexSql(string $table, string $schema, Index $index): string
    {
        $name   = $this->connection->quoteIdentifier($index->getName());
        $t      = $this->qualifyTable($table, $schema);
        $cols   = $this->quoteColumns($index->getColumns());
        $unique = strtolower($index->getType()) === 'unique' ? 'UNIQUE ' : '';

        return "CREATE {$unique}INDEX IF NOT EXISTS {$name} ON {$t} ({$cols})";
    }

    protected function buildColumnDefinitionSql(Column $column): string
    {
        $name    = $this->connection->quoteIdentifier($column->getName());
        $type    = $column->getType();
        $ddlType = self::DDL_TYPE_MAP[$type] ?? strtoupper($type);
        $sql     = "{$name} {$ddlType}";

        if ($column->isPrimary() && $column->isAutoIncrement()) {
            return "{$name} INTEGER PRIMARY KEY AUTOINCREMENT";
        }

        if ($column->isNotNull()) {
            $sql .= ' NOT NULL';
        }

        if ($column->hasDefault()) {
            $default = $column->getDefault();
            if ($default === null) {
                $sql .= ' DEFAULT NULL';
            } elseif ($this->isCurrentTimestampDefault($default)) {
                // SQLite only accepts the bare keyword form of the function default
                $sql .= ' DEFAULT CURRENT_TIMESTAMP';
            } else {
                $sql .= ' DEFAULT ' . $this->connection->quote((string) $default);
            }
        }

        return $sql;
    }

    protected function buildCreateTableSql(string $table, string $schema, array $definition): string
    {
        $t     = $this->qualifyTable($table, $schema);
        $parts = [];

        $hasColumnPk = false;
        foreach ($definition['columns'] ?? [] as $column) {
            $parts[] = '    ' . $this->buildColumnDefinitionSql($column);
            if ($column->isPrimary() && $column->isAutoIncrement()) {
                // Rendered as INTEGER PRIMARY KEY AUTOINCREMENT by buildColumnDefinitionSql()
                $hasColumnPk = true;
            }
        }

        if (!$hasColumnPk) {
            $primaryColumns = [];
            foreach ($definition['indexes'] ?? [] as $index) {
                if ($this->isPrimaryIndex($index)) {
                    $primaryColumns = $index->getColumns();
                    break;
                }
            }

            // No primary index: the primary key comes from the columns
            if ($primaryColumns === []) {
                foreach ($definition['columns'] ?? [] as $column) {
                    if ($column->isPrimary()) {
                        $primaryColumns[] = $column->getName();
                    }
                }
            }

            if ($primaryColumns !== []) {
                $parts[] = '    PRIMARY KEY (' . $this->quoteColumns($primaryColumns) . ')';
            }
        }

        // SQLite can create a foreign key only with the table
        foreach ($definition['references'] ?? [] as $reference) {
            $parts[] = '    ' . $this->buildForeignKeyClause($reference);
        }

        return "CREATE TABLE {$t} (\n" . implode(",\n", $parts) . "\n)";
    }

    // -------------------------------------------------------------------------

    protected function mapType(string $infoType, string $extended): string
    {
        return self::TYPE_MAP[strtolower($infoType)] ?? Column::TYPE_VARCHAR;
    }

    /**
     * Runs $callback with the foreign key checks off, then puts back the value
     * of before
     */
    protected function withoutForeignKeyChecks(callable $callback): void
    {
        $checks = (int) ($this->fetchOne('PRAGMA foreign_keys')['foreign_keys'] ?? 0);
        $this->connection->execute('PRAGMA foreign_keys = OFF');
        try {
            $callback();
        } finally {
            $this->connection->execute('PRAGMA foreign_keys = ' . ($checks === 1 ? 'ON' : 'OFF'));
        }
    }

    /**
     * The referenced table is in the same database: SQLite has no schema in
     * the REFERENCES part.
     */
    private function buildForeignKeyClause(Reference $reference): string
    {
        $sql = '';
        if ($reference->getName() !== '') {
            $sql = 'CONSTRAINT ' . $this->quoteName($reference->getName()) . ' ';
        }

        $sql .= 'FOREIGN KEY (' . $this->quoteColumns($reference->getColumns()) . ')'
            . ' REFERENCES ' . $this->quoteName($reference->getReferencedTable())
            . ' (' . $this->quoteColumns($reference->getReferencedColumns()) . ')';

        if ($reference->getOnDelete() !== '') {
            $sql .= ' ON DELETE ' . $reference->getOnDelete();
        }

        if ($reference->getOnUpdate() !== '') {
            $sql .= ' ON UPDATE ' . $reference->getOnUpdate();
        }

        return $sql;
    }

    private function getTableSql(string $schema, string $table): string
    {
        $s = $this->quoteName($schema);

        return (string) $this->connection->fetchValue(
            "SELECT sql FROM {$s}.sqlite_master WHERE type = 'table' AND name = :table",
            ['table' => $table]
        );
    }

    private function quoteName(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }
}
