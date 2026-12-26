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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

use function array_map;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function glob;
use function ob_get_clean;
use function ob_start;
use function preg_replace;
use function putenv;
use function str_replace;
use function str_starts_with;

/**
 * A default can be a literal of another date or time type than the column. Its value is then not the value
 * of the text: the file keeps the cast.
 *
 * @see https://github.com/phalcon/migrations/issues/721
 */
final class Issue721Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_721';

    private string|false $zone = false;

    protected function setUp(): void
    {
        $this->zone = getenv('PGTZ');
        parent::setUp();
        $this->getPhalconDb()->execute("SET TIME ZONE 'UTC'");
    }

    protected function tearDown(): void
    {
        putenv($this->zone === false ? 'PGTZ' : 'PGTZ=' . $this->zone);
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string}> The type of the column, and the default as
     *                                                    PostgreSQL shows it in UTC
     */
    public static function anotherTypeProvider(): array
    {
        $moment = "'2026-01-02 23:00:00+00'::timestamp with time zone";
        $digits = "'2026-01-02 23:00:00.123456";

        return [
            'DATE, a moment'           => ['DATE', $moment],
            'DATE, a precision'        => ['DATE', "'2026-01-02 23:00:00+00'::timestamp(0) with time zone"],
            'TIME, a moment'           => ['TIME', $moment],
            'TIME, an interval'        => ['TIME', "'26:00:00'::interval"],
            'TIME, interval(0)'        => ['TIME', "'26:00:00'::interval(0)"],
            'TIMESTAMP, a day'         => ['TIMESTAMP', "'2026-01-02'::date"],
            'TIMESTAMP, a moment'      => ['TIMESTAMP', $moment],
            'TIMESTAMP, a precision'   => ['TIMESTAMP(0)', "{$digits}+00'::timestamp(3) with time zone"],
            'TIMESTAMP, less digits'   => ['TIMESTAMP', "{$digits}'::timestamp(3) without time zone"],
            'TIMESTAMPTZ, a day'       => ['TIMESTAMPTZ', "'2026-01-02'::date"],
            'TIMESTAMPTZ, a precision' => ['TIMESTAMPTZ', "'2026-01-02 23:00:00'::timestamp(0) without time zone"],
            'TIMESTAMPTZ, less digits' => ['TIMESTAMPTZ', "{$digits}+00'::timestamp(3) with time zone"],
            'TIMESTAMPTZ, no zone'     => ['TIMESTAMPTZ', "'2026-01-02 23:00:00'::timestamp without time zone"],
            'VARCHAR, a moment'        => ['VARCHAR(60)', $moment],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}> The SQL of the column, and the default in the file
     */
    public static function plainProvider(): array
    {
        return [
            'BIGINT'                 => ["BIGINT DEFAULT '5'::smallint", '5'],
            'DATE'                   => ["DATE DEFAULT '2026-01-02'", '2026-01-02'],
            'TEXT, the text of it'   => ["TEXT DEFAULT '''2026-01-02''::date'", "'2026-01-02'::date"],
            'TIME'                   => ["TIME(3) DEFAULT '12:00:00'", '12:00:00'],
            'TIMESTAMP'              => ["TIMESTAMP(0) DEFAULT '2026-01-02 12:00:00'", '2026-01-02 12:00:00'],
            'TIMESTAMPTZ'            => ["TIMESTAMPTZ(3) DEFAULT '2026-01-02 12:00:00+00'", '2026-01-02 12:00:00+00'],
            'VARCHAR, another text'  => ["VARCHAR(9) DEFAULT 'abc'::text", 'abc'],
        ];
    }

    #[DataProvider('anotherTypeProvider')]
    public function testFileKeepsTheCast(string $type, string $default): void
    {
        $dir = $this->getOutputDir('issue-721');
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (id INTEGER, c {$type} DEFAULT {$default})");
        $this->generate($dir, 'America/New_York');

        $file = (string) file_get_contents($dir . '/1.0.0/' . self::TABLE . '.php');
        $this->assertStringContainsString("'default' => \"{$default}\"", $file);
        $this->assertStringContainsString("'defaultExpression' => true", $file);

        // The live table does not change, and a second generate makes no version
        $this->assertStringNotContainsString('ALTER TABLE', $this->runFile($dir));
        $this->generate($dir, 'Asia/Kolkata');
        $this->assertSame(['1.0.0'], array_map('basename', (array) glob($dir . '/*')));

        // The new table has the same default
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE . ', phalcon_migrations');
        $this->runFile($dir);
        $this->assertSame($default, $this->getPhalconDb()->fetchOne(
            "SELECT pg_get_expr(adbin, adrelid) AS d FROM pg_attrdef WHERE adrelid = '" . self::TABLE . "'::regclass"
        )['d']);
    }

    #[DataProvider('plainProvider')]
    public function testReadKeepsAPlainDefault(string $column, string $default): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (c {$column})");

        $read = $this->describeColumns(self::TABLE)[0];

        $this->assertSame($default, (string) $read->getDefault());
        $this->assertFalse($read->isDefaultExpression());
    }

    /**
     * An enum can have a name that starts as the name of a date or time type
     */
    #[TestWith(['time_kind'])]
    #[TestWith(['date_kind'])]
    #[TestWith(['date'])]
    public function testReadKeepsTheDefaultOfAnEnum(string $type): void
    {
        $this->getPhalconDb()->execute('CREATE SCHEMA issue_721_types');
        try {
            $this->getPhalconDb()->execute("CREATE TYPE issue_721_types.{$type} AS ENUM ('late', 'soon')");
            $this->getPhalconDb()->execute('SET search_path TO "' . static::$defaultSchema . '", issue_721_types');
            $this->getPhalconDb()->execute(
                'CREATE TABLE ' . self::TABLE . " (c issue_721_types.{$type} DEFAULT 'soon')"
            );

            $read = $this->describeColumns(self::TABLE)[0];

            $this->assertSame('soon', $read->getDefault());
            $this->assertFalse($read->isDefaultExpression());
        } finally {
            $this->getPhalconDb()->execute('DROP SCHEMA issue_721_types CASCADE');
        }
    }

    /**
     * The default of a TEXT column can be a text with the form of a literal with a cast: it is another text
     */
    public function testRunChangesATextWithTheFormOfACast(): void
    {
        $dir = $this->getOutputDir('issue-721');
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (c TEXT DEFAULT '2026-01-02')");
        $this->generate($dir, 'UTC');
        $this->getPhalconDb()->execute(
            'ALTER TABLE ' . self::TABLE . " ALTER COLUMN c SET DEFAULT '''2026-01-02''::date'"
        );

        $this->assertStringContainsString("SET DEFAULT '2026-01-02'", $this->runFile($dir));
    }

    /**
     * generate of an earlier version wrote only the text of the literal: a moment in UTC for a TIMESTAMP or
     * TIMESTAMPTZ column, and in the time zone of its session for another column
     */
    #[DataProvider('anotherTypeProvider')]
    public function testRunOfAnOlderFileKeepsTheDefault(string $type, string $default): void
    {
        $dir = $this->getOutputDir('issue-721');
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (id INTEGER, c {$type} DEFAULT {$default})");
        $this->generate($dir, 'America/New_York');
        $file = $dir . '/1.0.0/' . self::TABLE . '.php';
        $text = explode("'", $default)[1];
        if (!str_starts_with($type, 'TIMESTAMP')) {
            $text = str_replace('23:00:00+00', '18:00:00-05', $text);
        }

        file_put_contents($file, preg_replace(
            "/'default' => \"[^\"]*\",\s+'defaultExpression' => true,/",
            "'default' => \"{$text}\",",
            (string) file_get_contents($file),
            count: $count
        ));
        $this->assertSame(1, $count);

        foreach (['America/New_York', 'Asia/Kolkata'] as $zone) {
            putenv('PGTZ=' . $zone);
            $this->assertStringNotContainsString('ALTER TABLE', $this->runFile($dir), $zone);
            $this->getPhalconDb()->execute('DROP TABLE phalcon_migrations');
        }

        // generate then makes one new version, with the cast
        $this->generate($dir, 'America/New_York');
        $this->generate($dir, 'America/New_York');
        $versions = (array) glob($dir . '/*/' . self::TABLE . '.php');
        $this->assertCount(2, $versions);
        $this->assertStringContainsString("'defaultExpression' => true", (string) file_get_contents($versions[1]));
    }

    #[DataProvider('anotherTypeProvider')]
    public function testRunSetsAnotherDefault(string $type, string $default): void
    {
        $dir = $this->getOutputDir('issue-721');
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (id INTEGER, c {$type} DEFAULT {$default})");
        $this->generate($dir, 'UTC');
        $this->getPhalconDb()->execute(
            'ALTER TABLE ' . self::TABLE . " ALTER COLUMN c SET DEFAULT '2026-01-03 01:02:03'"
        );

        $this->assertStringContainsString("SET DEFAULT {$default}", $this->runFile($dir));
    }

    private function generate(string $dir, string $zone): void
    {
        putenv('PGTZ=' . $zone);
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
                'tableName'     => self::TABLE,
            ]);
        } finally {
            ob_get_clean();
            Migrations::resetStorage();
        }
    }

    /**
     * @return string The output of the run, with the SQL
     */
    private function runFile(string $dir): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $dir,
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
            Migrations::resetStorage();
        }

        return $output;
    }
}
