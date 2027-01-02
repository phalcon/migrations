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

namespace Phalcon\Migrations\Tests\Unit\Db\Dialect;

use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Adapter\Sqlite;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Db\Dialect\SqliteDialect;
use PHPUnit\Framework\Attributes\DataProvider;

use function strtoupper;

/**
 * The normal form of a column on SQLite
 *
 * @see https://github.com/phalcon/migrations/issues/342
 */
final class SqliteDialectTest extends AbstractDialectTestCase
{
    /**
     * A declared name that is not in the list, and the type of its affinity. The rules of SQLite
     * have an order: "floating point" has "int", so it is an integer.
     *
     * @return array<string, array{string, string}>
     */
    public static function affinityProvider(): array
    {
        return [
            'no type'           => ['', Column::TYPE_BLOB],
            'int8'              => ['int8', Column::TYPE_INTEGER],
            'unsigned big int'  => ['unsigned big int', Column::TYPE_INTEGER],
            'mediumint'         => ['mediumint', Column::TYPE_INTEGER],
            'floating point'    => ['floating point', Column::TYPE_INTEGER],
            'nvarchar'          => ['nvarchar', Column::TYPE_TEXT],
            'varying character' => ['varying character', Column::TYPE_TEXT],
            'clob'              => ['clob', Column::TYPE_TEXT],
            'tinytext'          => ['tinytext', Column::TYPE_TEXT],
            'tinyblob'          => ['tinyblob', Column::TYPE_BLOB],
            'double precision'  => ['double precision', Column::TYPE_FLOAT],
            'bool'              => ['bool', Column::TYPE_DECIMAL],
            'number'            => ['number', Column::TYPE_DECIMAL],
            'json'              => ['json', Column::TYPE_DECIMAL],
            'uuid'              => ['uuid', Column::TYPE_DECIMAL],
        ];
    }

    public static function ddlProvider(): array
    {
        return [
            'varchar' => [Column::TYPE_VARCHAR, 'TEXT', false],
            'biginteger' => [Column::TYPE_BIGINTEGER, 'INTEGER', false],
            'double' => [Column::TYPE_DOUBLE, 'REAL', false],
            'char' => [Column::TYPE_CHAR, 'CHARACTER', false],
            'decimal' => [Column::TYPE_DECIMAL, 'NUMERIC', false],
        ];
    }
    /**
     * @return array<string, array{string, string}>
     */
    public static function foldProvider(): array
    {
        return [
            'biginteger'    => [Column::TYPE_BIGINTEGER, Column::TYPE_INTEGER],
            'bit'           => [Column::TYPE_BIT, Column::TYPE_INTEGER],
            'boolean'       => [Column::TYPE_BOOLEAN, Column::TYPE_INTEGER],
            'char'          => [Column::TYPE_CHAR, Column::TYPE_TEXT],
            'double'        => [Column::TYPE_DOUBLE, Column::TYPE_FLOAT],
            'enum'          => [Column::TYPE_ENUM, Column::TYPE_TEXT],
            'json'          => [Column::TYPE_JSON, Column::TYPE_TEXT],
            'jsonb'         => [Column::TYPE_JSONB, Column::TYPE_TEXT],
            'longblob'      => [Column::TYPE_LONGBLOB, Column::TYPE_BLOB],
            'longtext'      => [Column::TYPE_LONGTEXT, Column::TYPE_TEXT],
            'mediumblob'    => [Column::TYPE_MEDIUMBLOB, Column::TYPE_BLOB],
            'mediuminteger' => [Column::TYPE_MEDIUMINTEGER, Column::TYPE_INTEGER],
            'mediumtext'    => [Column::TYPE_MEDIUMTEXT, Column::TYPE_TEXT],
            'smallinteger'  => [Column::TYPE_SMALLINTEGER, Column::TYPE_INTEGER],
            'time'          => [Column::TYPE_TIME, Column::TYPE_TEXT],
            'timestamp'     => [Column::TYPE_TIMESTAMP, Column::TYPE_DATETIME],
            'tinyblob'      => [Column::TYPE_TINYBLOB, Column::TYPE_BLOB],
            'tinyinteger'   => [Column::TYPE_TINYINTEGER, Column::TYPE_INTEGER],
            'tinytext'      => [Column::TYPE_TINYTEXT, Column::TYPE_TEXT],
            'varchar'       => [Column::TYPE_VARCHAR, Column::TYPE_TEXT],
        ];
    }

