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
use Phalcon\Migrations\Db\Adapter\Mysql;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Db\Dialect\MysqlDialect;
use Phalcon\Migrations\Db\FieldDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

use function array_map;
use function implode;
use function mb_internal_encoding;
use function range;
use function str_repeat;
use function strval;

/**
 * The normal form of a column on MySQL
 *
 * @see https://github.com/phalcon/migrations/issues/342
 */
final class MysqlDialectTest extends AbstractDialectTestCase
{
    public static function ddlProvider(): array
    {
        return [
            'integer' => [Column::TYPE_INTEGER, 'INT', true],
            'boolean' => [Column::TYPE_BOOLEAN, 'TINYINT(1)', false],
            'text' => [Column::TYPE_TEXT, 'TEXT', false],
            'varchar' => [Column::TYPE_VARCHAR, 'VARCHAR', true],
            'timestamp' => [Column::TYPE_TIMESTAMP, 'TIMESTAMP', true],
            'datetime' => [Column::TYPE_DATETIME, 'DATETIME', true],
            'time' => [Column::TYPE_TIME, 'TIME', true],
            'binary' => [Column::TYPE_BINARY, 'BINARY', true],
            'varbinary' => [Column::TYPE_VARBINARY, 'VARBINARY', true],
            'year' => [Column::TYPE_YEAR, 'YEAR', false],
        ];
    }

    /**
     * The type of the column, the default of the file and its normal form
     *
     * @return array<string, array{string, string, string}>
     */
    public static function hexDefaultProvider(): array
    {
        return [
            'lower case'         => [Column::TYPE_VARBINARY, '0xab', '0xAB'],
            'mixed case, BINARY' => [Column::TYPE_BINARY, '0xaBc1', '0xABC1'],
            'upper case'         => [Column::TYPE_VARBINARY, '0xAB', '0xAB'],
            'no digits'          => [Column::TYPE_VARBINARY, '0x', '0x'],
            'not a hex digit'    => [Column::TYPE_VARBINARY, '0xabg', '0xabg'],
            'a text before'      => [Column::TYPE_VARBINARY, 'a0xab', 'a0xab'],
            'a capital X'        => [Column::TYPE_VARBINARY, '0Xab', '0Xab'],
            'a text of VARCHAR'  => [Column::TYPE_VARCHAR, '0xab', '0xab'],
        ];
    }

