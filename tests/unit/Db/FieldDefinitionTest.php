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
use Phalcon\Migrations\Db\FieldDefinition;
use Phalcon\Migrations\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_merge;

final class FieldDefinitionTest extends AbstractTestCase
{
    public const COLUMN_DEF  = [
        'type'    => Column::TYPE_VARCHAR,
        'notNull' => true,
        'size'    => 2047,
        'after'   => 'id',
    ];
    public const COLUMN_NAME = 'login';
    public const ID_COLUMN_DEF = [
        'type'          => Column::TYPE_INTEGER,
        'notNull'       => true,
        'autoIncrement' => true,
        'size'          => 11,
        'first'         => true,
    ];
    public const NEW_COLUMN_DEF  = [
        'type'    => Column::TYPE_VARCHAR,
        'notNull' => true,
        'size'    => 4096,
        'after'   => 'id',
    ];

    public const NEW_COLUMN_NAME = 'username';

    public const NEXT_COLUMN         = 'password';
    public const PASSWORD_COLUMN_DEF = [
        'type'    => Column::TYPE_VARCHAR,
        'notNull' => true,
        'size'    => 2047,
    ];

    public const PREV_COLUMN   = 'id';

    public static function changedAttributesProvider(): array
    {
        // The attributes of the file column that differ from the database column
        return [
            'comment' => [['comment' => 'The login']],
            'default' => [['default' => 'guest']],
            'notNull' => [['notNull' => false]],
            'size'    => [['size' => 4096]],
        ];
    }

    public static function integerTypesProvider(): array
    {
        return [
            [Column::TYPE_BIGINTEGER],
            [Column::TYPE_BOOLEAN],
            [Column::TYPE_INTEGER],
            [Column::TYPE_MEDIUMINTEGER],
            [Column::TYPE_SMALLINTEGER],
            [Column::TYPE_TINYINTEGER],
        ];
    }

    /**
     * The morph compares the normal forms, and the DDL uses the file column
     *
     * @see https://github.com/phalcon/migrations/issues/342
     */
    public function testComparesTheCompareColumns(): void
    {
        $varchar = new Column(self::COLUMN_NAME, ['type' => Column::TYPE_VARCHAR, 'size' => 10]);
        $text    = new Column(self::COLUMN_NAME, ['type' => Column::TYPE_TEXT]);
        $normal  = new Column(self::COLUMN_NAME, ['type' => Column::TYPE_TEXT]);

        $file = new FieldDefinition($varchar, compareColumn: $normal);
        $read = new FieldDefinition($text, compareColumn: $normal);

        $this->assertFalse($file->isChangedData($read));
        $this->assertSame($varchar, $file->getColumn());
        // With no compare column, the compare is as before
        $this->assertTrue((new FieldDefinition($varchar))->isChangedData(new FieldDefinition($text)));
    }

    public function testCreate(): void
    {
        $column          = new Column(self::COLUMN_NAME, self::COLUMN_DEF);
        $fieldDefinition = new FieldDefinition($column);

        $this->assertSame($column->getName(), $fieldDefinition->getName());
    }

    /**
     * The pair by place compares the types of the normal forms (#342)
     *
     * @see https://github.com/phalcon/migrations/issues/340
     */
    public function testGetPairedDefinitionComparesTheTypesOfTheCompareColumns(): void
    {
        $database = new FieldDefinition(
            new Column(self::COLUMN_NAME, ['type' => Column::TYPE_TEXT]),
            compareColumn: new Column(self::COLUMN_NAME, ['type' => Column::TYPE_TEXT])
        );
        $databasePrev = $this->createPrev($database);
        $file         = new FieldDefinition(
            new Column(self::NEW_COLUMN_NAME, ['type' => Column::TYPE_VARCHAR, 'size' => 10]),
            compareColumn: new Column(self::NEW_COLUMN_NAME, ['type' => Column::TYPE_TEXT])
        );
        $this->createPrev($file);

        $databaseFields = [
            $databasePrev->getName() => $databasePrev,
            $database->getName()     => $database,
        ];

        $this->assertSame($database, $file->getPairedDefinition($databaseFields));
    }