    public static function readProvider(): array
    {
        $rows = [
            Column::TYPE_BIGINTEGER    => 'integer',
            Column::TYPE_BIT           => 'integer',
            Column::TYPE_BLOB          => 'blob',
            Column::TYPE_BOOLEAN       => 'integer',
            Column::TYPE_CHAR          => 'character',
            Column::TYPE_DATE          => 'date',
            Column::TYPE_DATETIME      => 'datetime',
            Column::TYPE_DECIMAL       => 'numeric',
            Column::TYPE_DOUBLE        => 'real',
            Column::TYPE_ENUM          => 'text',
            Column::TYPE_FLOAT         => 'real',
            Column::TYPE_INTEGER       => 'integer',
            Column::TYPE_JSON          => 'text',
            Column::TYPE_JSONB         => 'text',
            Column::TYPE_LONGBLOB      => 'blob',
            Column::TYPE_LONGTEXT      => 'text',
            Column::TYPE_MEDIUMBLOB    => 'blob',
            Column::TYPE_MEDIUMINTEGER => 'integer',
            Column::TYPE_MEDIUMTEXT    => 'text',
            Column::TYPE_SMALLINTEGER  => 'integer',
            Column::TYPE_TEXT          => 'text',
            Column::TYPE_TIME          => 'text',
            Column::TYPE_TIMESTAMP     => 'datetime',
            Column::TYPE_TINYBLOB      => 'blob',
            Column::TYPE_TINYINTEGER   => 'integer',
            Column::TYPE_TINYTEXT      => 'text',
            Column::TYPE_VARCHAR       => 'text',
        ];

        $data = [];
        foreach ($rows as $type => $readName) {
            $data[$type] = [$type, $readName];
        }

        return $data;
    }

    public function testAutoIncrementPrimaryKeyIsNotNull(): void
    {
        $dialect = $this->dialect();
        $key     = $dialect->normalizeColumn(new Column('id', [
            'type'          => Column::TYPE_INTEGER,
            'notNull'       => false,
            'primary'       => true,
            'autoIncrement' => true,
        ]));
        $plain   = $dialect->normalizeColumn(new Column('id', [
            'type'    => Column::TYPE_INTEGER,
            'notNull' => false,
            'primary' => true,
        ]));

        $this->assertTrue($key->isNotNull());
        $this->assertFalse($plain->isNotNull());
    }

    /**
     * A value of a BLOB column with a 0x00 byte, or with bytes that are not valid UTF-8, is a blob
     * literal with all its bytes, with no quote()
     *
     * @see https://github.com/phalcon/migrations/issues/607
     */
    public function testDataLiteralOfABlobIsAHexLiteral(): void
    {
        $adapter = $this->createMock(Sqlite::class);
        $adapter->expects($this->never())->method('quote');
        $dialect = $this->dialect();

        $this->assertSame("X'00ff0a22'", $dialect->dataLiteral($adapter, Column::TYPE_BLOB, "\x00\xff\x0a\x22"));
        $this->assertSame("X'6100ff'", $dialect->dataLiteral($adapter, Column::TYPE_LONGBLOB, "a\x00\xff"));
        $this->assertSame("X'610062'", $dialect->dataLiteral($adapter, Column::TYPE_BLOB, "a\x00b"));
        $this->assertSame("X'ff01'", $dialect->dataLiteral($adapter, Column::TYPE_BLOB, "\xff\x01"));
        $this->assertSame("X'61c3'", $dialect->dataLiteral($adapter, Column::TYPE_BLOB, "a\xc3"));
    }

    /**
     * The data file has INF for an infinite number. SQLite reads 9e999 as this number, and INF as a text.
     *
     * @see https://github.com/phalcon/migrations/issues/788
     */
    public function testDataLiteralOfAnInfiniteNumber(): void
    {
        $adapter = $this->createStub(Sqlite::class);
        $adapter->method('quote')->willReturnCallback(static fn (string $value): string => "'" . $value . "'");
        $dialect = $this->dialect();

        foreach ([Column::TYPE_DECIMAL, Column::TYPE_DOUBLE, Column::TYPE_FLOAT, Column::TYPE_BIGINTEGER] as $type) {
            $this->assertSame('9e999', $dialect->dataLiteral($adapter, $type, 'INF'), $type);
            $this->assertSame('-9e999', $dialect->dataLiteral($adapter, $type, '-INF'), $type);
            $this->assertSame("'inf'", $dialect->dataLiteral($adapter, $type, 'inf'), $type);
        }

        foreach ([Column::TYPE_TEXT, Column::TYPE_VARCHAR, Column::TYPE_BLOB, Column::TYPE_DATE, null] as $type) {
            $this->assertSame("'INF'", $dialect->dataLiteral($adapter, $type, 'INF'), (string) $type);
        }
    }

