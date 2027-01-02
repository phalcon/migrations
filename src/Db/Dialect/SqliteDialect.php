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

use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Adapter\Sqlite;
use Phalcon\Migrations\Db\Column;

use function array_intersect;
use function array_values;
use function bin2hex;
use function in_array;
use function preg_match;
use function str_contains;
use function str_replace;
use function strcasecmp;
use function strtolower;
use function strtoupper;

/**
 * The rules of SQLite
 *
 * @internal
 */
final class SqliteDialect extends AbstractDialect
{
    // SQLite writes no NOT NULL for the INTEGER PRIMARY KEY column
    protected const AUTO_INCREMENT_NOT_NULL = true;

    /**
     * SQLite cannot drop or add a foreign key or the primary key of a table
     * that exists
     */
    protected const CHANGES_KEYS = false;

    protected const DDL_TYPES = [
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

    protected const DDL_WRITES_SIZE = false;

    protected const DEFAULT_COLLATION = 'BINARY';

    /**
     * The DDL can be a part of a transaction: a version is one transaction (#350)
     */
    protected const HAS_TRANSACTIONAL_DDL = true;

    protected const KEEPS_COMMENT = false;

    /**
     * SQLite gives a foreign key with no name
     */
    protected const KEEPS_FOREIGN_KEY_NAMES = false;

    protected const KEEPS_ON_UPDATE = false;

    protected const KEEPS_UNSIGNED = false;

    /**
     * SQLite lists a primary key as an index only for more than one column
     */
    protected const LISTS_ONE_COLUMN_PRIMARY_KEY = false;

    protected const NORMAL_TYPES = [
        Column::TYPE_BIGINTEGER    => Column::TYPE_INTEGER,
        Column::TYPE_BIT           => Column::TYPE_INTEGER,
        Column::TYPE_BOOLEAN       => Column::TYPE_INTEGER,
        // A CHARACTER column has the text affinity, and it reads as TEXT (#582)
        Column::TYPE_CHAR          => Column::TYPE_TEXT,
        Column::TYPE_DOUBLE        => Column::TYPE_FLOAT,
        Column::TYPE_ENUM          => Column::TYPE_TEXT,
        Column::TYPE_JSON          => Column::TYPE_TEXT,
        Column::TYPE_JSONB         => Column::TYPE_TEXT,
        Column::TYPE_LONGBLOB      => Column::TYPE_BLOB,
        Column::TYPE_LONGTEXT      => Column::TYPE_TEXT,
        Column::TYPE_MEDIUMBLOB    => Column::TYPE_BLOB,
        Column::TYPE_MEDIUMINTEGER => Column::TYPE_INTEGER,
        Column::TYPE_MEDIUMTEXT    => Column::TYPE_TEXT,
        Column::TYPE_SMALLINTEGER  => Column::TYPE_INTEGER,
        Column::TYPE_TIME          => Column::TYPE_TEXT,
        Column::TYPE_TIMESTAMP     => Column::TYPE_DATETIME,
        Column::TYPE_TINYBLOB      => Column::TYPE_BLOB,
        Column::TYPE_TINYINTEGER   => Column::TYPE_INTEGER,
        Column::TYPE_TINYTEXT      => Column::TYPE_TEXT,
        // D1.2
        Column::TYPE_VARCHAR       => Column::TYPE_TEXT,
    ];

    protected const READ_TYPES = [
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

    // The DDL writes no size
    /**
     * SQLite has no schema: a foreign key gives the schema ''
     */
    protected const REFERENCES_HAVE_SCHEMA = false;

    protected const STORES_SIZE = false;

    /**
     * quote() cuts a value at its first 0x00 byte (PHP 8.4 and earlier) or stops (PHP 8.5 and
     * later). Thus a value of a text column with a 0x00 byte is a cast of a blob literal, which
     * keeps the storage class text (#611). A value of another column with a 0x00 byte, or with
     * bytes that are not valid UTF-8, is a blob literal (#607, #611). Another value is a text, as
     * before: the data file does not keep the storage class, and such a value is usually a text or
     * a number. A field with no column has no rule. An infinite number is INF in the data file, and SQLite
     * reads INF as a text: a number out of the range of a float is this number (#788).
     */
    public function dataLiteral(AdapterInterface $adapter, ?string $type, string $value): string
    {
        if ($type === null) {
            return parent::dataLiteral($adapter, $type, $value);
        }

        $hasNul = str_contains($value, "\0");
        $isText = $this->normalType($type) === Column::TYPE_TEXT;
        if ($isText && $hasNul) {
            return "CAST(X'" . bin2hex($value) . "' AS TEXT)";
        }

        if (!$isText && ($hasNul || preg_match('//u', $value) !== 1)) {
            return "X'" . bin2hex($value) . "'";
        }

        $isNumber = in_array(
            $this->normalType($type),
            [Column::TYPE_DECIMAL, Column::TYPE_FLOAT, Column::TYPE_INTEGER],
            true
        );
        if ($isNumber && ($value === 'INF' || $value === '-INF')) {
            return str_replace('INF', '9e999', $value);
        }

        return parent::dataLiteral($adapter, $type, $value);
    }

    public function defaultSchema(string $dbname): ?string
    {
        return null;
    }

    /**
     * A column of each type can hold a text: the data file keeps an empty value of each column as
     * an empty field, and the read gives it as an empty text (#615)
     */
    public function hasDataTypeRules(): bool
    {
        return false;
    }

    /**
     * SQLite ignores the case of a table name
     */
    public function isSameTableName(?AdapterInterface $adapter, string $first, string $second): bool
    {
        return strcasecmp($first, $second) === 0;
    }

    /**
     * SQLite compares column names in any case of an ASCII letter only: 'É' is not 'é' (#578)
     */
    public function normalColumnName(string $name): string
    {
        return strtolower($name);
    }

    /**
     * A declared name that is not in the list gets the type of its affinity, with the rules of
     * SQLite in their order: a column of that type stores the values in the same way (#582). A
     * column with no type has the BLOB affinity.
     *
     * @see https://www.sqlite.org/datatype3.html
     */
    public function readType(string $databaseType): string
    {
        $name = strtolower($databaseType);

        return static::READ_TYPES[$name] ?? match (true) {
            str_contains($name, 'int') => Column::TYPE_INTEGER,
            str_contains($name, 'char'), str_contains($name, 'clob'), str_contains($name, 'text') => Column::TYPE_TEXT,
            $name === '', str_contains($name, 'blob') => Column::TYPE_BLOB,
            str_contains($name, 'real'), str_contains($name, 'floa'), str_contains($name, 'doub') => Column::TYPE_FLOAT,
            default => Column::TYPE_DECIMAL,
        };
    }

    /**
     * An adapter of another class gets no check and no read
     */
    public function undroppableColumns(AdapterInterface $adapter, string $schema, string $table, array $columns): array
    {
        if ($columns === [] || !$adapter instanceof Sqlite) {
            return [];
        }

        return array_values(array_intersect($columns, $adapter->listKeyColumns($schema, $table)));
    }

    /**
     * The read gives each declared type the type of its affinity: no type is unknown (#582)
     */
    public function unknownColumnTypes(AdapterInterface $adapter, string $schema, string $table): array
    {
        return [];
    }

    /**
     * The case of the letters in the name of a collation does not count
     */
    protected function normalCollation(string $collation): string
    {
        return parent::normalCollation(strtoupper($collation));
    }

    protected function putBackForeignKeyChecks(AdapterInterface $adapter, string $previous): void
    {
        $adapter->execute('PRAGMA foreign_keys = ' . ((int) $previous === 1 ? 'ON' : 'OFF'));
    }

    protected function turnOffForeignKeyChecks(AdapterInterface $adapter): string
    {
        $previous = (string) $adapter->fetchOne('PRAGMA foreign_keys')['foreign_keys'];
        $adapter->execute('PRAGMA foreign_keys = OFF');

        return $previous;
    }
}
