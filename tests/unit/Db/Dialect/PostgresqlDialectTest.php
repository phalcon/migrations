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

use PDOException;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Adapter\Postgresql;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Db\Dialect\PostgresqlDialect;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

use function array_fill;
use function implode;
use function str_repeat;
use function str_replace;

/**
 * The normal form of a column on PostgreSQL
 *
 * @see https://github.com/phalcon/migrations/issues/342
 */
final class PostgresqlDialectTest extends AbstractDialectTestCase
{
    /**
     * The default in the file, and the default in the compare
     *
     * @return array<array{int|string, int|string}>
     */
    public static function booleanDefaultProvider(): array
    {
        return [
            '0'            => ['0', 0],
            'f'            => ['f', 0],
            'False'        => ['False', 0],
            'n'            => ['n', 0],
            'no'           => ['no', 0],
            'off'          => ['off', 0],
            '1'            => ['1', 1],
            't'            => ['t', 1],
            'spaces'       => [" true\n", 1],
            'y'            => ['y', 1],
            'YES'          => ['YES', 1],
            'on'           => ['on', 1],
            'a number'     => [1, 1],
            'another text' => ['maybe', 'maybe'],
            'empty'        => ['', ''],
        ];
    }

    public static function ddlProvider(): array
    {
        return [
            'double' => [Column::TYPE_DOUBLE, 'DOUBLE PRECISION', false],
            'enum' => [Column::TYPE_ENUM, 'VARCHAR', true],
            'integer' => [Column::TYPE_INTEGER, 'INTEGER', false],
            'varchar' => [Column::TYPE_VARCHAR, 'CHARACTER VARYING', true],
            'blob' => [Column::TYPE_BLOB, 'BYTEA', false],
            'timestamp' => [Column::TYPE_TIMESTAMP, 'TIMESTAMP', true],
            'time' => [Column::TYPE_TIME, 'TIME', true],
        ];
    }
    /**
     * @return array<string, array{string, string}>
     */
    public static function foldProvider(): array
    {
        return [
            'tinyinteger'   => [Column::TYPE_TINYINTEGER, Column::TYPE_SMALLINTEGER],
            'mediuminteger' => [Column::TYPE_MEDIUMINTEGER, Column::TYPE_INTEGER],
            'datetime'      => [Column::TYPE_DATETIME, Column::TYPE_TIMESTAMP],
            'enum'          => [Column::TYPE_ENUM, Column::TYPE_VARCHAR],
            'float'         => [Column::TYPE_FLOAT, Column::TYPE_DOUBLE],
            'longblob'      => [Column::TYPE_LONGBLOB, Column::TYPE_BLOB],
            'mediumblob'    => [Column::TYPE_MEDIUMBLOB, Column::TYPE_BLOB],
            'tinyblob'      => [Column::TYPE_TINYBLOB, Column::TYPE_BLOB],
            'longtext'      => [Column::TYPE_LONGTEXT, Column::TYPE_TEXT],
            'mediumtext'    => [Column::TYPE_MEDIUMTEXT, Column::TYPE_TEXT],
            'tinytext'      => [Column::TYPE_TINYTEXT, Column::TYPE_TEXT],
        ];
    }

