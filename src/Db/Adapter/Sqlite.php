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
use Phalcon\Migrations\Db\Dialect\SqliteDialect;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;
use Throwable;

use function array_values;
use function count;
use function implode;
use function in_array;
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
    protected const DIALECT = SqliteDialect::class;

    /**
     * The parts of the list of a CREATE INDEX. The package writes an
     * expression as (text): one pair of parentheses that encloses the whole
     * part goes (#410).
     *
     * @return list<string>
     */
    private static function indexParts(string $sql): array
    {
        [$parts] = self::listParts($sql);
        foreach ($parts as $position => $part) {
            if (str_starts_with($part, '(') && self::listParts($part)[1] === strlen($part) - 1) {
                $parts[$position] = substr($part, 1, -1);
            }
        }

        return $parts;
    }

    /**
     * The parts of the first list in parentheses out of quotes, split at each
     * comma of the list, and the position of the parenthesis that ends the
     * list (the length of the text when the list has no end). A comma or a
     * parenthesis in a text, a quoted name or a function call stays in its
     * part. A comment is a space.
     *
     * @return array{0: list<string>, 1: int}
     */
    private static function listParts(string $sql): array
    {
        $parts  = [];
        $part   = '';
        $depth  = 0;
        $quote  = '';
        $length = strlen($sql);
        for ($position = 0; $position < $length; $position++) {
            $char = $sql[$position];
            if ($quote !== '') {
                // A doubled quote ends the text and starts it again
                $quote = $char === $quote ? '' : $quote;
            } elseif ($char === '[') {
                $quote = ']';
            } elseif ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
            } elseif (preg_match('~--[^\n]*|/\*.*?(?:\*/|\z)~As', $sql, $comment, 0, $position) === 1) {
                // The loop goes on after the last character of the comment
                $position += strlen($comment[0]) - 1;
                $char      = ' ';
            } elseif ($char === '(') {
                $depth++;
                if ($depth === 1) {
                    continue;
                }
            } elseif ($char === ')') {
                $depth--;
                if ($depth === 0) {
                    $parts[] = trim($part);

                    break;
                }
            } elseif ($char === ',' && $depth === 1) {
                $parts[] = trim($part);
                $part    = '';

                continue;
            }

            if ($depth > 0) {
                $part .= $char;
            }
        }

        return [$parts, $position];
    }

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

    /**
     * SQLite cannot drop a column that an index has: drop these indexes first. The morph adds
     * again the indexes of the file. An index on an expression stays (#391, #439). The drops are
     * in one transaction (a savepoint in the transaction of the version): when the drop of the
     * column fails, the indexes come back (#439).
     */
    public function dropColumn(string $table, string $schema, string $column): void
    {
        $this->begin();
        try {
            foreach ($this->listIndexes($schema, $table) as $index) {
                if (
                    !$this->isPrimaryIndex($index)
                    && !$index->hasExpression()
                    && in_array($column, $index->getColumns(), true)
                ) {
                    $this->dropIndex($table, $schema, $index->getName());
                }
            }

            parent::dropColumn($table, $schema, $column);
        } catch (Throwable $error) {
            $this->rollback();

            throw $error;
        }

        $this->commit();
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
            $type     = $this->dialect->readType($baseType);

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

            // A part on an expression has no name: its text is in the SQL of
            // the index, at the same position (#410)
            if (in_array(null, $cols, true)) {
                $parts = self::indexParts($this->getIndexSql($schema ?: 'main', $name));
                foreach ($cols as $position => $col) {
                    $cols[$position] = $col ?? new IndexExpression($parts[$position]);
                }
            }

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

    /**
     * The columns that SQLite cannot drop with ALTER TABLE: a column of the primary key, of a
     * UNIQUE constraint or of a foreign key of the table, and a column that a foreign key refers
     * to (#439)
     *
     * @return string[]
     */
    public function listKeyColumns(string $schema, string $table): array
    {
        $s       = $this->quoteName($schema ?: 'main');
        $t       = $this->quoteName($table);
        $columns = [];
        foreach ($this->listColumns($schema, $table) as $column) {
            if ($column->isPrimary()) {
                $columns[] = $column->getName();
            }
        }

        // listIndexes() does not give the index of a UNIQUE constraint of the CREATE TABLE
        foreach ($this->connection->fetchAll("PRAGMA {$s}.index_list({$t})") as $index) {
            if ($index['origin'] === 'u') {
                $name    = $this->quoteName($index['name']);
                $columns = [...$columns, ...$this->connection->fetchColumn("PRAGMA {$s}.index_info({$name})", [], 2)];
            }
        }

        foreach ($this->listTables($schema) as $other) {
            foreach ($this->listReferences($schema, $other) as $reference) {
                if ($other === $table) {
                    $columns = [...$columns, ...$reference->getColumns()];
                }

                if ($reference->getReferencedTable() === $table) {
                    $columns = [...$columns, ...$reference->getReferencedColumns()];
                }
            }
        }

        return $columns;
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
        $ddlType = $this->dialect->ddlType($type);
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
        return $this->dialect->readType($infoType);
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

    private function getIndexSql(string $schema, string $index): string
    {
        $s = $this->quoteName($schema);

        return (string) $this->connection->fetchValue(
            "SELECT sql FROM {$s}.sqlite_master WHERE type = 'index' AND name = :index",
            ['index' => $index]
        );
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
