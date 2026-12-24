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
use PHPUnit\Framework\Attributes\DataProvider;

final class ColumnTest extends AbstractTestCase
{
    /**
     * The size of the file and the size of the column
     *
     * @return array<string, array{int|string|null, int|string|null}>
     */
    public static function sizeProvider(): array
    {
        return [
            'a decimal number'   => ['20.5', '20.5'],
            'a leading zero'     => ['020', '020'],
            'a number'           => [20, 20],
            'a number as a text' => ['20', 20],
            'no size'            => [null, null],
            'the values of ENUM' => ["'1','2'", "'1','2'"],
            'the values 1 and 2' => ['1,2', '1,2'],
            'zero as a text'     => ['0', 0],
        ];
    }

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
     * The read of a table gives an integer: the exact text of an integer is the same size. Another
     * text stays, for example the values of an ENUM.
     *
     * @see https://github.com/phalcon/migrations/issues/657
     */
    #[DataProvider('sizeProvider')]
    public function testConstructorCastsTheTextOfASize(int|string|null $size, int|string|null $expected): void
    {
        $this->assertSame($expected, (new Column('c', ['size' => $size]))->getSize());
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
