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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\RoundTrip\RoundTripTrait;

/**
 * The round-trip contract of the morph on SQLite
 *
 * @see https://github.com/phalcon/migrations/issues/341
 */
final class RoundTripTest extends AbstractSqliteTestCase
{
    use RoundTripTrait;

    private const NON_CONSTANT_DEFAULT_ADD = 'Cannot add a column with non-constant default';
    private const NOT_NULL_ADD = 'Cannot add a NOT NULL column with default value NULL';

    // The rename lost the data: the morph dropped the old column
    private const OLD_COLUMN_DROP = 'DROP COLUMN "field"';
    private const PRIMARY_KEY_ADD = 'Cannot add a PRIMARY KEY column';

    protected static function databaseCases(): array
    {
        return [];
    }

    protected static function knownFailures(): array
    {
        return [
            // The INTEGER PRIMARY KEY column reads back with notNull false; the rename adds a new column
            'R:auto_increment' => ['issues' => ['#342', '#340'], 'text' => self::PRIMARY_KEY_ADD],
            // The fold: BIGINTEGER is stored as INTEGER; the rename adds a new column
            'R:biginteger' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: BIT is stored as INTEGER; the rename adds a new column
            'R:bit' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: BOOLEAN is stored as INTEGER; the rename adds a new column
            'R:boolean' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: CHAR is stored as CHARACTER; the rename adds a new column
            'R:char' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // SQLite stores no time precision; the rename adds a new column
            'R:datetime_precision' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: DECIMAL is stored as NUMERIC; the rename adds a new column
            'R:decimal' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: TIMESTAMP is stored as DATETIME; the rename adds a new column
            'R:default_current_timestamp' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NON_CONSTANT_DEFAULT_ADD,
            ],
            // The file has the default null, the read has no default; the rename adds a new column
            'R:default_null' => ['issues' => ['#342', '#340'], 'text' => self::OLD_COLUMN_DROP],
            // The fold: DOUBLE is stored as REAL; the rename adds a new column
            'R:double' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: ENUM is stored as TEXT; the rename adds a new column
            'R:enum' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: JSON is stored as TEXT; the rename adds a new column
            'R:json' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: JSONB is stored as TEXT; the rename adds a new column
            'R:jsonb' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: LONGBLOB is stored as BLOB; the rename adds a new column
            'R:longblob' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: LONGTEXT is stored as TEXT; the rename adds a new column
            'R:longtext' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: MEDIUMBLOB is stored as BLOB; the rename adds a new column
            'R:mediumblob' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: MEDIUMINTEGER is stored as INTEGER; the rename adds a new column
            'R:mediuminteger' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: MEDIUMTEXT is stored as TEXT; the rename adds a new column
            'R:mediumtext' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: SMALLINTEGER is stored as INTEGER; the rename adds a new column
            'R:smallinteger' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: TIME is stored as TEXT; the rename adds a new column
            'R:time' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: TIMESTAMP is stored as DATETIME; the rename adds a new column
            'R:timestamp' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: TIMESTAMP is stored as DATETIME, with no precision; the rename adds a new column
            'R:timestamp_precision' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: TINYBLOB is stored as BLOB; the rename adds a new column
            'R:tinyblob' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: TINYINTEGER is stored as INTEGER; the rename adds a new column
            'R:tinyinteger' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
            // The fold: TINYTEXT is stored as TEXT; the rename adds a new column
            'R:tinytext' => ['issues' => ['#342', '#340'], 'text' => self::NOT_NULL_ADD],
        ];
    }
}
