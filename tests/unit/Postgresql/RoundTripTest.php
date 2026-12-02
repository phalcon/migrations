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
            'G:double' => [
                'issues' => ['#389'],
                'text'   => 'ALTER COLUMN "field" TYPE FLOAT',
                'cause'  => 'generate writes TYPE_FLOAT with no size; the read gives TYPE_DOUBLE, size 53',
            ],
            'G:enum' => [
                'issues' => ['#390'],
                'text'   => 'ALTER COLUMN "field" TYPE CHARACTER VARYING(1)',
                'cause'  => 'generate writes the size 1 for a VARCHAR with no length',
            ],
            'G:float' => [
                'issues' => ['#389'],
                'text'   => 'ALTER COLUMN "field" TYPE FLOAT',
                'cause'  => 'generate writes TYPE_FLOAT with no size; the read gives TYPE_DOUBLE, size 53',
            ],
            'N:comment_default_expression' => [
                'issues' => ['#398'],
                'text'   => 'isDefaultExpression: true, read: false',
                'cause'  => 'The read of a column with a comment loses defaultExpression',
            ],
            'N:datetime_precision' => [
                'issues' => ['#339'],
                'text'   => 'getSize: 3, read: NULL',
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'N:timestamp_precision' => [
                'issues' => ['#339'],
                'text'   => 'getSize: 3, read: NULL',
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'R:bit' => [
                'issues' => ['#342', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The read gives the size 1 to a BIT with no size',
            ],
            'R:datetime' => [
                'issues' => ['#342', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The fold: DATETIME is stored as TIMESTAMP',
            ],
            'R:datetime_precision' => [
                'issues' => ['#342', '#339', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The fold: DATETIME is stored as TIMESTAMP; the DDL writes no time precision',
            ],
            'R:default_null' => [
                'issues' => ['#342', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The file has the default null, the read has no default',
            ],
            'R:double' => [
                'issues' => ['#389', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The read gives the size 53 to DOUBLE, the file has none',
            ],
            'R:enum' => [
                'issues' => ['#342', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The fold: ENUM is stored as VARCHAR',
            ],
            'R:float' => [
                'issues' => ['#342', '#389', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The fold: FLOAT is stored as DOUBLE, with the size 53',
            ],
            'R:longblob' => [
                'issues' => ['#342', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The fold: LONGBLOB is stored as BYTEA',
            ],
            'R:longtext' => [
                'issues' => ['#342', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The fold: LONGTEXT is stored as TEXT',
            ],
            'R:mediumblob' => [
                'issues' => ['#342', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The fold: MEDIUMBLOB is stored as BYTEA',
            ],
            'R:mediuminteger' => [
                'issues' => ['#342', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The fold: MEDIUMINTEGER is stored as INTEGER',
            ],
            'R:mediumtext' => [
                'issues' => ['#342', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The fold: MEDIUMTEXT is stored as TEXT',
            ],
            'R:timestamp_precision' => [
                'issues' => ['#339', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'R:tinyblob' => [
                'issues' => ['#342', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The fold: TINYBLOB is stored as BYTEA',
            ],
            'R:tinyinteger' => [
                'issues' => ['#342', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The fold: TINYINTEGER is stored as SMALLINT',
            ],
            'R:tinytext' => [
                'issues' => ['#342', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The fold: TINYTEXT is stored as TEXT',
            ],
            'S:bit' => [
                'issues' => ['#342'],
                'text'   => 'ALTER COLUMN "field" TYPE BIT',
                'cause'  => 'The read gives the size 1 to a BIT with no size',
            ],
            'S:datetime' => [
                'issues' => ['#342'],
                'text'   => 'ALTER COLUMN "field" TYPE TIMESTAMP',
                'cause'  => 'The fold: DATETIME is stored as TIMESTAMP',
            ],
            'S:datetime_precision' => [
                'issues' => ['#342', '#339'],
                'text'   => 'ALTER COLUMN "field" TYPE TIMESTAMP',
                'cause'  => 'The fold: DATETIME is stored as TIMESTAMP; the DDL writes no time precision',
            ],
            'S:default_null' => [
                'issues' => ['#342'],
                'text'   => 'ALTER COLUMN "field" DROP DEFAULT',
                'cause'  => 'The file has the default null, the read has no default',
            ],
            'S:double' => [
                'issues' => ['#389'],
                'text'   => 'ALTER COLUMN "field" TYPE DOUBLE PRECISION',
                'cause'  => 'The read gives the size 53 to DOUBLE, the file has none',
            ],
            'S:enum' => [
                'issues' => ['#342'],
                'text'   => 'ALTER COLUMN "field" TYPE VARCHAR',
                'cause'  => 'The fold: ENUM is stored as VARCHAR',
            ],
            'S:float' => [
                'issues' => ['#342', '#389'],
                'text'   => 'ALTER COLUMN "field" TYPE FLOAT',
                'cause'  => 'The fold: FLOAT is stored as DOUBLE, with the size 53',
            ],
            'S:index_primary_column_and_other' => [
                'issues' => ['#386'],
                'text'   => self::SECOND_PRIMARY_KEY,
                'cause'  => 'The live primary key is <table>_pkey: the morph adds PRIMARY again',
            ],
            'S:longblob' => [
                'issues' => ['#342'],
                'text'   => 'ALTER COLUMN "field" TYPE BYTEA',
                'cause'  => 'The fold: LONGBLOB is stored as BYTEA',
            ],
            'S:longtext' => [
                'issues' => ['#342'],
                'text'   => 'ALTER COLUMN "field" TYPE TEXT',
                'cause'  => 'The fold: LONGTEXT is stored as TEXT',
            ],
            'S:mediumblob' => [
                'issues' => ['#342'],
                'text'   => 'ALTER COLUMN "field" TYPE BYTEA',
                'cause'  => 'The fold: MEDIUMBLOB is stored as BYTEA',
            ],
            'S:mediuminteger' => [
                'issues' => ['#342'],
                'text'   => 'ALTER COLUMN "field" TYPE INTEGER',
                'cause'  => 'The fold: MEDIUMINTEGER is stored as INTEGER',
            ],
            'S:mediumtext' => [
                'issues' => ['#342'],
                'text'   => 'ALTER COLUMN "field" TYPE TEXT',
                'cause'  => 'The fold: MEDIUMTEXT is stored as TEXT',
            ],
            'S:primary_named_primary' => [
                'issues' => ['#386'],
                'text'   => self::SECOND_PRIMARY_KEY,
                'cause'  => 'The live primary key is <table>_pkey: the morph adds PRIMARY again',
            ],
            'S:primary_two_columns' => [
                'issues' => ['#386'],
                'text'   => self::SECOND_PRIMARY_KEY,
                'cause'  => 'The live primary key is <table>_pkey: the morph adds PRIMARY again',
            ],
            'S:timestamp_precision' => [
                'issues' => ['#339'],
                'text'   => 'ALTER COLUMN "field" TYPE TIMESTAMP',
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'S:tinyblob' => [
                'issues' => ['#342'],
                'text'   => 'ALTER COLUMN "field" TYPE BYTEA',
                'cause'  => 'The fold: TINYBLOB is stored as BYTEA',
            ],
            'S:tinyinteger' => [
                'issues' => ['#342'],
                'text'   => 'ALTER COLUMN "field" TYPE SMALLINT',
                'cause'  => 'The fold: TINYINTEGER is stored as SMALLINT',
            ],
            'S:tinytext' => [
                'issues' => ['#342'],
                'text'   => 'ALTER COLUMN "field" TYPE TEXT',
                'cause'  => 'The fold: TINYTEXT is stored as TEXT',
            ],
        ];
    }
}
