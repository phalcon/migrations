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
use Phalcon\Migrations\Db\Dialect\MysqlDialect;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Exception\GeneratedColumnChangeNotSupported;

use function array_column;
use function array_filter;
use function array_intersect;
use function array_map;
use function bin2hex;
use function explode;
use function implode;
use function in_array;
use function is_string;
use function mb_check_encoding;
use function mb_convert_encoding;
use function preg_match;
use function str_contains;
use function str_ends_with;
use function str_getcsv;
use function str_replace;
use function strlen;
use function strpos;
use function strtolower;
use function strtoupper;
use function strtr;
use function substr;
use function trim;

class Mysql extends AbstractAdapter
{
    protected const AUTO_INC_SQL = "IF(LOCATE('auto_increment', c.extra) > 0, 1, 0)";

    protected const COMMENT_SQL = 'c.column_comment';

    protected const CURRENT_SCHEMA_SQL = 'SELECT DATABASE()';

    /**
     * MySQL 8 marks an expression default with DEFAULT_GENERATED (#402)
     */
    protected const DEFAULT_IS_EXPRESSION = "LOCATE('DEFAULT_GENERATED', c.extra) > 0";

    /**
     * MariaDB shows no default as the text NULL. MySQL shows the text default 'NULL' and the
     * expression NULL in this form: the expression is the same as no default (#671).
     */
    protected const DEFAULT_SQL = "IF(c.column_default = 'NULL'"
        . " AND (VERSION() LIKE '%MariaDB%' OR " . self::DEFAULT_IS_EXPRESSION . '), NULL, c.column_default)';

    protected const EXTENDED_SQL = 'c.column_type';

    /**
     * A plain column has an empty text (MySQL) or NULL (MariaDB), also a column with an
     * expression default (#525)
     */
    protected const GENERATED_SQL = "NULLIF(c.generation_expression, '')";

    /**
     * The first word after "on update ": INVISIBLE or NOT SECONDARY can follow it (#510). MariaDB
     * puts a comma after it (#524).
     */
    protected const ON_UPDATE_SQL = "IF(LOCATE('on update ', LOWER(c.extra)) > 0,"
        . " SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING(c.extra, LOCATE('on update ', LOWER(c.extra)) + 10), ' ', 1),"
        . " ',', 1), NULL)";

    protected const PREFIX_LENGTHS = true;

    /**
     * The extra of a generated column is VIRTUAL GENERATED or STORED GENERATED, also with
     * INVISIBLE after it (#525)
     */
    protected const STORED_SQL = "LOCATE('STORED GENERATED', c.extra) > 0";

    protected const UNSIGNED_SQL = "CASE
            WHEN POSITION('int' IN c.data_type) > 0
                 AND POSITION('unsigned' IN c.column_type) > 0 THEN 1
            WHEN POSITION('int' IN c.data_type) > 0
                 AND POSITION('unsigned' IN c.column_type) = 0 THEN 0
            ELSE NULL
        END";

    /**
     * One bit literal, as MySQL shows the default of a BIT column, for example b'101' (#577), or
     * one number of 0 or more in decimal digits, for example 5 (#603)
     */
    private const BIT_DEFAULT = "/\\A(?:b'[01]+'|\\d+)\\z/i";

    /**
     * The first literal default of a column line of SHOW CREATE TABLE: a hex literal, or a text in
     * quotes in the form of a MariaDB literal (#626)
     */
    private const CREATE_TABLE_DEFAULT = "/ DEFAULT (0x[0-9A-Fa-f]+|'(?:[^'\\\\]|''|\\\\.)*+')/";

    /**
     * One hex literal, as MySQL shows the default of a BINARY or VARBINARY column, for example
     * 0x7879 for 'xy' (#582)
     */
    private const HEX_DEFAULT = '/\A0x[0-9a-f]+\z/i';

