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

use DateTimeZone;
use PDOException;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Exception\SkipForeignChecksNeedsPrivilege;

use function bin2hex;
use function date_create_immutable;
use function in_array;
use function is_scalar;
use function is_string;
use function mb_check_encoding;
use function mb_strcut;
use function preg_match;
use function preg_replace;
use function preg_replace_callback;
use function rtrim;
use function strcasecmp;
use function strtolower;
use function substr;
use function trim;

/**
 * The rules of PostgreSQL
 *
 * @internal
 */
final class PostgresqlDialect extends AbstractDialect
{
    /**
     * The longest name that PostgreSQL keeps, in bytes
     */
    public const NAME_BYTES = 63;

    /**
     * A default that is one literal with a cast to a date or time type, for example '2026-01-02'::date. The
     * name of an enum can start with such a type: time_kind (#721)
     */
    public const TIME_LITERAL = "/^'(?<text>[^']+)'::"
        . "(?<type>(?:date|interval|time(?:stamp)?(?:\(\d\))? with(?:out)? time zone)(?:[ (][^']*)?)$/";

    protected const DDL_NO_SIZE = [
        Column::TYPE_BIGINTEGER,
        Column::TYPE_BLOB,
        Column::TYPE_BOOLEAN,
        Column::TYPE_DATE,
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
        Column::TYPE_TINYBLOB,
        Column::TYPE_TINYINTEGER,
        Column::TYPE_TINYTEXT,
        Column::TYPE_UUID,
    ];

    protected const DDL_TYPES = [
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
        Column::TYPE_TIMESTAMPTZ  => 'TIMESTAMPTZ',
        Column::TYPE_TINYBLOB     => 'BYTEA',
        Column::TYPE_TINYINTEGER  => 'SMALLINT',
        Column::TYPE_TINYTEXT     => 'TEXT',
        Column::TYPE_UUID         => 'UUID',
        Column::TYPE_VARCHAR      => 'CHARACTER VARYING',
    ];

    protected const DEFAULT_COLLATION = '"default"';

    protected const DEFAULT_SIZES = [
        Column::TYPE_BIT  => 1,
        Column::TYPE_CHAR => 1,
    ];

    /**
     * The DDL can be a part of a transaction: a version is one transaction (#350)
     */
    protected const HAS_TRANSACTIONAL_DDL = true;

    /**
     * A time type with no precision has the precision 6 (#339)
     */
    protected const IMPLIED_SIZES = [
        Column::TYPE_TIME        => 6,
        Column::TYPE_TIMESTAMP   => 6,
        Column::TYPE_TIMESTAMPTZ => 6,
    ];

    protected const KEEPS_ON_UPDATE = false;

    protected const KEEPS_UNSIGNED = false;

    protected const NORMAL_TYPES = [
        Column::TYPE_DATETIME      => Column::TYPE_TIMESTAMP,
        Column::TYPE_ENUM          => Column::TYPE_VARCHAR,
        // FLOAT is double precision. FLOAT with the size 24 is REAL: see normalStorage() (#527)
        Column::TYPE_FLOAT         => Column::TYPE_DOUBLE,
        Column::TYPE_LONGBLOB      => Column::TYPE_BLOB,
        Column::TYPE_LONGTEXT      => Column::TYPE_TEXT,
        Column::TYPE_MEDIUMBLOB    => Column::TYPE_BLOB,
        Column::TYPE_MEDIUMINTEGER => Column::TYPE_INTEGER,
        Column::TYPE_MEDIUMTEXT    => Column::TYPE_TEXT,
        Column::TYPE_TINYBLOB      => Column::TYPE_BLOB,
        Column::TYPE_TINYINTEGER   => Column::TYPE_SMALLINTEGER,
        Column::TYPE_TINYTEXT      => Column::TYPE_TEXT,
    ];

    protected const READ_TYPES = [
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
        'timestamp with time zone'  => Column::TYPE_TIMESTAMPTZ,
        'uuid'                      => Column::TYPE_UUID,
    ];

    /**
     * The size of a REAL column: the read gives the precision 24 (#527)
     */
    protected const REAL_SIZE = 24;

