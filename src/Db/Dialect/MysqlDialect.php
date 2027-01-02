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
use Phalcon\Migrations\Db\Adapter\Mysql;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\DataFile;
use Throwable;
use WeakMap;

use function array_column;
use function array_keys;
use function array_map;
use function implode;
use function in_array;
use function intdiv;
use function is_scalar;
use function is_string;
use function ltrim;
use function mb_convert_case;
use function min;
use function preg_match;
use function preg_match_all;
use function str_ends_with;
use function str_replace;
use function str_split;
use function strcasecmp;
use function strlen;
use function strtolower;
use function strtoupper;
use function substr;

/**
 * The rules of MySQL
 *
 * @internal
 */
final class MysqlDialect extends AbstractDialect
{
    /**
     * One name of the time function, with or without a precision: CURRENT_TIMESTAMP, LOCALTIME,
     * LOCALTIMESTAMP, NOW(), in any case (#537). The SQL of a column uses it too (#653).
     */
    public const TIME_FUNCTION = '/^(?:CURRENT_TIMESTAMP|LOCALTIME(?:STAMP)?|NOW(?=\())(?:\((\d?)\))?$/i';

    protected const DDL_NO_SIZE = [
        Column::TYPE_BLOB,
        Column::TYPE_BOOLEAN,
        Column::TYPE_DATE,
        Column::TYPE_DOUBLE,
        Column::TYPE_FLOAT,
        Column::TYPE_JSON,
        Column::TYPE_LONGBLOB,
        Column::TYPE_LONGTEXT,
        Column::TYPE_MEDIUMBLOB,
        Column::TYPE_MEDIUMTEXT,
        Column::TYPE_TEXT,
        Column::TYPE_TINYBLOB,
        Column::TYPE_TINYTEXT,
        Column::TYPE_YEAR,
    ];

    protected const DDL_TYPES = [
        Column::TYPE_BIGINTEGER   => 'BIGINT',
        Column::TYPE_BINARY       => 'BINARY',
        Column::TYPE_BIT          => 'BIT',
        Column::TYPE_BLOB         => 'BLOB',
        Column::TYPE_BOOLEAN      => 'TINYINT(1)',
        Column::TYPE_CHAR         => 'CHAR',
        Column::TYPE_DATE         => 'DATE',
        Column::TYPE_DATETIME     => 'DATETIME',
        Column::TYPE_DECIMAL      => 'DECIMAL',
        Column::TYPE_DOUBLE       => 'DOUBLE',
        Column::TYPE_ENUM         => 'ENUM',
        Column::TYPE_FLOAT        => 'FLOAT',
        Column::TYPE_INTEGER      => 'INT',
        Column::TYPE_JSON         => 'JSON',
        Column::TYPE_JSONB        => 'JSON',
        Column::TYPE_LONGBLOB     => 'LONGBLOB',
        Column::TYPE_LONGTEXT     => 'LONGTEXT',
        Column::TYPE_MEDIUMBLOB   => 'MEDIUMBLOB',
        Column::TYPE_MEDIUMINTEGER => 'MEDIUMINT',
        Column::TYPE_MEDIUMTEXT   => 'MEDIUMTEXT',
        Column::TYPE_SET          => 'SET',
        Column::TYPE_SMALLINTEGER => 'SMALLINT',
        Column::TYPE_TEXT         => 'TEXT',
        Column::TYPE_TIME         => 'TIME',
        Column::TYPE_TIMESTAMP    => 'TIMESTAMP',
        Column::TYPE_TINYBLOB     => 'TINYBLOB',
        Column::TYPE_TINYINTEGER  => 'TINYINT',
        Column::TYPE_TINYTEXT     => 'TINYTEXT',
        Column::TYPE_VARBINARY    => 'VARBINARY',
        Column::TYPE_VARCHAR      => 'VARCHAR',
        Column::TYPE_YEAR         => 'YEAR',
    ];

    protected const DEFAULT_SIZES = [
        Column::TYPE_BINARY  => 1,
        Column::TYPE_BIT     => 1,
        Column::TYPE_CHAR    => 1,
        Column::TYPE_DECIMAL => 10,
    ];