    public function testGetPairedDefinitionFoundByName(): void
    {
        $column = new Column(self::COLUMN_NAME, self::COLUMN_DEF);
        $def    = new FieldDefinition($column);

        $externalFields = [self::COLUMN_NAME => $def];

        $this->assertSame($def, $def->getPairedDefinition($externalFields));
    }

    public function testGetPairedDefinitionFoundByNextField(): void
    {
        // The file renames "login" to "username". The next field is the same.
        $database     = new FieldDefinition(new Column(self::COLUMN_NAME, self::COLUMN_DEF));
        $databaseNext = $this->createNext($database);
        $file         = new FieldDefinition(new Column(self::NEW_COLUMN_NAME, self::COLUMN_DEF));
        $this->createNext($file);

        $databaseFields = [
            $database->getName()     => $database,
            $databaseNext->getName() => $databaseNext,
        ];

        $this->assertSame($database, $file->getPairedDefinition($databaseFields));
    }

    /**
     * A rename can change the other attributes of the column (#340)
     *
     * @see https://github.com/phalcon/migrations/issues/340
     */
    #[DataProvider('changedAttributesProvider')]
    public function testGetPairedDefinitionPairsByPlaceWithOtherAttributes(array $changed): void
    {
        $database     = new FieldDefinition(new Column(self::COLUMN_NAME, self::COLUMN_DEF));
        $databasePrev = $this->createPrev($database);
        $file         = new FieldDefinition(
            new Column(self::NEW_COLUMN_NAME, array_merge(self::COLUMN_DEF, $changed))
        );
        $this->createPrev($file);

        $databaseFields = [
            $databasePrev->getName() => $databasePrev,
            $database->getName()     => $database,
        ];

        $this->assertSame($database, $file->getPairedDefinition($databaseFields));
    }

    public function testGetPairedDefinitionReturnsNullForAnotherType(): void
    {
        // The field in the same position has another type
        $database     = new FieldDefinition(new Column(self::COLUMN_NAME, self::COLUMN_DEF));
        $databasePrev = $this->createPrev($database);
        $file         = new FieldDefinition(
            new Column(self::NEW_COLUMN_NAME, ['type' => Column::TYPE_TEXT] + self::COLUMN_DEF)
        );
        $this->createPrev($file);

        $databaseFields = [
            $databasePrev->getName() => $databasePrev,
            $database->getName()     => $database,
        ];

        $this->assertNull($file->getPairedDefinition($databaseFields));
    }

    /**
     * A new column before a column of the table is not a rename of that
     * column when the file has that column by name
     *
     * @see https://github.com/phalcon/migrations/issues/340
     */
    public function testGetPairedDefinitionSkipsAColumnWithANameOfItsOwnSide(): void
    {
        $databaseFields = $this->linkedFields(['id', 'b']);
        $fileFields     = $this->linkedFields(['id', 'a_new', 'b']);

        $this->assertNull($fileFields['a_new']->getPairedDefinition($databaseFields, $fileFields));
        // With no own fields, the column at the place is the pair, as before
        $this->assertSame($databaseFields['b'], $fileFields['a_new']->getPairedDefinition($databaseFields));
    }

    public function testGetPreviousAndGetNextReturnNullByDefault(): void
    {
        $column = new Column(self::COLUMN_NAME, self::COLUMN_DEF);
        $def    = new FieldDefinition($column);

        $this->assertNull($def->getPrevious());
        $this->assertNull($def->getNext());
    }

    public function testIsChangedData(): void
    {
        $column          = new Column(self::COLUMN_NAME, self::COLUMN_DEF);
        $fieldDefinition = new FieldDefinition($column);

        $columnChanged          = new Column(self::NEW_COLUMN_NAME, self::NEW_COLUMN_DEF);
        $fieldDefinitionChanged = new FieldDefinition($columnChanged);

        $this->assertFalse($fieldDefinition->isChangedData($fieldDefinition));
        $this->assertTrue($fieldDefinition->isChangedData($fieldDefinitionChanged));
    }