    /**
     * The snapshot of REPEATABLE READ starts at the first read (#345)
     */
    protected const SNAPSHOT_SQL = [
        'START TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY',
    ];

    /**
     * The time types keep their size: the database stores the precision (#339)
     */
    protected const STORED_NO_SIZE = [
        Column::TYPE_BIGINTEGER,
        Column::TYPE_BLOB,
        Column::TYPE_BOOLEAN,
        Column::TYPE_DATE,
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
        Column::TYPE_TINYBLOB,
        Column::TYPE_TINYINTEGER,
        Column::TYPE_TINYTEXT,
        Column::TYPE_UUID,
    ];

    /**
     * information_schema gives ARRAY for each array and USER-DEFINED for an enum or a type of an
     * extension: the name of the type is from its oid, for example text[] (#582). It gives the base
     * type for a column of a domain: the name of the domain, with its schema, is never a known type
     * (#604). A cast of the name to regtype needs the USAGE right on the schema of the type (#665).
     * The CAST to name lets PostgreSQL 11 use the name index.
     */
    protected const TYPE_NAME_SQL = "CASE WHEN domain_name IS NOT NULL THEN domain_schema || '.' || domain_name"
        . " WHEN data_type IN ('ARRAY', 'USER-DEFINED')"
        . ' THEN (SELECT pg_catalog.format_type(t.oid, NULL) FROM pg_catalog.pg_type t'
        . ' JOIN pg_catalog.pg_namespace n ON n.oid = t.typnamespace'
        . ' WHERE n.nspname = CAST(udt_schema AS name) AND t.typname = CAST(udt_name AS name))'
        . ' ELSE data_type END';

    /**
     * A moment with its offset in the style ISO (#699), for example 2026-01-02 07:00:00-05.
     * PostgreSQL has no year 0000, and its largest offset is 15:59:59.
     */
    private const MOMENT = '(?!0000)\d{4}-\d\d-\d\d \d\d:\d\d:\d\d(?:\.\d{1,6})?'
        . '[+-](?:0\d|1[0-5])(?::[0-5]\d){0,2}';

    /**
     * The cast that PostgreSQL shows after a moment in an expression. The quotes in a text are
     * doubled, so a moment in a text has no cast directly after its quote (#717).
     */
    private const MOMENT_CAST = '::timestamp(?:\(\d\))? with time zone';

    /**
     * The integer columns of a table with their sequence: the default is nextval() of the sequence
     * (a serial column), or the column is an identity column. pg_get_serial_sequence() gives only
     * the sequence that the column owns. For a partition, also the sequences of the partitioned
     * tables above it: a partition of an identity column has no link to the sequence (#573).
     */
    private const SEQUENCES_SQL = <<<'SQL'
        WITH RECURSIVE tables (oid) AS (
            SELECT CAST(CAST(:table AS regclass) AS oid)
            UNION
            SELECT i.inhparent
            FROM   tables t
            JOIN   pg_catalog.pg_class c    ON c.oid = t.oid AND c.relispartition
            JOIN   pg_catalog.pg_inherits i ON i.inhrelid = t.oid
        ),
        columns (relation, number, name) AS (
            SELECT a.attrelid, a.attnum, quote_ident(a.attname)
            FROM   tables t
            JOIN   pg_catalog.pg_attribute a ON a.attrelid = t.oid
            JOIN   pg_catalog.pg_type y      ON y.oid = a.atttypid
            WHERE  COALESCE(NULLIF(y.typbasetype, 0), y.oid)
                   IN (CAST('int2' AS regtype), CAST('int4' AS regtype), CAST('int8' AS regtype))
        ),
        links (name, sequence) AS (
            SELECT c.name, d.refobjid
            FROM   columns c
            JOIN   pg_catalog.pg_attrdef f ON f.adrelid = c.relation AND f.adnum = c.number
            JOIN   pg_catalog.pg_depend d
                   ON  d.classid = CAST('pg_catalog.pg_attrdef' AS regclass) AND d.objid = f.oid
                   AND d.refclassid = CAST('pg_catalog.pg_class' AS regclass)
            WHERE  pg_get_expr(f.adbin, f.adrelid) LIKE 'nextval(%'
            UNION
            SELECT c.name, d.objid
            FROM   columns c
            JOIN   pg_catalog.pg_depend d
                   ON  d.refclassid = CAST('pg_catalog.pg_class' AS regclass) AND d.refobjid = c.relation
                   AND d.refobjsubid = c.number AND d.deptype = 'i'
                   AND d.classid = CAST('pg_catalog.pg_class' AS regclass)
        )
        SELECT l.name, CAST(CAST(l.sequence AS regclass) AS text) AS sequence
        FROM   links l
        JOIN   pg_catalog.pg_class s ON s.oid = l.sequence AND s.relkind = 'S'
        ORDER BY l.name, l.sequence
        SQL;

