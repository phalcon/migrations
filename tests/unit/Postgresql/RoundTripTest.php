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
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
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

    protected static function databaseCases(): array
    {
        $uuid  = '0f8fad5b-d9cb-469f-a165-70867728950e';
        $email = new Column('email', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]);

        return [
            'comment'            => RoundTripCase::column(
                'comment',
                ['type' => Column::TYPE_VARCHAR, 'size' => 32, 'notNull' => true, 'comment' => 'The title'],
                'abc'
            ),
            // A comment and a default expression together (#398)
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
            // A default with the precision of the column (#339)
            'default_current_timestamp_precision' => RoundTripCase::column(
                'default_current_timestamp_precision',
                [
                    'type'    => Column::TYPE_TIMESTAMP,
                    'notNull' => true,
                    'size'    => 3,
                    'default' => 'CURRENT_TIMESTAMP(3)',
                ],
                '2026-12-02 10:20:30.123'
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
            // The texts that PostgreSQL gives for the expressions (#410)
            'index_expression'        => self::expressionIndexCase(
                'index_expression',
                $email,
                [new IndexExpression('lower(email::text)')],
                Index::TYPE_UNIQUE
            ),
            'index_expression_mixed'  => self::expressionIndexCase(
                'index_expression_mixed',
                $email,
                ['id', new IndexExpression('lower(email::text)')]
            ),
            'index_expression_quoted' => self::expressionIndexCase(
                'index_expression_quoted',
                $email,
                [new IndexExpression("(email::text || '-x'::text)")]
            ),
            'index_partial'           => self::expressionIndexCase(
                'index_partial',
                $email,
                ['id', new IndexExpression('lower(email::text)')],
                Index::TYPE_UNIQUE,
                "email::text = ANY (ARRAY['a'::character varying::text, 'b'::character varying::text])"
            ),
            // The database gives the value in the time zone of the session (#667)
            'timestamptz'        => RoundTripCase::column(
                'timestamptz',
                ['type' => Column::TYPE_TIMESTAMPTZ, 'notNull' => true, 'default' => 'now()'],
                '2026-12-02 10:20:30+00'
            ),
            'timestamptz_precision' => RoundTripCase::column(
                'timestamptz_precision',
                [
                    'type'    => Column::TYPE_TIMESTAMPTZ,
                    'notNull' => true,
                    'size'    => 3,
                    'default' => 'CURRENT_TIMESTAMP(3)',
                ],
                '2026-12-02 10:20:30.123+00'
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
        // No known failure on PostgreSQL since #386
        return [];
    }
}
