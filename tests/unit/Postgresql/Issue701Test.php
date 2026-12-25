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
use Phalcon\Migrations\Db\Dialect\PostgresqlDialect;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_filter;
use function array_map;
use function array_values;
use function file_get_contents;
use function getenv;
use function glob;
use function ob_end_clean;
use function ob_start;
use function putenv;
use function str_starts_with;

/**
 * PostgreSQL shows the literal default of a TIMESTAMPTZ column in the time zone of the session. The same
 * moment in another time zone is the same default.
 *
 * @see https://github.com/phalcon/migrations/issues/701
 */
final class Issue701Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_701';

    private string|false $zone = false;

    protected function setUp(): void
    {
        $this->zone = getenv('PGTZ');
        parent::setUp();
        putenv('PGTZ=UTC');
    }

    protected function tearDown(): void
    {
        putenv($this->zone === false ? 'PGTZ' : 'PGTZ=' . $this->zone);
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}> The type and the default of the file,
     *                                                               and the SQL of the live column
     */
    public static function otherDefaultProvider(): array
    {
        return [
            'another fraction' => [
                Column::TYPE_TIMESTAMPTZ,
                '2026-01-02 07:00:00.5-05',
                "TIMESTAMPTZ DEFAULT '2026-01-02 12:00:00+00'",
            ],
            'another moment'   => [
                Column::TYPE_TIMESTAMPTZ,
                '2026-01-02 08:00:00-05',
                "TIMESTAMPTZ DEFAULT '2026-01-02 12:00:00+00'",
            ],
            'a VARCHAR column' => [
                Column::TYPE_VARCHAR,
                '2026-01-02 07:00:00-05',
                "VARCHAR DEFAULT '2026-01-02 12:00:00+00'",
            ],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}> The type and the default of the file,
     *                                                               and the default of the live column
     */
    public static function sameMomentProvider(): array
    {
        return [
            'New York'                     => [
                Column::TYPE_TIMESTAMPTZ,
                '2026-01-02 07:00:00-05',
                '2026-01-02 12:00:00+00',
            ],
            'a file of an earlier version' => [
                Column::TYPE_TIMESTAMP,
                '2026-01-02 07:00:00-05',
                '2026-01-02 12:00:00+00',
            ],
            'another year in UTC'          => [
                Column::TYPE_TIMESTAMPTZ,
                '2025-12-31 20:00:00-05',
                '2026-01-01 01:00:00+00',
            ],
            'minutes and a fraction'       => [
                Column::TYPE_TIMESTAMPTZ,
                '2026-07-01 17:30:00.120+05:30',
                '2026-07-01 12:00:00.12+00',
            ],
            'seconds in the offset'        => [
                Column::TYPE_TIMESTAMPTZ,
                '1880-01-02 07:03:58-04:56:02',
                '1880-01-02 12:00:00+00',
            ],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function textProvider(): array
    {
        return [
            'a day that does not exist'     => ['2026-02-30 12:00:00-05'],
            'a month that does not exist'   => ['2026-13-45 12:00:00-05'],
            'a year before 0001 in UTC'     => ['0001-01-01 00:00:00+00:53:28'],
            'a year before Christ'          => ['0044-03-15 07:03:58-04:56:02 BC'],
            'a year with five digits'       => ['12026-01-02 07:00:00-05'],
            'an offset of 16 hours'         => ['2026-01-02 00:00:00+16'],
            'an offset with the second 60'  => ['2026-01-02 00:00:00+05:30:60'],
            'infinity'                      => ['infinity'],
            'no offset'                     => ['2026-01-02 12:00:00'],
            'the time function'             => ['now()'],
            'the year 0000, 0001 in UTC'    => ['0000-12-31 23:00:00-05'],
        ];
    }

    /**
     * The text of the file is the same in each time zone, so generate makes no version for a table with
     * no change
     */
    public function testGenerateGivesTheMomentInUtc(): void
    {
        $this->createTable("TIMESTAMPTZ DEFAULT '2026-01-02 12:00:00+00'");
        $dir = $this->getOutputDir('issue-701');

        putenv('PGTZ=America/New_York');
        $this->generate($dir);
        putenv('PGTZ=Asia/Kolkata');
        $this->generate($dir);

        $this->assertStringContainsString(
            "'default' => \"2026-01-02 12:00:00+00\"",
            (string) file_get_contents($dir . '/1.0.0/' . self::TABLE . '.php')
        );
        $this->assertSame(['1.0.0'], array_map('basename', (array) glob($dir . '/*')));
    }

    #[DataProvider('otherDefaultProvider')]
    public function testMorphChangesAnotherDefault(string $type, string $default, string $live): void
    {
        $this->createTable($live);

        $this->assertCount(1, $this->morph($type, $default));
    }

    #[DataProvider('sameMomentProvider')]
    public function testMorphKeepsTheSameMoment(string $type, string $default, string $live): void
    {
        $this->createTable("TIMESTAMPTZ DEFAULT '{$live}'");

        $this->assertSame([], $this->morph($type, $default));
    }

    /**
     * The server decides about a text that is not a full moment
     */
    #[DataProvider('textProvider')]
    public function testNormalFormKeepsAnotherText(string $text): void
    {
        $column = new Column('z', ['type' => Column::TYPE_TIMESTAMPTZ, 'default' => $text]);

        $this->assertSame($text, (new PostgresqlDialect())->normalizeColumn($column)->getDefault());
    }

    private function createTable(string $column): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (id INTEGER NOT NULL, z {$column})");
    }

    private function generate(string $dir): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
                'tableName'     => self::TABLE,
            ]);
        } finally {
            ob_end_clean();
            Migrations::resetStorage();
        }
    }

    /**
     * The morph of the test table, with the columns id and z
     *
     * @return list<string> The ALTER statements that the morph sends
     */
    private function morph(string $type, string $default): array
    {
        Migration::setup(static::getMigrationsConfig());
        $logged = [];
        Migration::getAdapter()->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });

        (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column('z', ['type' => $type, 'notNull' => false, 'default' => $default]),
        ]]);

        return array_values(array_filter($logged, fn (string $sql): bool => str_starts_with($sql, 'ALTER')));
    }
}
