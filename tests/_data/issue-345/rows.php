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

use Phalcon\Migrations\Db\Column;

/**
 * The columns and the rows of the data file fixture (#345): each special
 * value of the format
 */
return [
    'columns' => [
        new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
        new Column('amount', ['type' => Column::TYPE_INTEGER]),
        new Column('price', ['type' => Column::TYPE_DECIMAL, 'size' => 10, 'scale' => 2]),
        new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 255]),
    ],
    'rows'    => [
        ['id' => 1, 'amount' => null, 'price' => null, 'name' => null],
        ['id' => 2, 'amount' => '', 'price' => 1.5, 'name' => ''],
        ['id' => 3, 'amount' => 7, 'price' => 0, 'name' => 'NULL'],
        ['id' => 4, 'amount' => 0, 'price' => -2.25, 'name' => 'it\'s "quoted"'],
        ['id' => 5, 'amount' => 1, 'price' => 3, 'name' => 'back\\slash'],
        ['id' => 6, 'amount' => 2, 'price' => 4, 'name' => "line\nbreak"],
        ['id' => 7, 'amount' => 3, 'price' => 5, 'name' => 'a,b c'],
        ['id' => 8, 'amount' => 4, 'price' => 6, 'name' => 'ünïcödé'],
        ['id' => 9, 'amount' => 5, 'price' => 7, 'name' => "tab\tand\r\ncrlf"],
        ['id' => 10, 'amount' => 6, 'price' => 8, 'name' => '\\NULL'],
        ['id' => 11, 'amount' => 7, 'price' => 9, 'name' => 'ends\\'],
        ['id' => 12, 'amount' => 8, 'price' => 10, 'name' => 'x\\"y'],
    ],
];
