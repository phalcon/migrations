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

namespace Phalcon\Migrations\Tests\Unit\Mysql;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\RoundTrip\RoundTripCase;
use Phalcon\Migrations\Tests\RoundTrip\RoundTripTrait;

/**
 * The round-trip contract of the morph on MySQL
 *
 * @see https://github.com/phalcon/migrations/issues/341
 */
final class RoundTripTest extends AbstractMysqlTestCase
{
    use RoundTripTrait;

    protected static function databaseCases(): array
    {
        $email = new Column('email', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]);

        return [
            // The common sample '1' is a binary string for MySQL (0x31): too long for BIT(1)
            'bit'       => RoundTripCase::column('bit', ['type' => Column::TYPE_BIT, 'notNull' => true], "\x01"),
            'comment'   => RoundTripCase::column(
                'comment',
                ['type' => Column::TYPE_VARCHAR, 'size' => 32, 'notNull' => true, 'comment' => 'The title'],
                'abc'
            ),
            // The parent is in another database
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
                    'DROP DATABASE IF EXISTS `rt_other`',
                    'CREATE DATABASE `rt_other`',
                    'CREATE TABLE `rt_other`.`rt_fk_referenced_schema_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))',
                ],
                after: [
                    // The parent of another database cannot be dropped while the child refers to it
                    'DROP TABLE IF EXISTS `rt_fk_referenced_schema`',
                    'DROP DATABASE IF EXISTS `rt_other`',
                ]
            ),
            // A default and an ON UPDATE with the precision of the column (#339)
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
            // The texts that MySQL gives for the expressions (#410)
            'index_expression'         => self::expressionIndexCase(
                'index_expression',
                $email,
                [new IndexExpression('lower(`email`)')],
                Index::TYPE_UNIQUE
            ),
            'index_expression_escaped' => self::expressionIndexCase(
                'index_expression_escaped',
                $email,
                [new IndexExpression("concat(`email`,_utf8mb4'a\\\\b',_utf8mb4'it\\'s')")]
            ),
            'index_expression_mixed'   => self::expressionIndexCase(
                'index_expression_mixed',
                $email,
                ['id', new IndexExpression('lower(`email`)')]
            ),
            'index_expression_quoted'  => self::expressionIndexCase(
                'index_expression_quoted',
                $email,
                [new IndexExpression("concat(`email`,_utf8mb4'-x')")]
            ),
            'on_update_precision' => RoundTripCase::column(
                'on_update_precision',
                [
                    'type'     => Column::TYPE_TIMESTAMP,
                    'notNull'  => true,
                    'size'     => 3,
                    'default'  => 'CURRENT_TIMESTAMP(3)',
                    'onUpdate' => 'CURRENT_TIMESTAMP(3)',
                ],
                '2026-12-02 10:20:30.123'
            ),
            'on_update' => RoundTripCase::column(
                'on_update',
                [
                    'type'     => Column::TYPE_TIMESTAMP,
                    'notNull'  => true,
                    'default'  => 'CURRENT_TIMESTAMP',
                    'onUpdate' => 'CURRENT_TIMESTAMP',
                ],
                '2026-12-02 10:20:30'
            ),
            'set'       => RoundTripCase::column(
                'set',
                ['type' => Column::TYPE_SET, 'notNull' => true, 'options' => ['a', 'b', 'c']],
                'a,b'
            ),
            'unsigned'  => RoundTripCase::column(
                'unsigned',
                ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'unsigned' => true],
                5
            ),
            'unsigned_decimal' => RoundTripCase::column(
                'unsigned_decimal',
                ['type' => Column::TYPE_DECIMAL, 'size' => 8, 'scale' => 3, 'notNull' => true, 'unsigned' => true],
                '5.125'
            ),
        ];
    }

    protected static function knownFailures(): array
    {
        // No known failure on MySQL since #339
        return [];
    }
}