    /**
     * The read of a DECIMAL default is the text of the database: two number
     * texts with the same exact value are the same, and a float is not exact
     *
     * @see https://github.com/phalcon/migrations/issues/528
     */
    public function testIsChangedDataComparesADecimalDefaultExactly(): void
    {
        $column = static fn (string $type, mixed $default): FieldDefinition => new FieldDefinition(
            new Column('n', ['type' => $type, 'default' => $default])
        );

        $this->assertFalse($column(Column::TYPE_DECIMAL, '1.50')->isChangedData($column(Column::TYPE_DECIMAL, '1.5')));
        $this->assertFalse($column(Column::TYPE_DECIMAL, '0.00')->isChangedData($column(Column::TYPE_DECIMAL, '-0')));
        $this->assertFalse(
            $column(Column::TYPE_DECIMAL, '100000')->isChangedData($column(Column::TYPE_DECIMAL, '1e5'))
        );
        $this->assertFalse(
            $column(Column::TYPE_DECIMAL, '1.5e3')->isChangedData($column(Column::TYPE_DECIMAL, '1500'))
        );
        // The second run of an older file changes nothing
        $this->assertFalse(
            $column(Column::TYPE_DECIMAL, '1.2345678901235E+19')
                ->isChangedData($column(Column::TYPE_DECIMAL, '12345678901235000000.000000000'))
        );
        $this->assertFalse(
            $column(Column::TYPE_DECIMAL, '-0.000001')->isChangedData($column(Column::TYPE_DECIMAL, '-1.0E-6'))
        );
        $this->assertFalse($column(Column::TYPE_DECIMAL, '1.5')->isChangedData($column(Column::TYPE_DECIMAL, 1.5)));
        $this->assertTrue(
            $column(Column::TYPE_DECIMAL, '12345678901234567890.123456789')
                ->isChangedData($column(Column::TYPE_DECIMAL, 1.2345678901234567E+19))
        );
        $this->assertTrue(
            $column(Column::TYPE_DECIMAL, '12345678901234567890.123456789')
                ->isChangedData($column(Column::TYPE_DECIMAL, '12345678901234567890.123456780'))
        );
        // The digits after the 17th also count: an older file with "0.1" changes such a column
        $this->assertTrue(
            $column(Column::TYPE_DECIMAL, '0.1')->isChangedData($column(Column::TYPE_DECIMAL, '0.10000000000000000001'))
        );
        // Each part of the value counts: the sign, the digits and the exponent
        $changes = [
            ['1.5', '-1.5'],
            ['1.5', '2.5'],
            ['-1.5', '-2.5'],
            ['1.5', '15'],
            ['-1.5', '-15'],
            ['1500', '1e52'],
            ['-1500', '-1e52'],
        ];
        foreach ($changes as [$first, $second]) {
            $this->assertTrue(
                $column(Column::TYPE_DECIMAL, $first)->isChangedData($column(Column::TYPE_DECIMAL, $second)),
                $first . ' ' . $second
            );
        }
        // A float with no digits (INF) is not the value 0
        $this->assertTrue($column(Column::TYPE_DECIMAL, INF)->isChangedData($column(Column::TYPE_DECIMAL, '0')));
        // A text compares as a text
        $this->assertTrue($column(Column::TYPE_VARCHAR, '1.50')->isChangedData($column(Column::TYPE_VARCHAR, '1.5')));
    }

    /**
     * The read of a FLOAT or DOUBLE column gives the text of the database: two texts with the
     * same float value are the same, on each database
     *
     * @see https://github.com/phalcon/migrations/issues/529
     */
    public function testIsChangedDataComparesAFloatDefaultByValue(): void
    {
        $column = static fn (string $type, string $default): FieldDefinition => new FieldDefinition(
            new Column('n', ['type' => $type, 'default' => $default])
        );

        foreach ([Column::TYPE_DOUBLE, Column::TYPE_FLOAT] as $type) {
            $this->assertFalse($column($type, '2.50')->isChangedData($column($type, '2.5')), $type);
            $this->assertFalse($column($type, '1.0E+20')->isChangedData($column($type, '1e20')), $type);
            $this->assertTrue(
                $column($type, '0.3')->isChangedData($column($type, '0.30000000000000004')),
                $type
            );
            // A text that is not a number compares as a text (#518)
            $this->assertFalse($column($type, 'NaN')->isChangedData($column($type, 'NaN')), $type);
            $this->assertTrue($column($type, 'NaN')->isChangedData($column($type, 'Infinity')), $type);
        }
    }

