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

namespace Phalcon\Migrations\Db;

use Closure;
use Generator;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Exception\CannotReadFile;
use Phalcon\Migrations\Exception\CannotWriteFile;
use Phalcon\Migrations\Exception\TableHasOnlyGeneratedColumns;
use Throwable;

use function addslashes;
use function array_map;
use function fclose;
use function fgetcsv;
use function file_exists;
use function file_put_contents;
use function fopen;
use function fputcsv;
use function ftruncate;
use function fwrite;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_file;
use function is_finite;
use function is_float;
use function is_nan;
use function is_resource;
use function is_string;
use function pack;
use function rename;
use function restore_error_handler;
use function rewind;
use function set_error_handler;
use function sprintf;
use function stream_get_contents;
use function stripslashes;
use function strlen;
use function strrpos;
use function substr;

/**
 * The data file (.dat) of one table and one version: CSV, one line for each
 * row, in the order of the columns of the table (#345)
 *
 * A field is NULL for SQL NULL. The text NULL is \NULL. A text has the
 * slashes of addslashes(), also in a numeric column (#611). An empty value of
 * a numeric column is NULL: the caller gives no numeric columns for SQLite
 * (#615). A boolean is 1 or 0. A stream is a text of its bytes (#609). A moment
 * of a MySQL TIMESTAMP column is in UTC, with the offset +00:00 (#707). A float has
 * all the digits that its value needs (#784).
 *
 * A migration file and the file log are only a text: replaceText() and writeText() (#753).
 *
 * @internal
 */
final class DataFile
{
    /**
     * The offset of a moment (#707)
     */
    public const UTC = '+00:00';

    public function __construct(private readonly string $path)
    {
    }

    /**
     * The query of the data export: in the order of the primary key, when the
     * table has one, so that two exports of the same data give the same file
     *
     * @param array<Index>              $indexes
     * @param array<Column>             $columns
     * @param array<int|string, string> $shortFloats The fields of shortFloatFields() (#784)
     *
     * @throws TableHasOnlyGeneratedColumns
     */
    public static function exportQuery(
        Connection $connection,
        string $table,
        array $indexes,
        array $columns,
        array $shortFloats = []
    ): string {
        $set   = Columns::fromIterable($columns);
        $names = $set->dataNames();

        // A query with no field: MySQL refuses it (1064), PostgreSQL gives rows with no field, and
        // the rows are lost (#547)
        if ($columns !== [] && $names === []) {
            throw new TableHasOnlyGeneratedColumns($table);
        }

        $quote   = static fn (string $column): string => $connection->quoteIdentifier($column);
        $primary = Indexes::fromIterable($indexes)->primary()?->getColumns() ?? [];

        // SQLite has no index for a primary key of one column
        if ($primary === []) {
            $primary = $set->primaryNames();
        }

        // The fields of batchInsert(): no generated column (#543), and also an INVISIBLE column,
        // which SELECT * does not give (#545)
        $field  = static fn (string $name): string => $shortFloats[$name] ?? $quote($name);
        $fields = $columns === [] ? '*' : implode(', ', array_map($field, $names));

        $sql = 'SELECT ' . $fields . ' FROM ' . $connection->quoteIdentifier($table);
        if ($primary !== []) {
            $sql .= ' ORDER BY ' . implode(', ', array_map($quote, $primary));
        }

        return $sql;
    }

    /**
     * The path of the data file: the migrations folder ends with a separator
     */
    public static function path(string $dir, string $version, string $table): string
    {
        return $dir . $version . '/' . $table . '.dat';
    }

    /**
     * The fields that read the short floats of the dialect with all their digits, by the column name. The product
     * with a DOUBLE has all the digits, and a sum does not keep the sign of -0. The fields have no alias: MySQL
     * sorts by the alias and not by the key, and it removes a space at the start of an alias (#784).
     *
     * @param array<Column> $columns
     *
     * @return array<int|string, string>
     */
    public static function shortFloatFields(Connection $connection, DialectInterface $dialect, array $columns): array
    {
        $fields = [];
        foreach ($columns as $column) {
            if ($dialect->isShortFloat($column)) {
                $fields[$column->getName()] = $connection->quoteIdentifier($column->getName()) . ' * 1e0';
            }
        }

        return $fields;
    }