    public static function readProvider(): array
    {
        $rows = [
            Column::TYPE_BIGINTEGER    => 'bigint',
            Column::TYPE_BINARY        => 'binary',
            Column::TYPE_BIT           => 'bit',
            Column::TYPE_BLOB          => 'blob',
            Column::TYPE_BOOLEAN       => 'tinyint(1)',
            Column::TYPE_CHAR          => 'char',
            Column::TYPE_DATE          => 'date',
            Column::TYPE_DATETIME      => 'datetime',
            Column::TYPE_DECIMAL       => 'decimal',
            Column::TYPE_DOUBLE        => 'double',
            Column::TYPE_ENUM          => 'enum',
            Column::TYPE_FLOAT         => 'float',
            Column::TYPE_INTEGER       => 'int',
            Column::TYPE_JSON          => 'json',
            Column::TYPE_JSONB         => 'json',
            Column::TYPE_LONGBLOB      => 'longblob',
            Column::TYPE_LONGTEXT      => 'longtext',
            Column::TYPE_MEDIUMBLOB    => 'mediumblob',
            Column::TYPE_MEDIUMINTEGER => 'mediumint',
            Column::TYPE_MEDIUMTEXT    => 'mediumtext',
            Column::TYPE_SET           => 'set',
            Column::TYPE_SMALLINTEGER  => 'smallint',
            Column::TYPE_TEXT          => 'text',
            Column::TYPE_TIME          => 'time',
            Column::TYPE_TIMESTAMP     => 'timestamp',
            Column::TYPE_TINYBLOB      => 'tinyblob',
            Column::TYPE_TINYINTEGER   => 'tinyint',
            Column::TYPE_TINYTEXT      => 'tinytext',
            Column::TYPE_VARBINARY     => 'varbinary',
            Column::TYPE_VARCHAR       => 'varchar',
            Column::TYPE_YEAR          => 'year',
        ];

        $data = [];
        foreach ($rows as $type => $readName) {
            $data[$type] = [$type, $readName];
        }

        return $data;
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function timeFunctionProvider(): array
    {
        return [
            'MySQL form'          => [Column::TYPE_TIMESTAMP, 'CURRENT_TIMESTAMP', 'CURRENT_TIMESTAMP'],
            'MariaDB form'        => [Column::TYPE_TIMESTAMP, 'current_timestamp()', 'CURRENT_TIMESTAMP'],
            'parentheses'         => [Column::TYPE_DATETIME, 'CURRENT_TIMESTAMP()', 'CURRENT_TIMESTAMP'],
            'now'                 => [Column::TYPE_DATETIME, 'now()', 'CURRENT_TIMESTAMP'],
            'NOW'                 => [Column::TYPE_TIMESTAMP, 'NOW()', 'CURRENT_TIMESTAMP'],
            'NOW with a precision' => [Column::TYPE_DATETIME, 'NOW(3)', 'CURRENT_TIMESTAMP(3)'],
            'NOW with no ()'      => [Column::TYPE_DATETIME, 'NOW', 'NOW'],
            'LOCALTIME'           => [Column::TYPE_TIMESTAMP, 'LOCALTIME', 'CURRENT_TIMESTAMP'],
            'LOCALTIME()'         => [Column::TYPE_DATETIME, 'localtime()', 'CURRENT_TIMESTAMP'],
            'LOCALTIMESTAMP(6)'   => [Column::TYPE_DATETIME, 'localtimestamp(6)', 'CURRENT_TIMESTAMP(6)'],
            'precision 0'         => [Column::TYPE_DATETIME, 'CURRENT_TIMESTAMP(0)', 'CURRENT_TIMESTAMP'],
            'MariaDB precision 3' => [Column::TYPE_DATETIME, 'current_timestamp(3)', 'CURRENT_TIMESTAMP(3)'],
            'precision 6'         => [Column::TYPE_TIMESTAMP, 'CURRENT_TIMESTAMP(6)', 'CURRENT_TIMESTAMP(6)'],
            'a time'              => [Column::TYPE_DATETIME, '2020-01-01 00:00:00', '2020-01-01 00:00:00'],
            'the name at the end' => [Column::TYPE_DATETIME, 'NOT NOW()', 'NOT NOW()'],
            'the name at the start' => [
                Column::TYPE_DATETIME,
                'CURRENT_TIMESTAMP + INTERVAL 1 DAY',
                'CURRENT_TIMESTAMP + INTERVAL 1 DAY',
            ],
            'a text of a varchar' => [Column::TYPE_VARCHAR, 'current_timestamp()', 'current_timestamp()'],
            'NOW of a varchar'    => [Column::TYPE_VARCHAR, 'NOW()', 'NOW()'],
        ];
    }

    /**
     * The type, the size and the unsigned of the column, and its normal type on MySQL and on MariaDB
     *
     * @return array<string, array{string, int|string|null, bool, string, string}>
     */
    public static function tinyintProvider(): array
    {
        $boolean  = Column::TYPE_BOOLEAN;
        $smallint = Column::TYPE_SMALLINTEGER;
        $tinyint  = Column::TYPE_TINYINTEGER;

        return [
            'BOOLEAN'               => [$boolean, null, false, $boolean, $boolean],
            'BOOLEAN, unsigned'     => [$boolean, null, true, $tinyint, $boolean],
            'SMALLINT(1)'           => [$smallint, 1, false, $smallint, $smallint],
            'SMALLINT(1), unsigned' => [$smallint, 1, true, $smallint, $smallint],
            'TINYINT'               => [$tinyint, null, false, $tinyint, $tinyint],
            'TINYINT(0)'            => [$tinyint, 0, false, $tinyint, $tinyint],
            'TINYINT(1)'            => [$tinyint, 1, false, $boolean, $boolean],
            'TINYINT(1), a text'    => [$tinyint, '1', false, $boolean, $boolean],
            'TINYINT(1), unsigned'  => [$tinyint, 1, true, $tinyint, $boolean],
            'TINYINT(2)'            => [$tinyint, 2, false, $tinyint, $tinyint],
            'TINYINT, unsigned'     => [$tinyint, null, true, $tinyint, $tinyint],
        ];
    }

    /**
     * The values of the columns t (TIMESTAMP), d (DATETIME) and u (TIMESTAMP), and a field with no column
     *
     * @return array<string, array{list<?string>, ?bool}>
     */
    public static function utcRowProvider(): array
    {
        $noon = '2026-01-02 12:00:00';

        return [
            'no moment'                  => [[null, $noon, null, $noon], null],
            'offset in another type'     => [[null, $noon . '+00:00', null, $noon . '+00:00'], null],
            'offset'                     => [[$noon . '+00:00', $noon, null, null], true],
            'offset in the last column'  => [[null, $noon, $noon . '+00:00', null], true],
            'offset after no offset'     => [[$noon, null, $noon . '+00:00', null], true],
            'no offset'                  => [[$noon, null, null, null], false],
            'no offset after offset'     => [[$noon . '+00:00', null, $noon, null], true],
            'the offset of another zone' => [[$noon . '-05:00', null, null, null], false],
        ];
    }

    /**
     * The size of an ENUM or a SET in the file, and its options
     *
     * @return array<string, array{int|string|null, list<string>|null}>
     */
    public static function valuesProvider(): array
    {
        $many = range(1, 3000);

        return [
            'a backslash'         => ["'a\\\\b'", null],
            'a character set'     => ["_utf8mb4'x'", null],
            'a comma at the end'  => ["'x',", null],
            'a comma at start'    => [",'x'", null],
            'a comma in a value'  => ["'x','y,z'", ['x', 'y,z']],
            'a long value'        => ["'" . str_repeat("x''", 9000) . "'", [str_repeat("x'", 9000)]],
            'a number'            => [5, null],
            'a quote'             => ["'it''s','\"'", ["it's", '"']],
            'a value in capitals' => ["'X','y'", ['X', 'y']],
            'an empty text'       => ['', null],
            'an empty value'      => ["'','x'", ['', 'x']],
            'double quotes'       => ['"x","it\'s","a""b"', ['x', "it's", 'a"b']],
            'many values'         => ["'" . implode("','", $many) . "'", array_map(strval(...), $many)],
            'no closing quote'    => ["'x','y", null],
            'no comma'            => ["'x' 'y'", null],
            'no quotes'           => ['x,y', null],
            'no size'             => [null, null],
            'one value'           => ["'x'", ['x']],
            'spaces'              => [" 'x' , ' y' ", ['x', ' y']],
            'two commas'          => ["'x',,'y'", null],
            'values with accents' => ["'é','ü'", ['é', 'ü']],
        ];
    }

    /**
     * MySQL keeps all the bytes of a quoted value: a value of a BLOB column is a text
     *
     * @see https://github.com/phalcon/migrations/issues/607
     */
    public function testDataLiteralIsAText(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->expects($this->once())->method('quote')->with("\x00\xff")->willReturn("'q'");

        $this->assertSame("'q'", $this->dialect()->dataLiteral($adapter, Column::TYPE_BLOB, "\x00\xff"));
    }

    /**
     * Only the offset of a moment is not in the SQL
     *
     * @see https://github.com/phalcon/migrations/issues/707
     */
    public function testDataLiteralOfAMomentHasNoOffset(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('quote')->willReturnArgument(0);
        $noon   = '2026-01-02 12:00:00';
        $values = [
            [Column::TYPE_TIMESTAMP, $noon . '+00:00', $noon],
            [Column::TYPE_TIMESTAMP, $noon . '-05:00', $noon . '-05:00'],
            [Column::TYPE_TIMESTAMP, $noon, $noon],
            [Column::TYPE_VARCHAR, $noon . '+00:00', $noon . '+00:00'],
            [null, $noon . '+00:00', $noon . '+00:00'],
        ];
        foreach ($values as [$type, $value, $expected]) {
            $this->assertSame($expected, $this->dialect()->dataLiteral($adapter, $type, $value));
        }
    }

    /**
     * Only a number of a BIT column has no quotes
     *
     * @see https://github.com/phalcon/migrations/issues/765
     */
    #[TestWith([Column::TYPE_BIT, '5', '5'])]
    #[TestWith([Column::TYPE_BIT, '18446744073709551615', '18446744073709551615'])]
    #[TestWith([Column::TYPE_BIT, '007', '007'])]
    #[TestWith([Column::TYPE_BIT, 'A', "'q'"])]
    #[TestWith([Column::TYPE_BIT, '5.0', "'q'"])]
    #[TestWith([Column::TYPE_BIT, ' 5', "'q'"])]
    #[TestWith([Column::TYPE_BIT, "5\n", "'q'"])]
    #[TestWith([Column::TYPE_BIT, '-5', "'q'"])]
    #[TestWith([Column::TYPE_BIT, '', "'q'"])]
    #[TestWith([Column::TYPE_BIT, "\x05", "'q'"])]
    #[TestWith([Column::TYPE_VARCHAR, '5', "'q'"])]
    #[TestWith([null, '5', "'q'"])]
    public function testDataLiteralOfANumberOfABitColumnHasNoQuotes(?string $type, string $value, string $literal): void
    {
        $adapter = $this->createStub(AdapterInterface::class);
        $adapter->method('quote')->willReturn("'q'");

        $this->assertSame($literal, $this->dialect()->dataLiteral($adapter, $type, $value));
    }

    /**
     * MySQL stores DECIMAL with no size as DECIMAL(10,0), so the read of the column has size 10
     * and the file with no size is the same column.
     *
     * @see https://github.com/phalcon/migrations/issues/595
     */
    public function testDecimalWithoutSizeHasTheDefaultPrecision(): void
    {
        $dialect = $this->dialect();
        $file    = new Column('price', ['type' => Column::TYPE_DECIMAL]);
        $read    = new Column('price', ['type' => Column::TYPE_DECIMAL, 'size' => 10, 'scale' => 0]);

        $normalFile = $dialect->normalizeColumn($file);
        $normalRead = $dialect->normalizeColumn($read);

        $this->assertSame(10, $normalFile->getSize());
        $this->assertSame(self::state($normalRead), self::state($normalFile));
        $this->assertFalse(
            (new FieldDefinition($file, compareColumn: $normalFile))
                ->isChangedData(new FieldDefinition($read, compareColumn: $normalRead))
        );
    }

    public function testDefaultSchema(): void
    {
        $this->assertSame('phalcon', $this->dialect()->defaultSchema('phalcon'));
    }

    public function testDropsTheSizeThatIsNotStored(): void
    {
        $dialect = $this->dialect();
        $sizes   = [
            Column::TYPE_TEXT   => 65535,
            Column::TYPE_BLOB   => 65535,
            Column::TYPE_DOUBLE => 22,
            Column::TYPE_YEAR   => 4,
        ];
        foreach ($sizes as $type => $size) {
            $column = $dialect->normalizeColumn(new Column('field', ['type' => $type, 'size' => $size]));
            $this->assertNull($column->getSize(), $type);
        }

        $float = $dialect->normalizeColumn(new Column('field', [
            'type'  => Column::TYPE_FLOAT,
            'size'  => 12,
            'scale' => 2,
        ]));
        $this->assertNull($float->getSize());
        $this->assertNull($float->getScale());
        $this->assertSame(
            255,
            $dialect->normalizeColumn(new Column('field', ['type' => Column::TYPE_VARCHAR, 'size' => 255]))->getSize()
        );
    }

    public function testFoldsTheType(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('field', ['type' => Column::TYPE_JSONB]));

        $this->assertSame(Column::TYPE_JSON, $column->getType());
    }

