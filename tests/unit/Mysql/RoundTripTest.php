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
            'G:blob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` BLOB NOT NULL',
                'cause'  => 'The read gives a size to BLOB, the file has none',
            ],
            'G:double' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` DOUBLE NOT NULL',
                'cause'  => 'The read gives a size to DOUBLE, the file has none',
            ],
            'G:float' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` FLOAT NOT NULL',
                'cause'  => 'The read gives a size to FLOAT, the file has none',
            ],
            'G:longblob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` LONGBLOB NOT NULL',
                'cause'  => 'The read gives a size to LONGBLOB, the file has none',
            ],
            'G:longtext' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` LONGTEXT NOT NULL',
                'cause'  => 'The read gives a size to LONGTEXT, the file has none',
            ],
            'G:mediumblob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` MEDIUMBLOB NOT NULL',
                'cause'  => 'The read gives a size to MEDIUMBLOB, the file has none',
            ],
            'G:mediumtext' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` MEDIUMTEXT NOT NULL',
                'cause'  => 'The read gives a size to MEDIUMTEXT, the file has none',
            ],
            'G:text' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` TEXT NOT NULL',
                'cause'  => 'The read gives a size to TEXT, the file has none',
            ],
            'G:tinyblob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` TINYBLOB NOT NULL',
                'cause'  => 'The read gives a size to TINYBLOB, the file has none',
            ],
            'G:tinytext' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` TINYTEXT NOT NULL',
                'cause'  => 'The read gives a size to TINYTEXT, the file has none',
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
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The read gives the size 1 to a BIT with no size',
            ],
            'R:blob' => [
                'issues' => ['#389', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The read gives a size to BLOB, the file has none',
            ],
            'R:datetime_precision' => [
                'issues' => ['#339', '#340'],
                'text'   => self::INVALID_DATETIME,
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'R:default_null' => [
                'issues' => ['#342', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The file has the default null, the read has no default',
            ],
            'R:double' => [
                'issues' => ['#389', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The read gives a size to DOUBLE, the file has none',
            ],
            'R:float' => [
                'issues' => ['#389', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The read gives a size to FLOAT, the file has none',
            ],
            'R:jsonb' => [
                'issues' => ['#342', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The fold: JSONB is stored as JSON',
            ],
            'R:longblob' => [
                'issues' => ['#389', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The read gives a size to LONGBLOB, the file has none',
            ],
            'R:longtext' => [
                'issues' => ['#389', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The read gives a size to LONGTEXT, the file has none',
            ],
            'R:mediumblob' => [
                'issues' => ['#389', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The read gives a size to MEDIUMBLOB, the file has none',
            ],
            'R:mediumtext' => [
                'issues' => ['#389', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The read gives a size to MEDIUMTEXT, the file has none',
            ],
            'R:text' => [
                'issues' => ['#389', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The read gives a size to TEXT, the file has none',
            ],
            'R:timestamp_precision' => [
                'issues' => ['#339', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'R:tinyblob' => [
                'issues' => ['#389', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The read gives a size to TINYBLOB, the file has none',
            ],
            'R:tinytext' => [
                'issues' => ['#389', '#340'],
                'text'   => self::OLD_COLUMN_DROP,
                'cause'  => 'The read gives a size to TINYTEXT, the file has none',
            ],
            'S:bit' => [
                'issues' => ['#342'],
                'text'   => 'CHANGE COLUMN `field` `field` BIT NOT NULL',
                'cause'  => 'The read gives the size 1 to a BIT with no size',
            ],
            'S:blob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` BLOB NOT NULL',
                'cause'  => 'The read gives a size to BLOB, the file has none',
            ],
            'S:datetime_precision' => [
                'issues' => ['#339'],
                'text'   => 'CHANGE COLUMN `field` `field` DATETIME NOT NULL',
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'S:default_null' => [
                'issues' => ['#342'],
                'text'   => 'CHANGE COLUMN `field` `field` VARCHAR(32) NULL DEFAULT NULL',
                'cause'  => 'The file has the default null, the read has no default',
            ],
            'S:double' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` DOUBLE NOT NULL',
                'cause'  => 'The read gives a size to DOUBLE, the file has none',
            ],
            'S:float' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` FLOAT NOT NULL',
                'cause'  => 'The read gives a size to FLOAT, the file has none',
            ],
            'S:jsonb' => [
                'issues' => ['#342'],
                'text'   => 'CHANGE COLUMN `field` `field` JSON NOT NULL',
                'cause'  => 'The fold: JSONB is stored as JSON',
            ],
            'S:longblob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` LONGBLOB NOT NULL',
                'cause'  => 'The read gives a size to LONGBLOB, the file has none',
            ],
            'S:longtext' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` LONGTEXT NOT NULL',
                'cause'  => 'The read gives a size to LONGTEXT, the file has none',
            ],
            'S:mediumblob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` MEDIUMBLOB NOT NULL',
                'cause'  => 'The read gives a size to MEDIUMBLOB, the file has none',
            ],
            'S:mediumtext' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` MEDIUMTEXT NOT NULL',
                'cause'  => 'The read gives a size to MEDIUMTEXT, the file has none',
            ],
            'S:text' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` TEXT NOT NULL',
                'cause'  => 'The read gives a size to TEXT, the file has none',
            ],
            'S:timestamp_precision' => [
                'issues' => ['#339'],
                'text'   => 'CHANGE COLUMN `field` `field` TIMESTAMP NOT NULL',
                'cause'  => 'The DDL writes no time precision, and the read gives none',
            ],
            'S:tinyblob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` TINYBLOB NOT NULL',
                'cause'  => 'The read gives a size to TINYBLOB, the file has none',
            ],
            'S:tinytext' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` TINYTEXT NOT NULL',
                'cause'  => 'The read gives a size to TINYTEXT, the file has none',
            ],
        ];
    }
}
