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

    private const INVALID_DATETIME = 'Invalid datetime format';

    // The rename lost the data: the morph dropped the old column
    private const OLD_COLUMN_DROP = 'DROP COLUMN `field`';

    protected static function databaseCases(): array
    {
        return [
            // The common sample '1' is a binary string for MySQL (0x31): too long for BIT(1)
            'bit'       => RoundTripCase::column('bit', ['type' => Column::TYPE_BIT, 'notNull' => true], "\x01"),
            'comment'   => RoundTripCase::column(
                'comment',
                ['type' => Column::TYPE_VARCHAR, 'size' => 32, 'notNull' => true, 'comment' => 'The title'],
                'abc'
            ),
            // The parent is in another database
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
        ];
    }

    protected static function knownFailures(): array
    {
        return [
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
                'text'   => self::INVALID_DATETIME,
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'R:timestamp_precision' => [
                'issues' => ['#339', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'S:datetime_precision' => [
                'issues' => ['#339'],
                'text'   => 'CHANGE COLUMN `field` `field` DATETIME NOT NULL',
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'S:timestamp_precision' => [
                'issues' => ['#339'],
                'text'   => 'CHANGE COLUMN `field` `field` TIMESTAMP NOT NULL',
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
        ];
    }
}