    public function testGivesTheDefaultSize(): void
    {
        $dialect = $this->dialect();

        $this->assertSame(1, $dialect->normalizeColumn(new Column('field', ['type' => Column::TYPE_BIT]))->getSize());
        $this->assertSame(1, $dialect->normalizeColumn(new Column('field', ['type' => Column::TYPE_CHAR]))->getSize());
        $this->assertSame(
            1,
            $dialect->normalizeColumn(new Column('field', ['type' => Column::TYPE_BINARY]))->getSize()
        );
        $this->assertSame(
            8,
            $dialect->normalizeColumn(new Column('field', ['type' => Column::TYPE_BIT, 'size' => 8]))->getSize()
        );
    }

    /**
     * A MySQL column with a numeric type cannot hold a text (#615)
     */
    public function testHasDataTypeRules(): void
    {
        $this->assertTrue($this->dialect()->hasDataTypeRules());
    }

    /**
     * MySQL DDL commits by itself: a version has no transaction (#350)
     */
    public function testHasTransactionalDdl(): void
    {
        $this->assertFalse($this->dialect()->hasTransactionalDdl());
    }

    /**
     * MySQL shows the hex digits of a BINARY or VARBINARY default in upper case. An expression
     * keeps its text.
     *
     * @see https://github.com/phalcon/migrations/issues/639
     */
    #[DataProvider('hexDefaultProvider')]
    public function testHexDefaultHasUpperCaseDigits(string $type, string $default, string $expected): void
    {
        $normal = fn (bool $isExpression): mixed => $this->dialect()->normalizeColumn(new Column('field', [
            'type'              => $type,
            'size'              => 8,
            'default'           => $default,
            'defaultExpression' => $isExpression,
        ]))->getDefault();

        $this->assertSame($expected, $normal(false));
        $this->assertSame($default, $normal(true));
    }