    private const TIME_TYPES = [
        Column::TYPE_DATE,
        Column::TYPE_TIME,
        Column::TYPE_TIMESTAMP,
        Column::TYPE_TIMESTAMPTZ,
    ];

    /**
     * A list of values with one cast, for example ARRAY['a'::character varying]::text[], out of a text and out
     * of a name with quotes (#747). In a column and in a partition key, the list is in parentheses (#800). The
     * parentheses of a function have its name before them.
     */
    private const VARCHAR_LIST = '/(?:\'(?:[^\']++|\'\')*+\'|"(?:[^"]++|"")*+")(*SKIP)(*FAIL)'
        . '|((?<![\w"])\()?(ARRAY\[' . self::VARCHAR_VALUE . '(?:, ' . self::VARCHAR_VALUE . ')*+)\]'
        . '(?(1)\))::text\[\]/';

    private const VARCHAR_VALUE = '(?:\((?:\'(?:[^\']++|\'\')*+\'|NULL)::text\)'
        . '|(?:\'(?:[^\']++|\'\')*+\'|NULL)(?:::text)?)::character varying(?:\(\d+\))?';

    /**
     * The bound of a partition with each moment in UTC. A bound has no casts, so a text that looks
     * like a moment also changes: only for a key with no column of a text type (#717).
     */
    public function boundInUtc(string $bound): string
    {
        return $this->momentsInUtc($bound, '');
    }

    /**
     * A value of a BYTEA column is a hex literal: a text into BYTEA is read in the escape format,
     * so a backslash changes the bytes, and a text cannot have a 0x00 byte (#609). The E prefix
     * makes the literal the same with standard_conforming_strings on or off.
     */
    public function dataLiteral(AdapterInterface $adapter, ?string $type, string $value): string
    {
        if ($type !== null && $this->normalType($type) === Column::TYPE_BLOB) {
            return "E'\\\\x" . bin2hex($value) . "'::bytea";
        }

        return parent::dataLiteral($adapter, $type, $value);
    }

    public function defaultSchema(string $dbname): string
    {
        return 'public';
    }

    /**
     * The clause also permits the values of a GENERATED ALWAYS column. PostgreSQL accepts it for
     * a table with no identity column (#573).
     */
    public function insertOverride(): string
    {
        return ' OVERRIDING SYSTEM VALUE';
    }

    /**
     * PostgreSQL keeps the case of a quoted name, and cuts a long name (#774)
     */
    public function isSameTableName(?AdapterInterface $adapter, string $first, string $second): bool
    {
        return $this->cutName($first) === $this->cutName($second);
    }

    /**
     * A sequence that is ahead of the values stays, as does one that counts down. setval() refuses
     * a value over the maximum of the sequence, so such a value moves it to its maximum (#573).
     */
    public function moveSequences(AdapterInterface $adapter, string $table): void
    {
        foreach ($adapter->fetchAll(self::SEQUENCES_SQL, ['table' => $table]) as $column) {
            $adapter->execute(
                'SELECT setval(CAST(s.tableoid AS regclass), LEAST(m.value, q.seqmax))'
                . ' FROM (SELECT MAX(' . $column['name'] . ') AS value FROM ' . $table . ') m'
                . ' CROSS JOIN ' . $column['sequence'] . ' s'
                . ' JOIN pg_catalog.pg_sequence q ON q.seqrelid = s.tableoid'
                . ' WHERE q.seqincrement > 0 AND m.value >= s.last_value'
            );
        }
    }

