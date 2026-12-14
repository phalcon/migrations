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

use Generator;
use Phalcon\Migrations\Exception\CannotWriteFile;

use function addslashes;
use function dirname;
use function fclose;
use function fgetcsv;
use function file_exists;
use function fopen;
use function fputcsv;
use function in_array;
use function is_array;
use function is_bool;
use function is_string;
use function is_writable;
use function stripslashes;

/**
 * The data file (.dat) of one table and one version: CSV, one line for each
 * row, in the order of the columns of the table (#345)
 *
 * A field is NULL for SQL NULL. The text NULL is \NULL. A text has the
 * slashes of addslashes(). A boolean is 1 or 0.
 *
 * @internal
 */
final class DataFile
{
    /**
     * The column types that the file writes as numbers: an empty value is NULL
     */
    private const NUMERIC_TYPES = [
        Column::TYPE_BIGINTEGER,
        Column::TYPE_DECIMAL,
        Column::TYPE_INTEGER,
        Column::TYPE_MEDIUMINTEGER,
        Column::TYPE_SMALLINTEGER,
        Column::TYPE_TINYINTEGER,
    ];

    public function __construct(private readonly string $path)
    {
    }

    /**
     * The names of the numeric columns, as keys
     *
     * @param array<Column> $columns
     *
     * @return array<string, true>
     */
    public static function numericColumns(array $columns): array
    {
        $numeric = [];
        foreach ($columns as $column) {
            if (in_array($column->getType(), self::NUMERIC_TYPES, true)) {
                $numeric[$column->getName()] = true;
            }
        }

        return $numeric;
    }

    /**
     * The path of the data file: the migrations folder ends with a separator
     */
    public static function path(string $dir, string $version, string $table): string
    {
        return $dir . $version . '/' . $table . '.dat';
    }

    public function exists(): bool
    {
        return file_exists($this->path);
    }

    /**
     * One list of fields for each line. A field is null for SQL NULL. An empty
     * field at a position of $booleanFields is '0': an older file wrote a
     * boolean false as an empty field.
     *
     * @param array<int, true> $booleanFields
     *
     * @return Generator<int, list<?string>>
     */
    public function read(array $booleanFields = []): Generator
    {
        $handle = fopen($this->path, 'r');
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
     * Makes or empties the file, then writes one line for each row
     *
     * @param iterable<array<string, mixed>> $rows          The rows, keyed by the column name
     * @param array<string, true>            $numericColumns The names of the numeric columns, as keys
     *
     * @throws CannotWriteFile
     */
    public function write(iterable $rows, array $numericColumns): void
    {
        $handle = is_writable(file_exists($this->path) ? $this->path : dirname($this->path))
            ? fopen($this->path, 'w')
            : false;
        if ($handle === false) {
            throw new CannotWriteFile($this->path);
        }

        try {
            foreach ($rows as $row) {
                $fields = [];
                foreach ($row as $column => $value) {
                    $fields[] = $this->writeField($value, isset($numericColumns[$column]));
                }

                fputcsv($handle, $fields, ',', '"', '\\');
            }
        } finally {
            fclose($handle);
        }
    }

    private function readField(?string $field, bool $boolean): ?string
    {
        if ($field === null || $field === 'NULL') {
            return null;
        }

        if ($field === '' && $boolean) {
            return '0';
        }

        return stripslashes($field);
    }

    private function writeField(mixed $value, bool $numeric): mixed
    {
        if ($numeric) {
            return $value === '' || $value === null ? 'NULL' : $value;
        }

        if (is_string($value)) {
            // The text NULL is \NULL: the field NULL is a SQL NULL
            return $value === 'NULL' ? '\\NULL' : addslashes($value);
        }

        if (is_bool($value)) {
            // A PostgreSQL boolean: 1 or 0, not an empty field for false
            return (int) $value;
        }

        return $value ?? 'NULL';
    }
}
