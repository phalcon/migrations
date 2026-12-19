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

namespace Phalcon\Migrations\Tests\Unit\Db;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Tests\AbstractTestCase;

final class ColumnTest extends AbstractTestCase
{
    /**
     * A migration file or a config can give a number or a text for a flag or
     * the scale. The column keeps a bool and an int.
     */
    public function testConstructorCastsFlagsAndScale(): void
    {
        $column = new Column('amount', [
            'type'              => Column::TYPE_DECIMAL,
            'scale'             => '2',
            'notNull'           => 0,
            'unsigned'          => 1,
            'autoIncrement'     => 1,
            'primary'           => 1,
            'first'             => 1,
            'defaultExpression' => 1,
        ]);

        $this->assertSame(2, $column->getScale());
        $this->assertFalse($column->isNotNull());
        $this->assertTrue($column->isUnsigned());
        $this->assertTrue($column->isAutoIncrement());
        $this->assertTrue($column->isPrimary());
        $this->assertTrue($column->isFirst());
        $this->assertTrue($column->isDefaultExpression());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/525
     */
    public function testConstructorKeepsTheGeneratedColumn(): void
    {
        $plain = new Column('b', []);
        $this->assertNull($plain->getGenerated());
        $this->assertFalse($plain->isStored());

        $generated = new Column('c', ['generated' => '(`a` + 1)', 'stored' => 1]);
        $this->assertSame('(`a` + 1)', $generated->getGenerated());
        $this->assertTrue($generated->isStored());
    }
}