    /**
     * A time type with no precision has the precision 0: no size (#339)
     */
    public function testImpliedSizeIsNoSize(): void
    {
        $dialect = $this->dialect();
        foreach ([Column::TYPE_DATETIME, Column::TYPE_TIME, Column::TYPE_TIMESTAMP] as $type) {
            $this->assertNull(
                $dialect->normalizeColumn(new Column('field', ['type' => $type, 'size' => 0]))->getSize(),
                $type
            );
        }
    }

    public function testInUtc(): void
    {
        $log     = [];
        $adapter = $this->timeZoneAdapter($log);

        $result = $this->dialect()->inUtc($adapter, function () use (&$log): string {
            $log[] = 'callback';

            return 'result';
        });

        $this->assertSame('result', $result);
        $this->assertSame(["SET time_zone = '+00:00'", 'callback', "SET time_zone = 'SYSTEM'"], $log);
    }

    /**
     * The caller gets the first error, also when the put-back gives an error
     *
     * @see https://github.com/phalcon/migrations/issues/707
     */
    public function testInUtcPutsBackAfterAnError(): void
    {
        foreach ([null, "SET time_zone = 'SYSTEM'"] as $refused) {
            $log     = [];
            $adapter = $this->timeZoneAdapter($log, $refused);

            try {
                $this->dialect()->inUtc($adapter, static fn () => throw new RuntimeException('The work failed'));
                $this->fail('No exception from the callback');
            } catch (RuntimeException $exception) {
                $this->assertSame('The work failed', $exception->getMessage());
            }

            $this->assertSame(["SET time_zone = '+00:00'", "SET time_zone = 'SYSTEM'"], $log);
        }
    }

