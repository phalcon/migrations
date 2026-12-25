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

namespace Phalcon\Migrations\Tests\Unit\Postgresql;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Exception\FailedToModifyColumn;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

use function array_filter;
use function array_values;
use function getenv;
use function preg_match;
use function putenv;
use function str_contains;

/**
 * PostgreSQL stores a date or time default in its own form. The same value in another form is the same
 * default.
 *
 * @see https://github.com/phalcon/migrations/issues/719
 */
final class Issue719Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_719';

    /**
     * @var list<string>
     */
    private array $logged = [];

    private string|false $zone = false;

    protected function setUp(): void
    {
        $this->zone = getenv('PGTZ');
        parent::setUp();
        putenv('PGTZ=America/New_York');
    }

    protected function tearDown(): void
    {
        putenv($this->zone === false ? 'PGTZ' : 'PGTZ=' . $this->zone);
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}> The type and the default of the file, and
     *                                                                the SQL of the live column
     */
    public static function otherDefaultProvider(): array
    {
        return [
            'another day'    => [Column::TYPE_DATE, '2026-1-2', "DATE DEFAULT '2026-01-03'"],
            'another moment' => [
                Column::TYPE_TIMESTAMPTZ,
                '2026-01-02 12:00',
                "TIMESTAMPTZ DEFAULT '2026-01-02 12:00+00'",
            ],
            'another second' => [Column::TYPE_TIMESTAMP, '2026-01-02', "TIMESTAMP DEFAULT '2026-01-02 00:00:01'"],
            'another time'   => [Column::TYPE_TIME, '12:00', "TIME DEFAULT '12:00:00.1'"],
            'no default'     => [Column::TYPE_TIME, '12:00', 'TIME'],
            // The live literal has another type than the column: its value is not the value of the text
            'a day, live'    => [
                Column::TYPE_TIMESTAMPTZ,
                '2026-01-02 05:00:00+00',
                "TIMESTAMPTZ DEFAULT '2026-01-02'::date",
            ],
            'an interval, live' => [Column::TYPE_TIME, '02:00:00', "TIME DEFAULT '1 day 02:00:00'::interval"],
            'no zone, live'  => [
                Column::TYPE_TIMESTAMPTZ,
                '2026-01-02 17:00:00+00',
                "TIMESTAMPTZ DEFAULT '2026-01-02 12:00:00'::timestamp",
            ],
            'a zone, live'   => [Column::TYPE_DATE, '2026-01-02', "DATE DEFAULT '2026-01-02 23:00:00-05'::timestamptz"],
            // The live default is a moment in a column with no time zone: another default in each session
            'a moment'       => [
                Column::TYPE_TIMESTAMP,
                '2026-01-02 12:00',
                "TIMESTAMP DEFAULT '2026-01-02 12:00:00+00'::timestamptz",
            ],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: int|string, 2: string}> The type and the default of the file, and
     *                                                                    the SQL of the live column
     */
    public static function sameDefaultProvider(): array
    {
        return [
            'DATE, a number'          => [Column::TYPE_DATE, 20260102, "DATE DEFAULT '2026-01-02'"],
            'DATE, a space'           => [Column::TYPE_DATE, ' 2026-01-02', "DATE DEFAULT '2026-01-02'"],
            'DATE, no zeros'          => [Column::TYPE_DATE, '2026-1-2', "DATE DEFAULT '2026-01-02'"],
            'DATE, with a time'       => [Column::TYPE_DATE, '2026-01-02 12:00:00', "DATE DEFAULT '2026-01-02'"],
            'DATETIME, only a day'    => [
                Column::TYPE_DATETIME,
                '2026-01-02',
                "TIMESTAMP DEFAULT '2026-01-02 00:00:00'",
            ],
            'TIME, no seconds'        => [Column::TYPE_TIME, '12:00', "TIME DEFAULT '12:00:00'"],
            'TIME, zero at the end'   => [Column::TYPE_TIME, '12:00:00.50', "TIME DEFAULT '12:00:00.5'"],
            'TIME, end of the day'    => [Column::TYPE_TIME, '24:00', "TIME DEFAULT '24:00:00'"],
            'TIMESTAMP, only a day'   => [
                Column::TYPE_TIMESTAMP,
                '2026-01-02',
                "TIMESTAMP DEFAULT '2026-01-02 00:00:00'",
            ],
            'TIMESTAMP, no seconds'   => [
                Column::TYPE_TIMESTAMP,
                '2026-01-02 12:00',
                "TIMESTAMP DEFAULT '2026-01-02 12:00:00'",
            ],
            'TIMESTAMP, a word'       => [Column::TYPE_TIMESTAMP, 'epoch', "TIMESTAMP DEFAULT '1970-01-01 00:00:00'"],
            'TIMESTAMP, an offset'    => [
                Column::TYPE_TIMESTAMP,
                '2026-01-02 07:00:00-05',
                "TIMESTAMP DEFAULT '2026-01-02 07:00:00'",
            ],
            'TIMESTAMP, hour 24'      => [
                Column::TYPE_TIMESTAMP,
                '2026-01-02 24:00:00',
                "TIMESTAMP DEFAULT '2026-01-03 00:00:00'",
            ],
            'TIMESTAMPTZ, the zone of the session' => [
                Column::TYPE_TIMESTAMPTZ,
                '2026-01-02 12:00:00',
                "TIMESTAMPTZ DEFAULT '2026-01-02 17:00:00+00'",
            ],
            'TIMESTAMPTZ, ISO 8601'   => [
                Column::TYPE_TIMESTAMPTZ,
                '2026-01-02T12:00:00Z',
                "TIMESTAMPTZ DEFAULT '2026-01-02 12:00:00+00'",
            ],
            'TIMESTAMPTZ, name of a zone' => [
                Column::TYPE_TIMESTAMPTZ,
                '2026-01-02 12:00:00 Europe/Athens',
                "TIMESTAMPTZ DEFAULT '2026-01-02 10:00:00+00'",
            ],
            'TIMESTAMPTZ, BC'         => [
                Column::TYPE_TIMESTAMPTZ,
                '0044-03-15 12:00:00+00 BC',
                "TIMESTAMPTZ DEFAULT '0044-03-15 12:00:00+00 BC'",
            ],
            // generate of 5.x wrote TYPE_TIMESTAMP for a TIMESTAMPTZ column (#667)
            'TIMESTAMPTZ, an old file' => [
                Column::TYPE_TIMESTAMP,
                '2026-01-02 12:00+00',
                "TIMESTAMPTZ DEFAULT '2026-01-02 12:00:00+00'",
            ],
            'TIMESTAMPTZ, year 12026' => [
                Column::TYPE_TIMESTAMPTZ,
                '12026-01-02 12:00:00+00',
                "TIMESTAMPTZ DEFAULT '12026-01-02 12:00:00+00'",
            ],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}> The type and the default of the file, and
     *                                                                the SQL of the live column
     */
    public static function sameTextProvider(): array
    {
        return [
            // PostgreSQL cannot read these two texts as a day and as a time. A file of 5.x has no
            // defaultExpression.
            'a function'  => [Column::TYPE_DATE, 'CURRENT_DATE', 'DATE DEFAULT CURRENT_DATE'],
            'an interval' => [Column::TYPE_TIME, '26:00:00', "TIME DEFAULT '26:00:00'::interval"],
            'DATE'        => [Column::TYPE_DATE, '2026-01-02', "DATE DEFAULT '2026-01-02'"],
            'TIME'        => [Column::TYPE_TIME, '23:59:59.000001', "TIME DEFAULT '23:59:59.000001'"],
            'TIMESTAMP'   => [
                Column::TYPE_TIMESTAMP,
                '2026-01-02 12:00:00.5',
                "TIMESTAMP DEFAULT '2026-01-02 12:00:00.5'",
            ],
            'TIMESTAMPTZ' => [
                Column::TYPE_TIMESTAMPTZ,
                '2026-01-02 12:00:00+00',
                "TIMESTAMPTZ DEFAULT '2026-01-02 12:00:00+00'",
            ],
            // generate of 5.x wrote TYPE_TIMESTAMP for a TIMESTAMPTZ column (#667)
            'TIMESTAMPTZ, an old file' => [
                Column::TYPE_TIMESTAMP,
                '2026-01-02 07:00:00-05',
                "TIMESTAMPTZ DEFAULT '2026-01-02 12:00:00+00'",
            ],
            'VARCHAR'     => [Column::TYPE_VARCHAR, '2026-1-2', "VARCHAR DEFAULT '2026-1-2'"],
        ];
    }

    public function testMorphAsksTheServerOneTime(): void
    {
        $this->createTable("TIMESTAMP DEFAULT '2026-01-02 00:00:00'");

        $this->morph(Column::TYPE_TIMESTAMP, '2026-01-02');

        $this->assertCount(1, $this->casts());
    }

    #[DataProvider('otherDefaultProvider')]
    public function testMorphChangesAnotherDefault(string $type, string $default, string $live): void
    {
        $this->createTable($live);

        $this->assertSame(
            ['ALTER TABLE "' . static::$defaultSchema . '"."' . self::TABLE . '" ALTER COLUMN "c" SET DEFAULT '
                . "'{$default}'"],
            $this->morph($type, $default)
        );
        $this->assertSame([], $this->morph($type, $default));
    }

    #[DataProvider('sameTextProvider')]
    public function testMorphDoesNotAskForTheSameText(string $type, string $default, string $live): void
    {
        $this->createTable($live);

        $this->assertSame([], $this->morph($type, $default));
        $this->assertSame([], $this->casts());
    }

    #[DataProvider('sameDefaultProvider')]
    public function testMorphKeepsTheSameDefault(string $type, int|string $default, string $live): void
    {
        $this->createTable($live);

        $this->assertSame([], $this->morph($type, $default));
    }

    /**
     * @param array<string, mixed> $more
     */
    #[TestWith(['CURRENT_TIMESTAMP(3)'])]
    #[TestWith(['now()'])]
    #[TestWith(["2 * '1 day'::interval + '2026-01-02'::timestamp", ['defaultExpression' => true]])]
    public function testMorphSetsAFunctionOrAnExpression(string $default, array $more = []): void
    {
        $this->createTable("TIMESTAMP DEFAULT '2026-01-02 00:00:00'");

        $this->assertCount(1, $this->morph(Column::TYPE_TIMESTAMP, $default, $more));
        $this->assertSame([], $this->casts());
    }

    public function testMorphStopsForADayThatDoesNotExist(): void
    {
        $this->createTable("TIMESTAMP DEFAULT '2026-01-02 00:00:00'");

        try {
            $this->morph(Column::TYPE_TIMESTAMP, '2026-02-30');
            $this->fail('The morph must stop');
        } catch (FailedToModifyColumn $exception) {
            $this->assertStringContainsString("column 'c' in table '" . self::TABLE . "'", $exception->getMessage());
            $this->assertStringContainsString('date/time field value out of range', $exception->getMessage());
        }

        $this->assertSame('2026-01-02 00:00:00', $this->describeColumns(self::TABLE)[0]->getDefault());
    }

    /**
     * @return list<string> The queries of the last morph that ask the server for the form of a default
     */
    private function casts(): array
    {
        return array_values(array_filter(
            $this->logged,
            static fn (string $sql): bool => str_contains($sql, 'CAST(CAST(')
        ));
    }

    private function createTable(string $column): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (c {$column})");
    }

    /**
     * @param array<string, mixed> $more
     *
     * @return list<string> The statements that change the table
     */
    private function morph(string $type, int|string $default, array $more = []): array
    {
        Migration::setup(static::getMigrationsConfig());
        $this->logged = [];
        Migration::getAdapter()->getConnection()->setLogger(function (string $sql): void {
            $this->logged[] = $sql;
        });

        (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
            new Column('c', $more + ['type' => $type, 'notNull' => false, 'default' => $default]),
        ]]);

        return array_values(array_filter(
            $this->logged,
            static fn (string $sql): bool => preg_match('/^(?:ALTER|CREATE|DROP)/', $sql) === 1
        ));
    }
}