    /**
     * A time type with no precision has the precision 0 (#339)
     */
    protected const IMPLIED_SIZES = [
        Column::TYPE_DATETIME  => 0,
        Column::TYPE_TIME      => 0,
        Column::TYPE_TIMESTAMP => 0,
    ];

    // The PRIMARY index holds the primary key
    /**
     * MySQL makes an index for a foreign key, and keeps it after the drop of
     * the foreign key
     */
    protected const KEEPS_FOREIGN_KEY_INDEX = true;

    protected const KEEPS_PRIMARY = false;

    protected const NORMAL_TYPES = [
        Column::TYPE_JSONB => Column::TYPE_JSON,
    ];

    protected const QUOTE = '`';

    protected const READ_TYPES = [
        'bigint'            => Column::TYPE_BIGINTEGER,
        'binary'            => Column::TYPE_BINARY,
        'bit'               => Column::TYPE_BIT,
        'blob'              => Column::TYPE_BLOB,
        'char'              => Column::TYPE_CHAR,
        'date'              => Column::TYPE_DATE,
        'datetime'          => Column::TYPE_DATETIME,
        'decimal'           => Column::TYPE_DECIMAL,
        'double'            => Column::TYPE_DOUBLE,
        'enum'              => Column::TYPE_ENUM,
        'float'             => Column::TYPE_FLOAT,
        'int'               => Column::TYPE_INTEGER,
        'json'              => Column::TYPE_JSON,
        'longblob'          => Column::TYPE_LONGBLOB,
        'longtext'          => Column::TYPE_LONGTEXT,
        'mediumblob'        => Column::TYPE_MEDIUMBLOB,
        'mediumint'         => Column::TYPE_MEDIUMINTEGER,
        'mediumtext'        => Column::TYPE_MEDIUMTEXT,
        'set'               => Column::TYPE_SET,
        'smallint'          => Column::TYPE_SMALLINTEGER,
        'text'              => Column::TYPE_TEXT,
        'time'              => Column::TYPE_TIME,
        'timestamp'         => Column::TYPE_TIMESTAMP,
        'tinyblob'          => Column::TYPE_TINYBLOB,
        'tinyint'           => Column::TYPE_TINYINTEGER,
        'tinytext'          => Column::TYPE_TINYTEXT,
        'varbinary'         => Column::TYPE_VARBINARY,
        'varchar'           => Column::TYPE_VARCHAR,
        'year'              => Column::TYPE_YEAR,
        // TINYINT(1) is a boolean (the extended type of the read)
        'tinyint(1)'        => Column::TYPE_BOOLEAN,
    ];

    /**
     * REPEATABLE READ also when the server default is another level: with READ COMMITTED,
     * each read has its own snapshot (#345). Not READ ONLY: such a transaction refuses the
     * temporary table of the column read (#703).
     */
    protected const SNAPSHOT_SQL = [
        'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ',
        'START TRANSACTION WITH CONSISTENT SNAPSHOT',
    ];

    /**
     * The time types keep their size: the database stores the precision (#339)
     */
    protected const STORED_NO_SIZE = [
        Column::TYPE_BLOB,
        Column::TYPE_BOOLEAN,
        Column::TYPE_DATE,
        Column::TYPE_DOUBLE,
        Column::TYPE_ENUM,
        Column::TYPE_FLOAT,
        Column::TYPE_JSON,
        Column::TYPE_LONGBLOB,
        Column::TYPE_LONGTEXT,
        Column::TYPE_MEDIUMBLOB,
        Column::TYPE_MEDIUMTEXT,
        Column::TYPE_SET,
        Column::TYPE_TEXT,
        Column::TYPE_TINYBLOB,
        Column::TYPE_TINYTEXT,
        // MySQL 8.0.19 and later make YEAR(4) as YEAR (#582)
        Column::TYPE_YEAR,
    ];

    private const TIME_TYPES = [
        Column::TYPE_DATE,
        Column::TYPE_DATETIME,
        Column::TYPE_TIME,
        Column::TYPE_TIMESTAMP,
    ];

    /**
     * The code of the message for a text that is not a correct date or time
     */
    private const TRUNCATED_TIME = 1292;

