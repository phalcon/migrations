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
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Indexes;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\IndexColumnNotInTable;
use Throwable;

use function array_column;
use function array_count_values;
use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function implode;
use function in_array;
use function is_string;
use function ksort;
use function preg_match;
use function preg_replace;
use function preg_replace_callback;
use function str_contains;
use function str_repeat;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strpos;
use function strtolower;
use function substr;
use function trim;

class Sqlite extends AbstractAdapter
{
    /**
     * The word COLLATE in a SQL with no quoted text (#794)
     */
    private const COLLATE = '/(?<![\w$\x80-\xFF])COLLATE(?![\w$\x80-\xFF])/i';

    /**
     * A default that is one literal, but not a text in quotes: a number, or a name that SQLite
     * takes as a text. A name can have $ and the bytes of a non-ASCII character. TRUE, FALSE,
     * CURRENT_DATE and CURRENT_TIME are not texts (#511).
     */
    private const LITERAL_DEFAULT = '/^(?:[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?'
        . '|(?!(?:true|false|current_date|current_time)$)[a-z_\x80-\xFF][\w$\x80-\xFF]*)$/i';

    /**
     * The expression of a generated column in its part of the CREATE TABLE: the text in the
     * parentheses after AS. A text in quotes can have AS in it. The part has no comment:
     * listParts() makes each comment one space (#542). A type name such as "x$as(5)" before the
     * parentheses is not AS.
     */
    private static function generatedExpression(string $definition): ?string
    {
        $plain = self::withoutQuotedText($definition);
        if (preg_match('/(?<![\w$\x80-\xFF])AS\s*\(/i', $plain, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $start = $match[0][1] + strlen($match[0][0]) - 1;
        $end   = self::listParts(substr($definition, $start))[1];

        return trim(substr($definition, $start + 1, $end - 1));
    }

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
     * The condition of the CREATE INDEX of a partial index: the text after the WHERE that comes after the
     * list of the parts (#747)
     */
    private static function indexWhere(string $sql): string
    {
        // The possessive form does not go back, so a long gap does not stop the pattern
        return (string) preg_replace(
            '~\A\)(?:\s++|--[^\n]*+|/\*.*?\*/)*+WHERE~is',
            '',
            substr($sql, self::listParts($sql)[1])
        );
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

    /**
     * The SQL with spaces in place of each text and each name in quotes, so each other word is a word of the
     * SQL and keeps its position. The possessive pattern does not fail on a long text.
     */
    private static function withoutQuotedText(string $sql): string
    {
        return (string) preg_replace_callback(
            '~\'(?:[^\']++|\'\')*+\'|"(?:[^"]++|"")*+"|`(?:[^`]++|``)*+`|\[[^\]]*+\]~',
            static fn (array $match): string => str_repeat(' ', strlen($match[0])),
            $sql
        );
    }

    public function addForeignKey(string $table, string $schema, Reference $reference): void
    {
        // SQLite foreign keys are defined at table creation only.
    }

    /**
     * SQLite takes a name in double quotes that is not a column as a text, and makes the index with
     * no error (#605). A table that does not exist has no columns: SQLite gives the error. With no
     * schema, a temporary table comes first, as in the CREATE INDEX. A prefix length stops first,
     * before each statement (#624).
     */
    public function addIndex(string $table, string $schema, Index $index): void
    {
        $sql = $this->buildAddIndexSql($table, $schema, $index);
        $this->checkIndexColumns($table, $index, array_column($this->columnRows($schema, $table), 'name'));

        $this->connection->execute($sql);
    }

    public function addPrimaryKey(string $table, string $schema, Index $index): void
    {
        // SQLite does not support adding a primary key without recreating the table.
    }

    /**
     * The check of addIndex() for each index of a new table, before the first statement (#669)
     */
    public function createTable(string $table, string $schema, array $definition): void
    {
        $columns = [];
        foreach ($definition['columns'] ?? [] as $column) {
            $columns[] = $column->getName();
        }

        foreach ($definition['indexes'] ?? [] as $index) {
            $this->checkIndexColumns($table, $index, $columns);
        }

        parent::createTable($table, $schema, $definition);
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
            $s = $this->connection->quoteIdentifier($this->schemaName($schema));
            foreach ($this->listIndexes($schema, $table) as $index) {
                // An expression has no name here, but a column with a COLLATE has its name (#794)
                $columns = $this->connection->fetchColumn(
                    "PRAGMA {$s}.index_info({$this->connection->quoteIdentifier($index->getName())})",
                    [],
                    2
                );
                if (!$index->isPrimary() && !in_array(null, $columns, true) && in_array($column, $columns, true)) {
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
        $this->connection->execute('DROP INDEX IF EXISTS ' . $this->qualifyTable($name, $schema));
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
        foreach ($this->secondaryIndexes($definition) as $index) {
            $sql['indexes'][] = $this->buildAddIndexSql($table, $schema, $index);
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

    public function listColumns(string $schema, string $table): array
    {
        // A hidden column of a virtual table stays out, as with table_info (#542)
        $rows      = array_values(array_filter(
            $this->columnRows($this->schemaName($schema), $table),
            static fn (array $row): bool => (int) ($row['hidden'] ?? 0) !== 1
        ));
        $createSql = $this->getTableSql($this->schemaName($schema), $table);
        // The part of a column in the CREATE TABLE is at the place of its cid: ADD COLUMN puts
        // the column before the table constraints (#542)
        $parts     = self::listParts($createSql)[0];

        // SQLite allows AUTOINCREMENT only on the INTEGER PRIMARY KEY column, so
        // the keyword marks the one primary key column. A text, a name in quotes and a comment
        // do not count (#586). The pattern is possessive: else it fails on a long text (#579) or
        // a long comment (#586)
        $autoIncrement = preg_match(
            '/(?<![\w$\x80-\xFF])AUTOINCREMENT(?![\w$\x80-\xFF])/i',
            (string) preg_replace(
                '~\'(?:[^\']++|\'\')*+\'|"(?:[^"]++|"")*+"|`(?:[^`]++|``)*+`|\[[^\]]*+\]'
                . '|--[^\n]*+|/\*(?:(?!\*/).)*+(?:\*/)?+~s',
                ' ',
                $createSql
            )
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
            $expression = false;
            $isText     = false;
            if ($defaultRaw !== null && strtolower($defaultRaw) !== 'null') {
                $default    = $defaultRaw;
                $hasDefault = true;
                if (preg_match('/^([\'"`])((?:(?!\1).|\1\1)*+)\1$/s', $default, $text) === 1) {
                    // A text in quotes, with a quote in it as two quotes: 'it''s'. SQLite also
                    // takes a name in "" or `` as a text (#511). The pattern is possessive: else
                    // it fails on a long text (#585).
                    $default = str_replace($text[1] . $text[1], $text[1], $text[2]);
                    $isText  = true;
                } elseif (preg_match('/^\[([^\]]*)\]$/', $default, $text) === 1) {
                    // A name in [] is a text too (#511)
                    $default = $text[1];
                    $isText  = true;
                } else {
                    // dflt_value has no parentheses: a default that is not one literal is an expression (#511)
                    $expression = preg_match(self::LITERAL_DEFAULT, $default) !== 1;
                }

                if ($isText && $this->isCurrentTimestampDefault($default)) {
                    // A text in quotes or in [] with the name of the time function keeps the quotes:
                    // with no flag, the default is the function (#526)
                    $default    = "'" . $default . "'";
                    $expression = true;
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
                $definition['default']           = $default;
                $definition['defaultExpression'] = $expression;
            }

            // A generated column: hidden 2 is VIRTUAL, 3 is STORED (#542)
            $hidden = (int) ($row['hidden'] ?? 0);
            if ($hidden > 1) {
                $definition['generated'] = self::generatedExpression($parts[(int) $row['cid']] ?? '');
                $definition['stored']    = $hidden === 3;
            }

            $col                = new Column((string) $row['name'], $definition);
            $columns[$col->getName()] = $col;
            $prev                  = $col->getName();
        }

        return $columns;
    }

    public function listIndexes(string $schema, string $table): array
    {
        $s       = $this->connection->quoteIdentifier($this->schemaName($schema));
        $t       = $this->connection->quoteIdentifier($table);
        $list    = $this->connection->fetchAll("PRAGMA {$s}.index_list({$t})");
        $indexes = [];

        foreach ($list as $idx) {
            $name = $idx['name'];
            if (str_starts_with($name, 'sqlite_autoindex_')) {
                // Internal constraint-backed indexes cannot be dropped or recreated
                continue;
            }

            $unique = (bool) $idx['unique'];
            $sql    = $this->getIndexSql($this->schemaName($schema), $name);
            $parts  = self::indexParts($sql);
            $rows   = $this->connection->fetchAll(
                "PRAGMA {$s}.index_xinfo({$this->connection->quoteIdentifier($name)})"
            );

            // The rows with the key 0 are the columns that SQLite adds to each index
            $names      = array_column(array_filter($rows, static fn (array $row): bool => (bool) $row['key']), 'name');
            $cols       = [];
            $collations = [];
            foreach ($names as $position => $col) {
                // A part on an expression has no name: its text is in the SQL of
                // the index, at the same position (#410)
                if ($col === null) {
                    $cols[] = new IndexExpression($parts[$position]);

                    continue;
                }

                // The PRAGMA also gives the collation of the column: only the SQL tells
                // if the index has one (#794)
                $collation = (string) $rows[$position]['coll'];
                if (preg_match(self::COLLATE, self::withoutQuotedText($parts[$position])) !== 1) {
                    $cols[] = $col;
                } elseif (count(array_keys($names, $col, true)) > 1) {
                    // A list by column name cannot have the collation of a column that the
                    // index has two times
                    $cols[] = new IndexExpression(
                        $this->connection->quoteIdentifier($col) . ' COLLATE ' . $collation
                    );
                } else {
                    $cols[]           = $col;
                    $collations[$col] = $collation;
                }
            }

            // The text of the condition is only in the SQL of the index (#747)
            $where = $idx['partial'] ? self::indexWhere($sql) : '';

            $type           = $unique ? Index::TYPE_UNIQUE : '';
            $indexes[$name] = new Index($name, $cols, $type, where: $where, collations: $collations);
        }

        // SQLite gives no index for the primary key. A key of more than one
        // column needs the order of the key.
        $primary = $this->primaryKeyColumns($schema, $table);
        if (count($primary) > 1) {
            $indexes['PRIMARY'] = new Index('PRIMARY', $primary, Index::TYPE_PRIMARY);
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
        $s       = $this->connection->quoteIdentifier($this->schemaName($schema));
        $t       = $this->connection->quoteIdentifier($table);
        $columns = Columns::fromIterable($this->listColumns($schema, $table))->primaryNames();

        // listIndexes() does not give the index of a UNIQUE constraint of the CREATE TABLE
        foreach ($this->connection->fetchAll("PRAGMA {$s}.index_list({$t})") as $index) {
            if ($index['origin'] === 'u') {
                $name    = $this->connection->quoteIdentifier($index['name']);
                $columns = [...$columns, ...$this->connection->fetchColumn("PRAGMA {$s}.index_info({$name})", [], 2)];
            }
        }

        foreach ($this->listTables($schema) as $other) {
            foreach ($this->listReferences($schema, $other) as $reference) {
                if ($this->dialect->isSameTableName($this, $other, $table)) {
                    $columns = [...$columns, ...$reference->getColumns()];
                }

                if ($this->dialect->isSameTableName($this, $reference->getReferencedTable(), $table)) {
                    $columns = [...$columns, ...$reference->getReferencedColumns()];
                }
            }
        }

        return $columns;
    }

    public function listReferences(string $schema, string $table): array
    {
        $s    = $this->connection->quoteIdentifier($this->schemaName($schema));
        $t    = $this->connection->quoteIdentifier($table);
        $rows = $this->connection->fetchAll("PRAGMA {$s}.foreign_key_list({$t})");

        $counts = array_count_values(array_column($rows, 'id'));

        // SQLite gives a number and no name: the name comes from the number
        $columns = [];
        foreach ($rows as $row) {
            // With no referenced column, SQLite gives NULL: the foreign key refers to the primary
            // key. The NULL stays when the key does not have the same number of columns (#689).
            if ($row['to'] === null) {
                $primary   = $this->primaryKeyColumns($schema, $row['table']);
                $row['to'] = count($primary) === $counts[$row['id']] ? $primary[$row['seq']] : null;
            }

            $columns[] = [
                'name'             => 'fk_' . $table . '_' . (int) $row['id'],
                'column'           => $row['from'],
                'referencedSchema' => '',
                'referencedTable'  => $row['table'],
                'referencedColumn' => $row['to'],
                'onUpdate'         => $row['on_update'],
                'onDelete'         => $row['on_delete'],
            ];
        }

        return $this->referencesFromColumns($columns);
    }

    public function listTables(string $schema): array
    {
        $s = $this->connection->quoteIdentifier($this->schemaName($schema));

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

    /**
     * SQLite finds a table in each letter case of an ASCII letter, also in a DROP TABLE (#681)
     */
    public function tableExists(string $table, string $schema = ''): bool
    {
        $s = $this->connection->quoteIdentifier($this->schemaName($schema));

        return (bool) $this->connection->fetchValue(
            "SELECT COUNT(*) FROM {$s}.sqlite_master WHERE type = 'table' AND name = :table COLLATE NOCASE",
            ['table' => $table]
        );
    }

    /**
     * SQLite takes the schema before the name of the index, and looks for the table there (#685)
     */
    protected function buildAddIndexSql(string $table, string $schema, Index $index): string
    {
        return $this->buildCreateIndexSql(
            'IF NOT EXISTS ' . $this->qualifyTable($index->getName(), $schema),
            $this->connection->quoteIdentifier($table),
            $index
        );
    }

    /**
     * The definition has no FIRST or AFTER: SQLite adds a column at the end of the table. With no
     * size, SQLite takes the words after the type as the type name (#284).
     */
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

        // A generated column has no default (#542). A line comment at the end of the expression
        // must not hide the ")" (#511).
        $generated = $column->getGenerated();
        if ($generated !== null) {
            return $sql . ' GENERATED ALWAYS AS (' . $generated . (str_contains($generated, '--') ? "\n)" : ')')
                . ($column->isStored() ? ' STORED' : ' VIRTUAL');
        }

        if ($column->hasDefault()) {
            $default = $column->getDefault();
            if ($default === null) {
                $sql .= ' DEFAULT NULL';
            } elseif ($this->isCurrentTimestampDefault($default)) {
                // SQLite only accepts the bare keyword form of the function default
                $sql .= ' DEFAULT CURRENT_TIMESTAMP';
            } elseif ($column->isDefaultExpression()) {
                // An expression default is in parentheses. A line comment at its end must not hide the ")" (#511).
                $sql .= ' DEFAULT (' . $default . (str_contains((string) $default, '--') ? "\n)" : ')');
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

        $primary = Indexes::fromIterable($definition['indexes'] ?? [])->primary();
        if ($primary !== null) {
            $this->buildIndexOptionsSql($primary);
        }

        if (!$hasColumnPk) {
            $primaryColumns = $primary?->getColumns() ?? [];

            // No primary index: the primary key comes from the columns
            if ($primaryColumns === []) {
                $primaryColumns = Columns::fromIterable($definition['columns'] ?? [])->primaryNames();
            }

            if ($primaryColumns !== []) {
                $parts[] = '    PRIMARY KEY ('
                    . $this->quoteColumns($primaryColumns, $primary === null ? [] : $this->prefixLengths($primary))
                    . ')';
            }
        }

        // SQLite can create a foreign key only with the table. The referenced table is in the
        // same database: SQLite has no schema in the REFERENCES part.
        foreach ($definition['references'] ?? [] as $reference) {
            $referencedTable = $this->connection->quoteIdentifier($reference->getReferencedTable());
            $parts[]         = '    ' . $this->buildForeignKeySql($reference, $referencedTable);
        }

        return "CREATE TABLE {$t} (\n" . implode(",\n", $parts) . "\n)";
    }

    protected function mapType(string $infoType, string $extended): string
    {
        return $this->dialect->readType($infoType);
    }

    /**
     * Stop when the index has a column that the table does not have (#605). A table with no columns
     * has no check: SQLite gives the error.
     *
     * @param string[] $columns The names of the columns of the table
     */
    private function checkIndexColumns(string $table, Index $index, array $columns): void
    {
        $names = array_map($this->dialect->normalColumnName(...), $columns);
        foreach ($index->getColumns() as $part) {
            if (
                $names !== []
                && is_string($part)
                && !in_array($this->dialect->normalColumnName($part), $names, true)
            ) {
                throw new IndexColumnNotInTable($table, $index->getName(), $part);
            }
        }
    }

    /**
     * The rows of the columns of the table. table_xinfo also gives a generated column (#542).
     * SQLite before 3.26.0 does not know table_xinfo and gives no rows: table_info has no hidden
     * value, and no generated column before 3.31.0. With no schema, SQLite looks in temp first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function columnRows(string $schema, string $table): array
    {
        $s = $schema === '' ? '' : $this->connection->quoteIdentifier($schema) . '.';
        $t = $this->connection->quoteIdentifier($table);

        return $this->connection->fetchAll("PRAGMA {$s}table_xinfo({$t})")
            ?: $this->connection->fetchAll("PRAGMA {$s}table_info({$t})");
    }

    private function getIndexSql(string $schema, string $index): string
    {
        $s = $this->connection->quoteIdentifier($schema);

        return (string) $this->connection->fetchValue(
            "SELECT sql FROM {$s}.sqlite_master WHERE type = 'index' AND name = :index",
            ['index' => $index]
        );
    }

    /**
     * SQLite finds a table by its name in each case, as the PRAGMA does (#542)
     */
    private function getTableSql(string $schema, string $table): string
    {
        $s = $this->connection->quoteIdentifier($schema);

        return (string) $this->connection->fetchValue(
            "SELECT sql FROM {$s}.sqlite_master WHERE type = 'table' AND name = :table COLLATE NOCASE",
            ['table' => $table]
        );
    }

    /**
     * The columns of the primary key in the order of the key: the pk value of table_info
     *
     * @return list<string>
     */
    private function primaryKeyColumns(string $schema, string $table): array
    {
        $s       = $this->connection->quoteIdentifier($this->schemaName($schema));
        $t       = $this->connection->quoteIdentifier($table);
        $columns = array_column($this->connection->fetchAll("PRAGMA {$s}.table_info({$t})"), 'name', 'pk');

        // The value is 0 for a column that is not in the key
        unset($columns[0]);
        ksort($columns);

        return array_values($columns);
    }

    /**
     * The schema of the database file: "main" when the caller gives none
     */
    private function schemaName(string $schema): string
    {
        return $schema ?: 'main';
    }
}
