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
    private const NULL_VALUE = 'Failed asserting that null is identical to \'abc\'.';
    private const STRINGS_DIFFER = 'Failed asserting that two strings are identical.';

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
            // The read gives a size to BLOB, the file has none
            'G:blob' => ['issues' => ['#389'], 'text' => 'CHANGE COLUMN `field` `field` BLOB NOT NULL'],
            // The read gives a size to DOUBLE, the file has none
            'G:double' => ['issues' => ['#389'], 'text' => 'CHANGE COLUMN `field` `field` DOUBLE NOT NULL'],
            // The read gives a size to FLOAT, the file has none
            'G:float' => ['issues' => ['#389'], 'text' => 'CHANGE COLUMN `field` `field` FLOAT NOT NULL'],
            // The read gives a size to LONGBLOB, the file has none
            'G:longblob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` LONGBLOB NOT NULL',
            ],
            // The read gives a size to LONGTEXT, the file has none
            'G:longtext' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` LONGTEXT NOT NULL',
            ],
            // The read gives a size to MEDIUMBLOB, the file has none
            'G:mediumblob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` MEDIUMBLOB NOT NULL',
            ],
            // The read gives a size to MEDIUMTEXT, the file has none
            'G:mediumtext' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` MEDIUMTEXT NOT NULL',
            ],
            // The read gives a size to TEXT, the file has none
            'G:text' => ['issues' => ['#389'], 'text' => 'CHANGE COLUMN `field` `field` TEXT NOT NULL'],
            // The read gives a size to TINYBLOB, the file has none
            'G:tinyblob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` TINYBLOB NOT NULL',
            ],
            // The read gives a size to TINYTEXT, the file has none
            'G:tinytext' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` TINYTEXT NOT NULL',
            ],
            // The read gives the size 1 to a BIT with no size; the rename adds a new column
            'R:bit' => ['issues' => ['#342', '#340'], 'text' => 'Failed asserting that 0 is identical to 1.'],
            // The read gives a size to BLOB, the file has none; the rename adds a new column
            'R:blob' => ['issues' => ['#389', '#340'], 'text' => self::STRINGS_DIFFER],
            // The DDL writes no time precision, and the read gives none; the rename adds a new column
            'R:datetime_precision' => ['issues' => ['#339', '#340'], 'text' => self::INVALID_DATETIME],
            // The file has the default null, the read has no default; the rename adds a new column
            'R:default_null' => ['issues' => ['#342', '#340'], 'text' => self::NULL_VALUE],
            // The read gives a size to DOUBLE, the file has none; the rename adds a new column
            'R:double' => [
                'issues' => ['#389', '#340'],
                'text'   => 'Failed asserting that 0.0 is identical to 1.5.',
            ],
            // The read gives a size to FLOAT, the file has none; the rename adds a new column
            'R:float' => [
                'issues' => ['#389', '#340'],
                'text'   => 'Failed asserting that 0.0 is identical to 1.5.',
            ],
            // The fold: JSONB is stored as JSON; the rename adds a new column
            'R:jsonb' => ['issues' => ['#342', '#340'], 'text' => self::STRINGS_DIFFER],
            // The read gives a size to LONGBLOB, the file has none; the rename adds a new column
            'R:longblob' => ['issues' => ['#389', '#340'], 'text' => self::STRINGS_DIFFER],
            // The read gives a size to LONGTEXT, the file has none; the rename adds a new column
            'R:longtext' => ['issues' => ['#389', '#340'], 'text' => self::STRINGS_DIFFER],
            // The read gives a size to MEDIUMBLOB, the file has none; the rename adds a new column
            'R:mediumblob' => ['issues' => ['#389', '#340'], 'text' => self::STRINGS_DIFFER],
            // The read gives a size to MEDIUMTEXT, the file has none; the rename adds a new column
            'R:mediumtext' => ['issues' => ['#389', '#340'], 'text' => self::STRINGS_DIFFER],
            // The read gives a size to TEXT, the file has none; the rename adds a new column
            'R:text' => ['issues' => ['#389', '#340'], 'text' => self::STRINGS_DIFFER],
            // The DDL writes no time precision, and the read gives none; the rename adds a new column
            'R:timestamp_precision' => ['issues' => ['#339', '#340'], 'text' => self::STRINGS_DIFFER],
            // The read gives a size to TINYBLOB, the file has none; the rename adds a new column
            'R:tinyblob' => ['issues' => ['#389', '#340'], 'text' => self::STRINGS_DIFFER],
            // The read gives a size to TINYTEXT, the file has none; the rename adds a new column
            'R:tinytext' => ['issues' => ['#389', '#340'], 'text' => self::STRINGS_DIFFER],
            // The read gives the size 1 to a BIT with no size
            'S:bit' => ['issues' => ['#342'], 'text' => 'CHANGE COLUMN `field` `field` BIT NOT NULL'],
            // The read gives a size to BLOB, the file has none
            'S:blob' => ['issues' => ['#389'], 'text' => 'CHANGE COLUMN `field` `field` BLOB NOT NULL'],
            // The DDL writes no time precision, and the read gives none
            'S:datetime_precision' => [
                'issues' => ['#339'],
                'text'   => 'CHANGE COLUMN `field` `field` DATETIME NOT NULL',
            ],
            // The file has the default null, the read has no default
            'S:default_null' => [
                'issues' => ['#342'],
                'text'   => 'CHANGE COLUMN `field` `field` VARCHAR(32) NULL DEFAULT NULL',
            ],
            // The read gives a size to DOUBLE, the file has none
            'S:double' => ['issues' => ['#389'], 'text' => 'CHANGE COLUMN `field` `field` DOUBLE NOT NULL'],
            // The read gives a size to FLOAT, the file has none
            'S:float' => ['issues' => ['#389'], 'text' => 'CHANGE COLUMN `field` `field` FLOAT NOT NULL'],
            // The fold: JSONB is stored as JSON
            'S:jsonb' => ['issues' => ['#342'], 'text' => 'CHANGE COLUMN `field` `field` JSON NOT NULL'],
            // The read gives a size to LONGBLOB, the file has none
            'S:longblob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` LONGBLOB NOT NULL',
            ],
            // The read gives a size to LONGTEXT, the file has none
            'S:longtext' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` LONGTEXT NOT NULL',
            ],
            // The read gives a size to MEDIUMBLOB, the file has none
            'S:mediumblob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` MEDIUMBLOB NOT NULL',
            ],
            // The read gives a size to MEDIUMTEXT, the file has none
            'S:mediumtext' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` MEDIUMTEXT NOT NULL',
            ],
            // The read gives a size to TEXT, the file has none
            'S:text' => ['issues' => ['#389'], 'text' => 'CHANGE COLUMN `field` `field` TEXT NOT NULL'],
            // The DDL writes no time precision, and the read gives none
            'S:timestamp_precision' => [
                'issues' => ['#339'],
                'text'   => 'CHANGE COLUMN `field` `field` TIMESTAMP NOT NULL',
            ],
            // The read gives a size to TINYBLOB, the file has none
            'S:tinyblob' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` TINYBLOB NOT NULL',
            ],
            // The read gives a size to TINYTEXT, the file has none
            'S:tinytext' => [
                'issues' => ['#389'],
                'text'   => 'CHANGE COLUMN `field` `field` TINYTEXT NOT NULL',
            ],
        ];
    }
}
