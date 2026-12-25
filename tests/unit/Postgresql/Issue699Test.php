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

use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;

use function file_get_contents;
use function file_put_contents;
use function getenv;
use function ob_end_clean;
use function ob_start;
use function putenv;

/**
 * The files of generate had the dates in the DateStyle of the session, so a run in another session read
 * other dates, with no error. Now each connection has the style ISO.
 *
 * @see https://github.com/phalcon/migrations/issues/699
 */
final class Issue699Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_699';

    /**
     * The values of the environment before the test
     *
     * @var array<string, string|false>
     */
    private array $environment = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->environment = ['PGDATESTYLE' => getenv('PGDATESTYLE'), 'PGTZ' => getenv('PGTZ')];
    }

    protected function tearDown(): void
    {
        foreach ($this->environment as $name => $value) {
            putenv($value === false ? $name : $name . '=' . $value);
        }

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string}> The DateStyle of generate, and the version (a
     *                                                    migration class loads one time in a process)
     */
    public static function styleProvider(): array
    {
        return [
            'German'        => ['German', '1.0.1'],
            'Postgres, DMY' => ['Postgres, DMY', '1.0.2'],
            'SQL, DMY'      => ['SQL, DMY', '1.0.3'],
            'SQL, MDY'      => ['SQL, MDY', '1.0.4'],
        ];
    }

    /**
     * The order of the day and the month stays: a data file of an earlier version has the dates in
     * this order
     */
    public function testConnectionKeepsTheOrderOfTheDate(): void
    {
        putenv('PGDATESTYLE=SQL, DMY');

        $connection = Connection::fromConfig(static::getMigrationsConfig());

        $this->assertSame('ISO, DMY', $connection->fetchValue('SHOW DateStyle'));
    }

    public function testConnectionWithNoSchemaSetsTheStyle(): void
    {
        putenv('PGDATESTYLE=SQL, DMY');
        $config = static::getMigrationsConfig();

        $connection = Connection::fromConfig(Config::fromArray([
            'database' => [
                'adapter'  => $config->adapter,
                'host'     => $config->host,
                'port'     => $config->port,
                'username' => $config->username,
                'password' => $config->password,
                'dbname'   => $config->dbname,
            ],
        ]));

        $this->assertSame('ISO, DMY', $connection->fetchValue('SHOW DateStyle'));
    }

    /**
     * IST, the short name of the time zone of generate, is also the name of another time zone
     */
    #[DataProvider('styleProvider')]
    public function testGenerateAndRunKeepTheDates(string $style, string $version): void
    {
        $this->createTable();
        $dir = $this->getOutputDir('issue-699');

        putenv('PGDATESTYLE=' . $style);
        putenv('PGTZ=Asia/Kolkata');
        $this->generate($dir, $version);
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);
        putenv('PGDATESTYLE=ISO, MDY');
        putenv('PGTZ=UTC');
        $this->runFiles($dir);
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (2)');

        $this->assertStringContainsString(
            '1,"2026-02-01 12:00:00",2026-03-04,"2026-01-02 17:30:00+05:30"',
            (string) file_get_contents($dir . '/' . $version . '/' . self::TABLE . '.dat')
        );
        $this->assertSame(
            [
                ['id' => 1, 't' => '2026-02-01 12:00:00', 'd' => '2026-03-04', 'z' => '2026-01-02 12:00:00'],
                ['id' => 2, 't' => '2026-06-05 12:00:00', 'd' => '2026-08-07', 'z' => '2026-10-09 12:00:00'],
            ],
            $this->rows()
        );
    }

    /**
     * The data file of an earlier version, from a server with SQL, DMY
     */
    public function testRunLoadsAFileOfAnEarlierVersion(): void
    {
        $this->createTable();
        $dir = $this->getOutputDir('issue-699');
        $this->generate($dir, '1.0.5');
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);
        file_put_contents(
            $dir . '/1.0.5/' . self::TABLE . '.dat',
            '1,"01/02/2026 12:00:00",04/03/2026,"02/01/2026 12:00:00 UTC"' . "\n"
        );

        putenv('PGDATESTYLE=SQL, DMY');
        $this->runFiles($dir);

        $this->assertSame(
            [['id' => 1, 't' => '2026-02-01 12:00:00', 'd' => '2026-03-04', 'z' => '2026-01-02 12:00:00']],
            $this->rows()
        );
    }

    private function createTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY,'
            . " t TIMESTAMP DEFAULT '2026-06-05 12:00:00', d DATE DEFAULT '2026-08-07',"
            . " z TIMESTAMPTZ DEFAULT '2026-10-09 12:00:00+00')"
        );
        $db->execute(
            'INSERT INTO ' . self::TABLE
            . " VALUES (1, '2026-02-01 12:00:00', '2026-03-04', '2026-01-02 12:00:00+00')"
        );
    }

    private function generate(string $dir, string $version): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
                'tableName'     => self::TABLE,
                'version'       => $version,
                'exportData'    => 'always',
            ]);
        } finally {
            ob_end_clean();
            Migrations::resetStorage();
        }
    }

    /**
     * @return list<array<string, int|string>> The dates as text, the TIMESTAMPTZ in UTC
     */
    private function rows(): array
    {
        return $this->getPhalconDb()->fetchAll(
            "SELECT id, to_char(t, 'YYYY-MM-DD HH24:MI:SS') AS t, to_char(d, 'YYYY-MM-DD') AS d,"
            . " to_char(z AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS') AS z FROM " . self::TABLE . ' ORDER BY id'
        );
    }

    private function runFiles(string $dir): void
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $dir,
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