    /**
     * One value of an ENUM or a SET in quotes, with two quotes for a quote, and the comma to the
     * next value (#675). The possessive form does not go back into a value, so a long value does not
     * stop the pattern (#588).
     */
    private const VALUE = '/\G\s*([\'"])((?:(?!\1)[^\\\\]|\1\1)*+)\1\s*(?:,(?!\s*\z)|\z)/';

    /**
     * @var WeakMap<AdapterInterface, int>|null The lower_case_table_names of the server, by adapter
     */
    private static ?WeakMap $lowerCaseTableNames = null;

    /**
     * @var WeakMap<AdapterInterface, array<string, string>>|null The names in the lower case of the server, by adapter
     */
    private static ?WeakMap $lowerTableNames = null;

    /**
     * The default of the SQL for a moment in UTC: the time of the session, because MariaDB refuses the offset, and
     * MySQL has it from 8.0.19. This time can be another moment: in the hour that comes two times at the end of
     * the summer time, or out of the range of a TIMESTAMP. The offset then stays, so MariaDB stops (#725).
     */
    public static function sessionDefault(AdapterInterface $adapter, string $moment): string
    {
        $time = self::convertMoment($adapter, $moment);

        return $time !== null && self::convertMoment($adapter, $time) === $moment ? $time : $moment;
    }

    /**
     * A moment in UTC with its offset as the time of the session, or a time of the session as such a moment
     * (#725). Null for a text that is no time.
     */
    private static function convertMoment(AdapterInterface $adapter, string $text): ?string
    {
        $isUtc = str_ends_with($text, DataFile::UTC);
        $time  = $adapter->quote($isUtc ? substr($text, 0, -strlen(DataFile::UTC)) : $text);
        $utc   = $adapter->quote(DataFile::UTC);
        $zones = $isUtc ? $utc . ', @@session.time_zone' : '@@session.time_zone, ' . $utc;
        $value = $adapter->fetchOne("SELECT CONVERT_TZ({$time}, {$zones}) AS value")['value'];

        return is_string($value) ? $value . ($isUtc ? '' : DataFile::UTC) : null;
    }

    /**
     * The bits of a number in decimal digits, with no zeros at the start. A BIT(64) value can be
     * over PHP_INT_MAX: the division by 2 is on the digits (#603).
     */
    private static function decimalBits(string $digits): string
    {
        $bits = '';
        do {
            $half  = '';
            $carry = 0;
            foreach (str_split($digits) as $digit) {
                $carry = $carry * 10 + (int) $digit;
                $half .= intdiv($carry, 2);
                $carry %= 2;
            }

            $bits   = $carry . $bits;
            $digits = ltrim($half, '0');
        } while ($digits !== '');

        return $bits;
    }

    /**
     * A moment of the data file with no offset: MariaDB refuses the offset, and the session is in
     * UTC (#707). A number of a BIT column with no quotes: from a text, the server takes the codes of
     * the characters (#765).
     */
    public function dataLiteral(AdapterInterface $adapter, ?string $type, string $value): string
    {
        if ($type === Column::TYPE_BIT && preg_match('/\A\d+\z/', $value) === 1) {
            return $value;
        }

        return $adapter->quote(
            $type === Column::TYPE_TIMESTAMP && str_ends_with($value, DataFile::UTC)
                ? substr($value, 0, -strlen(DataFile::UTC))
                : $value
        );
    }

    public function defaultSchema(string $dbname): string
    {
        return $dbname;
    }

    /**
     * When the callback throws, an error of the put-back is ignored: the caller gets the first
     * error (#707)
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function inUtc(AdapterInterface $adapter, callable $callback): mixed
    {
        $putBack = 'SET time_zone = '
            . $adapter->quote((string) $adapter->fetchOne('SELECT @@session.time_zone AS value')['value']);
        $adapter->execute('SET time_zone = ' . $adapter->quote(DataFile::UTC));
        try {
            $result = $callback();
        } catch (Throwable $exception) {
            try {
                $adapter->execute($putBack);
            } catch (Throwable) {
                // The first error is the error that the caller gets
            }

            throw $exception;
        }

        $adapter->execute($putBack);

        return $result;
    }

    /**
     * MySQL with lower_case_table_names 0 keeps the case of a table name; 1
     * and 2 do not. With no adapter, the case does not matter.
     */
    public function isSameTableName(?AdapterInterface $adapter, string $first, string $second): bool
    {
        if ($adapter === null) {
            return strcasecmp($first, $second) === 0;
        }

        if ($this->lowerCaseTableNames($adapter) === 0) {
            return $first === $second;
        }

        return $this->lowerTableName($adapter, $first) === $this->lowerTableName($adapter, $second);
    }