    /**
     * A text of another column, or of a field with no column, is a text
     *
     * @see https://github.com/phalcon/migrations/issues/607
     */
    public function testDataLiteralOfAnotherTypeIsAText(): void
    {
        $adapter = $this->createMock(Sqlite::class);
        $adapter->expects($this->exactly(2))->method('quote')->with('x')->willReturn("'q'");
        $dialect = $this->dialect();

        $this->assertSame("'q'", $dialect->dataLiteral($adapter, Column::TYPE_TEXT, 'x'));
        $this->assertSame("'q'", $dialect->dataLiteral($adapter, null, 'x'));
    }

    /**
     * A value of a column that is not a text column, with a 0x00 byte or with bytes that are not
     * valid UTF-8, is a blob literal: quote() cuts it or stops
     *
     * @see https://github.com/phalcon/migrations/issues/611
     */
    public function testDataLiteralOfBytesInOtherTypeIsAHexLiteral(): void
    {
        $adapter = $this->createMock(Sqlite::class);
        $adapter->expects($this->never())->method('quote');
        $dialect = $this->dialect();

        $this->assertSame("X'001122'", $dialect->dataLiteral($adapter, Column::TYPE_DECIMAL, "\x00\x11\x22"));
        $this->assertSame("X'61ff62'", $dialect->dataLiteral($adapter, Column::TYPE_DECIMAL, "a\xffb"));
        $this->assertSame("X'00'", $dialect->dataLiteral($adapter, Column::TYPE_INTEGER, "\x00"));
        $this->assertSame("X'6100'", $dialect->dataLiteral($adapter, Column::TYPE_DATETIME, "a\x00"));
        $this->assertSame("X'c3'", $dialect->dataLiteral($adapter, Column::TYPE_FLOAT, "\xc3"));
    }

    /**
     * A value of a text column with a 0x00 byte is a cast of a blob literal to a text: quote() cuts
     * it or stops, and the cast keeps the storage class text. A TIME column is a text column.
     *
     * @see https://github.com/phalcon/migrations/issues/611
     */
    public function testDataLiteralOfNulInTextIsACast(): void
    {
        $adapter = $this->createMock(Sqlite::class);
        $adapter->expects($this->never())->method('quote');
        $dialect = $this->dialect();

        $this->assertSame("CAST(X'610062' AS TEXT)", $dialect->dataLiteral($adapter, Column::TYPE_TEXT, "a\x00b"));
        $this->assertSame("CAST(X'00' AS TEXT)", $dialect->dataLiteral($adapter, Column::TYPE_VARCHAR, "\x00"));
        $this->assertSame("CAST(X'00ff' AS TEXT)", $dialect->dataLiteral($adapter, Column::TYPE_CHAR, "\x00\xff"));
        $this->assertSame("CAST(X'7800' AS TEXT)", $dialect->dataLiteral($adapter, Column::TYPE_LONGTEXT, "x\x00"));
        $this->assertSame("CAST(X'0001' AS TEXT)", $dialect->dataLiteral($adapter, Column::TYPE_TIME, "\x00\x01"));
    }

    /**
     * Another value is a text, as before: a value of a text column with no 0x00 byte, a value of
     * another column with valid UTF-8 bytes and no 0x00 byte, and each value of a field with no
     * column
     *
     * @see https://github.com/phalcon/migrations/issues/611
     */
    public function testDataLiteralOfOtherBytesIsAText(): void
    {
        $adapter = $this->createMock(Sqlite::class);
        $adapter->expects($this->exactly(6))
            ->method('quote')
            ->willReturnCallback(static fn (string $value): string => "'" . $value . "'");
        $dialect = $this->dialect();

        $this->assertSame("'a\xffb'", $dialect->dataLiteral($adapter, Column::TYPE_TEXT, "a\xffb"));
        $this->assertSame("'\u{e9}'", $dialect->dataLiteral($adapter, Column::TYPE_VARCHAR, "\u{e9}"));
        $this->assertSame("'1.5'", $dialect->dataLiteral($adapter, Column::TYPE_DECIMAL, '1.5'));
        $this->assertSame("''", $dialect->dataLiteral($adapter, Column::TYPE_INTEGER, ''));
        $this->assertSame("'\u{e9}'", $dialect->dataLiteral($adapter, Column::TYPE_DECIMAL, "\u{e9}"));
        $this->assertSame("'a\x00b'", $dialect->dataLiteral($adapter, null, "a\x00b"));
    }

