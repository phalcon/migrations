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
use Phalcon\Migrations\Db\Indexes;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Exception\GeneratedColumnChangeNotSupported;

use function array_column;
use function array_filter;
use function array_map;
use function implode;
use function in_array;
use function is_numeric;
use function is_string;
use function mb_strcut;
use function pack;
use function preg_match;
use function preg_match_all;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function strtoupper;
use function substr;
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
     * A column with a sequence: a serial column, or an identity column, which has no default
     * (#535)
     */
    protected const AUTO_INC_SQL = "CASE WHEN SUBSTRING(c.column_default FROM 1 FOR 7) = 'nextval'"
        . " OR c.is_identity = 'YES' THEN 1 ELSE 0 END";

    /**
     * The comment of the column. pg_class also has a partitioned table (#443). PostgreSQL 11 gives
     * the names of information_schema as varchar: the CAST to name lets it use the name index.
     */
    protected const COMMENT_SQL = 'col_description('
        . '(SELECT pc.oid FROM pg_catalog.pg_class pc'
        . ' JOIN pg_catalog.pg_namespace pn ON pn.oid = pc.relnamespace'
        . ' WHERE pn.nspname = CAST(c.table_schema AS name)'
        . ' AND pc.relname = CAST(c.table_name AS name)),'
        . ' CAST(c.ordinal_position AS INTEGER))';

    protected const CURRENT_SCHEMA_SQL = 'SELECT CURRENT_SCHEMA';

    /**
     * A text default starts with a quote: 'text'::character varying (#402)
     */
    protected const DEFAULT_IS_EXPRESSION = "c.column_default NOT LIKE '''%'";

    /**
     * The expression of a generated column, as PostgreSQL shows it (#541)
     */
    protected const GENERATED_SQL = 'c.generation_expression';

    /**
     * The kind of a generated column: attgenerated is "s" for STORED and "v" for VIRTUAL. The
     * read goes through to_jsonb because PostgreSQL 11 has no attgenerated column (#541).
     */
    protected const STORED_SQL = "(SELECT to_jsonb(pa) ->> 'attgenerated' FROM pg_catalog.pg_attribute pa"
        . ' WHERE pa.attrelid = (SELECT pc.oid FROM pg_catalog.pg_class pc'
        . ' JOIN pg_catalog.pg_namespace pn ON pn.oid = pc.relnamespace'
        . ' WHERE pn.nspname = CAST(c.table_schema AS name)'
        . ' AND pc.relname = CAST(c.table_name AS name))'
        . " AND pa.attname = CAST(c.column_name AS name)) = 's'";

    /**
     * The cast in USING for each normal type of the package. The cast has no size: a cast with a
     * size cuts a value that is too long, with no error. A bare CHARACTER or BIT has the size 1,
     * so these types have another name. A type that is not in the list, for example a type name of
     * the file such as 'varchar(3)', gets no USING (#622).
     */
    private const CAST_TYPES = [
        Column::TYPE_BIGINTEGER   => 'BIGINT',
        Column::TYPE_BIT          => 'BIT VARYING',
        Column::TYPE_BLOB         => 'BYTEA',
        Column::TYPE_BOOLEAN      => 'BOOLEAN',
        Column::TYPE_CHAR         => 'BPCHAR',
        Column::TYPE_DATE         => 'DATE',
        Column::TYPE_DECIMAL      => 'NUMERIC',
        Column::TYPE_DOUBLE       => 'DOUBLE PRECISION',
        Column::TYPE_FLOAT        => 'REAL',
        Column::TYPE_INTEGER      => 'INTEGER',
        Column::TYPE_JSON         => 'JSON',
        Column::TYPE_JSONB        => 'JSONB',
        Column::TYPE_SMALLINTEGER => 'SMALLINT',
        Column::TYPE_TEXT         => 'TEXT',
        Column::TYPE_TIME         => 'TIME',
        Column::TYPE_TIMESTAMP    => 'TIMESTAMP',
        Column::TYPE_TIMESTAMPTZ  => 'TIMESTAMPTZ',
        Column::TYPE_UUID         => 'UUID',
        Column::TYPE_VARCHAR      => 'CHARACTER VARYING',
    ];

    /**
     * One part of the list of a CREATE INDEX of the server, in group 1: the first part comes after the
     * first parenthesis out of quotes, and each other part after a comma. A comma or a parenthesis in a
     * text, in a quoted name or in the parentheses of an expression stays in its part (#794).
     */
    private const INDEX_PART = '/(?:\A(?:[^"(]++|"[^"]*+")*+\(|\G(?!\A), )'
        . '((?:[^"\'(),]++|"[^"]*+"|\'[^\']*+\'|(\((?:[^"\'()]++|"[^"]*+"|\'[^\']*+\'|(?2))*+\)))*+)/';

    /**
     * A default that is one literal: a text with a cast ('abc'::text, also with a quote, a new line
     * or a type in quotes), a number, true or false (#512)
     */
    private const LITERAL_DEFAULT = '/^(?:' . self::TEXT_LITERAL . '|\d+(?:\.\d+)?|true|false)$/i';

    /**
     * A text with a cast, with the text in group 1. In the text, two quotes are one quote, and the
     * text can have :: in it (#517). The possessive quantifiers do not go back, so a long text does
     * not stop the regex.
     */
    private const TEXT_LITERAL = "'((?:[^']++|'')*+)'::[^']+";

    /**
     * A default that is one text with a cast, with the text in group 1
     */
    private const TEXT_LITERAL_DEFAULT = '/^' . self::TEXT_LITERAL . '$/';

    /**
     * The collation of a part of an index, else an empty text (#794). PostgreSQL shows a COLLATE only when it
     * is not the collation of the column or of the expression. It comes directly after the text of the
     * part, before the operator class and the order.
     */
    private static function partCollation(string $definition, int $position, string $part): string
    {
        preg_match_all(self::INDEX_PART, $definition, $matches);
        $end = substr($matches[1][$position - 1] ?? '', strlen($part));

        return preg_match('/\A COLLATE ((?:[^\s"]|"[^"]*+")++)/', $end, $match) === 1 ? $match[1] : '';
    }

    /**
     * The ADD COLUMN has no comment. Set the comment after the column.
     */
    public function addColumn(string $table, string $schema, Column $column): void
    {
        parent::addColumn($table, $schema, $column);

        $dropNotNull = $this->dropNotNullSql($table, $schema, $column);
        if ($dropNotNull !== null) {
            $this->connection->execute($dropNotNull);
        }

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

        // The text goes into the SQL: it has all the digits of a float (#788)
        $defaults = $this->dialect->withAllDigits($this, fn (): array => $this->connection->fetchPairs(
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
        ));

        foreach ($defaults as $column => $default) {
            $this->connection->executeDdl(
                'ALTER TABLE ' . $this->qualifyTable($table, $schema)
                . ' ALTER COLUMN ' . $this->connection->quoteIdentifier($column)
                . ' SET DEFAULT ' . $default
            );
        }
    }

    /**
     * PostgreSQL has no ALTER TABLE for a plain column to a generated column, for a VIRTUAL column
     * to a plain column, or for a change of the kind: stop before the first statement (#541). The
     * morph calls the check before its first change of the table (#691).
     *
     * @throws GeneratedColumnChangeNotSupported
     */
    public function checkGeneratedChange(string $table, Column $new, Column $current): void
    {
        $generated = $new->getGenerated();
        if (
            ($generated !== null && ($current->getGenerated() === null || $new->isStored() !== $current->isStored()))
            || ($generated === null && $current->getGenerated() !== null && !$current->isStored())
        ) {
            throw new GeneratedColumnChangeNotSupported(
                $current->getName(),
                $table,
                'PostgreSQL',
                'from a plain column to a generated column, from VIRTUAL to a plain column, or from '
                . 'STORED to VIRTUAL or back'
            );
        }
    }

    public function dropForeignKey(string $table, string $schema, string $name): void
    {
        $t = $this->qualifyTable($table, $schema);
        $n = $this->connection->quoteIdentifier($name);
        $this->connection->execute("ALTER TABLE {$t} DROP CONSTRAINT IF EXISTS {$n}");
    }

    /**
     * PostgreSQL does not drop the index of a UNIQUE constraint: the constraint goes, and its index
     * has the same name (#792). An EXCLUDE constraint (#796) and a UNIQUE constraint with WITHOUT
     * OVERLAPS (PostgreSQL 18, conperiod) stay refused: an index does not have their rule.
     */
    public function dropIndex(string $table, string $schema, string $name): void
    {
        $t          = $this->qualifyTable($table, $schema);
        $n          = $this->connection->quoteIdentifier($name);
        $constraint = $this->connection->fetchValue(
            'SELECT conname FROM pg_catalog.pg_constraint c'
            . " WHERE conrelid = to_regclass(:table) AND conname = :name AND contype = 'u'"
            . " AND to_jsonb(c)->>'conperiod' IS DISTINCT FROM 'true'",
            ['table' => $t, 'name' => $name]
        );
        if (is_string($constraint)) {
            $this->connection->execute("ALTER TABLE {$t} DROP CONSTRAINT {$n}");

            return;
        }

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
     * column comments are extra statements
     */
    public function getCreateTableSql(string $table, string $schema, array $definition): array
    {
        $sql = parent::getCreateTableSql($table, $schema, $definition);

        // A partition has no serial column (buildCreateTableSql()). A column of the primary index
        // is a key too.
        if (!isset($definition['options'][self::PARTITION_OF])) {
            $keys = Indexes::fromIterable($definition['indexes'] ?? [])->primary()?->getColumns() ?? [];
            foreach ($definition['columns'] ?? [] as $column) {
                $dropNotNull = $this->dropNotNullSql($table, $schema, $column);
                if ($dropNotNull !== null && !in_array($column->getName(), $keys, true)) {
                    $sql['tables'][] = $dropNotNull;
                }
            }
        }

        foreach ($this->secondaryIndexes($definition) as $index) {
            $sql['indexes'][] = $this->buildAddIndexSql($table, $schema, $index);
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
        // The bound of a key with a float has all the digits (#788)
        $row = $this->dialect->withAllDigits($this, fn (): array => $this->connection->fetchOne(
            "SELECT pg_get_partkeydef(c.oid)          AS partition_by,
                    p.relname                          AS partition_of,
                    pg_get_expr(c.relpartbound, c.oid) AS partition_bound,
                    (SELECT bool_and(COALESCE(t.typcategory IN ('B', 'D', 'N'), FALSE))
                     FROM   pg_catalog.pg_partitioned_table k
                     CROSS JOIN LATERAL unnest(k.partattrs::int2[]) AS u(attnum)
                     LEFT JOIN pg_catalog.pg_attribute a ON a.attrelid = k.partrelid AND a.attnum = u.attnum
                     LEFT JOIN pg_catalog.pg_type t      ON t.oid = a.atttypid
                     WHERE  k.partrelid = p.oid)       AS key_has_no_text
             FROM   pg_catalog.pg_class c
             JOIN   pg_catalog.pg_namespace n ON n.oid = c.relnamespace
             LEFT JOIN pg_catalog.pg_inherits i ON i.inhrelid = c.oid AND c.relispartition
             LEFT JOIN pg_catalog.pg_class p    ON p.oid = i.inhparent
             WHERE  n.nspname = :schema
             AND    c.relname = :table
             AND    c.relkind IN ('r', 'p')",
            ['schema' => $schema, 'table' => $table]
        ));

        // The bound shows a moment in the time zone of the session, with no cast. The key has only
        // columns with a boolean, a date or time, or a number: a text cannot look like a moment (#717).
        if (
            ($row['partition_bound'] ?? null) !== null
            && $row['key_has_no_text']
            && $this->dialect instanceof PostgresqlDialect
        ) {
            $row['partition_bound'] = $this->dialect->boundInUtc($row['partition_bound']);
        }

        if (($row['partition_by'] ?? null) !== null) {
            $row['partition_by'] = $this->dialect->normalExpression($row['partition_by']);
        }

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

    /**
     * pg_attribute shows each column to each user (#763), also of a sequence or a view. With no visible
     * column, the system columns count too: a table can have no other column (#767).
     */
    public function hidesColumns(string $schema, string $table, int $visible): bool
    {
        return $this->fetchOne(
            'SELECT COUNT(*) AS columns FROM pg_catalog.pg_attribute a'
            . ' JOIN pg_catalog.pg_class c ON c.oid = a.attrelid'
            . ' JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace'
            . ' WHERE n.nspname = :schema AND c.relname = :table AND NOT a.attisdropped'
            . " AND c.relkind IN ('r', 'p')" . ($visible > 0 ? ' AND a.attnum > 0' : ''),
            ['schema' => $schema, 'table' => $table]
        )['columns'] > $visible;
    }

    /**
     * The EXCLUDE constraints of the table, by name, with the SQL that adds each of them. The name is also the
     * name of the index. As in a migration file, the table has no schema. A partition gets the constraint of its
     * partitioned table: its SQL is an empty text (#796).
     *
     * @return array<int|string, string>
     */
    public function listExclusions(string $schema, string $table): array
    {
        $t    = $this->connection->quoteIdentifier($table);
        $rows = $this->connection->fetchAll(
            // No regclass: it needs a right on the schema
            "SELECT con.conname,
                    con.conparentid <> 0          AS is_inherited,
                    pg_get_constraintdef(con.oid) AS definition
             FROM pg_catalog.pg_constraint con
             JOIN pg_catalog.pg_class t     ON t.oid = con.conrelid
             JOIN pg_catalog.pg_namespace n ON n.oid = t.relnamespace
             WHERE con.contype = 'x'
             AND   t.relname   = :table
             AND   n.nspname   = :schema
             ORDER BY con.conname",
            ['schema' => $schema, 'table' => $table]
        );

        $exclusions = [];
        foreach ($rows as $row) {
            $name = $this->connection->quoteIdentifier($row['conname']);

            $exclusions[$row['conname']] = $row['is_inherited']
                ? ''
                : "ALTER TABLE {$t} ADD CONSTRAINT {$name} {$row['definition']}";
        }

        return $exclusions;
    }

    public function listIndexes(string $schema, string $table): array
    {
        $rows = $this->connection->fetchAll(
            // Each part of the index, in the order of the index. The number of
            // a part on an expression is 0: it has no column, so the name is
            // null (#391), and the read takes the text of the part (#410). A
            // partitioned table has the relkind 'p' (#443). A partial index has a
            // condition (#747). The INCLUDE columns come after the indnkeyatts key
            // columns. PostgreSQL before 15 has no column indnullsnotdistinct, so the
            // read is in the JSON of the row. An old PostgreSQL 15 can have it on a primary
            // key, but no server reads it in PRIMARY KEY (#786). Only the SQL of the
            // index has the COLLATE of a part. PostgreSQL 11 can have it on a primary key,
            // with the same limit (#794).
            "SELECT
                 i.relname              AS key_name,
                 NOT ix.indisunique     AS non_unique,
                 ix.indisprimary        AS is_primary,
                 a.attname              AS column_name,
                 pg_get_indexdef(ix.indexrelid, k.position::int, true) AS expression,
                 pg_get_indexdef(ix.indexrelid, 0, true) AS definition,
                 k.position,
                 count(*) FILTER (WHERE k.position <= ix.indnkeyatts)
                     OVER (PARTITION BY ix.indexrelid, k.attnum) > 1 AS is_repeated,
                 pg_get_expr(ix.indpred, ix.indrelid, true) AS condition,
                 k.position > ix.indnkeyatts AS is_included,
                 NOT ix.indisprimary
                     AND COALESCE((to_jsonb(ix) ->> 'indnullsnotdistinct')::boolean, false) AS nulls_not_distinct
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

        $parts = [];
        foreach ($rows as $row) {
            $part       = $row['column_name'];
            $expression = (string) $row['expression'];
            $collation  = $row['is_primary']
                ? ''
                : self::partCollation((string) $row['definition'], (int) $row['position'], $expression);
            // A list by column name cannot have the collation of a column that the index has two times. The file
            // has no collation of the column, so there the default collation is no collation.
            if ($part !== null && $row['is_repeated'] && $collation === '"default"') {
                $collation = '';
            }

            if ($part === null || ($collation !== '' && $row['is_repeated'])) {
                $part = new IndexExpression(
                    $this->dialect->normalExpression($expression)
                    . ($collation === '' ? '' : ' COLLATE ' . $collation)
                );
            }

            $parts[] = [
                'name'             => $row['key_name'],
                'part'             => $part,
                'collation'        => $collation === '' ? null : $collation,
                'primary'          => (bool) $row['is_primary'],
                'unique'           => !$row['non_unique'],
                'where'            => $this->dialect->normalExpression((string) $row['condition']),
                'include'          => (bool) $row['is_included'],
                'nullsNotDistinct' => (bool) $row['nulls_not_distinct'],
            ];
        }

        return $this->indexesFromParts($parts);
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

        $columns = [];
        foreach ($rows as $row) {
            $columns[] = [
                'name'             => $row['constraint_name'],
                'column'           => $row['column_name'],
                'referencedSchema' => $row['referenced_schema'],
                'referencedTable'  => $row['referenced_table'],
                'referencedColumn' => $row['referenced_column'],
                'onUpdate'         => $row['update_rule'],
                'onDelete'         => $row['delete_rule'],
            ];
        }

        return $this->referencesFromColumns($columns);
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
        $this->checkGeneratedChange($table, $new, $current);

        $t       = $this->qualifyTable($table, $schema);
        $newName = $this->connection->quoteIdentifier($new->getName());
        $oldName = $this->connection->quoteIdentifier($current->getName());
        $ddlType = $this->typeSql($new);

        // PostgreSQL refuses ALTER COLUMN TYPE on a column that a generated column uses, also with
        // the same type: send it only for a new type. Compare the normal forms, as the morph does:
        // the read gives TIMESTAMP(6) for a TIMESTAMP of the file (#541).
        if ($this->normalTypeSql($new) !== $this->normalTypeSql($current)) {
            // A new base type gets USING, as the hint of PostgreSQL says: a cast that PostgreSQL
            // does not do by itself then works, and a value that it cannot cast still stops. The
            // live default can stop the change also with USING: drop it in the same statement (the
            // default of the file comes below). PostgreSQL refuses USING on a generated column
            // (#622).
            $sql      = "ALTER COLUMN {$oldName} TYPE {$ddlType}";
            $castType = $this->castTypeSql($new);
            if (
                $castType !== null
                && $current->getGenerated() === null
                && $castType !== $this->castTypeSql($current)
            ) {
                $drop = $current->hasDefault() ? "ALTER COLUMN {$oldName} DROP DEFAULT, " : '';
                $sql  = $drop . $sql . " USING {$oldName}::{$castType}";
            }

            // The sequence first: when it is over the new range, the column stays as it is (#522)
            $this->changeSequenceType($table, $schema, $new, $current);
            $this->connection->execute("ALTER TABLE {$t} {$sql}");
        }

        // The rename first: the changes below use the new name
        if ($new->getName() !== $current->getName()) {
            $this->connection->execute(
                "ALTER TABLE {$t} RENAME COLUMN {$oldName} TO {$newName}"
            );
        }

        // A STORED column keeps its values as a plain column (the check above stops a VIRTUAL
        // column). A rename of a column that the expression uses also changes the expression:
        // compare with the expression of the table now (#541).
        $generated = $new->getGenerated();
        if ($generated === null && $current->getGenerated() !== null) {
            $this->connection->execute("ALTER TABLE {$t} ALTER COLUMN {$newName} DROP EXPRESSION");
        } elseif (
            $generated !== null
            && $this->dialect->normalExpression($generated) !== $this->dialect->normalExpression(
                (string) $this->listColumns($schema, $table)[$new->getName()]->getGenerated()
            )
        ) {
            $this->connection->executeDdl(
                "ALTER TABLE {$t} ALTER COLUMN {$newName} SET EXPRESSION AS " . $this->expressionSql($generated)
            );
        }

        if ($new->isNotNull() !== $current->isNotNull()) {
            $constraint = $new->isNotNull() ? 'SET NOT NULL' : 'DROP NOT NULL';
            $this->connection->execute("ALTER TABLE {$t} ALTER COLUMN {$newName} {$constraint}");
        }

        if (
            $generated === null
            && $this->serialType($new) !== null
            && !isset($this->listPartitions($schema)[$table])
        ) {
            // The default is the sequence: the default of the file does not apply, as for a new table.
            // A partition gets its rows and its sequence from its partitioned table (#443, #522).
            $this->addSequence($table, $schema, $new);
        } elseif ($new->hasDefault()) {
            if ($new->getDefault() === null) {
                $this->connection->execute("ALTER TABLE {$t} ALTER COLUMN {$newName} DROP DEFAULT");
            } else {
                $this->connection->executeDdl(
                    "ALTER TABLE {$t} ALTER COLUMN {$newName} SET DEFAULT " . $this->defaultValueSql($new)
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

    /**
     * An auto increment column of an integer type gets its serial type: a sequence of its own (#522)
     */
    protected function buildAddColumnSql(string $table, string $schema, Column $column): string
    {
        $serialType = $this->serialType($column);
        if ($serialType === null) {
            return parent::buildAddColumnSql($table, $schema, $column);
        }

        return 'ALTER TABLE ' . $this->qualifyTable($table, $schema)
            . ' ADD COLUMN ' . $this->connection->quoteIdentifier($column->getName()) . ' ' . $serialType;
    }

    protected function buildColumnDefinitionSql(Column $column): string
    {
        $name    = $this->connection->quoteIdentifier($column->getName());
        $ddlType = $this->typeSql($column);

        $sql = "{$name} {$ddlType}";

        if ($column->isNotNull()) {
            $sql .= ' NOT NULL';
        }

        // A generated column has no default (#541)
        $generated = $column->getGenerated();
        if ($generated !== null) {
            return $sql . ' GENERATED ALWAYS AS ' . $this->expressionSql($generated)
                . ($column->isStored() ? ' STORED' : ' VIRTUAL');
        }

        if ($column->hasDefault()) {
            $sql .= ' DEFAULT ' . ($column->getDefault() === null ? 'NULL' : $this->defaultValueSql($column));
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
            // Each auto increment column of an integer type gets its serial type, not only the key
            // (#522, #534). A key of another type stays SERIAL.
            $serialType = $this->serialType($column);
            if ($serialType === null && $column->isPrimary() && $column->isAutoIncrement()) {
                $serialType = 'SERIAL';
            }

            if ($serial && $serialType !== null) {
                $col = $this->connection->quoteIdentifier($column->getName()) . ' ' . $serialType;
            }

            $parts[] = '    ' . $col;
        }

        $primaryKey = $this->buildColumnPrimaryKeySql($definition);
        if ($primaryKey !== null) {
            $parts[] = '    ' . $primaryKey;
        }

        foreach ($definition['indexes'] ?? [] as $index) {
            if ($index->isPrimary()) {
                $cols    = $this->quoteColumns($index->getColumns(), $this->prefixLengths($index));
                $parts[] = "    PRIMARY KEY ({$cols})" . $this->buildIndexOptionsSql($index);
            }
        }

        return "CREATE TABLE {$t} (\n" . implode(",\n", $parts) . "\n)"
            . $this->buildTableOptionsSql($definition['options'] ?? []);
    }

    protected function buildIndexOptionsSql(Index $index): string
    {
        $include = $index->getInclude();

        return ($include === [] ? '' : ' INCLUDE (' . $this->quoteColumns($include) . ')')
            . ($index->isNullsNotDistinct() ? ' NULLS NOT DISTINCT' : '');
    }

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

    /**
     * information_schema shows a negative scale s, for example NUMERIC(10,-2), as 2048 + s. The
     * scale is from -1000 to 1000, so a value more than 1000 is a negative scale (#581).
     */
    protected function columnDefinition(array $row, bool $isFirst, ?string $previous): array
    {
        $definition = parent::columnDefinition($row, $isFirst, $previous);
        if ($definition['scale'] > 1000) {
            $definition['scale'] -= 2048;
        }

        // A literal of another date or time type than the column, for example a TIMESTAMPTZ or a TIMESTAMP(3)
        // literal on a TIMESTAMP column: its value is not the value of the text, so it keeps the cast (#721)
        $default   = $row['default_value'] ?? null;
        $isAnother = is_string($default)
            && preg_match(PostgresqlDialect::TIME_LITERAL, $default, $matches) === 1
            && $matches['type'] !== $row['type'];

        // A number that is not an integer, for example 5.6 or '5.5'::double precision, on an integer column:
        // PostgreSQL rounds it at each insert by the rule of its type (#751)
        $isAnother = $isAnother
            || (in_array($row['type'], self::INTEGER_TYPES, true) && is_string($definition['default'] ?? null));
        if ($isAnother) {
            $definition['default']           = $default;
            $definition['defaultExpression'] = true;
        }

        return $definition;
    }

    /**
     * The rows of the column read. PostgreSQL 11, and a later version with extra_float_digits of 0 or less, shows a
     * float in quotes with only a part of its digits: a second read has them all. A default with the same value keeps
     * its text, because PostgreSQL 11 then shows more digits than the value needs (#788).
     *
     * @return array<int|string, array<string, mixed>>
     */
    protected function fetchColumnRows(string $schema, string $table): array
    {
        $rows    = parent::fetchColumnRows($schema, $table);
        $isFloat = static fn (array $row): bool => in_array($row['type'], ['double precision', 'real'], true)
            && str_starts_with((string) $row['default_value'], "'");
        if (array_filter($rows, $isFloat) === []) {
            return $rows;
        }

        $exact = array_column(
            $this->dialect->withAllDigits($this, fn (): array => parent::fetchColumnRows($schema, $table)),
            'default_value',
            'name'
        );
        // The bytes of the value: a REAL has 4
        $bytes = static fn (string $type, string $default): string => pack(
            $type === 'real' ? 'g' : 'e',
            (float) substr($default, 1)
        );
        foreach ($rows as $key => $row) {
            $default = $exact[$row['name']] ?? $row['default_value'];
            if ($isFloat($row) && $bytes($row['type'], $default) !== $bytes($row['type'], $row['default_value'])) {
                $rows[$key]['default_value'] = $default;
            }
        }

        return $rows;
    }

    /**
     * A default that is not one literal is an expression, for example gen_random_uuid(), (1 + 2) or
     * CURRENT_DATE (#512). CURRENT_TIMESTAMP has its own handling. nextval() and NULL with a cast
     * give no default (processDefault()). A text literal with the name of the time function, for
     * example 'now()'::text, is an expression too: with no flag, the default is the function (#526).
     */
    protected function isDefaultExpression(mixed $default): bool
    {
        if (!is_string($default)) {
            return false;
        }

        if (preg_match(self::TEXT_LITERAL_DEFAULT, $default, $matches) === 1) {
            return $this->isCurrentTimestampDefault($matches[1]);
        }

        return preg_match(self::LITERAL_DEFAULT, $default) !== 1
            && !$this->isCurrentTimestampDefault($default);
    }

    protected function mapType(string $infoType, string $extended): string
    {
        return $this->dialect->readType(trim($infoType));
    }

    protected function processDefault(mixed $value, string $type): mixed
    {
        // A serial column: the auto increment flag covers nextval('...'::regclass)
        if (is_string($value) && str_starts_with(strtolower($value), 'nextval(')) {
            return null;
        }

        if (is_string($value)) {
            if (preg_match(self::TEXT_LITERAL_DEFAULT, $value, $matches) === 1) {
                // The text of the literal: two quotes are one quote (#517)
                $value = str_replace("''", "'", $matches[1]);
                if (!is_numeric($value)) {
                    // A text that is not a number gets no number cast. Thus NaN, Infinity
                    // and -Infinity of a number column stay (#518)
                    return $value;
                }
            } elseif (str_starts_with($value, 'NULL::')) {
                // A NULL with a cast (NULL::character varying) is no default. PostgreSQL
                // shows NULL in capitals. The text 'NULL' has quotes.
                return null;
            }
        }

        return parent::processDefault($value, $type);
    }

    /**
     * An auto increment column with no sequence as its default gets one, as a serial column of a new
     * table: the sequence that it owns, or a new one (#522). The catalog shows the default also to a
     * role that does not own the table. The next value is after the highest value of the column: a
     * sequence does not go back, and setval() refuses a value below 1.
     */
    private function addSequence(string $table, string $schema, Column $column): void
    {
        $t   = $this->qualifyTable($table, $schema);
        $row = $this->connection->fetchOne(
            "SELECT quote_ident(pg_get_userbyid(c.relowner)) AS owner,
                    pg_get_serial_sequence(CAST(CAST(c.oid AS regclass) AS text), a.attname) AS sequence
             FROM   pg_catalog.pg_class c
             JOIN   pg_catalog.pg_attribute a  ON a.attrelid = c.oid
             LEFT JOIN pg_catalog.pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum
             WHERE  c.oid = CAST(:table AS regclass)
             AND    a.attname = :column
             AND    a.attidentity = ''
             AND    COALESCE(pg_get_expr(d.adbin, d.adrelid), '') NOT LIKE 'nextval(%'",
            ['table' => $t, 'column' => $column->getName()]
        );
        if ($row === []) {
            return;
        }

        $name     = $this->connection->quoteIdentifier($column->getName());
        $sequence = $row['sequence'] ?? $this->createSequence($table, $schema, $column, $row['owner']);
        $literal  = $this->connection->quote($sequence);

        $this->connection->execute(
            "SELECT setval({$literal}, MAX({$name})) FROM {$t}"
            . " HAVING MAX({$name}) >= (SELECT last_value FROM {$sequence})"
        );
        $this->connection->execute("ALTER TABLE {$t} ALTER COLUMN {$name} SET DEFAULT nextval({$literal})");
    }

    /**
     * The base type of the column, with no size, for the cast in USING. Null for a type that is not
     * a type of the package (#622).
     */
    private function castTypeSql(Column $column): ?string
    {
        return self::CAST_TYPES[$this->dialect->normalizeColumn($column)->getType()] ?? null;
    }

    /**
     * The sequence that the column owns gets the new type of the column: PostgreSQL does so only for
     * an identity column (#522)
     */
    private function changeSequenceType(string $table, string $schema, Column $new, Column $current): void
    {
        if ($this->serialType($new) === null) {
            return;
        }

        $sequence = $this->connection->fetchValue(
            'SELECT pg_get_serial_sequence(:table, :column)',
            ['table' => $this->qualifyTable($table, $schema), 'column' => $current->getName()]
        );
        if ($sequence !== null) {
            $this->connection->execute("ALTER SEQUENCE {$sequence} AS " . $this->dialect->ddlType($new->getType()));
        }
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

    /**
     * A new sequence that the column owns, with the owner of the table. The drop of the default needs
     * the right to change the table: with no such right, the stop comes before the new sequence.
     */
    private function createSequence(string $table, string $schema, Column $column, string $owner): string
    {
        $t        = $this->qualifyTable($table, $schema);
        $name     = $this->connection->quoteIdentifier($column->getName());
        $sequence = $this->sequenceName($table, $schema, $column->getName());
        $type     = $this->dialect->ddlType($column->getType());

        $this->connection->execute("ALTER TABLE {$t} ALTER COLUMN {$name} DROP DEFAULT");
        $this->connection->execute("CREATE SEQUENCE {$sequence} AS {$type}");
        $this->connection->execute("ALTER SEQUENCE {$sequence} OWNER TO {$owner}");
        $this->connection->execute("ALTER SEQUENCE {$sequence} OWNED BY {$t}.{$name}");

        return $sequence;
    }

    /**
     * The value of a default that is not null
     */
    private function defaultValueSql(Column $column): string
    {
        $default = $column->getDefault();

        return match (true) {
            $column->isDefaultExpression()             => (string) $default,
            $this->isCurrentTimestampDefault($default) => $this->functionDefaultSql((string) $default),
            default                                    => $this->connection->quote((string) $default),
        };
    }

    /**
     * A serial column is always NOT NULL. A column that is not the key and accepts NULL gets the
     * NULL back after the serial type (#522).
     */
    private function dropNotNullSql(string $table, string $schema, Column $column): ?string
    {
        if ($this->serialType($column) === null || $column->isPrimary() || $column->isNotNull()) {
            return null;
        }

        return 'ALTER TABLE ' . $this->qualifyTable($table, $schema)
            . ' ALTER COLUMN ' . $this->connection->quoteIdentifier($column->getName()) . ' DROP NOT NULL';
    }

    /**
     * The expression of a generated column in parentheses. A line comment at the end of the
     * expression must not hide the ")" (#511).
     */
    private function expressionSql(string $expression): string
    {
        return '(' . $expression . (str_contains($expression, '--') ? "\n)" : ')');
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

    /**
     * The type and the size of the normal form of a column, as the morph compares them (#541)
     */
    private function normalTypeSql(Column $column): string
    {
        $normal = $this->dialect->normalizeColumn($column);

        return $this->dialect->ddlType($normal->getType()) . $this->buildSizeSql($normal);
    }

    private function qualifyTables(array $tables, string $schema): string
    {
        return implode(', ', array_map(fn(string $table) => $this->qualifyTable($table, $schema), $tables));
    }

    /**
     * A free name for the sequence of a column, as PostgreSQL makes it: <table>_<column>_seq, then
     * with a number. PostgreSQL cuts a name to 63 bytes: cut the front part, not the end.
     */
    private function sequenceName(string $table, string $schema, string $column): string
    {
        $number = '';
        do {
            $end    = '_seq' . $number;
            $front  = mb_strcut($table . '_' . $column, 0, PostgresqlDialect::NAME_BYTES - strlen($end), 'UTF-8');
            $name   = $this->qualifyTable($front . $end, $schema);
            $number = (int) $number + 1;
        } while ($this->connection->fetchValue('SELECT to_regclass(:name)', ['name' => $name]) !== null);

        return $name;
    }

    /**
     * The serial type of an auto increment column: a column with a sequence of its own. It comes
     * from the type that PostgreSQL gives to the column type, so a TINYINTEGER column is
     * SMALLSERIAL.
     */
    private function serialType(Column $column): ?string
    {
        if (!$column->isAutoIncrement()) {
            return null;
        }

        return match ($this->dialect->ddlType($column->getType())) {
            'BIGINT'   => 'BIGSERIAL',
            'INTEGER'  => 'SERIAL',
            'SMALLINT' => 'SMALLSERIAL',
            default    => null,
        };
    }

    private function setColumnComment(string $table, string $schema, Column $column): void
    {
        $this->connection->executeDdl($this->columnCommentSql($table, $schema, $column));
    }

    /**
     * The type of a column in the DDL. TYPE_FLOAT with the size 24 is REAL: only for it does the
     * normal form keep TYPE_FLOAT (#527).
     */
    private function typeSql(Column $column): string
    {
        if ($this->dialect->normalizeColumn($column)->getType() === Column::TYPE_FLOAT) {
            return 'REAL';
        }

        return $this->dialect->ddlType($column->getType()) . $this->buildSizeSql($column);
    }
}