    /**
     * The server shows a FLOAT with 6 digits, and a FLOAT(M,D) with D decimals, which are all its digits (#784)
     */
    public function isShortFloat(Column $column): bool
    {
        return $column->getType() === Column::TYPE_FLOAT && $column->getScale() === null;
    }

    /**
     * A value with no offset comes from an older version or from the user (#707)
     */
    public function isUtcRow(array $types, array $line): ?bool
    {
        $result = null;
        foreach (array_keys($types, Column::TYPE_TIMESTAMP, true) as $position) {
            $value = $line[$position] ?? null;
            if ($value !== null) {
                $result = $result === true || str_ends_with($value, DataFile::UTC);
            }
        }

        return $result;
    }

    /**
     * MySQL compares column names in any case, also the case of a letter that is not ASCII (#578). It
     * compares one letter at a time: mb_strtolower() changes an I with a dot to two characters, and, on
     * PHP 8.3 and later, a sigma at the end of a word to another letter (#739).
     */
    public function normalColumnName(string $name): string
    {
        return mb_convert_case($name, MB_CASE_LOWER_SIMPLE, 'UTF-8');
    }

    /**
     * The server reads a date or time in many forms, for example 2026-01-02 for a DATETIME, and stores one form
     * (#749).
     *
     * MariaDB gives the moment of a TIMESTAMP default in UTC, and MySQL the time of the session that made it.
     * The file can have the other form: a file of an earlier version, or a file of the other server (#725).
     * The compare is first in the time of the session, where one text can be two moments: the end of the summer
     * time.
     */
    public function storedDefault(Column $column, Column $live, AdapterInterface $adapter): mixed
    {
        $type    = $this->normalType($column->getType());
        $default = parent::storedDefault($column, $live, $adapter);
        if ($default === null || $column->isDefaultExpression() || !in_array($type, self::TIME_TYPES, true)) {
            return $default;
        }

        $default     = $this->storedTime($adapter, $column, (string) $default);
        $liveDefault = (string) $live->getDefault();
        $isLiveUtc   = str_ends_with($liveDefault, DataFile::UTC);
        if ($type !== Column::TYPE_TIMESTAMP || str_ends_with($default, DataFile::UTC) === $isLiveUtc) {
            return $default;
        }

        if ($isLiveUtc && self::convertMoment($adapter, $liveDefault) === $default) {
            return $liveDefault;
        }

        return self::convertMoment($adapter, $default) ?? $default;
    }

    /**
     * A DATETIME has no time zone (#707)
     */
    public function utcTypes(): array
    {
        return [Column::TYPE_TIMESTAMP];
    }

    /**
     * MySQL shows the default of a BIT column as a bit literal with a small b and no zeros at the
     * start, for example b'101' for B'0101' (#577). A number of 0 or more, in decimal digits, is
     * the bit literal of its value: 5 is b'101' (#603). MySQL shows the hex digits of a BINARY or
     * VARBINARY default in upper case (#639). A year with one or two digits is a year from 1970 to 2069
     * (#749).
     */
    protected function normalDefault(string $type, mixed $value): mixed
    {
        if ($type === Column::TYPE_BIT && is_scalar($value)) {
            $text = (string) $value;
            if (preg_match('/\A\d+\z/', $text) === 1) {
                return "b'" . self::decimalBits($text) . "'";
            }

            if (preg_match("/\\Ab'0*([01]+)'\\z/i", $text, $matches) === 1) {
                return "b'" . $matches[1] . "'";
            }
        }

        if (
            in_array($type, [Column::TYPE_BINARY, Column::TYPE_VARBINARY], true)
            && is_string($value)
            && preg_match('/\A0x([0-9a-fA-F]+)\z/', $value, $matches) === 1
        ) {
            return '0x' . strtoupper($matches[1]);
        }

        if ($type === Column::TYPE_YEAR && preg_match('/\A\d{1,2}\z/', (string) $value) === 1) {
            return (string) ((int) $value + ((int) $value < 70 ? 2000 : 1900));
        }

        return parent::normalDefault($type, $value);
    }

