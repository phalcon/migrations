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
            'R:auto_increment' => [
                'issues' => ['#342', '#340'],
                'text'   => self::PRIMARY_KEY_ADD,
                'cause'  => 'The INTEGER PRIMARY KEY column reads back with notNull false',
            ],
            'R:biginteger' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: BIGINTEGER is stored as INTEGER',
            ],
            'R:bit' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: BIT is stored as INTEGER',
            ],
            'R:boolean' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: BOOLEAN is stored as INTEGER',
            ],
            'R:char' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: CHAR is stored as CHARACTER',
            ],
            'R:datetime_precision' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'SQLite stores no time precision',
            ],
            'R:decimal' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: DECIMAL is stored as NUMERIC',
            ],
            'R:default_current_timestamp' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NON_CONSTANT_DEFAULT_ADD,
                'cause'  => 'The fold: TIMESTAMP is stored as DATETIME',
            ],
            'R:default_null' => [
                'issues' => ['#342', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The file has the default null, the read has no default',
            ],
            'R:double' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: DOUBLE is stored as REAL',
            ],
            'R:enum' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: ENUM is stored as TEXT',
            ],
            'R:json' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: JSON is stored as TEXT',
            ],
            'R:jsonb' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: JSONB is stored as TEXT',
            ],
            'R:longblob' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: LONGBLOB is stored as BLOB',
            ],
            'R:longtext' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: LONGTEXT is stored as TEXT',
            ],
            'R:mediumblob' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: MEDIUMBLOB is stored as BLOB',
            ],
            'R:mediuminteger' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: MEDIUMINTEGER is stored as INTEGER',
            ],
            'R:mediumtext' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: MEDIUMTEXT is stored as TEXT',
            ],
            'R:smallinteger' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: SMALLINTEGER is stored as INTEGER',
            ],
            'R:time' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: TIME is stored as TEXT',
            ],
            'R:timestamp' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: TIMESTAMP is stored as DATETIME',
            ],
            'R:timestamp_precision' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: TIMESTAMP is stored as DATETIME, with no precision',
            ],
            'R:tinyblob' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: TINYBLOB is stored as BLOB',
            ],
            'R:tinyinteger' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: TINYINTEGER is stored as INTEGER',
            ],
            'R:tinytext' => [
                'issues' => ['#342', '#340'],
                'text'   => self::NOT_NULL_ADD,
                'cause'  => 'The fold: TINYTEXT is stored as TEXT',
            ],
        ];
    }
}