    /**
     * PostgreSQL shows a moment in the time zone of the session: the normal form is in UTC (#717). It shows a list
     * on a VARCHAR column with one cast, and after a round trip with a cast for each value: the normal form is the
     * second text (#747, #800).
     */
    public function normalExpression(string $expression): string
    {
        return (string) preg_replace_callback(
            self::VARCHAR_LIST,
            static fn (array $match): string
                => (string) preg_replace(
                    '/' . self::VARCHAR_VALUE . '/',
                    $match[1] === '' ? '$0::text' : '($0)::text',
                    $match[2]
                ) . ']',
            $this->momentsInUtc($expression, self::MOMENT_CAST)
        );
    }

    /**
     * The server reads a date or time in many forms, for example 2026-01-02 for a TIMESTAMP, and stores
     * one form (#719). The time function is not such a text.
     *
     * generate of an earlier version wrote only the text of a literal of another type than the column: a file
     * with this text, or with the same moment, keeps the default of the table (#721).
     */
    public function storedDefault(Column $column, Column $live, AdapterInterface $adapter): mixed
    {
        $type    = $this->normalType($column->getType());
        $default = (string) $column->getDefault();
        if (
            $live->isDefaultExpression()
            && preg_match(self::TIME_LITERAL, (string) $live->getDefault(), $matches) === 1
            && $this->momentInUtc(Column::TYPE_TIMESTAMPTZ, $matches['text'])
                === $this->momentInUtc(Column::TYPE_TIMESTAMPTZ, $default)
        ) {
            return $this->normalizeColumn($live, $adapter)->getDefault();
        }

        if (
            $column->isDefaultExpression()
            || !in_array($type, self::TIME_TYPES, true)
            || preg_match('/^(?:CURRENT_TIMESTAMP|NOW\()/i', $default) === 1
        ) {
            return parent::storedDefault($column, $live, $adapter);
        }

        return $this->momentInUtc($type, $adapter->fetchOne(
            'SELECT CAST(CAST(? AS ' . $this->ddlType($type) . ') AS TEXT) AS value',
            [$default]
        )['value']);
    }

    /**
     * PostgreSQL 11 shows all the digits only with 3, and a later version with each number above 0. In a
     * transaction, the change is LOCAL: a number that the user set only for the transaction ends with it (#788).
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function withAllDigits(AdapterInterface $adapter, callable $callback): mixed
    {
        $digits = (int) $adapter->fetchOne("SELECT current_setting('extra_float_digits') AS value")['value'];
        $set    = $adapter->getConnection()->inTransaction() ? 'SET LOCAL' : 'SET';
        $adapter->execute($set . ' extra_float_digits = 3');

        return $this->putBackAfter(
            $callback,
            static fn () => $adapter->execute($set . ' extra_float_digits = ' . $digits)
        );
    }

    /**
     * PostgreSQL shows the default of a BOOLEAN column as true or false, also for each other text
     * that it takes for a boolean, for example 'off' (#683). Column gives 1 or 0 for true or false
     * (#687). PostgreSQL shows a moment in the time zone of the session: the normal form is in UTC
     * (#701).
     */
    protected function normalDefault(string $type, mixed $value): mixed
    {
        $text = $type === Column::TYPE_BOOLEAN && is_scalar($value) ? strtolower(trim((string) $value)) : null;

        return match ($text) {
            '1', 'on', 't', 'y', 'yes' => 1,
            '0', 'f', 'n', 'no', 'off' => 0,
            default                    => parent::normalDefault($type, $this->momentInUtc($type, $value)),
        };
    }

    /**
     * PostgreSQL shows the default collation of an expression only when its column has another one: the
     * column of a new table does not have it (#794)
     */
    protected function normalIndexText(string $text): string
    {
        return (string) preg_replace(
            '/ COLLATE ' . self::DEFAULT_COLLATION . '\z/',
            '',
            parent::normalIndexText($text)
        );
    }