    /**
     * A MariaDB literal: one text in quotes, with '' for a quote and a backslash before a
     * backslash, a new line, a carriage return or a NUL (#549). The literal of a TEXT or BLOB
     * column has \' for a quote and \Z for the byte 0x1A. The possessive form does not go back
     * into a part, so a text of 8191 bytes or more does not stop the pattern (#588). The MySQL
     * read of SHOW CREATE TABLE also uses this pattern (#626).
     */
    private const MARIADB_LITERAL = "/^'((?:[^'\\\\]++|''|\\\\.)*+)'\\z/";

    private const NUMBER_DEFAULT = '/^-?\d+(?:\.\d+)?(?:e[-+]?\d+)?\z/i';

    /**
     * Null until the first call of checkConstraintsHaveLevel()
     */
    private ?bool $checkLevel = null;

    /**
     * The session reads the live statistics of information_schema.tables
     */
    private bool $liveStatistics = false;

    /**
     * Null until the first call of isMariadb()
     */
    private ?bool $mariadb = null;

    /**
     * Null until the first read of the indexes
     */
    private ?bool $statisticsExpression = null;

    /**
     * MySQL and MariaDB have no ALTER TABLE for a change to or from a VIRTUAL column (MySQL error
     * 3106, MariaDB error 1907): stop before the statement (#525). The morph calls the check before
     * its first change of the table (#691).
     *
     * @throws GeneratedColumnChangeNotSupported
     */
    public function checkGeneratedChange(string $table, Column $new, Column $current): void
    {
        if ($this->isVirtual($new) !== $this->isVirtual($current)) {
            throw new GeneratedColumnChangeNotSupported(
                $current->getName(),
                $table,
                $this->isMariadb() ? 'MariaDB' : 'MySQL',
                'to or from a VIRTUAL column'
            );
        }
    }

    public function dropForeignKey(string $table, string $schema, string $name): void
    {
        $t = $this->qualifyTable($table, $schema);
        $n = $this->connection->quoteIdentifier($name);
        $this->connection->execute("ALTER TABLE {$t} DROP FOREIGN KEY {$n}");
    }

    public function dropIndex(string $table, string $schema, string $name): void
    {
        $t = $this->qualifyTable($table, $schema);
        $n = $this->connection->quoteIdentifier($name);
        $this->connection->execute("ALTER TABLE {$t} DROP INDEX {$n}");
    }

    public function dropPrimaryKey(string $table, string $schema): void
    {
        $t = $this->qualifyTable($table, $schema);
        $this->connection->execute("ALTER TABLE {$t} DROP PRIMARY KEY");
    }

    public function getTableOptions(string $schema, string $table): array
    {
        $this->useLiveStatistics();

        $options = $this->connection->fetchOne(
            "SELECT engine           AS engine,
                    table_collation  AS table_collation,
                    auto_increment   AS auto_increment,
                    create_options   AS create_options
             FROM   information_schema.tables
             WHERE  table_schema = :schema
             AND    table_name   = :table",
            ['schema' => $schema, 'table' => $table]
        );

        // The ROW_FORMAT only when the table sets it. The row_format column
        // also gives the default of the server.
        $createOptions = (string) ($options['create_options'] ?? '');
        unset($options['create_options']);
        if (preg_match('/\brow_format=(\w+)/i', $createOptions, $matches) === 1) {
            $options['row_format'] = strtoupper($matches[1]);
        }

        return $options;
    }

    /**
     * The server is MariaDB: its information_schema has the plain text of an expression (#525),
     * and a JSON column is a LONGTEXT column with a check (#602)
     */
    public function isMariadb(): bool
    {
        if ($this->mariadb === null) {
            $version       = $this->fetchOne('SELECT VERSION() AS version')['version'] ?? null;
            $this->mariadb = is_string($version) && str_contains($version, 'MariaDB');
        }

        return $this->mariadb;
    }

    /**
     * The table is a MariaDB system-versioned table (WITH SYSTEM VERSIONING). MySQL has no such
     * table (#587)
     */
    public function isSystemVersioned(string $schema, string $table): bool
    {
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS c
             FROM   information_schema.tables
             WHERE  table_schema = :schema
             AND    table_name   = :table
             AND    UPPER(table_type) = 'SYSTEM VERSIONED'",
            ['schema' => $schema, 'table' => $table]
        );