    /**
     * Calls a function of the file system with no PHP warning
     *
     * @template T
     *
     * @param callable(): T $call
     *
     * @return array{T, string} The result, and the reason of the system for an error
     */
    public static function withReason(callable $call): array
    {
        $reason = '';
        set_error_handler(self::reasonHandler($reason));
        try {
            $result = $call();
        } finally {
            restore_error_handler();
        }

        return [$result, $reason];
    }

    /**
     * An error handler that keeps the reason of the system in $reason, and stops the PHP warning
     */
    private static function reasonHandler(string &$reason): Closure
    {
        return static function (int $level, string $message) use (&$reason): bool {
            // The reason is the last part of the message: "fopen(<path>): Failed to open stream: <reason>" or
            // "fputcsv(): <reason>"
            $reason = substr($message, (int) strrpos($message, ': ') + 2);

            return true;
        };
    }

    /**
     * The value of a FLOAT, which has 4 bytes, as the database shows it, with 6 digits. When these digits are not
     * the same FLOAT, the value with all its digits (#784).
     */
    private static function shortFloat(float $value): float
    {
        $short = (float) sprintf('%.6H', $value);

        return pack('g', $short) === pack('g', $value) ? $short : $value;
    }

    public function exists(): bool
    {
        return file_exists($this->path);
    }

    /**
     * Moves the file to the path. A file that is there is replaced.
     *
     * @throws CannotWriteFile
     */
    public function moveTo(string $path): void
    {
        [$moved, $reason] = self::withReason(fn (): bool => rename($this->path, $path));
        if (!$moved) {
            throw new CannotWriteFile($path, $reason);
        }
    }

