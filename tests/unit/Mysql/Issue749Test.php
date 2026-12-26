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
use Phalcon\Migrations\Exception\FailedToModifyColumn;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

use function array_filter;
use function array_values;
use function str_contains;
use function str_starts_with;

/**
 * MySQL and MariaDB store a date or time default in their own form. The same value in another form is the same
 * default.
 *
 * @see https://github.com/phalcon/migrations/issues/749
 */
final class Issue749Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_749';

    /**
     * @var list<string>
     */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        Migration::setup(static::getMigrationsConfig());
    }

    protected function tearDown(): void
    {
        Migration::setup(static::getMigrationsConfig());
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: int|null, 2: int|string, 3: string}> The type, the size and the
     *                                                                                 default of the file, and
     *                                                                                 the live default
     */
    public static function otherDefaultProvider(): array
    {
        return [
            'another day'      => [Column::TYPE_DATE, null, '2026-1-2', '2026-01-03'],
            // MySQL stores the next day for this text
            'a rounded day'    => [Column::TYPE_DATE, null, '2026-01-02 23:59:59.9', '2026-01-02'],
            'another second'   => [Column::TYPE_DATETIME, null, '2026-01-02', '2026-01-02 00:00:01'],
            'another fraction' => [Column::TYPE_DATETIME, 3, '2026-01-02 12:00', '2026-01-02 12:00:00.001'],
            'another moment'   => [Column::TYPE_TIMESTAMP, null, '2026-01-02 12:00', '2026-01-02 10:00:00'],
            'another time'     => [Column::TYPE_TIME, null, '12:00', '00:12:00'],
            'another year'     => [Column::TYPE_YEAR, null, '69', '1969'],
        ];
    }

    /**
     * The live column has the same text in its SQL, so it has the default of the server for this text
     *
     * @return array<string, array{0: string, 1: int|null, 2: int|string}> The type, the size and the default
     */
    public static function sameDefaultProvider(): array
    {
        return [
            'DATE, a number'           => [Column::TYPE_DATE, null, 20260102],
            'DATE, a year of 2 digits' => [Column::TYPE_DATE, null, '26-01-02'],
            'DATE, no zeros'           => [Column::TYPE_DATE, null, '2026-1-2'],
            'DATE, the next day'       => [Column::TYPE_DATE, null, '2026-01-02 23:59:59.9'],
            'DATE, with a time'        => [Column::TYPE_DATE, null, '2026-01-02 12:00:00'],
            'DATETIME, 9 digits'       => [Column::TYPE_DATETIME, null, '2026-01-02 12:00:00.123456789'],
            'DATETIME, a fraction'     => [Column::TYPE_DATETIME, null, '2026-01-02 12:00:00.7'],
            'DATETIME, a number'       => [Column::TYPE_DATETIME, null, 20260102120000],
            'DATETIME, ISO 8601'       => [Column::TYPE_DATETIME, null, '2026-01-02T12:00:00'],
            'DATETIME, no seconds'     => [Column::TYPE_DATETIME, null, '2026-01-02 12:00'],
            'DATETIME, only a day'     => [Column::TYPE_DATETIME, null, '2026-01-02'],
            // MySQL gives a warning for these delimiters, and takes the default
            'DATETIME, with slashes'   => [Column::TYPE_DATETIME, null, '2026/01/02 12:00'],
            'DATETIME(3), 1 digit'     => [Column::TYPE_DATETIME, 3, '2026-01-02 12:00:00.5'],
            'DATETIME(3), no fraction' => [Column::TYPE_DATETIME, 3, '2026-01-02 12:00:00'],
            'TIME, a day'              => [Column::TYPE_TIME, null, '1 12:00:00'],
            'TIME, a number'           => [Column::TYPE_TIME, null, 1200],
            'TIME, negative'           => [Column::TYPE_TIME, null, '-1:00'],
            'TIME, no offset'          => [Column::TYPE_TIME, null, '-12:00'],
            'TIME, no seconds'         => [Column::TYPE_TIME, null, '12:00'],
            'TIME(2), 1 digit'         => [Column::TYPE_TIME, 2, '12:00:00.5'],
            'TIMESTAMP, no seconds'    => [Column::TYPE_TIMESTAMP, null, '2026-01-02 12:00'],
            'TIMESTAMP, only a day'    => [Column::TYPE_TIMESTAMP, null, '2026-01-02'],
            'TIMESTAMP(3), 1 digit'    => [Column::TYPE_TIMESTAMP, 3, '2026-01-02 12:00:00.5'],
            'YEAR, 1 digit'            => [Column::TYPE_YEAR, null, '7'],
            'YEAR, 2 digits'           => [Column::TYPE_YEAR, null, '26'],
            'YEAR, a number'           => [Column::TYPE_YEAR, null, 70],
        ];
    }

    /**
     * MariaDB keeps the messages of a statement when the next one uses no table
     */
    public function testMessageOfAnEarlierStatementDoesNotCount(): void
    {
        $adapter = Migration::getAdapter();
        $dialect = $adapter->getConnection()->getDialect();
        $column  = $this->column(Column::TYPE_TIME, null, '12:00');

        $adapter->fetchOne("SELECT CAST('text' AS TIME) AS value");

        $this->assertSame('12:00:00', $dialect->storedDefault($column, $column, $adapter));
    }

    public function testMorphAsksTheServerOneTime(): void
    {
        $this->createTable("DATETIME NULL DEFAULT '2026-01-02'");

        $this->assertSame([], $this->morph($this->column(Column::TYPE_DATETIME, null, '2026-01-02')));
        $this->assertCount(1, $this->casts());
    }

    #[DataProvider('otherDefaultProvider')]
    public function testMorphChangesAnotherDefault(
        string $type,
        ?int $size,
        int|string $default,
        string $live
    ): void {
        $column = $this->column($type, $size, $default);
        $this->createTable($this->ddlType($type, $size) . " NULL DEFAULT '{$live}'");

        $sql = $this->morph($column);

        $this->assertCount(1, $sql);
        $this->assertStringContainsString("DEFAULT '{$default}'", $sql[0]);
        $this->assertSame([], $this->morph($column));
    }

    #[TestWith([Column::TYPE_DATE, '2026-01-02'])]
    #[TestWith([Column::TYPE_DATETIME, '2026-01-02 12:00:00'])]
    #[TestWith([Column::TYPE_TIME, '12:00:00'])]
    #[TestWith([Column::TYPE_TIMESTAMP, '2026-01-02 12:00:00'])]
    #[TestWith([Column::TYPE_VARCHAR, '2026-1-2', 40])]
    #[TestWith([Column::TYPE_YEAR, '2026'])]
    #[TestWith([Column::TYPE_YEAR, '26'])]
    public function testMorphDoesNotAskForTheSameText(string $type, string $default, ?int $size = null): void
    {
        $this->createTable($this->ddlType($type, $size) . " NULL DEFAULT '{$default}'");

        $this->assertSame([], $this->morph($this->column($type, $size, $default)));
        $this->assertSame([], $this->casts());
    }

    #[DataProvider('sameDefaultProvider')]
    public function testMorphKeepsTheSameDefault(string $type, ?int $size, int|string $default): void
    {
        $this->createTable($this->ddlType($type, $size) . " NULL DEFAULT '{$default}'");

        $this->assertSame([], $this->morph($this->column($type, $size, $default)));
    }

    /**
     * The CAST of a text with an offset can be the live default when the server stores another one: the server rounds
     * the first text with no change to the time zone of the session, and New York has the time 01:30 two times on this
     * day
     */
    #[TestWith(['-05:00', Column::TYPE_DATETIME, '2026-01-02 12:00:00.5+00:00', '2026-01-02 07:00:01'])]
    #[TestWith(['America/New_York', Column::TYPE_TIMESTAMP, '2026-11-01 01:30:00-05:00', '2026-11-01 01:30:00-04:00'])]
    public function testMorphSetsADefaultWithAnOffset(string $zone, string $type, string $default, string $live): void
    {
        Migration::getAdapter()->execute("SET time_zone = '{$zone}'");
        $this->createTable($this->ddlType($type, null) . " NULL DEFAULT '{$live}'");

        $this->assertCount(1, $this->morph($this->column($type, null, $default)));
        $this->assertSame([], $this->casts());
    }

    /**
     * An expression and the time function are not a text of a time. The number is an expression with the value of the
     * live default.
     */
    #[TestWith(['CURRENT_TIMESTAMP', false])]
    #[TestWith(['now()', false])]
    #[TestWith(['20260102', true])]
    public function testMorphSetsAFunctionOrAnExpression(string $default, bool $isExpression): void
    {
        $this->createTable("DATETIME NULL DEFAULT '2026-01-02 00:00:00'");

        $this->assertCount(1, $this->morph(new Column('c', [
            'type'              => Column::TYPE_DATETIME,
            'notNull'           => false,
            'default'           => $default,
            'defaultExpression' => $isExpression,
        ])));
    }

    /**
     * The server refuses these texts as a default. The CAST of the first three is the live default. A year has no
     * three digits.
     */
    #[TestWith([Column::TYPE_DATE, '2026-01-02T12:00:00Z', '2026-01-02'])]
    #[TestWith([Column::TYPE_DATETIME, '2026-01-02T12:00:00Z', '2026-01-02 12:00:00'])]
    #[TestWith([Column::TYPE_TIME, '839:00:00', '838:59:59'])]
    #[TestWith([Column::TYPE_DATE, '2026-02-30', '2026-02-28'])]
    #[TestWith([Column::TYPE_YEAR, '126', '2026'])]
    public function testMorphStopsForADefaultThatTheServerRefuses(string $type, string $default, string $live): void
    {
        $this->createTable($this->ddlType($type, null) . " NULL DEFAULT '{$live}'");

        $this->expectException(FailedToModifyColumn::class);
        $this->expectExceptionMessage("Invalid default value for 'c'");

        $this->morph($this->column($type, null, $default));
    }

    /**
     * @return list<string> The queries of the last morph that ask the server for the form of a default
     */
    private function casts(): array
    {
        return array_values(array_filter(
            $this->logged,
            static fn (string $sql): bool => str_contains($sql, 'CAST(?')
        ));
    }

    private function column(string $type, ?int $size, int|string $default): Column
    {
        return new Column('c', ['type' => $type, 'size' => $size, 'notNull' => false, 'default' => $default]);
    }

    private function createTable(string $column): void
    {
        Migration::getAdapter()->execute('CREATE TABLE ' . self::TABLE . " (c {$column})");
    }

    private function ddlType(string $type, ?int $size): string
    {
        return $type . ($size === null ? '' : "({$size})");
    }

    /**
     * @return list<string> The changes of the table
     */
    private function morph(Column $column): array
    {
        $this->logged = [];
        $connection   = Migration::getAdapter()->getConnection();
        $connection->setLogger(function (string $sql): void {
            $this->logged[] = $sql;
        });

        (new MigrationFake())->morphTable(self::TABLE, ['columns' => [$column]]);
        $connection->setLogger(null);

        return array_values(array_filter(
            $this->logged,
            static fn (string $sql): bool => str_starts_with($sql, 'ALTER TABLE')
        ));
    }
}