    /**
     * MySQL shows each name of the time function in an expression as now() or now(n), MariaDB as
     * current_timestamp() or current_timestamp(n), on each column type. The precision 0 is no
     * precision. The normal form of such an expression is now() or now(n). With a MariaDB adapter,
     * on a DATETIME or TIMESTAMP column, it is the plain function, because MariaDB stores it so
     * (#571). With a MySQL adapter, the plain function with a smaller precision than the column is
     * the expression now(n): MySQL refuses the plain form, which a MariaDB file can have (#636).
     */
    protected function normalDefinition(Column $column, ?AdapterInterface $adapter): array
    {
        $definition = parent::normalDefinition($column, $adapter);
        if (in_array($definition['type'], [Column::TYPE_ENUM, Column::TYPE_SET], true)) {
            $definition['options'] ??= $this->valuesOfSize($column->getSize());
        }

        // TINYINT(1) has two types in a file, and the read gives BOOLEAN for it. MySQL 8.0.19 and later
        // do not show the (1) of an unsigned column: the read gives TINYINTEGER. MariaDB shows it (#677).
        $isTinyint = $definition['type'] === Column::TYPE_TINYINTEGER;
        if ($definition['type'] === Column::TYPE_BOOLEAN || ($isTinyint && $column->getSize() === 1)) {
            $isHidden           = $column->isUnsigned() && $adapter instanceof Mysql && !$adapter->isMariadb();
            $definition['type'] = $isHidden ? Column::TYPE_TINYINTEGER : Column::TYPE_BOOLEAN;
        }

        $default = $definition['default'] ?? null;
        if (!is_string($default) || preg_match(self::TIME_FUNCTION, $default, $matches) !== 1) {
            return $definition;
        }

        [$type, $size] = $this->normalStorage($column);
        $precision     = (int) ($matches[1] ?? 0);
        $isTimeColumn  = in_array($type, [Column::TYPE_DATETIME, Column::TYPE_TIMESTAMP], true);
        if (!$column->isDefaultExpression()) {
            // Another precision that is not the precision of the column is an error of the file: it
            // stays the plain function, and MySQL refuses it
            if (
                $isTimeColumn
                && $precision > 0
                && $precision < (int) $size
                && $adapter instanceof Mysql
                && !$adapter->isMariadb()
            ) {
                $definition['default']           = 'now(' . $precision . ')';
                $definition['defaultExpression'] = true;
            }

            return $definition;
        }

        // MariaDB stores the plain function on a DATETIME or TIMESTAMP column, with the precision
        // of the column for no precision and for a bigger precision
        if ($isTimeColumn && $adapter instanceof Mysql && $adapter->isMariadb()) {
            $precision = $precision === 0 ? (int) $size : min($precision, (int) $size);

            $definition['default']           = $this->normalTime($type, 'CURRENT_TIMESTAMP(' . $precision . ')');
            $definition['defaultExpression'] = false;

            return $definition;
        }

        $definition['default'] = $precision > 0 ? 'now(' . $precision . ')' : 'now()';

        return $definition;
    }

    /**
     * MySQL shows the time function as CURRENT_TIMESTAMP, MariaDB as current_timestamp(). Both
     * store each name of the function in this form, also NOW(), LOCALTIME, LOCALTIMESTAMP and the
     * precision 0: the normal form is CURRENT_TIMESTAMP or CURRENT_TIMESTAMP(n) (#537). Only a
     * DATETIME or TIMESTAMP column has the function: on another column, the name is a text (#526).
     */
    protected function normalTime(string $type, mixed $value): mixed
    {
        if (
            !is_string($value)
            || !in_array($type, [Column::TYPE_DATETIME, Column::TYPE_TIMESTAMP], true)
            || preg_match(self::TIME_FUNCTION, $value, $matches) !== 1
        ) {
            return $value;
        }

        $precision = (int) ($matches[1] ?? 0);

        return $precision > 0 ? 'CURRENT_TIMESTAMP(' . $precision . ')' : 'CURRENT_TIMESTAMP';
    }

