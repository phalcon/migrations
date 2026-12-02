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

namespace Phalcon\Migrations\Tests\Unit\Postgresql;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\RoundTrip\RoundTripCase;
use Phalcon\Migrations\Tests\RoundTrip\RoundTripTrait;

/**
 * The round-trip contract of the morph on PostgreSQL
 *
 * @see https://github.com/phalcon/migrations/issues/341
 */
final class RoundTripTest extends AbstractPostgresqlTestCase
{
    use RoundTripTrait;

    // The rename lost the data: the morph dropped the old column
    private const OLD_COLUMN_DROP = 'DROP COLUMN "field"';
    private const RENAMED_COLUMN_ADD = 'Failed to add column \'field_renamed\'';
    // Invalid table definition: a second primary key
    private const SECOND_PRIMARY_KEY = 'SQLSTATE[42P16]';

    protected static function databaseCases(): array
    {
        $uuid = '0f8fad5b-d9cb-469f-a165-70867728950e';

        return [
            'comment'            => RoundTripCase::column(
                'comment',
                ['type' => Column::TYPE_VARCHAR, 'size' => 32, 'notNull' => true, 'comment' => 'The title'],
                'abc'
            ),
            // A comment and a default expression together (Postgresql::columnToDefinition())
            'comment_default_expression' => RoundTripCase::column(
                'comment_default_expression',
                [
                    'type'              => Column::TYPE_UUID,
                    'notNull'           => true,
                    'default'           => 'gen_random_uuid()',
                    'defaultExpression' => true,
                    'comment'           => 'The key',
                ],
                $uuid
            ),
            'default_expression' => RoundTripCase::column(
                'default_expression',
                [
                    'type'              => Column::TYPE_UUID,
                    'notNull'           => true,
                    'default'           => 'gen_random_uuid()',
                    'defaultExpression' => true,
                ],
                $uuid
            ),
            // The parent is in another schema
            // S and G cannot see the referenced schema: the morph compares only the tables and the columns
            'fk_referenced_schema' => new RoundTripCase(
                [
                    'rt_fk_referenced_schema' => [
                        'columns'    => [
                            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                            new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                        ],
                        'references' => [
                            new Reference('fk_rt_fk_referenced_schema', [
                                'referencedSchema'  => 'rt_other',
                                'referencedTable'   => 'rt_fk_referenced_schema_parent',
                                'columns'           => ['parent_id'],
                                'referencedColumns' => ['id'],
                            ]),
                        ],
                    ],
                ],
                before: [
                    'DROP SCHEMA IF EXISTS "rt_other" CASCADE',
                    'CREATE SCHEMA "rt_other"',
                    'CREATE TABLE "rt_other"."rt_fk_referenced_schema_parent" ("id" INTEGER NOT NULL PRIMARY KEY)',
                ],
                after: ['DROP SCHEMA IF EXISTS "rt_other" CASCADE']
            ),
            'uuid'               => RoundTripCase::column(
                'uuid',
                ['type' => Column::TYPE_UUID, 'notNull' => true],
                $uuid
            ),
        ];
    }