    /**
     * One list of fields for each line. A field is null for SQL NULL. An empty
     * line is one empty field (#613). An empty field at a position of
     * $booleanFields is '0': an older file wrote a boolean false as an empty
     * field.
     *
     * @param array<int, true> $booleanFields
     *
     * @return Generator<int, list<?string>>
     *
     * @throws CannotReadFile
     */
    public function read(array $booleanFields = []): Generator
    {
        $handle = $this->open('r');
        try {
            while (is_array($line = fgetcsv($handle, null, ',', '"', '\\'))) {
                $fields = [];
                foreach ($line as $position => $field) {
                    $fields[] = $this->readField($field, isset($booleanFields[$position]));
                }

                yield $fields;
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Writes the text over the old text of a file that exists: a write that empties the file first loses the old
     * text when the disk is full. When the write fails, the old text comes back in its place (#741).
     *
     * @throws CannotWriteFile
     */
    public function replaceText(string $text): void
    {
        $handle = $this->open('r+');
        // A device has no old text, no length and no position
        $isFile = is_file($this->path);
        $old    = '';
        if ($isFile) {
            $old = (string) stream_get_contents($handle);
            rewind($handle);
        }

        [$isWritten, $reason] = self::withReason(
            static fn (): bool => fwrite($handle, $text) === strlen($text)
                && (!$isFile || ftruncate($handle, strlen($text)))
        );
        if (!$isWritten && $isFile) {
            rewind($handle);
            fwrite($handle, $old);
            ftruncate($handle, strlen($old));
        }

        fclose($handle);
        if (!$isWritten) {
            throw new CannotWriteFile($this->path, $reason === '' ? 'The write failed' : $reason);
        }
    }

    /**
     * Makes or empties the file, then writes one line for each row
     *
     * @param iterable<array<string, mixed>> $rows          The rows, keyed by the column name
     * @param array<string, true>            $numericColumns The names of the numeric columns, as keys
     * @param array<string, true>            $utcColumns     The names of the columns with moments, as keys: the
     *                                                       values are in UTC (#707)
     * @param array<int|string, string>      $shortFloats    The fields of shortFloatFields(): each one is the name
     *                                                       of its value in the row (#784)
     *
     * @throws CannotWriteFile
     */
    public function write(
        iterable $rows,
        array $numericColumns,
        array $utcColumns = [],
        array $shortFloats = []
    ): void {
        $handle  = $this->open('w');
        $reason  = '';
        $handler = self::reasonHandler($reason);
        try {
            foreach ($rows as $row) {
                $fields = [];
                foreach ($row as $column => $value) {
                    if (isset($utcColumns[$column]) && is_string($value)) {
                        $value .= self::UTC;
                    }

                    if (is_float($value) && in_array($column, $shortFloats, true)) {
                        $value = self::shortFloat($value);
                    }

                    $fields[] = $this->writeField($value, isset($numericColumns[$column]));
                }

                // When the disk takes only a part of the line, fputcsv() gives the count of these bytes, not
                // false: the notice of PHP is then the only sign. The fields are texts, so there is no other
                // message. The handler is only for this call: a warning of the rows goes to the user (#727)
                set_error_handler($handler);
                $written = fputcsv($handle, $fields, ',', '"', '\\');
                restore_error_handler();
                if ($written === false || $reason !== '') {
                    throw new CannotWriteFile($this->path, $reason);
                }
            }
        } catch (Throwable $error) {
            // The trace of the error can hold the rows. MySQL refuses each query while they are
            // open, so close them (#707)
            if ($rows instanceof Generator) {
                $rows->throw($error);
            }

            throw $error;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Makes or empties the file, then writes the text
     *
     * @throws CannotWriteFile
     */
    public function writeText(string $text): void
    {
        [$written, $reason] = self::withReason(fn (): int|false => file_put_contents($this->path, $text));
        if ($written === false) {
            throw new CannotWriteFile($this->path, $reason);
        }
    }

    /**
     * Opens the file for read ('r') or write ('w', or 'r+' for a file that exists). fopen() decides: an error
     * gives an exception with the reason of the system.
     *
     * @return resource
     *
     * @throws CannotReadFile
     * @throws CannotWriteFile
     */
    private function open(string $mode): mixed
    {
        [$handle, $reason] = self::withReason(fn (): mixed => fopen($this->path, $mode));
        if ($handle === false) {
            throw $mode === 'r' ? new CannotReadFile($this->path, $reason) : new CannotWriteFile($this->path, $reason);
        }

        return $handle;
    }

    private function readField(?string $field, bool $boolean): ?string
    {
        // fgetcsv() gives null only for an empty line: a table with one data column writes an
        // empty text as an empty line. SQL NULL is the field NULL (#613).
        $field ??= '';
        if ($field === 'NULL') {
            return null;
        }

        if ($field === '' && $boolean) {
            return '0';
        }

        return stripslashes($field);
    }

    /**
     * The text of the field: PHP can give a warning for it, for example for an array (#727)
     */
    private function writeField(mixed $value, bool $numeric): string
    {
        if (is_resource($value)) {
            // PDO pgsql gives a BYTEA value as a stream: the field has its bytes (#609)
            $value = (string) stream_get_contents($value);
        }

        // Another value of a numeric column has the rules below: the read removes the slashes of
        // each field (#611)
        if ($numeric && ($value === '' || $value === null)) {
            return 'NULL';
        }

        if (is_string($value)) {
            // The text NULL is \NULL: the field NULL is a SQL NULL
            return $value === 'NULL' ? '\\NULL' : addslashes($value);
        }

        if (is_bool($value)) {
            // A PostgreSQL boolean: 1 or 0, not an empty field for false
            return $value ? '1' : '0';
        }

        // PHP 8.5 gives a warning for the cast of a NaN to a text (#755)
        if (is_float($value) && is_nan($value)) {
            return 'NAN';
        }

        $text = (string) ($value ?? 'NULL');

        // The PHP setting precision can cut the digits of a float (#784)
        return is_float($value) && is_finite($value) && (float) $text !== $value
            ? sprintf('%.*H', -1, $value)
            : $text;
    }
}
