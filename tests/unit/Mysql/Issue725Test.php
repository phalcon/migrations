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

use Phalcon\Migrations\Db\Adapter\Mysql;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Exception\DatabaseError;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionProperty;

use function array_filter;
use function array_values;
use function str_starts_with;

/**
 * MariaDB shows the literal default of a TIMESTAMP column in the time zone of the session: the file has the
 * moment in UTC. The test server is MySQL, which shows the text in each time zone. So the MariaDB adapter of
 * the tests takes this text as UTC, and shows it in the time zone of the session.
 *
 * @see https://github.com/phalcon/migrations/issues/725
 */
final class Issue725Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_725';

    /**
     * @var list<string>
     */
    private array $logged = [];

    protected function tearDown(): void
    {
        Migration::setup(static::getMigrationsConfig());
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}> The time zone of the session, the live
     *                                                               default in UTC and the default of the file
     */
    public static function sameMomentProvider(): array
    {
        // New York has the time 01:30 two times on this day: at 05:30 and at 06:30 in UTC
        return [
            'an old file, 01:30, first'   => ['America/New_York', '2026-11-01 05:30:00', '2026-11-01 01:30:00'],
            'an old file, 01:30, second'  => ['America/New_York', '2026-11-01 06:30:00', '2026-11-01 01:30:00'],
            'an old file, summer time'    => ['America/New_York', '2026-07-02 12:00:00', '2026-07-02 08:00:00'],
            'UTC in the file'             => ['-05:00', '2026-01-02 12:00:00', '2026-01-02 12:00:00+00:00'],
            'an old file, New York'       => ['-05:00', '2026-01-02 12:00:00', '2026-01-02 07:00:00'],
            'an old file, Kolkata'        => ['+05:30', '2026-01-02 12:00:00', '2026-01-02 17:30:00'],
            'an old file, UTC'            => ['+00:00', '2026-01-02 12:00:00', '2026-01-02 12:00:00'],
            'an old file, only the day'   => ['-05:00', '2026-01-02 05:00:00', '2026-01-02'],
        ];
    }

    /**
     * Two times of the session are compared as they are
     */
    public function testMorphAsksNoServerForTheSameForm(): void
    {
        $this->createTable("TIMESTAMP NULL DEFAULT '2026-01-02 07:00:00'");

        $this->assertCount(1, $this->morph($this->adapter('-05:00'), '2026-01-02 12:00:00'));
        $this->assertSame([], $this->logged('SELECT CONVERT_TZ'));
    }

    /**
     * The default of a text column is a text, also when it has the form of a moment
     */
    public function testMorphComparesTheTextOfATextColumn(): void
    {
        $this->createTable("VARCHAR(40) NULL DEFAULT '2026-01-02 07:00:00'");
        $column = new Column('c', [
            'type'    => Column::TYPE_VARCHAR,
            'size'    => 40,
            'notNull' => false,
            'default' => '2026-01-02 12:00:00+00:00',
        ]);

        $this->assertCount(1, $this->morphColumn($this->adapter('-05:00'), $column));
        $this->assertSame('2026-01-02 12:00:00+00:00', $this->liveDefault());
    }

    #[DataProvider('sameMomentProvider')]
    public function testMorphKeepsTheSameMoment(string $zone, string $live, string $file): void
    {
        $this->createTable("TIMESTAMP NULL DEFAULT '{$live}'");

        $this->assertSame([], $this->morph($this->mariadbAdapter($zone), $file));
    }

    /**
     * MySQL shows the time of the session that made the default, so a file of MariaDB is compared as this time
     */
    #[TestWith(['2026-01-02 07:00:00', 0])]
    #[TestWith(['2026-01-02 12:00:00', 1])]
    public function testMorphOfAMariadbFileOnMysql(string $live, int $changes): void
    {
        $this->createTable("TIMESTAMP NULL DEFAULT '{$live}'");

        $sql = $this->morph($this->adapter('-05:00'), '2026-01-02 12:00:00+00:00');

        $this->assertCount($changes, $sql);
        $this->assertSame('2026-01-02 07:00:00', $this->liveDefault());
    }

    #[TestWith(['CURRENT_TIMESTAMP'])]
    #[TestWith([null])]
    public function testMorphSetsAMoment(?string $live): void
    {
        $this->createTable('TIMESTAMP NULL DEFAULT ' . ($live ?? 'NULL'));

        $this->assertCount(1, $this->morph($this->mariadbAdapter('-05:00'), '2026-01-02 12:00:00+00:00'));
        $this->assertSame('2026-01-02 07:00:00', $this->liveDefault());
    }

    #[TestWith(['2026-01-02 12:00:00'])]
    #[TestWith(['2026-01-02 07:00:00+00:00'])]
    #[TestWith(['CURRENT_TIMESTAMP'])]
    #[TestWith([null])]
    public function testMorphSetsAnotherDefault(?string $file): void
    {
        $this->createTable("TIMESTAMP NULL DEFAULT '2026-01-02 12:00:00'");

        $this->assertCount(1, $this->morph($this->mariadbAdapter('-05:00'), $file));
    }

    #[TestWith(['-05:00'])]
    #[TestWith(['+05:30'])]
    public function testReadGivesTheMomentInUtc(string $zone): void
    {
        $this->createTable(
            "TIMESTAMP NULL DEFAULT '2026-01-02 12:00:00', p TIMESTAMP(3) NULL DEFAULT '2026-01-02 12:00:00.500',"
            . " d DATETIME NULL DEFAULT '2026-01-02 12:00:00', n TIMESTAMP NULL, f TIMESTAMP DEFAULT CURRENT_TIMESTAMP"
        );
        $adapter = $this->mariadbAdapter($zone);

        $defaults = [];
        foreach ($adapter->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE) as $name => $column) {
            $defaults[$name] = $column->getDefault();
            $this->assertFalse($column->isDefaultExpression());
        }

        $this->assertSame([
            'c' => '2026-01-02 12:00:00+00:00',
            'p' => '2026-01-02 12:00:00.500+00:00',
            'd' => '2026-01-02 12:00:00',
            'n' => null,
            'f' => 'CURRENT_TIMESTAMP',
        ], $defaults);
        $this->assertSame($zone, $adapter->fetchOne('SELECT @@session.time_zone AS value')['value']);
    }

    /**
     * MySQL does not show the moment, and a zero date is the same in each time zone: the read needs no UTC
     */
    #[TestWith([false, '2026-01-02 12:00:00'])]
    #[TestWith([true, '0000-00-00 00:00:00'])]
    public function testReadKeepsTheText(bool $isMariadb, string $default): void
    {
        $this->getPhalconDb()->execute("SET SESSION sql_mode = ''");
        $this->createTable("TIMESTAMP NOT NULL DEFAULT '{$default}'");
        $adapter = $isMariadb ? $this->mariadbAdapter('-05:00') : $this->adapter('-05:00');
        $adapter->execute("SET SESSION sql_mode = ''");
        $this->logged = [];

        $column = $adapter->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE)['c'];

        $this->assertSame($default, $column->getDefault());
        $this->assertSame([], $this->logged('SET time_zone'));
    }

    /**
     * MariaDB refuses an offset in a default, and MySQL has it from 8.0.19: the SQL has the time of the session
     */
    #[TestWith([null, '2026-01-02 12:00:00+00:00', '2026-01-02 07:00:00'])]
    #[TestWith([3, '2026-01-02 12:00:00.500+00:00', '2026-01-02 07:00:00.500'])]
    #[TestWith([null, '2026-01-02 12:00:00', '2026-01-02 12:00:00'])]
    public function testSqlHasTheTimeOfTheSession(?int $size, string $file, string $expected): void
    {
        $adapter = $this->adapter('-05:00');
        $column  = $this->column($file, $size);
        $schema  = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $adapter->createTable(self::TABLE, $schema, ['columns' => [$column]]);
        $this->assertSame($expected, $this->liveDefault());

        $this->getPhalconDb()->execute('ALTER TABLE ' . self::TABLE . ' CHANGE c d INT');
        $adapter->addColumn(self::TABLE, $schema, $column);
        $this->assertSame($expected, $this->liveDefault());

        $this->getPhalconDb()->execute('ALTER TABLE ' . self::TABLE . ' ALTER c DROP DEFAULT');
        $adapter->modifyColumn(self::TABLE, $schema, $column, $column);
        $this->assertSame($expected, $this->liveDefault());

        foreach ([...$this->logged('CREATE TABLE'), ...$this->logged('ALTER TABLE')] as $sql) {
            $this->assertStringContainsString("DEFAULT '{$expected}'", $sql);
        }
    }

    /**
     * New York has the time 01:30 two times on this day. The server takes the first one for the text, so the SQL
     * has the offset for the second one: MySQL knows it, and MariaDB stops.
     */
    #[TestWith(['2026-11-01 05:30:00+00:00', '2026-11-01 01:30:00'])]
    #[TestWith(['2026-11-01 06:30:00+00:00', '2026-11-01 06:30:00+00:00'])]
    #[TestWith(['2026-07-02 12:00:00+00:00', '2026-07-02 08:00:00'])]
    public function testSqlInTheHourThatComesTwoTimes(string $file, string $expected): void
    {
        $this->adapter('America/New_York')->createTable(
            self::TABLE,
            $_ENV['MYSQL_TEST_DB_DATABASE'],
            ['columns' => [$this->column($file)]]
        );

        $this->assertStringContainsString("DEFAULT '{$expected}'", $this->logged('CREATE TABLE')[0]);
    }

    public function testSqlOfADayThatDoesNotExistStops(): void
    {
        $this->expectException(DatabaseError::class);
        $this->expectExceptionMessage("Invalid default value for 'c'");

        $this->adapter('-05:00')->createTable(
            self::TABLE,
            $_ENV['MYSQL_TEST_DB_DATABASE'],
            ['columns' => [$this->column('2026-02-30 12:00:00+00:00')]]
        );
    }

    private function adapter(string $zone): Mysql
    {
        return $this->inZone(new Mysql(Connection::fromConfig(static::getMigrationsConfig())), $zone);
    }

    private function column(?string $default, ?int $size = null): Column
    {
        return new Column('c', [
            'type'    => Column::TYPE_TIMESTAMP,
            'size'    => $size,
            'notNull' => false,
            'default' => $default,
        ]);
    }

    private function createTable(string $column): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (c {$column})");
    }

    private function inZone(Mysql $adapter, string $zone): Mysql
    {
        $adapter->execute("SET time_zone = '{$zone}'");
        $adapter->getConnection()->setLogger(function (string $sql): void {
            $this->logged[] = $sql;
        });

        return $adapter;
    }

    private function liveDefault(): string
    {
        return (string) $this->getPhalconDb()->fetchOne(
            'SELECT column_default AS value FROM information_schema.columns WHERE table_schema = DATABASE()'
            . " AND table_name = '" . self::TABLE . "' AND column_name = 'c'"
        )['value'];
    }

    /**
     * @return list<string> The logged statements that start with the text
     */
    private function logged(string $start): array
    {
        return array_values(array_filter(
            $this->logged,
            static fn (string $sql): bool => str_starts_with($sql, $start)
        ));
    }

    private function mariadbAdapter(string $zone): Mysql
    {
        $adapter = new class (Connection::fromConfig(static::getMigrationsConfig())) extends Mysql {
            protected const DEFAULT_SQL = "IF(c.column_default REGEXP '^[0-9]', CONCAT('''', COALESCE(LEFT("
                . "IF(c.data_type = 'timestamp', CONVERT_TZ(c.column_default, '+00:00', @@session.time_zone), NULL),"
                . " CHAR_LENGTH(c.column_default)), c.column_default), ''''), c.column_default)";

            public function isMariadb(): bool
            {
                return true;
            }
        };

        return $this->inZone($adapter, $zone);
    }

    /**
     * @return list<string> The changes of the table
     */
    private function morph(Mysql $adapter, ?string $default): array
    {
        return $this->morphColumn($adapter, $this->column($default));
    }

    /**
     * @return list<string> The changes of the table
     */
    private function morphColumn(Mysql $adapter, Column $column): array
    {
        $config = static::getMigrationsConfig();
        Migration::setup($config);
        (new ReflectionProperty(Migration::class, 'database'))->setValue(null, new Database($adapter, $config));

        (new MigrationFake())->morphTable(self::TABLE, ['columns' => [$column]]);

        return $this->logged('ALTER TABLE');
    }
}
