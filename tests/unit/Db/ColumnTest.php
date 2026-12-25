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
use ReflectionClass;
use TypeError;

use function str_starts_with;
use function strtoupper;
use function ucfirst;

final class ColumnTest extends AbstractTestCase
{
    /**
     * The size and the scale of the file, and the size and the scale of the column
     *
     * @return array<string, array{int|string|null, int|null, int|string|null, int|null}>
     */
    public static function sizeProvider(): array
    {
        return [
            '18 digits'               => ['999999999999999999', null, 999999999999999999, null],
            '19 digits'               => ['9999999999999999999', null, '9999999999999999999', null],
            '19 digits in the scale'  => ['10,9999999999999999999', null, '10,9999999999999999999', null],
            'a decimal number'        => ['20.5', null, '20.5', null],
            'a leading zero'          => ['020', null, 20, null],
            'a negative scale'        => ['10,-2', null, 10, -2],
            'a number'                => [20, null, 20, null],
            'a number as a text'      => ['20', null, 20, null],
            'a number with a scale'   => ['10', 2, 10, 2],
            'a space'                 => [' ', null, ' ', null],
            'a space after'           => ['20 ', null, 20, null],
            'a space before'          => [' 20', null, 20, null],
            'an empty text'           => ['', null, '', null],
            'no second number'        => ['10,', null, '10,', null],
            'no size'                 => [null, null, null, null],
            'the values of ENUM'      => ["'1','2'", null, "'1','2'", null],
            'three numbers'           => ['10,2,2', null, '10,2,2', null],
            'two numbers'             => ['10,2', null, 10, 2],
            'two numbers and a scale' => ['10,2', 2, '10,2', 2],
            'two numbers and spaces'  => [' 10 , 2 ', null, 10, 2],
            'two numbers and zeros'   => ['010,02', null, 10, 2],
            'zero as a text'          => ['0', null, 0, null],
            'zero as the scale'       => ['10,0', null, 10, 0],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function typeProvider(): array
    {
        $types = [];
        foreach ((new ReflectionClass(Column::class))->getConstants() as $name => $type) {
            if (str_starts_with($name, 'TYPE_')) {
                $types[$name] = [$type];
            }
        }

        return $types;
    }

    /**
     * A text that is not a type of the package
     *
     * @return array<string, array{string}>
     */
    public static function typeTextProvider(): array
    {
        return [
            'a type with its size'   => ['VARCHAR(20)'],
            'a type with its values' => ["ENUM('A','b')"],
            'a type with quotes'     => ['"OrderStatus"'],
            'an unknown type'        => ['ARRAY'],
        ];
    }

    /**
     * The database has no PHP boolean, and the text of false is the empty text
     *
     * @see https://github.com/phalcon/migrations/issues/683
     */
    public function testConstructorCastsABooleanDefault(): void
    {
        $this->assertSame(1, (new Column('c', ['default' => true]))->getDefault());
        $this->assertSame(0, (new Column('c', ['default' => false]))->getDefault());
        $this->assertSame('', (new Column('c', ['default' => '']))->getDefault());
        $this->assertNull((new Column('c', ['default' => null]))->getDefault());
    }

    /**
     * A file of generate on PostgreSQL has the text "true" or "false" for a BOOLEAN column. Another
     * word and another type keep the text.
     *
     * @see https://github.com/phalcon/migrations/issues/687
     */
    public function testConstructorCastsABooleanTextOfABooleanColumn(): void
    {
        $default = static fn (string $default, array $options = []): mixed => (new Column(
            'c',
            $options + ['type' => Column::TYPE_BOOLEAN, 'default' => $default]
        ))->getDefault();

        $this->assertSame(1, $default('true'));
        $this->assertSame(0, $default('false'));
        $this->assertSame(1, $default('True', ['type' => 'BOOLEAN']));
        $this->assertSame(0, $default(" FALSE\n"));
        $this->assertSame('yes', $default('yes'));
        $this->assertSame('1', $default('1'));
        $this->assertSame('true', $default('true', ['type' => Column::TYPE_VARCHAR]));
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
     * The read of a table gives an integer: the text of a number is the same size, and a second
     * number is the scale. Another text stays, for example the values of an ENUM.
     *
     * @see https://github.com/phalcon/migrations/issues/657
     * @see https://github.com/phalcon/migrations/issues/675
     */
    #[DataProvider('sizeProvider')]
    public function testConstructorCastsTheTextOfASize(
        int|string|null $size,
        ?int $scale,
        int|string|null $expectedSize,
        ?int $expectedScale
    ): void {
        $column = new Column('c', ['size' => $size, 'scale' => $scale]);

        $this->assertSame($expectedSize, $column->getSize());
        $this->assertSame($expectedScale, $column->getScale());
    }

    /**
     * generate shows the exact name of an unknown type
     *
     * @see https://github.com/phalcon/migrations/issues/659
     */
    #[DataProvider('typeTextProvider')]
    public function testConstructorKeepsAnotherTextOfTheType(string $type): void
    {
        $this->assertSame($type, (new Column('c', ['type' => $type]))->getType());
    }

    /**
     * A size is a number or a text: a float is an error of the file, not its number
     *
     * @see https://github.com/phalcon/migrations/issues/675
     */
    public function testConstructorKeepsTheErrorOfAFloatSize(): void
    {
        $this->expectException(TypeError::class);

        new Column('c', ['size' => 10.0]);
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

    /**
     * MySQL makes another column from the size: DOUBLE from FLOAT(53), MEDIUMTEXT from TEXT(100000)
     *
     * @see https://github.com/phalcon/migrations/issues/659
     */
    public function testConstructorKeepsTheTypeWithASize(): void
    {
        foreach (['BLOB', 'FLOAT', 'TEXT'] as $type) {
            $this->assertSame($type, (new Column('c', ['type' => $type, 'size' => 100]))->getType());
        }
    }

    /**
     * PostgreSQL refuses the number 1 as an expression of a BOOLEAN column
     *
     * @see https://github.com/phalcon/migrations/issues/687
     */
    public function testConstructorMakesABooleanDefaultAValue(): void
    {
        $options = ['type' => Column::TYPE_BOOLEAN, 'defaultExpression' => true];
        foreach ([true, 'true'] as $default) {
            $column = new Column('c', $options + ['default' => $default]);

            $this->assertSame(1, $column->getDefault());
            $this->assertFalse($column->isDefaultExpression());
        }

        $column = new Column('c', $options + ['default' => 'NOT false']);

        $this->assertSame('NOT false', $column->getDefault());
        $this->assertTrue($column->isDefaultExpression());

        // MySQL takes only an expression as the default of a TEXT column
        $column = new Column('c', ['type' => Column::TYPE_TEXT, 'default' => true, 'defaultExpression' => true]);

        $this->assertSame(1, $column->getDefault());
        $this->assertTrue($column->isDefaultExpression());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/659
     */
    #[DataProvider('typeProvider')]
    public function testConstructorTakesTheTypeInEachLetterCase(string $type): void
    {
        foreach ([$type, strtoupper($type), ucfirst($type)] as $name) {
            $this->assertSame($type, (new Column('c', ['type' => $name]))->getType());
        }
    }

    public function testWithDefaultMakesAnotherColumn(): void
    {
        $column = new Column('c', ['type' => Column::TYPE_DATE, 'default' => '2026-1-2']);

        $this->assertSame('2026-01-02', $column->withDefault('2026-01-02')->getDefault());
        $this->assertSame('2026-1-2', $column->getDefault());
    }
}