    public function testIsChangedDataComparesAutoIncrementAndDefaultOneByOne(): void
    {
        $base          = new FieldDefinition(new Column('id', ['type' => Column::TYPE_INTEGER]));
        $autoIncrement = new FieldDefinition(
            new Column('id', ['type' => Column::TYPE_INTEGER, 'autoIncrement' => true])
        );
        // A default of null: only hasDefault() changes, getDefault() stays null
        $nullDefault   = new FieldDefinition(new Column('id', ['type' => Column::TYPE_INTEGER, 'default' => null]));

        $this->assertTrue($autoIncrement->isChangedData($base));
        $this->assertTrue($nullDefault->isChangedData($base));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/89
     */
    public function testIsChangedDataComparesComment(): void
    {
        $file     = new FieldDefinition(
            new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'comment' => 'new'])
        );
        $database = new FieldDefinition(
            new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'comment' => 'old'])
        );
        $none     = new FieldDefinition(
            new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 10])
        );

        $this->assertTrue($file->isChangedData($database));
        $this->assertTrue($none->isChangedData($database));
        $this->assertFalse($file->isChangedData($file));
    }

    /**
     * The file has a default as a text, the read of a numeric column gives a
     * number: the same value is no change
     *
     * @see https://github.com/phalcon/migrations/issues/320
     */
    public function testIsChangedDataComparesNumericDefaultByValue(): void
    {
        $column = static fn (string $type, mixed $default): FieldDefinition => new FieldDefinition(
            new Column('n', ['type' => $type, 'default' => $default])
        );

        $this->assertFalse($column(Column::TYPE_INTEGER, '0')->isChangedData($column(Column::TYPE_INTEGER, 0)));
        $this->assertFalse($column(Column::TYPE_INTEGER, 0)->isChangedData($column(Column::TYPE_INTEGER, '0')));
        $this->assertFalse($column(Column::TYPE_DECIMAL, 1.5)->isChangedData($column(Column::TYPE_DECIMAL, '1.5')));
        $this->assertFalse($column(Column::TYPE_DECIMAL, '1.5')->isChangedData($column(Column::TYPE_DECIMAL, 1.5)));
        $this->assertFalse($column(Column::TYPE_DECIMAL, '1.50')->isChangedData($column(Column::TYPE_DECIMAL, 1.5)));
        $this->assertTrue($column(Column::TYPE_INTEGER, '1')->isChangedData($column(Column::TYPE_INTEGER, 2)));
        $this->assertTrue($column(Column::TYPE_DECIMAL, 'abc')->isChangedData($column(Column::TYPE_DECIMAL, 1.5)));
        // A text compares as a text
        $this->assertTrue($column(Column::TYPE_VARCHAR, '1.0')->isChangedData($column(Column::TYPE_VARCHAR, '1')));
        $this->assertTrue($column(Column::TYPE_VARCHAR, null)->isChangedData($column(Column::TYPE_VARCHAR, '')));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/258
     */
    public function testIsChangedDataComparesOnUpdate(): void
    {
        $file     = new FieldDefinition(
            new Column('updated', ['type' => Column::TYPE_TIMESTAMP, 'onUpdate' => 'CURRENT_TIMESTAMP'])
        );
        $database = new FieldDefinition(new Column('updated', ['type' => Column::TYPE_TIMESTAMP]));

        $this->assertTrue($file->isChangedData($database));
        $this->assertFalse($file->isChangedData($file));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/237
     */
    public function testIsChangedDataComparesOptions(): void
    {
        $file     = new FieldDefinition(
            new Column('kind', ['type' => Column::TYPE_ENUM, 'notNull' => true, 'options' => ['a', 'b']])
        );
        $database = new FieldDefinition(
            new Column('kind', ['type' => Column::TYPE_ENUM, 'notNull' => true, 'options' => ['a', 'c']])
        );

        $this->assertTrue($file->isChangedData($database));
        $this->assertFalse($file->isChangedData($file));
    }

    public function testIsChangedDataComparesSizeAndScaleOfDecimal(): void
    {
        $file   = new FieldDefinition(
            new Column('price', ['type' => Column::TYPE_DECIMAL, 'size' => 10, 'scale' => 2])
        );
        $scale  = new FieldDefinition(
            new Column('price', ['type' => Column::TYPE_DECIMAL, 'size' => 10, 'scale' => 4])
        );
        $size   = new FieldDefinition(
            new Column('price', ['type' => Column::TYPE_DECIMAL, 'size' => 12, 'scale' => 2])
        );

        $this->assertTrue($file->isChangedData($scale));
        $this->assertTrue($file->isChangedData($size));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/525
     */
    public function testIsChangedDataComparesTheGeneratedColumn(): void
    {
        $virtual = new FieldDefinition(
            new Column('b', ['type' => Column::TYPE_INTEGER, 'generated' => '(`a` * 2)'])
        );
        $plain   = new FieldDefinition(new Column('b', ['type' => Column::TYPE_INTEGER]));
        $stored  = new FieldDefinition(
            new Column('b', ['type' => Column::TYPE_INTEGER, 'generated' => '(`a` * 2)', 'stored' => true])
        );

        $this->assertTrue($virtual->isChangedData($plain));
        $this->assertTrue($virtual->isChangedData($stored));
        $this->assertFalse($virtual->isChangedData($virtual));
        $this->assertFalse($stored->isChangedData($stored));
    }

    /**
     * The primary key is in the index sync. A file for MySQL has no primary
     * flag on the column.
     *
     * @see https://github.com/phalcon/migrations/issues/237
     */
    public function testIsChangedDataIgnoresPrimary(): void
    {
        $file     = new FieldDefinition(new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]));
        $database = new FieldDefinition(
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true])
        );

        $this->assertFalse($file->isChangedData($database));
    }

    /**
     * The database gives scale 0 and the numeric precision (or no size) for
     * an integer. A migration file has no scale, and a display width or no
     * size. These values do not change the storage of an integer.
     *
     * @see https://github.com/phalcon/migrations/issues/218
     */
    #[DataProvider('integerTypesProvider')]
    public function testIsChangedDataIgnoresSizeAndScaleOfIntegerTypes(string $type): void
    {
        $file     = new FieldDefinition(
            new Column('amount', ['type' => $type, 'size' => 11, 'notNull' => true])
        );
        $database = new FieldDefinition(
            new Column('amount', ['type' => $type, 'size' => null, 'scale' => 0, 'notNull' => true])
        );
        $nullable = new FieldDefinition(
            new Column('amount', ['type' => $type, 'size' => 11, 'notNull' => false])
        );

        $this->assertFalse($file->isChangedData($database));
        $this->assertTrue($file->isChangedData($nullable));
    }

    public function testIsChangedNameReturnsFalseForSameName(): void
    {
        $column1 = new Column(self::COLUMN_NAME, self::COLUMN_DEF);
        $column2 = new Column(self::COLUMN_NAME, self::NEW_COLUMN_DEF);
        $def1    = new FieldDefinition($column1);
        $def2    = new FieldDefinition($column2);

        $this->assertFalse($def1->isChangedName($def2));
    }

    public function testIsChangedReturnsFalseForSameDefinition(): void
    {
        $column          = new Column(self::COLUMN_NAME, self::COLUMN_DEF);
        $fieldDefinition = new FieldDefinition($column);

        $this->assertFalse($fieldDefinition->isChanged($fieldDefinition));
    }

    public function testIsChangedReturnsTrueForDifferentData(): void
    {
        $column1 = new Column(self::COLUMN_NAME, self::COLUMN_DEF);
        $column2 = new Column(self::COLUMN_NAME, self::NEW_COLUMN_DEF);
        $def1    = new FieldDefinition($column1);
        $def2    = new FieldDefinition($column2);

        $this->assertTrue($def1->isChanged($def2));
    }

    public function testIsChangedReturnsTrueForDifferentName(): void
    {
        $column1 = new Column(self::COLUMN_NAME, self::COLUMN_DEF);
        $column2 = new Column(self::NEW_COLUMN_NAME, self::COLUMN_DEF);
        $def1    = new FieldDefinition($column1);
        $def2    = new FieldDefinition($column2);

        $this->assertTrue($def1->isChanged($def2));
    }

    public function testNameChanged(): void
    {
        $column        = new Column(self::COLUMN_NAME, self::COLUMN_DEF);
        $columnChanged = new Column(self::NEW_COLUMN_NAME, self::COLUMN_DEF);

        $fieldDefinition        = new FieldDefinition($column);
        $fieldDefinitionChanged = new FieldDefinition($columnChanged);

        $prevFieldDefinition = $this->createPrev($fieldDefinition);
        $nextFieldDefinition = $this->createNext($fieldDefinition);

        $localFields                                  = [];
        $localFields[$fieldDefinition->getName()]     = $fieldDefinition;
        $localFields[$prevFieldDefinition->getName()] = $prevFieldDefinition;
        $localFields[$nextFieldDefinition->getName()] = $nextFieldDefinition;

        $pairedDefinition = $fieldDefinitionChanged->getPairedDefinition($localFields);

        $this->assertNull($pairedDefinition);
    }

    public function testSetPrevAndNext(): void
    {
        $column          = new Column(self::COLUMN_NAME, self::COLUMN_DEF);
        $fieldDefinition = new FieldDefinition($column);

        $prevColumn          = new Column(self::PREV_COLUMN, self::ID_COLUMN_DEF);
        $prevFieldDefinition = new FieldDefinition($prevColumn);
        $fieldDefinition->setPrevious($prevFieldDefinition);

        $nextColumn          = new Column(self::NEXT_COLUMN, self::PASSWORD_COLUMN_DEF);
        $nextFieldDefinition = new FieldDefinition($nextColumn);
        $fieldDefinition->setNext($nextFieldDefinition);

        $this->assertSame($prevColumn->getName(), $fieldDefinition->getPrevious()
                                                                  ->getColumn()
                                                                  ->getName());
        $this->assertSame($nextColumn->getName(), $fieldDefinition->getNext()
                                                                  ->getColumn()
                                                                  ->getName());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/792
     */
    public function testWithNotNullAcceptsNoCompareColumn(): void
    {
        $field = new FieldDefinition(new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => false]));

        $this->assertTrue($field->acceptsNull());
        $this->assertFalse($field->withNotNull()->acceptsNull());
    }

    private function createNext(FieldDefinition $fieldDefinition): FieldDefinition
    {
        $nextColumn          = new Column(self::NEXT_COLUMN, self::PASSWORD_COLUMN_DEF);
        $nextFieldDefinition = new FieldDefinition($nextColumn);
        $fieldDefinition->setNext($nextFieldDefinition);
        $nextFieldDefinition->setPrevious($fieldDefinition);

        return $nextFieldDefinition;
    }

    private function createPrev(FieldDefinition $fieldDefinition): FieldDefinition
    {
        $prevColumn          = new Column(self::PREV_COLUMN, self::ID_COLUMN_DEF);
        $prevFieldDefinition = new FieldDefinition($prevColumn);
        $fieldDefinition->setPrevious($prevFieldDefinition);
        $prevFieldDefinition->setNext($fieldDefinition);

        return $prevFieldDefinition;
    }

    /**
     * @param string[] $names
     *
     * @return FieldDefinition[] The fields in this order, linked, by name
     */
    private function linkedFields(array $names): array
    {
        $fields   = [];
        $previous = null;
        foreach ($names as $name) {
            $field = new FieldDefinition(new Column($name, ['type' => Column::TYPE_INTEGER]));
            $field->setPrevious($previous);
            $previous?->setNext($field);
            $previous      = $field;
            $fields[$name] = $field;
        }

        return $fields;
    }
}