    protected static function knownFailures(): array
    {
        return [
            // generate writes TYPE_FLOAT with no size; the read gives TYPE_DOUBLE, size 53
            'G:double' => ['issues' => ['#389'], 'text' => 'ALTER COLUMN "field" TYPE FLOAT'],
            // generate writes the size 1 for a VARCHAR with no length
            'G:enum' => ['issues' => ['#390'], 'text' => 'ALTER COLUMN "field" TYPE CHARACTER VARYING(1)'],
            // generate writes TYPE_FLOAT with no size; the read gives TYPE_DOUBLE, size 53
            'G:float' => ['issues' => ['#389'], 'text' => 'ALTER COLUMN "field" TYPE FLOAT'],
            // The read gives the size 1 to a BIT with no size; the rename adds a new column
            'R:bit' => ['issues' => ['#342', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The fold: DATETIME is stored as TIMESTAMP; the rename adds a new column
            'R:datetime' => ['issues' => ['#342', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The fold: DATETIME is stored as TIMESTAMP; the DDL writes no time precision; the rename adds a new column
            'R:datetime_precision' => ['issues' => ['#342', '#339', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The file has the default null, the read has no default; the rename adds a new column
            'R:default_null' => ['issues' => ['#342', '#340'], 'text' => self::OLD_COLUMN_DROP],
            // The read gives the size 53 to DOUBLE, the file has none; the rename adds a new column
            'R:double' => ['issues' => ['#389', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The fold: ENUM is stored as VARCHAR; the rename adds a new column
            'R:enum' => ['issues' => ['#342', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The fold: FLOAT is stored as DOUBLE, with the size 53; the rename adds a new column
            'R:float' => ['issues' => ['#342', '#389', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The fold: LONGBLOB is stored as BYTEA; the rename adds a new column
            'R:longblob' => ['issues' => ['#342', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The fold: LONGTEXT is stored as TEXT; the rename adds a new column
            'R:longtext' => ['issues' => ['#342', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The fold: MEDIUMBLOB is stored as BYTEA; the rename adds a new column
            'R:mediumblob' => ['issues' => ['#342', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The fold: MEDIUMINTEGER is stored as INTEGER; the rename adds a new column
            'R:mediuminteger' => ['issues' => ['#342', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The fold: MEDIUMTEXT is stored as TEXT; the rename adds a new column
            'R:mediumtext' => ['issues' => ['#342', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The DDL writes no time precision, and the read gives none; the rename adds a new column
            'R:timestamp_precision' => ['issues' => ['#339', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The fold: TINYBLOB is stored as BYTEA; the rename adds a new column
            'R:tinyblob' => ['issues' => ['#342', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The fold: TINYINTEGER is stored as SMALLINT; the rename adds a new column
            'R:tinyinteger' => ['issues' => ['#342', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The fold: TINYTEXT is stored as TEXT; the rename adds a new column
            'R:tinytext' => ['issues' => ['#342', '#340'], 'text' => self::RENAMED_COLUMN_ADD],
            // The read gives the size 1 to a BIT with no size
            'S:bit' => ['issues' => ['#342'], 'text' => 'ALTER COLUMN "field" TYPE BIT'],
            // The fold: DATETIME is stored as TIMESTAMP
            'S:datetime' => ['issues' => ['#342'], 'text' => 'ALTER COLUMN "field" TYPE TIMESTAMP'],
            // The fold: DATETIME is stored as TIMESTAMP; the DDL writes no time precision
            'S:datetime_precision' => [
                'issues' => ['#342', '#339'],
                'text'   => 'ALTER COLUMN "field" TYPE TIMESTAMP',
            ],
            // The file has the default null, the read has no default
            'S:default_null' => [
                'issues' => ['#342'],
                'text'   => 'ALTER COLUMN "field" DROP DEFAULT',
            ],
            // The read gives the size 53 to DOUBLE, the file has none
            'S:double' => ['issues' => ['#389'], 'text' => 'ALTER COLUMN "field" TYPE DOUBLE PRECISION'],
            // The fold: ENUM is stored as VARCHAR
            'S:enum' => ['issues' => ['#342'], 'text' => 'ALTER COLUMN "field" TYPE VARCHAR'],
            // The fold: FLOAT is stored as DOUBLE, with the size 53
            'S:float' => ['issues' => ['#342', '#389'], 'text' => 'ALTER COLUMN "field" TYPE FLOAT'],
            // The live primary key is <table>_pkey: the morph adds PRIMARY again
            'S:index_primary_column_and_other' => [
                'issues' => ['#386'],
                'text'   => self::SECOND_PRIMARY_KEY,
            ],
            // The fold: LONGBLOB is stored as BYTEA
            'S:longblob' => ['issues' => ['#342'], 'text' => 'ALTER COLUMN "field" TYPE BYTEA'],
            // The fold: LONGTEXT is stored as TEXT
            'S:longtext' => ['issues' => ['#342'], 'text' => 'ALTER COLUMN "field" TYPE TEXT'],
            // The fold: MEDIUMBLOB is stored as BYTEA
            'S:mediumblob' => ['issues' => ['#342'], 'text' => 'ALTER COLUMN "field" TYPE BYTEA'],
            // The fold: MEDIUMINTEGER is stored as INTEGER
            'S:mediuminteger' => ['issues' => ['#342'], 'text' => 'ALTER COLUMN "field" TYPE INTEGER'],
            // The fold: MEDIUMTEXT is stored as TEXT
            'S:mediumtext' => ['issues' => ['#342'], 'text' => 'ALTER COLUMN "field" TYPE TEXT'],
            // The live primary key is <table>_pkey: the morph adds PRIMARY again
            'S:primary_named_primary' => ['issues' => ['#386'], 'text' => self::SECOND_PRIMARY_KEY],
            // The live primary key is <table>_pkey: the morph adds PRIMARY again
            'S:primary_two_columns' => ['issues' => ['#386'], 'text' => self::SECOND_PRIMARY_KEY],
            // The DDL writes no time precision, and the read gives none
            'S:timestamp_precision' => [
                'issues' => ['#339'],
                'text'   => 'ALTER COLUMN "field" TYPE TIMESTAMP',
            ],
            // The fold: TINYBLOB is stored as BYTEA
            'S:tinyblob' => ['issues' => ['#342'], 'text' => 'ALTER COLUMN "field" TYPE BYTEA'],
            // The fold: TINYINTEGER is stored as SMALLINT
            'S:tinyinteger' => ['issues' => ['#342'], 'text' => 'ALTER COLUMN "field" TYPE SMALLINT'],
            // The fold: TINYTEXT is stored as TEXT
            'S:tinytext' => ['issues' => ['#342'], 'text' => 'ALTER COLUMN "field" TYPE TEXT'],
        ];
    }
}
