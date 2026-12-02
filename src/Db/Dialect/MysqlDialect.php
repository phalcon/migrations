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

namespace Phalcon\Migrations\Db\Dialect;

use Phalcon\Migrations\Db\Column;

/**
 * The rules of MySQL
 *
 * @internal
 */
final class MysqlDialect extends AbstractDialect
{
    protected const DDL_NO_SIZE = [
        Column::TYPE_BLOB,
        Column::TYPE_BOOLEAN,
        Column::TYPE_DATE,
        Column::TYPE_DOUBLE,
        Column::TYPE_FLOAT,
        Column::TYPE_JSON,
        Column::TYPE_LONGBLOB,
        Column::TYPE_LONGTEXT,
        Column::TYPE_MEDIUMBLOB,
        Column::TYPE_MEDIUMTEXT,
        Column::TYPE_TEXT,
        Column::TYPE_TINYBLOB,
        Column::TYPE_TINYTEXT,
    ];

    protected const DDL_TYPES = [
        Column::TYPE_BIGINTEGER   => 'BIGINT',
        Column::TYPE_BIT          => 'BIT',
        Column::TYPE_BLOB         => 'BLOB',
        Column::TYPE_BOOLEAN      => 'TINYINT(1)',
        Column::TYPE_CHAR         => 'CHAR',
        Column::TYPE_DATE         => 'DATE',
        Column::TYPE_DATETIME     => 'DATETIME',
        Column::TYPE_DECIMAL      => 'DECIMAL',
        Column::TYPE_DOUBLE       => 'DOUBLE',
        Column::TYPE_ENUM         => 'ENUM',
        Column::TYPE_FLOAT        => 'FLOAT',
        Column::TYPE_INTEGER      => 'INT',
        Column::TYPE_JSON         => 'JSON',
        Column::TYPE_JSONB        => 'JSON',
        Column::TYPE_LONGBLOB     => 'LONGBLOB',
        Column::TYPE_LONGTEXT     => 'LONGTEXT',
        Column::TYPE_MEDIUMBLOB   => 'MEDIUMBLOB',
        Column::TYPE_MEDIUMINTEGER => 'MEDIUMINT',
        Column::TYPE_MEDIUMTEXT   => 'MEDIUMTEXT',
        Column::TYPE_SET          => 'SET',
        Column::TYPE_SMALLINTEGER => 'SMALLINT',
        Column::TYPE_TEXT         => 'TEXT',
        Column::TYPE_TIME         => 'TIME',
        Column::TYPE_TIMESTAMP    => 'TIMESTAMP',
        Column::TYPE_TINYBLOB     => 'TINYBLOB',
        Column::TYPE_TINYINTEGER  => 'TINYINT',
        Column::TYPE_TINYTEXT     => 'TINYTEXT',
        Column::TYPE_VARCHAR      => 'VARCHAR',
    ];

    protected const DEFAULT_SIZES = [
        Column::TYPE_BIT  => 1,
        Column::TYPE_CHAR => 1,
    ];

    /**
     * A time type with no precision has the precision 0 (#339)
     */
    protected const IMPLIED_SIZES = [
        Column::TYPE_DATETIME  => 0,
        Column::TYPE_TIME      => 0,
        Column::TYPE_TIMESTAMP => 0,
    ];

    // The PRIMARY index holds the primary key
    protected const KEEPS_PRIMARY = false;

    protected const NORMAL_TYPES = [
        Column::TYPE_JSONB => Column::TYPE_JSON,
    ];

    protected const READ_TYPES = [
        'bigint'            => Column::TYPE_BIGINTEGER,
        'bit'               => Column::TYPE_BIT,
        'blob'              => Column::TYPE_BLOB,
        'char'              => Column::TYPE_CHAR,
        'date'              => Column::TYPE_DATE,
        'datetime'          => Column::TYPE_DATETIME,
        'decimal'           => Column::TYPE_DECIMAL,
        'double'            => Column::TYPE_DOUBLE,
        'enum'              => Column::TYPE_ENUM,
        'float'             => Column::TYPE_FLOAT,
        'int'               => Column::TYPE_INTEGER,
        'json'              => Column::TYPE_JSON,
        'longblob'          => Column::TYPE_LONGBLOB,
        'longtext'          => Column::TYPE_LONGTEXT,
        'mediumblob'        => Column::TYPE_MEDIUMBLOB,
        'mediumint'         => Column::TYPE_MEDIUMINTEGER,
        'mediumtext'        => Column::TYPE_MEDIUMTEXT,
        'set'               => Column::TYPE_SET,
        'smallint'          => Column::TYPE_SMALLINTEGER,
        'text'              => Column::TYPE_TEXT,
        'time'              => Column::TYPE_TIME,
        'timestamp'         => Column::TYPE_TIMESTAMP,
        'tinyblob'          => Column::TYPE_TINYBLOB,
        'tinyint'           => Column::TYPE_TINYINTEGER,
        'tinytext'          => Column::TYPE_TINYTEXT,
        'varchar'           => Column::TYPE_VARCHAR,
        // TINYINT(1) is a boolean (the extended type of the read)
        'tinyint(1)'        => Column::TYPE_BOOLEAN,
    ];

    /**
     * The time types keep their size: the database stores the precision (#339)
     */
    protected const STORED_NO_SIZE = [
        Column::TYPE_BLOB,
        Column::TYPE_BOOLEAN,
        Column::TYPE_DATE,
        Column::TYPE_DOUBLE,
        Column::TYPE_ENUM,
        Column::TYPE_FLOAT,
        Column::TYPE_JSON,
        Column::TYPE_LONGBLOB,
        Column::TYPE_LONGTEXT,
        Column::TYPE_MEDIUMBLOB,
        Column::TYPE_MEDIUMTEXT,
        Column::TYPE_SET,
        Column::TYPE_TEXT,
        Column::TYPE_TINYBLOB,
        Column::TYPE_TINYTEXT,
    ];
}