    public static function readProvider(): array
    {
        $rows = [
            Column::TYPE_BIGINTEGER    => 'bigint',
            Column::TYPE_BIT           => 'bit',
            Column::TYPE_BLOB          => 'bytea',
            Column::TYPE_BOOLEAN       => 'boolean',
            Column::TYPE_CHAR          => 'character',
            Column::TYPE_DATE          => 'date',
            Column::TYPE_DATETIME      => 'timestamp without time zone',
            Column::TYPE_DECIMAL       => 'numeric',
            Column::TYPE_DOUBLE        => 'double precision',
            Column::TYPE_ENUM          => 'character varying',
            Column::TYPE_FLOAT         => 'double precision',
            Column::TYPE_INTEGER       => 'integer',
            Column::TYPE_JSON          => 'json',
            Column::TYPE_JSONB         => 'jsonb',
            Column::TYPE_LONGBLOB      => 'bytea',
            Column::TYPE_LONGTEXT      => 'text',
            Column::TYPE_MEDIUMBLOB    => 'bytea',
            Column::TYPE_MEDIUMINTEGER => 'integer',
            Column::TYPE_MEDIUMTEXT    => 'text',
            Column::TYPE_SMALLINTEGER  => 'smallint',
            Column::TYPE_TEXT          => 'text',
            Column::TYPE_TIME          => 'time without time zone',
            Column::TYPE_TIMESTAMP     => 'timestamp without time zone',
            Column::TYPE_TIMESTAMPTZ   => 'timestamp with time zone',
            Column::TYPE_TINYBLOB      => 'bytea',
            Column::TYPE_TINYINTEGER   => 'smallint',
            Column::TYPE_TINYTEXT      => 'text',
            Column::TYPE_UUID          => 'uuid',
            Column::TYPE_VARCHAR       => 'character varying',
        ];

        $data = [];
        foreach ($rows as $type => $readName) {
            $data[$type] = [$type, $readName];
        }

        return $data;
    }

    /**
     * Only SQLite makes the auto increment primary key NOT NULL in the normal form
     */
    public function testAutoIncrementPrimaryKeyKeepsItsNotNull(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('id', [
            'type'          => Column::TYPE_INTEGER,
            'notNull'       => false,
            'primary'       => true,
            'autoIncrement' => true,
        ]));