    /**
     * A value of a BLOB column with valid UTF-8 bytes and no 0x00 byte is a text, as before: the
     * data file does not keep the storage class, and such a value is usually a text or a number
     *
     * @see https://github.com/phalcon/migrations/issues/607
     */
    public function testDataLiteralOfUtf8BytesOfABlobIsAText(): void
    {
        $adapter = $this->createMock(Sqlite::class);
        $adapter->expects($this->exactly(4))
            ->method('quote')
            ->willReturnCallback(static fn (string $value): string => "'" . $value . "'");
        $dialect = $this->dialect();

        $this->assertSame("'abc'", $dialect->dataLiteral($adapter, Column::TYPE_BLOB, 'abc'));
        $this->assertSame("'5'", $dialect->dataLiteral($adapter, Column::TYPE_BLOB, '5'));
        $this->assertSame("''", $dialect->dataLiteral($adapter, Column::TYPE_BLOB, ''));
        $this->assertSame("'\u{e9}'", $dialect->dataLiteral($adapter, Column::TYPE_LONGBLOB, "\u{e9}"));
    }

    public function testDefaultSchema(): void
    {
        $this->assertSame(null, $this->dialect()->defaultSchema('phalcon'));
    }

    public function testDropsEverySize(): void
    {
        $dialect = $this->dialect();
        $varchar = $dialect->normalizeColumn(new Column('field', ['type' => Column::TYPE_VARCHAR, 'size' => 100]));
        $decimal = $dialect->normalizeColumn(new Column('field', [
            'type'  => Column::TYPE_DECIMAL,
            'size'  => 10,
            'scale' => 2,
        ]));

        $this->assertNull($varchar->getSize());
        $this->assertNull($decimal->getSize());
        $this->assertNull($decimal->getScale());
    }

    public function testDropsTheAttributesThatAreNotStored(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('field', [
            'type'      => Column::TYPE_INTEGER,
            'unsigned'  => true,
            'comment'   => 'The count',
            'onUpdate'  => 'CURRENT_TIMESTAMP',
            'primary'   => true,
        ]));