    public function testIsSameTableName(): void
    {
        $dialect = $this->dialect();

        $this->assertFalse($dialect->isSameTableName($this->settingAdapter('0'), 'Users', 'users'));
        $this->assertTrue($dialect->isSameTableName($this->settingAdapter('0'), 'users', 'users'));
        $this->assertTrue($dialect->isSameTableName($this->settingAdapter('1'), 'Users', 'users'));
        $this->assertTrue($dialect->isSameTableName($this->settingAdapter('2'), 'Users', 'users'));
        $this->assertFalse($dialect->isSameTableName($this->settingAdapter('1'), 'users', 'orders'));
        // With no adapter, the case does not matter, as before
        $this->assertTrue($dialect->isSameTableName(null, 'Users', 'users'));
        $this->assertFalse($dialect->isSameTableName(null, 'users', 'orders'));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/713
     */
    public function testIsSameTableNameReadsEachLowerCaseOneTime(): void
    {
        $names   = [];
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('fetchOne')->willReturnCallback(function (string $sql, array $values = []) use (&$names) {
            $names[] = $values[0] ?? $sql;

            return ['value' => $values === [] ? '1' : 'été'];
        });

        $this->assertTrue($this->dialect()->isSameTableName($adapter, 'ÉTÉ', 'été'));
        $this->assertTrue($this->dialect()->isSameTableName($adapter, 'été', 'ÉTÉ'));
        $this->assertFalse($this->dialect()->isSameTableName($adapter, 'ÉTÉ', 'Users'));
        $this->assertSame(['SELECT @@lower_case_table_names AS value', 'ÉTÉ', 'été'], $names);
    }

    public function testIsSameTableNameReadsTheSettingOneTime(): void
    {
        $dialect = $this->dialect();
        $adapter = $this->settingAdapter('0');

        $this->assertFalse($dialect->isSameTableName($adapter, 'Users', 'users'));
        $this->assertTrue($dialect->isSameTableName($adapter, 'users', 'users'));
    }

    /**
     * The server shows a FLOAT(8,3) with 3 decimals, and a FLOAT with 6 digits
     *
     * @see https://github.com/phalcon/migrations/issues/784
     */
    #[TestWith([['type' => Column::TYPE_FLOAT, 'size' => 12], true])]
    #[TestWith([['type' => Column::TYPE_FLOAT, 'size' => 8, 'scale' => 3], false])]
    #[TestWith([['type' => Column::TYPE_FLOAT, 'size' => 12, 'scale' => 0], false])]
    #[TestWith([['type' => Column::TYPE_DOUBLE], false])]
    public function testIsShortFloat(array $definition, bool $expected): void
    {
        $this->assertSame($expected, $this->dialect()->isShortFloat(new Column('v', $definition)));
    }

    /**
     * @param list<?string> $line
     *
     * @see https://github.com/phalcon/migrations/issues/707
     */
    #[DataProvider('utcRowProvider')]
    public function testIsUtcRow(array $line, ?bool $expected): void
    {
        $types = [Column::TYPE_TIMESTAMP, Column::TYPE_DATETIME, Column::TYPE_TIMESTAMP];

        $this->assertSame($expected, $this->dialect()->isUtcRow($types, $line));
    }

    public function testKeepsTheAttributesThatAreStored(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('field', [
            'type'     => Column::TYPE_TIMESTAMP,
            'unsigned' => true,
            'comment'  => 'The time',
            'onUpdate' => 'CURRENT_TIMESTAMP',
        ]));

        $this->assertTrue($column->isUnsigned());
        $this->assertSame('The time', $column->getComment());
        $this->assertSame('CURRENT_TIMESTAMP', $column->getOnUpdate());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/525
     */
    public function testKeepsTheGeneratedColumn(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('field', [
            'type'      => Column::TYPE_INTEGER,
            'generated' => '(`a` + 1)',
            'stored'    => true,
        ]));

        $this->assertSame('(`a` + 1)', $column->getGenerated());
        $this->assertTrue($column->isStored());

        // STORED is a kind of a generated column only
        $plain = $this->dialect()->normalizeColumn(new Column('field', [
            'type'   => Column::TYPE_INTEGER,
            'stored' => true,
        ]));

        $this->assertNull($plain->getGenerated());
        $this->assertFalse($plain->isStored());
    }