    /**
     * A REAL column is TYPE_FLOAT with the size 24, with no scale. Each other FLOAT is DOUBLE
     * PRECISION, as before: a file of 5.x has TYPE_FLOAT with no size for a DOUBLE PRECISION
     * column (#389, #527).
     */
    protected function normalStorage(Column $column): array
    {
        if (strtolower($column->getType()) === Column::TYPE_FLOAT && (int) $column->getSize() === self::REAL_SIZE) {
            return [Column::TYPE_FLOAT, self::REAL_SIZE, null];
        }

        return parent::normalStorage($column);
    }

    /**
     * PostgreSQL shows the time function in one form on each column type: NOW() as now(),
     * CURRENT_TIMESTAMP (also with ()) as CURRENT_TIMESTAMP, and current_timestamp(n) as
     * CURRENT_TIMESTAMP(n). These are the same forms as in
     * AbstractAdapter::isCurrentTimestampDefault() and Postgresql::functionDefaultSql(): a change
     * of one must also change the others.
     */
    protected function normalTime(string $type, mixed $value): mixed
    {
        if (!is_string($value)) {
            return parent::normalTime($type, $value);
        }

        if (strcasecmp($value, 'NOW()') === 0) {
            return 'now()';
        }

        if (preg_match('/^CURRENT_TIMESTAMP(?:\((\d?)\))?$/i', $value, $matches) !== 1) {
            return parent::normalTime($type, $value);
        }

        $precision = $matches[1] ?? '';

        return $precision === '' ? 'CURRENT_TIMESTAMP' : 'CURRENT_TIMESTAMP(' . $precision . ')';
    }

    protected function putBackForeignKeyChecks(AdapterInterface $adapter, string $previous): void
    {
        $adapter->execute('SET session_replication_role = ' . $adapter->quote($previous));
    }

    /**
     * @throws RuntimeException
     */
    protected function turnOffForeignKeyChecks(AdapterInterface $adapter): string
    {
        $previous = (string) $adapter->fetchOne("SELECT current_setting('session_replication_role') AS role")['role'];
        try {
            $adapter->execute("SET session_replication_role = 'replica'");
        } catch (PDOException $exception) {
            // A role that is not a superuser, and has no SET privilege on the parameter (D2.2)
            if ($exception->getCode() === '42501') {
                throw new SkipForeignChecksNeedsPrivilege($exception);
            }

            throw $exception;
        }

        return $previous;
    }

    /**
     * The part of a name that PostgreSQL keeps: it cuts between two characters. A name that is not UTF-8 is from a
     * database with one byte for each character.
     */
    private function cutName(string $name): string
    {
        return mb_check_encoding($name, 'UTF-8')
            ? mb_strcut($name, 0, self::NAME_BYTES, 'UTF-8')
            : substr($name, 0, self::NAME_BYTES);
    }

    /**
     * The moment in UTC of a full moment with its offset, as PostgreSQL writes it. generate of an
     * earlier version wrote TYPE_TIMESTAMP for a TIMESTAMPTZ column (#667). Another text does not
     * change (#701).
     */
    private function momentInUtc(string $type, mixed $value): mixed
    {
        if (
            !in_array($type, [Column::TYPE_TIMESTAMP, Column::TYPE_TIMESTAMPTZ], true)
            || !is_string($value)
            || preg_match('/\A' . self::MOMENT . '\z/', $value) !== 1
        ) {
            return $value;
        }

        // PHP reads a day that does not exist as a later day: such a text does not change
        $moment = date_create_immutable($value);
        if ($moment === false || $moment->format('Y-m-d') !== substr($value, 0, 10)) {
            return $value;
        }

        $text = $moment->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');

        // PostgreSQL has no year 0000: a moment before the year 0001 in UTC does not change
        return $text < '0001' ? $value : rtrim(rtrim($text, '0'), '.') . '+00';
    }

    /**
     * The SQL with each literal of a moment in UTC, when $cast (a pattern) comes after the literal
     */
    private function momentsInUtc(string $sql, string $cast): string
    {
        return (string) preg_replace_callback(
            "/'\K" . self::MOMENT . "(?='" . $cast . ')/',
            fn (array $match): string => (string) $this->momentInUtc(Column::TYPE_TIMESTAMPTZ, $match[0]),
            $sql
        );
    }
}