    protected function putBackForeignKeyChecks(AdapterInterface $adapter, string $previous): void
    {
        $adapter->execute('SET FOREIGN_KEY_CHECKS=' . (int) $previous);
    }

    protected function turnOffForeignKeyChecks(AdapterInterface $adapter): string
    {
        $previous = (string) $adapter->fetchOne('SELECT @@FOREIGN_KEY_CHECKS AS checks')['checks'];
        $adapter->execute('SET FOREIGN_KEY_CHECKS=0');

        return $previous;
    }

    /**
     * Reads lower_case_table_names one time for each adapter
     */
    private function lowerCaseTableNames(AdapterInterface $adapter): int
    {
        self::$lowerCaseTableNames ??= new WeakMap();

        return self::$lowerCaseTableNames[$adapter] ??= (int) $adapter->fetchOne(
            'SELECT @@lower_case_table_names AS value'
        )['value'];
    }

    /**
     * The name as the server stores it with lower_case_table_names 1. The server gives the lower case of a
     * letter that is not ASCII, one time for each name: PHP has another one for some letters, and two tables
     * would be one (#713). The server cuts a name that is not UTF-8, and gives NULL for a name that does not
     * fit in its character set: these names have only the lower case of the ASCII letters.
     */
    private function lowerTableName(AdapterInterface $adapter, string $name): string
    {
        if (preg_match('/[^\x00-\x7F]/u', $name) !== 1) {
            return strtolower($name);
        }

        self::$lowerTableNames ??= new WeakMap();
        $names = self::$lowerTableNames[$adapter] ?? [];
        $names[$name] ??= (string) ($adapter->fetchOne(
            'SELECT LOWER(CONVERT(? USING utf8mb3)) AS value',
            [$name]
        )['value'] ?? strtolower($name));
        self::$lowerTableNames[$adapter] = $names;

        return $names[$name];
    }

    /**
     * The date or time as the server stores it. The server refuses a default when its CAST has a warning (MariaDB has
     * only a note for more than 6 digits after the seconds): the text then stays, so that the run stops. With
     * max_error_count 0 the server has no messages, and the run does not stop. With no table in the SELECT, MariaDB
     * also gives the messages of the statement before.
     *
     * A text with an offset stays: its CAST can be the default of the table when the server stores another moment.
     */
    private function storedTime(AdapterInterface $adapter, Column $column, string $default): string
    {
        if (preg_match('/\d[+-]\d\d:\d\d\z/', $default) === 1) {
            return $default;
        }

        [$type, $size] = $this->normalStorage($column);
        // The server rounds the time of a DATE default to a second, which can be on the next day
        $cast          = $type === Column::TYPE_DATE
            ? 'CAST(CAST(? AS DATETIME) AS DATE)'
            : 'CAST(? AS ' . ($type === Column::TYPE_TIME ? 'TIME' : 'DATETIME') . '(' . (int) $size . '))';
        $time          = $adapter->fetchOne("SELECT {$cast} AS value FROM (SELECT 1) AS one", [$default])['value'];

        foreach ($adapter->fetchAll('SHOW WARNINGS') as $message) {
            if ($message['Level'] === 'Warning' && (int) $message['Code'] === self::TRUNCATED_TIME) {
                return $default;
            }
        }

        return is_string($time) ? $time : $default;
    }

    /**
     * The values that the file gives as the text of the size, for example 'x','y': the SQL of an
     * ENUM or a SET column has this text (#675). Null for a text that is not only values, or that has
     * a backslash: the SQL mode of the session gives its meaning.
     *
     * @return list<string>|null
     */
    private function valuesOfSize(int|string|null $size): ?array
    {
        $text = (string) $size;
        preg_match_all(self::VALUE, $text, $values, PREG_SET_ORDER);
        if ($values === [] || implode('', array_column($values, 0)) !== $text) {
            return null;
        }

        return array_map(
            static fn (array $value): string => str_replace($value[1] . $value[1], $value[1], $value[2]),
            $values
        );
    }
}