        $this->assertFalse($column->isNotNull());
    }

    /**
     * PostgreSQL shows only true or false for each text of a boolean
     *
     * @see https://github.com/phalcon/migrations/issues/683
     */
    #[DataProvider('booleanDefaultProvider')]
    public function testBooleanDefaultIsOneOrZero(int|string $default, int|string $expected): void
    {
        $column = new Column('c', ['type' => Column::TYPE_BOOLEAN, 'default' => $default]);

        $this->assertSame($expected, $this->dialect()->normalizeColumn($column)->getDefault());
    }

    /**
     * The text of a column that is not a BOOLEAN stays
     */
    public function testBooleanTextOfAnotherTypeStays(): void
    {
        $column = new Column('c', ['type' => Column::TYPE_VARCHAR, 'default' => 'yes']);

        $this->assertSame('yes', $this->dialect()->normalizeColumn($column)->getDefault());
    }

    /**
     * A value of a BYTEA column is a hex literal with all its bytes, with no quote(). The literal
     * has the E prefix: it is the same with standard_conforming_strings on or off.
     *
     * @see https://github.com/phalcon/migrations/issues/609
     */
    public function testDataLiteralOfAByteaIsAHexLiteral(): void
    {
        $adapter = $this->createMock(Postgresql::class);
        $adapter->expects($this->never())->method('quote');
        $dialect = $this->dialect();

        $this->assertSame("E'\\\\x00ff5c27'::bytea", $dialect->dataLiteral($adapter, Column::TYPE_BLOB, "\x00\xff\\'"));
        $this->assertSame("E'\\\\x'::bytea", $dialect->dataLiteral($adapter, Column::TYPE_BLOB, ''));
        $this->assertSame("E'\\\\x616263'::bytea", $dialect->dataLiteral($adapter, Column::TYPE_LONGBLOB, 'abc'));
    }

    /**
     * A value of another column, or of a field with no column, is a text
     *
     * @see https://github.com/phalcon/migrations/issues/609
     */
    public function testDataLiteralOfAnotherTypeIsAText(): void
    {
        $adapter = $this->createMock(Postgresql::class);
        $adapter->expects($this->exactly(2))->method('quote')->with('x')->willReturn("'q'");
        $dialect = $this->dialect();

        $this->assertSame("'q'", $dialect->dataLiteral($adapter, Column::TYPE_TEXT, 'x'));
        $this->assertSame("'q'", $dialect->dataLiteral($adapter, null, 'x'));
    }

    public function testDefaultSchema(): void
    {
        $this->assertSame('public', $this->dialect()->defaultSchema('phalcon'));
    }

    public function testDropsTheAttributesThatAreNotStored(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('field', [
            'type'      => Column::TYPE_ENUM,
            'unsigned'  => true,
            'comment'   => 'The kind',
            'onUpdate'  => 'CURRENT_TIMESTAMP',
            'options'   => ['a', 'b'],
            'primary'   => true,
        ]));

        $this->assertFalse($column->isUnsigned());
        $this->assertNull($column->getOnUpdate());
        $this->assertNull($column->getOptions());
        $this->assertSame('The kind', $column->getComment());
        $this->assertTrue($column->isPrimary());
    }

    public function testDropsTheSizeThatIsNotStored(): void
    {
        $dialect = $this->dialect();
        foreach ([Column::TYPE_INTEGER => 32, Column::TYPE_DOUBLE => 53, Column::TYPE_TEXT => 10] as $type => $size) {
            $column = $dialect->normalizeColumn(new Column('field', ['type' => $type, 'size' => $size]));
            $this->assertNull($column->getSize(), $type);
        }

        $this->assertSame(
            255,
            $dialect->normalizeColumn(new Column('field', ['type' => Column::TYPE_VARCHAR, 'size' => 255]))->getSize()
        );
    }

    #[DataProvider('foldProvider')]
    public function testFoldsTheType(string $type, string $expected): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('field', ['type' => $type]));

        $this->assertSame($expected, $column->getType());
    }

    public function testGivesTheDefaultSize(): void
    {
        $dialect = $this->dialect();

        $this->assertSame(1, $dialect->normalizeColumn(new Column('field', ['type' => Column::TYPE_BIT]))->getSize());
        $this->assertSame(1, $dialect->normalizeColumn(new Column('field', ['type' => Column::TYPE_CHAR]))->getSize());
    }

    /**
     * A PostgreSQL column with a numeric type cannot hold a text, and a data file of 5.x has a
     * boolean false as an empty field (#615)
     */
    public function testHasDataTypeRules(): void
    {
        $this->assertTrue($this->dialect()->hasDataTypeRules());
    }

    /**
     * PostgreSQL shows a TIMESTAMPTZ value with its offset, and a TIMESTAMP has no time zone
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
     * PostgreSQL shows each number with all its digits in withAllDigits()
     *
     * @see https://github.com/phalcon/migrations/issues/784
     */
    public function testHasNoShortFloats(): void
    {
        $this->assertFalse($this->dialect()->isShortFloat(new Column('v', ['type' => Column::TYPE_FLOAT])));
    }

    /**
     * PostgreSQL DDL can be a part of a transaction: a version has a transaction (#350)
     */
    public function testHasTransactionalDdl(): void
    {
        $this->assertTrue($this->dialect()->hasTransactionalDdl());
    }

    /**
     * A time type with no precision has the precision 6: no size (#339)
     */
    public function testImpliedSizeIsNoSize(): void
    {
        $dialect = $this->dialect();
        foreach ([Column::TYPE_DATETIME, Column::TYPE_TIME, Column::TYPE_TIMESTAMP] as $type) {
            $this->assertNull(
                $dialect->normalizeColumn(new Column('field', ['type' => $type, 'size' => 6]))->getSize(),
                $type
            );
        }
        // A size of a file can be a text
        $this->assertNull(
            $dialect->normalizeColumn(new Column('field', ['type' => Column::TYPE_TIMESTAMP, 'size' => '6']))->getSize()
        );
    }

    /**
     * The import writes the values of an identity column, and a table with no sequence has no
     * setval(). Issue573Test has the sequences of the server.
     *
     * @see https://github.com/phalcon/migrations/issues/573
     */
    public function testImportOfASequenceColumn(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->expects($this->once())->method('fetchAll')->willReturn([]);
        $adapter->expects($this->never())->method('execute');

        $this->dialect()->moveSequences($adapter, '"users"');

        $this->assertSame(' OVERRIDING SYSTEM VALUE', $this->dialect()->insertOverride());
    }

    public function testIsSameTableName(): void
    {
        $dialect = $this->dialect();

        $this->assertSame(false, $dialect->isSameTableName(null, 'Users', 'users'));
        $this->assertTrue($dialect->isSameTableName(null, 'users', 'users'));
        $this->assertFalse($dialect->isSameTableName(null, 'users', 'orders'));
    }

    /**
     * PostgreSQL cuts a name to 63 bytes, and keeps each character whole (#774)
     */
    #[TestWith([63, 'a', 'b', true])]
    #[TestWith([62, 'a', 'b', false])]
    #[TestWith([63, '', 'a', true])]
    #[TestWith([62, '', 'a', false])]
    #[TestWith([62, '', 'é', true])]
    #[TestWith([61, 'è', 'é', false])]
    #[TestWith([60, '', '😀', true])]
    #[TestWith([59, '', '😀', false])]
    public function testIsSameTableNameOfALongName(int $length, string $first, string $second, bool $same): void
    {
        $name = str_repeat('t', $length);

        $this->assertSame($same, $this->dialect()->isSameTableName(null, $name . $first, $name . $second));
        $this->assertSame($same, $this->dialect()->isSameTableName(null, $name . $second, $name . $first));
    }

    /**
     * A database with an encoding of one byte for each character cuts a name at 63 bytes. mb_strcut() gives other
     * results for such a name, and not the same ones on PHP 8.2 and 8.4 (#774)
     */
    #[TestWith(["\xE9", "\xE9_tail", true])]
    #[TestWith(["\xE9_x", "\xE8_x", false])]
    public function testIsSameTableNameOfALongNameThatIsNotUtf8(string $first, string $second, bool $same): void
    {
        $name = str_repeat('t', 62);

        $this->assertSame($same, $this->dialect()->isSameTableName(null, $name . $first, $name . $second));
    }

    /**
     * The difference is at byte 41. mb_strcut() of PHP 8.4 gives only the first 9 bytes of the two names (#774)
     */
    public function testIsSameTableNameOfALongNameThatIsNotUtf8WithADifferenceInTheMiddle(): void
    {
        $start = str_repeat('t', 10) . str_repeat("\x80", 30);
        $end   = str_repeat("\x80", 30);

        $this->assertFalse($this->dialect()->isSameTableName(null, $start . "\x81" . $end, $start . "\x82" . $end));
    }

    /**
     * PostgreSQL keeps a generated column and its kind (#541)
     */
    public function testKeepsTheGeneratedColumn(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('field', [
            'type'      => Column::TYPE_INTEGER,
            'generated' => '(a * 2)',
            'stored'    => true,
        ]));

        $this->assertSame('(a * 2)', $column->getGenerated());
        $this->assertTrue($column->isStored());
    }

    /**
     * A list with many long values: the text does not become empty (#747, #800)
     */
    public function testNormalExpressionOfALongVarcharList(): void
    {
        $text   = "'" . str_repeat("x''", 100) . "'::character varying";
        $values = implode(', ', array_fill(0, 5000, $text));

        $this->assertSame(
            'ARRAY[' . implode(', ', array_fill(0, 5000, $text . '::text')) . ']',
            $this->dialect()->normalExpression('ARRAY[' . $values . ']::text[]')
        );
        $this->assertSame(
            'ARRAY[' . implode(', ', array_fill(0, 5000, '(' . $text . ')::text')) . ']',
            $this->dialect()->normalExpression('(ARRAY[' . $values . '])::text[]')
        );
    }

    /**
     * PostgreSQL gives a list on a VARCHAR column in the first text; after the round trip of this text, it gives the
     * second text: in an index (#747), and with more parentheses in a column and in a partition key (#800)
     */
    #[TestWith([
        "note::text = ANY (ARRAY['a'::character varying, 'it''s, ]'::character varying]::text[])",
        "note::text = ANY (ARRAY['a'::character varying::text, 'it''s, ]'::character varying::text])",
    ])]
    #[TestWith([
        "a <> ALL (ARRAY[''::character varying, NULL::character varying]::text[]) OR b = ANY (ARRAY['c'::text])",
        "a <> ALL (ARRAY[''::character varying::text, NULL::character varying::text]) OR b = ANY (ARRAY['c'::text])",
    ])]
    #[TestWith([
        "a = 'ARRAY[''''::character varying]::text[]'::text AND \"ARRAY['x'::character varying]::text[]\" = 1",
        "a = 'ARRAY[''''::character varying]::text[]'::text AND \"ARRAY['x'::character varying]::text[]\" = 1",
    ])]
    #[TestWith([
        "a = ANY (ARRAY['a'::character varying(5), 'b'::text::character varying]::text[])",
        "a = ANY (ARRAY['a'::character varying(5)::text, 'b'::text::character varying::text])",
    ])]
    #[TestWith(["a = ANY (ARRAY[1, 2]::text[])", "a = ANY (ARRAY[1, 2]::text[])"])]
    #[TestWith([
        "((note)::text = ANY ((ARRAY['a'::character varying, 'it''s, )]'::character varying])::text[]))",
        "((note)::text = ANY (ARRAY[('a'::character varying)::text, ('it''s, )]'::character varying)::text]))",
    ])]
    #[TestWith([
        "(a <> ALL ((ARRAY[NULL::character varying])::text[])) OR (b = ANY ((ARRAY['c'::character varying])::text[]))",
        "(a <> ALL (ARRAY[(NULL::character varying)::text])) OR (b = ANY (ARRAY[('c'::character varying)::text]))",
    ])]
    #[TestWith([
        "(ARRAY['a'::character varying(5), ('b'::text)::character varying])::text[]",
        "ARRAY[('a'::character varying(5))::text, (('b'::text)::character varying)::text]",
    ])]
    #[TestWith([
        "(a = '(ARRAY[''''::character varying])::text[]'::text)",
        "(a = '(ARRAY[''''::character varying])::text[]'::text)",
    ])]
    #[TestWith(["(a = ANY ((ARRAY[1, 2])::text[]))", "(a = ANY ((ARRAY[1, 2])::text[]))"])]
    #[TestWith([
        "(ARRAY[('it''s'::text)::character varying, (NULL::text)::character varying])::text[]",
        "ARRAY[(('it''s'::text)::character varying)::text, ((NULL::text)::character varying)::text]",
    ])]
    #[TestWith([
        "(a = ANY ((ARRAY['a'::character varying])::bpchar[]))",
        "(a = ANY ((ARRAY['a'::character varying])::bpchar[]))",
    ])]
    #[TestWith([
        "a = ANY (f(ARRAY['a'::character varying])::text[])",
        "a = ANY (f(ARRAY['a'::character varying])::text[])",
    ])]
    #[TestWith([
        "a = ANY (\"F f\"(ARRAY['a'::character varying])::text[])",
        "a = ANY (\"F f\"(ARRAY['a'::character varying])::text[])",
    ])]
    public function testNormalExpressionOfAVarcharList(string $text, string $expected): void
    {
        $this->assertSame($expected, $this->dialect()->normalExpression($text));
        $this->assertSame($expected, $this->dialect()->normalExpression($expected));
    }

    /**
     * The compare of an index has the normal form of its condition (#747)
     */
    public function testNormalIndexHasTheNormalFormOfTheCondition(): void
    {
        $file  = new Index('ix', ['id'], where: "a = ANY (ARRAY['a'::character varying]::text[])");
        $table = new Index('ix', ['id'], where: "a = ANY (ARRAY['a'::character varying::text])");

        $this->assertFalse($file->hasSameParts($table));
        $this->assertTrue($this->dialect()->normalizeIndex($file)?->hasSameParts($table));
    }

    public function testQuoteIdentifier(): void
    {
        $dialect = $this->dialect();

        $this->assertSame('"a"', $dialect->quoteIdentifier('a'));
        $this->assertSame('"a""b"', $dialect->quoteIdentifier('a"b'));
    }

    /**
     * A REAL column is TYPE_FLOAT with the size 24: the read gives the precision 24. Each other
     * FLOAT is DOUBLE PRECISION, as before (#389)
     *
     * @see https://github.com/phalcon/migrations/issues/527
     */
    public function testRealIsFloatWithTheSize24(): void
    {
        $dialect = $this->dialect();

        $real = $dialect->normalizeColumn(
            new Column('field', ['type' => Column::TYPE_FLOAT, 'size' => 24, 'scale' => 2])
        );
        $this->assertSame(Column::TYPE_FLOAT, $real->getType());
        $this->assertSame(24, $real->getSize());
        $this->assertNull($real->getScale());
        // A size of a file can be a text
        $this->assertSame(
            24,
            $dialect->normalizeColumn(new Column('field', ['type' => Column::TYPE_FLOAT, 'size' => '24']))->getSize()
        );
        // The name of the type can have another letter case (#638)
        $upper = $dialect->normalizeColumn(new Column('field', ['type' => 'FLOAT', 'size' => 24]));
        $this->assertSame(Column::TYPE_FLOAT, $upper->getType());
        $this->assertSame(24, $upper->getSize());

        foreach ([null, 10, 53] as $size) {
            $column = $dialect->normalizeColumn(new Column('field', ['type' => Column::TYPE_FLOAT, 'size' => $size]));
            $this->assertSame(Column::TYPE_DOUBLE, $column->getType(), (string) $size);
            $this->assertNull($column->getSize(), (string) $size);
        }
    }

    /**
     * PostgreSQL shows the time function in one form on each column type
     *
     * @see https://github.com/phalcon/migrations/issues/594
     */
    public function testTimeFunctionHasTheFormOfTheServer(): void
    {
        $cases = [
            'now()'                 => 'now()',
            'NOW()'                 => 'now()',
            'NoW()'                 => 'now()',
            'CURRENT_TIMESTAMP'     => 'CURRENT_TIMESTAMP',
            'current_timestamp'     => 'CURRENT_TIMESTAMP',
            'CURRENT_TIMESTAMP()'   => 'CURRENT_TIMESTAMP',
            'current_timestamp()'   => 'CURRENT_TIMESTAMP',
            'CURRENT_TIMESTAMP(0)'  => 'CURRENT_TIMESTAMP(0)',
            'current_timestamp(3)'  => 'CURRENT_TIMESTAMP(3)',
            // Other texts do not change
            'LOCALTIMESTAMP'        => 'LOCALTIMESTAMP',
            'NOW ()'                => 'NOW ()',
            'CURRENT_TIMESTAMP(10)' => 'CURRENT_TIMESTAMP(10)',
        ];
        $types = [
            Column::TYPE_DATETIME,
            Column::TYPE_DATE,
            Column::TYPE_TEXT,
            Column::TYPE_TIME,
            Column::TYPE_TIMESTAMP,
            Column::TYPE_VARCHAR,
        ];

        foreach ($types as $type) {
            foreach ($cases as $form => $expected) {
                $column = $this->dialect()->normalizeColumn(new Column('field', [
                    'type'    => $type,
                    'default' => $form,
                ]));

                $this->assertSame($expected, $column->getDefault(), $type . ' ' . $form);
            }
        }

        // A value that is not a text does not change
        $column = $this->dialect()->normalizeColumn(new Column('field', [
            'type'    => Column::TYPE_INTEGER,
            'default' => 0,
        ]));

        $this->assertSame(0, $column->getDefault());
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
     * The columns with a type that is not in the list of the read. The read removes the spaces
     * at the start and at the end of the name.
     *
     * @see https://github.com/phalcon/migrations/issues/582
     */
    public function testUnknownColumnTypesAreTheTypesThatTheReadDoesNotKnow(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->expects($this->once())
            ->method('fetchAll')
            ->with($this->anything(), ['schema' => 'public', 'table' => 'posts'])
            ->willReturn([
                ['name' => 'n', 'type' => 'integer'],
                ['name' => 'a', 'type' => 'ARRAY'],
                ['name' => 'i', 'type' => 'inet'],
                ['name' => 'v', 'type' => ' character varying '],
            ]);

        $this->assertSame(
            ['a' => 'ARRAY', 'i' => 'inet'],
            $this->dialect()->unknownColumnTypes($adapter, 'public', 'posts')
        );
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/390
     */
    public function testVarcharWithNoLengthHasNoSize(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('field', ['type' => Column::TYPE_VARCHAR]));

        $this->assertNull($column->getSize());
    }

    /**
     * The server shows all the digits for the callback, then the setting of before is back
     *
     * @see https://github.com/phalcon/migrations/issues/788
     */
    public function testWithAllDigits(): void
    {
        $log     = [];
        $adapter = $this->digitsAdapter($log);

        $result = $this->dialect()->withAllDigits($adapter, static function () use (&$log): string {
            $log[] = 'callback';

            return 'result';
        });

        $this->assertSame('result', $result);
        $this->assertSame(['SET extra_float_digits = 3', 'callback', 'SET extra_float_digits = -2'], $log);
    }

    /**
     * The caller gets the first error, also when the put-back gives an error
     *
     * @see https://github.com/phalcon/migrations/issues/788
     */
    public function testWithAllDigitsPutsBackAfterAnError(): void
    {
        foreach ([null, 'SET extra_float_digits = -2'] as $refused) {
            $log     = [];
            $adapter = $this->digitsAdapter($log, $refused);

            try {
                $this->dialect()->withAllDigits(
                    $adapter,
                    static fn () => throw new RuntimeException('The work failed')
                );
                $this->fail('No exception from the callback');
            } catch (RuntimeException $exception) {
                $this->assertSame('The work failed', $exception->getMessage());
            }

            $this->assertSame(['SET extra_float_digits = 3', 'SET extra_float_digits = -2'], $log);
        }
    }

    /**
     * An error of the SET that is not the error of the privilege goes to the caller as it is, and
     * the callback does not run
     *
     * @see https://github.com/phalcon/migrations/issues/322
     */
    public function testWithoutForeignKeyChecksGivesAnotherErrorOfTheSet(): void
    {
        $error   = new PDOException('canceling statement due to statement timeout');
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('fetchOne')->willReturn(['role' => 'origin']);
        $adapter->method('execute')->willThrowException($error);
        $called = false;

        try {
            $this->dialect()->withoutForeignKeyChecks($adapter, function () use (&$called): void {
                $called = true;
            });
            $this->fail('No exception from the SET');
        } catch (PDOException $exception) {
            $this->assertSame($error, $exception);
        }

        $this->assertFalse($called);
    }

    protected function dialect(): DialectInterface
    {
        return new PostgresqlDialect();
    }

    protected function foreignKeyChecks(): array
    {
        return [
            'read' => "SELECT current_setting('session_replication_role') AS role",
            'row'  => ['role' => 'origin'],
            'off'  => "SET session_replication_role = 'replica'",
            'back' => "SET session_replication_role = 'origin'",
        ];
    }

    protected function keyRules(): array
    {
        return [
            'oneColumnPrimaryKey'  => true,
            'foreignKeyName'       => true,
            'referencedSchema'     => true,
            'changesKeys'          => true,
            'keepsForeignKeyIndex' => false,
        ];
    }

    /**
     * An adapter with extra_float_digits -2, which writes each statement in $log
     *
     * @param list<string> $log
     */
    private function digitsAdapter(array &$log, ?string $refused = null): AdapterInterface
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('fetchOne')
            ->with("SELECT current_setting('extra_float_digits') AS value")
            ->willReturn(['value' => '-2']);
        // A connection with no transaction
        $adapter->method('getConnection')->willReturn(Connection::fromConfig(
            Config::fromArray(['database' => ['adapter' => 'sqlite', 'dbname' => ':memory:']])
        ));
        $adapter->method('execute')->willReturnCallback(static function (string $sql) use (&$log, $refused): void {
            $log[] = $sql;
            if ($sql === $refused) {
                throw new RuntimeException('The put-back failed');
            }
        });

        return $adapter;
    }
}