        $this->assertFalse($column->isUnsigned());
        $this->assertSame('', $column->getComment());
        $this->assertNull($column->getOnUpdate());
        $this->assertTrue($column->isPrimary());
    }

    #[DataProvider('foldProvider')]
    public function testFoldsTheType(string $type, string $expected): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('field', ['type' => $type]));

        $this->assertSame($expected, $column->getType());
    }

    /**
     * A SQLite column of each type can hold a text (#615)
     */
    public function testHasDataTypeRules(): void
    {
        $this->assertFalse($this->dialect()->hasDataTypeRules());
    }

    /**
     * SQLite has no type with a time zone
     *
     * @see https://github.com/phalcon/migrations/issues/707
     */
    public function testHasNoMomentsInUtc(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->expects($this->never())->method($this->anything());

        $this->assertSame([], $this->dialect()->utcTypes());
        $this->assertNull($this->dialect()->isUtcRow([Column::TYPE_TIMESTAMP], ['2026-01-02 12:00:00+00:00']));
        $this->assertSame('result', $this->dialect()->inUtc($adapter, static fn (): string => 'result'));
    }

    /**
     * The database shows each number with all its digits
     *
     * @see https://github.com/phalcon/migrations/issues/784
     */
    public function testHasNoShortFloats(): void
    {
        $this->assertFalse($this->dialect()->isShortFloat(new Column('v', ['type' => Column::TYPE_FLOAT])));
    }

    /**
     * SQLite DDL can be a part of a transaction: a version has a transaction (#350)
     */
    public function testHasTransactionalDdl(): void
    {
        $this->assertTrue($this->dialect()->hasTransactionalDdl());
    }

    public function testIsSameTableName(): void
    {
        $dialect = $this->dialect();

        $this->assertSame(true, $dialect->isSameTableName(null, 'Users', 'users'));
        $this->assertTrue($dialect->isSameTableName(null, 'users', 'users'));
        $this->assertFalse($dialect->isSameTableName(null, 'users', 'orders'));
    }

    /**
     * SQLite keeps a generated column and its kind (#542)
     */
    public function testKeepsTheGeneratedColumn(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('field', [
            'type'      => Column::TYPE_INTEGER,
            'generated' => 'a * 2',
            'stored'    => true,
        ]));

        $this->assertSame('a * 2', $column->getGenerated());
        $this->assertTrue($column->isStored());
    }

    public function testQuoteIdentifier(): void
    {
        $dialect = $this->dialect();

        $this->assertSame('"a"', $dialect->quoteIdentifier('a'));
        $this->assertSame('"a""b"', $dialect->quoteIdentifier('a"b'));
    }

    /**
     * A column of the made type has the affinity of the declared name, so it stores the values in
     * the same way
     *
     * @see https://github.com/phalcon/migrations/issues/582
     */
    #[DataProvider('affinityProvider')]
    public function testReadsAnUnknownNameByItsAffinity(string $name, string $type): void
    {
        $dialect = $this->dialect();

        $this->assertSame($type, $dialect->readType($name));
        $this->assertSame($type, $dialect->readType(strtoupper($name)));
    }

    /**
     * SQLite keeps the form of the file: only MySQL and MariaDB show two forms
     *
     * @see https://github.com/phalcon/migrations/issues/537
     */
    public function testTimeFunctionKeepsItsForm(): void
    {
        foreach (['now()', 'current_timestamp()', 'CURRENT_TIMESTAMP(0)'] as $form) {
            $column = $this->dialect()->normalizeColumn(new Column('field', [
                'type'    => Column::TYPE_TIMESTAMP,
                'default' => $form,
            ]));

            $this->assertSame($form, $column->getDefault());
        }
    }

    /**
     * SQLite cannot drop a column of a key with ALTER TABLE: the dropped columns that are key
     * columns of the table, in the order of the drops
     *
     * @see https://github.com/phalcon/migrations/issues/439
     */
    public function testUndroppableColumnsAreTheKeyColumnsOfTheList(): void
    {
        $adapter = $this->createMock(Sqlite::class);
        $adapter->expects($this->once())
            ->method('listKeyColumns')
            ->with('main', 'users')
            ->willReturn(['id', 'parent_id', 'id']);

        $this->assertSame(
            ['parent_id', 'id'],
            $this->dialect()->undroppableColumns($adapter, 'main', 'users', ['name', 'parent_id', 'id'])
        );
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/439
     */
    public function testUndroppableColumnsOfNoColumnsNeedNoRead(): void
    {
        $adapter = $this->createMock(Sqlite::class);
        $adapter->expects($this->never())->method('listKeyColumns');

        $this->assertSame([], $this->dialect()->undroppableColumns($adapter, 'main', 'users', []));
    }

    /**
     * SQLite reads each declared type by its affinity: no type is unknown, and there is no read
     *
     * @see https://github.com/phalcon/migrations/issues/582
     */
    public function testUnknownColumnTypesNeedNoRead(): void
    {
        $adapter = $this->createMock(Sqlite::class);
        $adapter->expects($this->never())->method($this->anything());

        $this->assertSame([], $this->dialect()->unknownColumnTypes($adapter, 'main', 'users'));
    }

    /**
     * The name "unknown_type" has the NUMERIC affinity on SQLite
     *
     * @see https://github.com/phalcon/migrations/issues/582
     */
    public function testUnknownTypes(): void
    {
        $dialect = $this->dialect();

        $this->assertSame('UNKNOWN_TYPE', $dialect->ddlType('unknown_type'));
        $this->assertSame(Column::TYPE_DECIMAL, $dialect->readType('unknown_type'));
        $this->assertSame('unknown_type', $dialect->normalType('unknown_type'));
    }

    protected function dialect(): DialectInterface
    {
        return new SqliteDialect();
    }

    protected function foreignKeyChecks(): array
    {
        return [
            'read' => 'PRAGMA foreign_keys',
            'row'  => ['foreign_keys' => '1'],
            'off'  => 'PRAGMA foreign_keys = OFF',
            'back' => 'PRAGMA foreign_keys = ON',
        ];
    }

    protected function keyRules(): array
    {
        return [
            'oneColumnPrimaryKey'  => false,
            'foreignKeyName'       => false,
            'referencedSchema'     => false,
            'changesKeys'          => false,
            'keepsForeignKeyIndex' => false,
        ];
    }
}
