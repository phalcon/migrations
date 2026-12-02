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
            'G:enum' => [
                'issues' => ['#390'],
                'text'   => 'ALTER COLUMN "field" TYPE CHARACTER VARYING(1)',
                'cause'  => 'generate writes the size 1 for a VARCHAR with no length',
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
            'R:datetime_precision' => [
                'issues' => ['#339', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'R:timestamp_precision' => [
                'issues' => ['#339', '#340'],
                'text'   => self::RENAMED_COLUMN_ADD,
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'S:datetime_precision' => [
                'issues' => ['#339'],
                'text'   => 'ALTER COLUMN "field" TYPE TIMESTAMP',
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'S:index_primary_column_and_other' => [
                'issues' => ['#386'],
                'text'   => self::SECOND_PRIMARY_KEY,
                'cause'  => 'The live primary key is <table>_pkey: the morph adds PRIMARY again',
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
        ];
    }
}