    public function testKeepsTheOptionsOfEnumAndSet(): void
    {
        $dialect = $this->dialect();
        foreach ([Column::TYPE_ENUM, Column::TYPE_SET] as $type) {
            $column = $dialect->normalizeColumn(new Column('field', ['type' => $type, 'options' => ['a', 'b']]));
            $this->assertSame(['a', 'b'], $column->getOptions(), $type);
            $this->assertNull($column->getSize(), $type);
        }

        $varchar = $dialect->normalizeColumn(new Column('field', [
            'type'    => Column::TYPE_VARCHAR,
            'size'    => 10,
            'options' => ['a'],
        ]));
        $this->assertNull($varchar->getOptions());
    }

    /**
     * The server compares one letter at a time (#739): a sigma at the end of a word is a sigma, and
     * the other letters are other columns. The setting of PHP for the encoding does not matter.
     */
    #[TestWith(['ID', 'id', true])]
    #[TestWith(["\u{C9}T\u{C9}", "\u{E9}t\u{E9}", true])]
    #[TestWith(["\u{39F}\u{3A3}", "\u{3BF}\u{3C3}", true])]
    #[TestWith(["\u{39F}\u{3A3}", "\u{3BF}\u{3C2}", false])]
    #[TestWith(["\u{130}D", 'id', true])]
    #[TestWith(['ID', "\u{131}d", false])]
    #[TestWith(['e', "\u{E9}", false])]
    public function testNormalColumnName(string $first, string $second, bool $isSame): void
    {
        $dialect  = $this->dialect();
        $encoding = mb_internal_encoding();
        mb_internal_encoding('ISO-8859-1');
        try {
            $actual = $dialect->normalColumnName($first) === $dialect->normalColumnName($second);
        } finally {
            mb_internal_encoding($encoding);
        }

        $this->assertSame($isSame, $actual);
    }