        return (int) $row['c'] > 0;
    }

    public function listIndexes(string $schema, string $table): array
    {
        // A part on an expression has no column name. EXPRESSION has its
        // text, with a backslash before each quote and each backslash: the
        // read removes them, so that the server accepts the text again (#410).
        // SUB_PART is the prefix length of a column part, else NULL (#624).
        $expression = $this->statisticsHaveExpression() ? 'EXPRESSION' : 'NULL';
        $rows       = $this->connection->fetchAll(
            "SELECT INDEX_NAME    AS key_name,
                    COLUMN_NAME   AS column_name,
                    {$expression} AS expression,
                    SUB_PART      AS sub_part,
                    NON_UNIQUE    AS non_unique
             FROM   information_schema.STATISTICS
             WHERE  TABLE_SCHEMA = :schema
             AND    TABLE_NAME   = :table
             ORDER BY INDEX_NAME, SEQ_IN_INDEX",
            ['schema' => $schema, 'table' => $table]
        );

        $parts = [];
        foreach ($rows as $row) {
            $parts[] = [
                'name'    => $row['key_name'],
                'part'    => $row['column_name']
                    ?? new IndexExpression(strtr((string) $row['expression'], ['\\\\' => '\\', "\\'" => "'"])),
                'length'  => $row['sub_part'] === null ? null : (int) $row['sub_part'],
                'primary' => $row['key_name'] === 'PRIMARY',
                'unique'  => !$row['non_unique'],
            ];
        }

        return $this->indexesFromParts($parts);
    }

    public function listReferences(string $schema, string $table): array
    {
        $rows = $this->connection->fetchAll(
            "SELECT kcu.CONSTRAINT_NAME    AS constraint_name,
                    kcu.COLUMN_NAME        AS column_name,
                    kcu.REFERENCED_TABLE_SCHEMA AS referenced_table_schema,
                    kcu.REFERENCED_TABLE_NAME   AS referenced_table_name,
                    kcu.REFERENCED_COLUMN_NAME  AS referenced_column_name,
                    rc.UPDATE_RULE         AS update_rule,
                    rc.DELETE_RULE         AS delete_rule
             FROM   information_schema.KEY_COLUMN_USAGE kcu
             JOIN   information_schema.REFERENTIAL_CONSTRAINTS rc
                    ON  kcu.CONSTRAINT_NAME   = rc.CONSTRAINT_NAME
                    AND kcu.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA
             WHERE  kcu.TABLE_SCHEMA = :schema
             AND    kcu.TABLE_NAME   = :table
             AND    kcu.REFERENCED_TABLE_NAME IS NOT NULL
             ORDER BY kcu.CONSTRAINT_NAME, kcu.ORDINAL_POSITION",
            ['schema' => $schema, 'table' => $table]
        );

        $columns = [];
        foreach ($rows as $row) {
            $columns[] = [
                'name'             => $row['constraint_name'],
                'column'           => $row['column_name'],
                'referencedSchema' => $row['referenced_table_schema'],
                'referencedTable'  => $row['referenced_table_name'],
                'referencedColumn' => $row['referenced_column_name'],
                'onUpdate'         => $row['update_rule'],
                'onDelete'         => $row['delete_rule'],
            ];
        }

        return $this->referencesFromColumns($columns);
    }

    /**
     * The tables of the schema, with no view. A MariaDB system-versioned table is a table: generate
     * stops for it, and writes no drop file for it (#587)
     */
    public function listTables(string $schema): array
    {
        return $this->connection->fetchColumn(
            "SELECT table_name
             FROM   information_schema.tables
             WHERE  table_schema = :schema
             AND    UPPER(table_type) IN ('BASE TABLE', 'SYSTEM VERSIONED')
             ORDER BY table_name",
            ['schema' => $schema]
        );
    }

    public function modifyColumn(string $table, string $schema, Column $new, Column $current): void
    {
        $this->checkGeneratedChange($table, $new, $current);

        $t      = $this->qualifyTable($table, $schema);
        $old    = $this->connection->quoteIdentifier($current->getName());
        $def    = $this->buildColumnDefinitionSql($new);
        $sql    = "ALTER TABLE {$t} CHANGE COLUMN {$old} {$def}";

        if ($new->isFirst()) {
            $sql .= ' FIRST';
        } elseif ($new->getAfterPosition() !== null) {
            $sql .= ' AFTER ' . $this->connection->quoteIdentifier($new->getAfterPosition());
        }

        $this->connection->execute($sql);
    }

    /**
     * MySQL adds the column at its place: FIRST, else AFTER the column that the file names
     */
    protected function buildAddColumnSql(string $table, string $schema, Column $column): string
    {
        $sql = parent::buildAddColumnSql($table, $schema, $column);

        if ($column->isFirst()) {
            $sql .= ' FIRST';
        } elseif ($column->getAfterPosition() !== null) {
            $sql .= ' AFTER ' . $this->connection->quoteIdentifier($column->getAfterPosition());
        }

        return $sql;
    }

    protected function buildAddIndexSql(string $table, string $schema, Index $index): string
    {
        $t    = $this->qualifyTable($table, $schema);
        $name = $this->connection->quoteIdentifier($index->getName());
        $cols = $this->quoteColumns($index->getColumns(), $index->getPrefixLengths());

        $unique = $index->isUnique() ? 'UNIQUE ' : '';

        return "ALTER TABLE {$t} ADD {$unique}INDEX {$name} ({$cols})";
    }

    /**
     * information_schema gives the numeric precision as the size of an
     * integer. Use the display width in column_type (int(11)) for the size.
     * MySQL 8.0.19+ gives no display width (int), so the size is null.
     * BOOLEAN (TINYINT(1)) has no size.
     */
    protected function buildColumn(array $row, bool $isFirst, ?string $previous): Column
    {
        $extended = (string) ($row['extended'] ?? '');
        $type     = $this->mapType((string) $row['type'], $extended);

        if (in_array($type, Column::INTEGER_TYPES, true)) {
            $row['size'] = null;
            if ($type !== Column::TYPE_BOOLEAN && preg_match('/^[a-z]+\((\d+)\)/i', $extended, $matches) === 1) {
                $row['size'] = $matches[1];
            }
        }

        // The values define an ENUM or a SET. The size is the length of the longest value.
        if ($type === Column::TYPE_ENUM || $type === Column::TYPE_SET) {
            $row['size'] = null;
        }

        return parent::buildColumn($row, $isFirst, $previous);
    }

    protected function buildColumnDefinitionSql(Column $column): string
    {
        $name    = $this->connection->quoteIdentifier($column->getName());
        $type    = $column->getType();
        $ddlType = $this->dialect->ddlType($type);

        $sql = "{$name} {$ddlType}";

        if (in_array($type, [Column::TYPE_ENUM, Column::TYPE_SET], true) && $column->getOptions() !== null) {
            $values = implode(', ', array_map(
                fn($v) => $this->connection->quote((string) $v),
                $column->getOptions()
            ));
            $sql = "{$name} {$ddlType}({$values})";
        } else {
            $sql .= $this->buildSizeSql($column);
        }

        if ($column->isUnsigned()) {
            $sql .= ' UNSIGNED';
        }

        if ($column->getGenerated() !== null) {
            return $sql . $this->buildGeneratedSql($column) . $this->buildCommentSql($column);
        }

        if ($column->isNotNull()) {
            $sql .= ' NOT NULL';
        } else {
            $sql .= ' NULL';
        }

        if ($column->hasDefault()) {
            $default = $column->getDefault();
            if ($default === null) {
                $sql .= ' DEFAULT NULL';
            } elseif ($column->isDefaultExpression()) {
                // An expression default is in parentheses, also now() (#511)
                $sql .= ' DEFAULT (' . $default . ')';
            } elseif (
                in_array($type, [Column::TYPE_DATETIME, Column::TYPE_TIMESTAMP], true)
                && is_string($default)
                && preg_match(MysqlDialect::TIME_FUNCTION, $default) === 1
            ) {
                // MySQL has the function default only on a DATETIME or TIMESTAMP column. On another
                // column, the name of the function is a text (#526). The names are those of the
                // compare (#653). With a smaller precision than the column, the normal form on
                // MySQL is an expression (#636).
                $normal = $this->dialect->normalizeColumn($column, $this);
                $sql   .= ' DEFAULT '
                    . ($normal->isDefaultExpression() ? '(' . $normal->getDefault() . ')' : strtoupper($default));
            } elseif ($type === Column::TYPE_BIT && preg_match(self::BIT_DEFAULT, (string) $default) === 1) {
                // A text in quotes is not a value of a BIT column: the bit literal (#577) and a number
                // of 0 or more (#603) have no quotes
                $sql .= ' DEFAULT ' . $default;
            } elseif (
                in_array($type, [Column::TYPE_BINARY, Column::TYPE_VARBINARY], true)
                && preg_match(self::HEX_DEFAULT, (string) $default) === 1
            ) {
                // The hex literal is the bytes of the default: in quotes, it is a text (#582)
                $sql .= ' DEFAULT ' . $default;
            } else {
                $sql .= ' DEFAULT ' . $this->connection->quote((string) $default);
            }
        }

        if ($column->getOnUpdate() !== null) {
            $sql .= ' ON UPDATE ' . strtoupper($column->getOnUpdate());
        }

        if ($column->isAutoIncrement()) {
            $sql .= ' AUTO_INCREMENT';
        }

        return $sql . $this->buildCommentSql($column);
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
                $cols    = $this->quoteColumns($index->getColumns(), $index->getPrefixLengths());
                $parts[] = "    PRIMARY KEY ({$cols})";
            } elseif ($index->isUnique()) {
                $name    = $this->connection->quoteIdentifier($index->getName());
                $cols    = $this->quoteColumns($index->getColumns(), $index->getPrefixLengths());
                $parts[] = "    UNIQUE KEY {$name} ({$cols})";
            } else {
                $name    = $this->connection->quoteIdentifier($index->getName());
                $cols    = $this->quoteColumns($index->getColumns(), $index->getPrefixLengths());
                $parts[] = "    KEY {$name} ({$cols})";
            }
        }

        $sql = "CREATE TABLE {$t} (\n" . implode(",\n", $parts) . "\n)";

        $options = $definition['options'] ?? [];
        $sql    .= $this->buildTableOptionsSql($options);

        return $sql;
    }

    protected function buildTableOptionsSql(array $options): string
    {
        $parts = [];
        $skip = ['TABLE_TYPE', 'CREATE_TIME', 'UPDATE_TIME', 'CHECK_TIME', 'TABLE_ROWS'];
        foreach ($options as $key => $value) {
            $key = strtoupper($key);
            if ($value === '' || $value === null || in_array($key, $skip, true)) {
                continue;
            }

            if ($key === 'TABLE_COLLATION') {
                $parts[] = 'COLLATE=' . $value;
            } else {
                $parts[] = $key . '=' . $value;
            }
        }

        return $parts !== [] ? ' ' . implode(' ', $parts) : '';
    }

    /**
     * information_schema.CHECK_CONSTRAINTS of the server has the column LEVEL: the level of a
     * check, a column or the table (#602). An earlier MariaDB version does not have it.
     */
    protected function checkConstraintsHaveLevel(): bool
    {
        return $this->checkLevel ??= $this->fetchOne(
            "SELECT 1 AS level FROM information_schema.columns WHERE table_schema = 'information_schema'"
            . " AND table_name = 'CHECK_CONSTRAINTS' AND column_name = 'LEVEL'"
        ) !== [];
    }

    protected function columnDefinition(array $row, bool $isFirst, ?string $previous): array
    {
        $definition = parent::columnDefinition($row, $isFirst, $previous);

        // An expression default. MySQL shows CURRENT_TIMESTAMP(n) as the plain default, but now()
        // as an expression (#511). A text with CURRENT_TIMESTAMP in it is an expression (#532).
        $default = $row['default_value'] ?? null;
        if (
            (bool) ($row['is_default_expression'] ?? false)
            && is_string($default)
            && preg_match('/^CURRENT_TIMESTAMP(?:\(\d?\))?\z/', $default) !== 1
        ) {
            $definition['default']           = $this->expressionText($default);
            $definition['defaultExpression'] = true;
        }

        // MariaDB shows NOW() as current_timestamp() on each column type. Only a DATETIME or
        // TIMESTAMP column has the time function as a plain default (#544).
        if (
            $this->isCurrentTimestampDefault($default)
            && !in_array($definition['type'], [Column::TYPE_DATETIME, Column::TYPE_TIMESTAMP], true)
            && $this->isMariadb()
        ) {
            $definition['default']           = $default;
            $definition['defaultExpression'] = true;
        }

        // A generated column: its expression and its kind (#525). MariaDB gives the plain text.
        $generated = $row['generation_expression'] ?? null;
        if (is_string($generated)) {
            $definition['generated'] = $this->isMariadb() ? $generated : $this->expressionText($generated);
            $definition['stored']    = $row['is_stored'] ?? false;
        }

        // ON UPDATE (MySQL): CURRENT_TIMESTAMP, also with the precision of the column (#339)
        $onUpdate = $row['on_update'] ?? null;
        if (is_string($onUpdate) && $this->isCurrentTimestampDefault($onUpdate)) {
            $definition['onUpdate'] = $onUpdate;
        }

        // The values of an ENUM or a SET, for example enum('a','b,c','it''s')
        $extended = trim((string) ($row['extended'] ?? ''));
        if (preg_match('/^(?:enum|set)\((.*)\)$/is', $extended, $matches) === 1) {
            // column_type escapes a NUL, a new line, a carriage return and a backslash (#509)
            $definition['options'] = array_map(
                fn(string $value): string => strtr(
                    $value,
                    ['\\0' => "\0", '\\n' => "\n", '\\r' => "\r", '\\\\' => '\\']
                ),
                str_getcsv($matches[1], ',', "'", '')
            );
        }

        return $definition;
    }

    /**
     * information_schema shows the literal default of a BINARY or VARBINARY column only up to its
     * first byte 0x00, for example 0x61 for 0x6100FF. SHOW CREATE TABLE has each byte: one
     * statement for the table (#626). A BINARY default has no pad bytes 0x00 at its end, as
     * information_schema shows it. No bytes is an empty default. MariaDB shows such a default in
     * another form: its read does not change. On MariaDB, a LONGTEXT column can be a JSON column
     * (#602).
     */
    protected function fetchColumnRows(string $schema, string $table): array
    {
        $rows = parent::fetchColumnRows($schema, $table);
        if (in_array('longtext', array_column($rows, 'type'), true) && $this->isMariadb()) {
            return $this->jsonRows($rows, $schema, $table);
        }

        $binary = array_filter(
            $rows,
            static fn (array $row): bool => in_array($row['type'], ['binary', 'varbinary'], true)
                && $row['default_value'] !== null
                && !$row['is_default_expression']
        );
        if ($binary === [] || $this->isMariadb()) {
            return $rows;
        }

        $create = $this->createTableText($table, $schema);
        foreach ($binary as $key => $row) {
            $hex = $this->createTableDefault($create, (string) $row['name']);
            if ($hex === null) {
                continue;
            }

            while ($row['type'] === 'binary' && str_ends_with($hex, '00')) {
                $hex = substr($hex, 0, -2);
            }

            $rows[$key]['default_value'] = $hex === '' ? '' : '0x' . $hex;
        }

        return $rows;
    }

    /**
     * MariaDB has no DEFAULT_GENERATED: a default that is not a literal, a number or the time
     * function is an expression, in its plain text (#544). MySQL uses the flag of the read.
     */
    protected function isDefaultExpression(mixed $default): bool
    {
        return is_string($default)
            && $this->mariadbText($default) === null
            && preg_match(self::NUMBER_DEFAULT, $default) !== 1
            && !$this->isCurrentTimestampDefault($default)
            && $this->isMariadb();
    }

    protected function mapType(string $infoType, string $extended): string
    {
        // TINYINT(1) is a boolean (a row of the read table)
        if (strtolower($infoType) === 'tinyint' && str_contains($extended, 'tinyint(1)')) {
            return $this->dialect->readType('tinyint(1)');
        }

        return $this->dialect->readType($infoType);
    }

    /**
     * MariaDB gives a literal in quotes and with escapes; the default is the text (#549)
     */
    protected function processDefault(mixed $value, string $type): mixed
    {
        if (is_string($value)) {
            $text = $this->mariadbText($value);
            if ($text !== null && $this->isMariadb()) {
                $value = $text;
            }
        }

        return parent::processDefault($value, $type);
    }

    /**
     * information_schema.STATISTICS has the column EXPRESSION from MySQL
     * 8.0.13. MySQL 5.7 and MariaDB do not have it (#410).
     */
    protected function statisticsHaveExpression(): bool
    {
        return $this->statisticsExpression ??= $this->fetchOne(
            "SHOW COLUMNS FROM information_schema.STATISTICS LIKE 'EXPRESSION'"
        ) !== [];
    }

    private function buildCommentSql(Column $column): string
    {
        if ($column->getComment() === '') {
            return '';
        }

        return ' COMMENT ' . $this->connection->quote($column->getComment());
    }

    /**
     * A generated column: the database calculates the value, so the column has no default, no ON
     * UPDATE and no AUTO_INCREMENT. NULL is not written: MariaDB does not accept it after the
     * expression, and a column with no NOT NULL accepts NULL (#525).
     */
    private function buildGeneratedSql(Column $column): string
    {
        $sql = ' GENERATED ALWAYS AS (' . $column->getGenerated() . ')';
        $sql .= $column->isStored() ? ' STORED' : ' VIRTUAL';

        return $column->isNotNull() ? $sql . ' NOT NULL' : $sql;
    }

    /**
     * The bytes in hex (upper case) of the literal default of the column in the text of SHOW
     * CREATE TABLE: the line of the column starts with its name in backticks, and the first
     * DEFAULT after the name has the literal (#626). A name can have a new line: the search for
     * the name is in the full text. Null for no such default.
     */
    private function createTableDefault(string $create, string $column): ?string
    {
        $start = "\n  " . $this->connection->quoteIdentifier($column) . ' ';
        $at    = strpos($create, $start);
        if (
            $at === false
            || preg_match(
                self::CREATE_TABLE_DEFAULT,
                explode("\n", substr($create, $at + strlen($start)), 2)[0],
                $matches
            ) !== 1
        ) {
            return null;
        }

        // The decode of a MariaDB text also decodes each escape of a MySQL text in SHOW CREATE TABLE
        $text = $this->mariadbText($matches[1]);

        return strtoupper($text === null ? substr($matches[1], 2) : bin2hex($text));
    }

    /**
     * The text of SHOW CREATE TABLE in the form that the parser reads (#626): the bytes with no
     * conversion to the charset of the connection, and each name in backticks (no ANSI_QUOTES,
     * sql_quote_show_create on). The session gets its values back after the read.
     */
    private function createTableText(string $table, string $schema): string
    {
        $session = $this->fetchOne(
            'SELECT @@character_set_results AS results, @@sql_mode AS mode, @@sql_quote_show_create AS quote'
        );
        $this->execute("SET character_set_results = binary, sql_mode = '', sql_quote_show_create = 1");
        try {
            $row = $this->fetchOne('SHOW CREATE TABLE ' . $this->qualifyTable($table, $schema));

            return (string) ($row['Create Table'] ?? '');
        } finally {
            $this->execute(
                'SET character_set_results = '
                . ($session['results'] === null ? 'NULL' : $this->quote((string) $session['results']))
                . ', sql_mode = ' . $this->quote((string) $session['mode'])
                . ', sql_quote_show_create = ' . (int) $session['quote']
            );
        }
    }

    /**
     * The text of an expression in information_schema: an expression default (#511) or the
     * expression of a generated column (#525). It has a backslash before each quote and each
     * backslash, and it shows each byte of a non-ASCII character as an ISO-8859-1 character.
     */
    private function expressionText(string $text): string
    {
        $text  = strtr($text, ['\\\\' => '\\', "\\'" => "'"]);
        $bytes = mb_convert_encoding($text, 'ISO-8859-1', 'UTF-8');
        if (mb_check_encoding($bytes, 'UTF-8') && mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1') === $text) {
            $text = $bytes;
        }

        // PHP 8 gives false from mb_convert_encoding() only for an encoding that is not valid
        /** @psalm-suppress FalsableReturnStatement */
        return $text;
    }

    /**
     * A generated column that is not STORED
     */
    private function isVirtual(Column $column): bool
    {
        return $column->getGenerated() !== null && !$column->isStored();
    }

    /**
     * MariaDB makes a JSON column as a LONGTEXT column with the column check json_valid() of the
     * column, and information_schema shows the type longtext. Such a column gets the type json
     * and no size, as the MySQL read of a JSON column (#602). A check of the table does not
     * change the type. With no column LEVEL in CHECK_CONSTRAINTS, the type stays longtext.
     *
     * @param array<int|string, array<string, mixed>> $rows
     *
     * @return array<int|string, array<string, mixed>>
     */
    private function jsonRows(array $rows, string $schema, string $table): array
    {
        if (!$this->checkConstraintsHaveLevel()) {
            return $rows;
        }

        $clauses = array_column(
            $this->fetchAll(
                'SELECT check_clause AS clause FROM information_schema.check_constraints'
                . " WHERE constraint_schema = :schema AND table_name = :table AND level = 'Column'",
                ['schema' => $schema, 'table' => $table]
            ),
            'clause'
        );
        foreach ($rows as $key => $row) {
            // MariaDB writes the name with the quotes of the session: backticks, double quotes
            // (sql_mode ANSI_QUOTES), or no quotes for a plain name (sql_quote_show_create 0)
            $name   = (string) $row['name'];
            $checks = [
                'json_valid(' . $this->connection->quoteIdentifier($name) . ')',
                'json_valid("' . str_replace('"', '""', $name) . '")',
                'json_valid(' . $name . ')',
            ];
            if ($row['type'] === 'longtext' && array_intersect($checks, $clauses) !== []) {
                $rows[$key]['type']     = 'json';
                $rows[$key]['extended'] = 'json';
                $rows[$key]['size']     = null;
            }
        }

        return $rows;
    }

    /**
     * The text of a MariaDB literal, with no quotes and no escapes; null for another default
     */
    private function mariadbText(string $default): ?string
    {
        if (preg_match(self::MARIADB_LITERAL, $default, $matches) !== 1) {
            return null;
        }

        return strtr($matches[1], [
            "''"   => "'",
            "\\'"  => "'",
            '\\\\' => '\\',
            '\\n'  => "\n",
            '\\r'  => "\r",
            '\\0'  => "\0",
            '\\Z'  => "\x1A",
            '\\t'  => "\t",
            '\\b'  => "\x08",
        ]);
    }

    /**
     * MySQL 8.0 keeps a cache of the statistics of information_schema.tables
     * (also auto_increment) for information_schema_stats_expiry seconds (the
     * default is one day), so the value can be old or NULL. Turn the cache off
     * for this session. MariaDB and MySQL 5.7 have no such cache.
     */
    private function useLiveStatistics(): void
    {
        if ($this->liveStatistics) {
            return;
        }

        $this->liveStatistics = true;
        if ($this->fetchOne("SHOW VARIABLES LIKE 'information_schema_stats_expiry'") !== []) {
            $this->connection->execute('SET SESSION information_schema_stats_expiry = 0');
        }
    }
}