    /**
     * The SQL of the column has the options, not the values of the size
     */
    public function testOptionsWinOverTheValuesOfTheSize(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('field', [
            'type'    => Column::TYPE_ENUM,
            'size'    => "'x','y'",
            'options' => ['a', 'b'],
        ]));

        $this->assertSame(['a', 'b'], $column->getOptions());
    }

    public function testPrimaryIsNotKept(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('id', [
            'type'          => Column::TYPE_INTEGER,
            'primary'       => true,
            'autoIncrement' => true,
        ]));

        $this->assertFalse($column->isPrimary());
        $this->assertTrue($column->isAutoIncrement());
    }

    public function testQuoteIdentifier(): void
    {
        $dialect = $this->dialect();

        $this->assertSame('`a`', $dialect->quoteIdentifier('a'));
        $this->assertSame('`a``b`', $dialect->quoteIdentifier('a`b'));
    }

    /**
     * MySQL shows the time function as CURRENT_TIMESTAMP, MariaDB as current_timestamp(): each
     * form on a DATETIME or TIMESTAMP column has one normal form. Another column keeps its text
     * (#526, #544).
     *
     * @see https://github.com/phalcon/migrations/issues/537
     */
    #[DataProvider('timeFunctionProvider')]
    public function testTimeFunctionHasOneForm(string $type, string $form, string $expected): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('field', [
            'type'     => $type,
            'default'  => $form,
            'onUpdate' => $form,
        ]));

        $this->assertSame($expected, $column->getDefault());
        $this->assertSame($expected, $column->getOnUpdate());
    }

    /**
     * An expression default keeps its text: MySQL shows the function in an expression as now()
     * (#511)
     *
     * @see https://github.com/phalcon/migrations/issues/537
     */
    public function testTimeFunctionInAnExpressionKeepsItsText(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('field', [
            'type'              => Column::TYPE_DATETIME,
            'default'           => 'now()',
            'defaultExpression' => true,
        ]));

        $this->assertSame('now()', $column->getDefault());
        $this->assertTrue($column->isDefaultExpression());
    }

    public function testTimeTypesKeepTheirSize(): void
    {
        $dialect = $this->dialect();
        foreach ([Column::TYPE_DATETIME, Column::TYPE_TIME, Column::TYPE_TIMESTAMP] as $type) {
            $column = $dialect->normalizeColumn(new Column('field', ['type' => $type, 'size' => 3]));
            $this->assertSame(3, $column->getSize(), $type);
        }
    }

    /**
     * The two servers show the (1) of a signed column, so the dialect does not read the version
     *
     * @see https://github.com/phalcon/migrations/issues/677
     */
    public function testTinyintOneDoesNotAskTheServerForASignedColumn(): void
    {
        $adapter = $this->createMock(Mysql::class);
        $adapter->expects($this->never())->method('isMariadb');

        $column = new Column('field', ['type' => Column::TYPE_TINYINTEGER, 'size' => 1]);
        $this->assertSame(Column::TYPE_BOOLEAN, $this->dialect()->normalizeColumn($column, $adapter)->getType());
    }

    /**
     * The read gives BOOLEAN for TINYINT(1). MySQL does not show the (1) of an unsigned column, so the
     * read gives TINYINTEGER there. MariaDB shows it. With no adapter (generate), the type of the
     * read stays.
     *
     * @see https://github.com/phalcon/migrations/issues/677
     */
    #[DataProvider('tinyintProvider')]
    public function testTinyintOneHasTheTypeOfTheRead(
        string $type,
        int|string|null $size,
        bool $unsigned,
        string $mysql,
        string $mariadb
    ): void {
        $column = new Column('field', ['type' => $type, 'size' => $size, 'unsigned' => $unsigned]);
        foreach ([[false, $mysql], [true, $mariadb]] as [$isMariadb, $expected]) {
            $adapter = $this->createStub(Mysql::class);
            $adapter->method('isMariadb')->willReturn($isMariadb);

            $this->assertSame($expected, $this->dialect()->normalizeColumn($column, $adapter)->getType());
        }

        $this->assertSame($mariadb, $this->dialect()->normalizeColumn($column)->getType());
    }

    /**
     * The columns with a type that is not in the list of the read, in the order of the columns.
     * The case of the name is not important.
     *
     * @see https://github.com/phalcon/migrations/issues/582
     */
    public function testUnknownColumnTypesAreTheTypesThatTheReadDoesNotKnow(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->expects($this->once())
            ->method('fetchAll')
            ->with($this->anything(), ['schema' => 'shop', 'table' => 'posts'])
            ->willReturn([
                ['name' => 'i', 'type' => 'INT'],
                ['name' => 'g', 'type' => 'geometry'],
                ['name' => 'b', 'type' => 'binary'],
                ['name' => 'p', 'type' => 'point'],
            ]);

        $this->assertSame(
            ['g' => 'geometry', 'p' => 'point'],
            $this->dialect()->unknownColumnTypes($adapter, 'shop', 'posts')
        );
    }

    /**
     * The compare takes the values in the size of a file as the options that the read gives. A text
     * that is not only values, or that has a backslash, gives no options.
     *
     * @param list<string>|null $expected
     *
     * @see https://github.com/phalcon/migrations/issues/675
     */
    #[DataProvider('valuesProvider')]
    public function testValuesOfTheSizeAreTheOptions(int|string|null $size, ?array $expected): void
    {
        foreach ([Column::TYPE_ENUM, Column::TYPE_SET] as $type) {
            $column = $this->dialect()->normalizeColumn(new Column('field', ['type' => $type, 'size' => $size]));
            $this->assertSame($expected, $column->getOptions(), $type);
            $this->assertNull($column->getSize(), $type);
        }
    }

    protected function dialect(): DialectInterface
    {
        return new MysqlDialect();
    }

    protected function foreignKeyChecks(): array
    {
        return [
            'read' => 'SELECT @@FOREIGN_KEY_CHECKS AS checks',
            'row'  => ['checks' => '1'],
            'off'  => 'SET FOREIGN_KEY_CHECKS=0',
            'back' => 'SET FOREIGN_KEY_CHECKS=1',
        ];
    }

    protected function keyRules(): array
    {
        return [
            'oneColumnPrimaryKey'  => true,
            'foreignKeyName'       => true,
            'referencedSchema'     => true,
            'changesKeys'          => true,
            'keepsForeignKeyIndex' => true,
        ];
    }

    /**
     * An adapter of a server with this lower_case_table_names, read one time
     */
    private function settingAdapter(string $value): AdapterInterface
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->expects($this->once())
            ->method('fetchOne')
            ->with('SELECT @@lower_case_table_names AS value')
            ->willReturn(['value' => $value]);

        return $adapter;
    }

    /**
     * An adapter of a session with the time zone SYSTEM, which keeps its statements in the log. The
     * refused statement gives an error.
     */
    private function timeZoneAdapter(array &$log, ?string $refused = null): AdapterInterface
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('fetchOne')->with('SELECT @@session.time_zone AS value')->willReturn(['value' => 'SYSTEM']);
        $adapter->method('quote')->willReturnCallback(static fn (string $value): string => "'" . $value . "'");
        $adapter->method('execute')->willReturnCallback(static function (string $sql) use (&$log, $refused): void {
            $log[] = $sql;
            if ($sql === $refused) {
                throw new RuntimeException('The put-back failed');
            }
        });

        return $adapter;
    }
}
