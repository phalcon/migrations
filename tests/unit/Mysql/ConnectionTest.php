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

use InvalidArgumentException;
use PDO;
use PDOException;
use Phalcon\Migrations\Db\Adapter\AbstractAdapter;
use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\Mysql;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Dialect\MysqlDialect;
use Phalcon\Migrations\Exception\DatabaseError;
use Phalcon\Migrations\Exception\UnsupportedDatabaseAdapter;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

use function array_column;
use function array_map;
use function assert;
use function class_exists;
use function constant;
use function iterator_to_array;

final class ConnectionTest extends AbstractMysqlTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = Connection::fromConfig(static::getMigrationsConfig());
        $this->connection->connect();
    }

    /**
     * Closes the connection: a test that fails in a transaction must not lock the tables of the
     * next test
     */
    protected function tearDown(): void
    {
        unset($this->connection);
        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function implicitEndProvider(): array
    {
        return [
            'a DDL'  => ['CREATE TABLE `conn_tx_ddl` (`v` INT)'],
            'COMMIT' => ['COMMIT'],
        ];
    }

    public function testAdapterFactoryCreatesMysqlAdapter(): void
    {
        $adapter = AdapterFactory::create($this->connection);

        $this->assertInstanceOf(Mysql::class, $adapter);
    }

    /**
     * The error of the connection comes when the adapter is made, not at the first query
     */
    public function testAdapterFactoryOfAFailedConnectionGivesDatabaseError(): void
    {
        $connection = Connection::fromConfig($this->config(['dbname' => 'no_such_database']));

        $this->expectException(DatabaseError::class);

        AdapterFactory::create($connection);
    }

    /**
     * The adapter and its connection have a dialect of the same database. No public method of the
     * adapter gives its dialect.
     */
    public function testAdapterHasTheDialectOfItsConnection(): void
    {
        $adapter = AdapterFactory::create($this->connection);

        $this->assertInstanceOf(
            MysqlDialect::class,
            (new ReflectionProperty(AbstractAdapter::class, 'dialect'))->getValue($adapter)
        );
        $this->assertInstanceOf(MysqlDialect::class, $this->connection->getDialect());
    }

    /**
     * A DDL or a COMMIT ends the transaction on the server: the next begin() starts a new
     * transaction, not a savepoint (#350)
     */
    #[DataProvider('implicitEndProvider')]
    public function testBeginAfterSqlEndedTheTransactionStartsANewOne(string $sql): void
    {
        $this->connection->execute('CREATE TABLE `conn_tx_end` (`v` INT) ENGINE=InnoDB');
        $this->connection->begin();
        $this->connection->execute($sql);
        $this->connection->begin();
        $this->connection->execute('INSERT INTO `conn_tx_end` VALUES (1)');
        $this->connection->commit();

        $values = array_map(
            'intval',
            array_column($this->connection->fetchAll('SELECT `v` FROM `conn_tx_end` ORDER BY `v`'), 'v')
        );

        $this->assertSame([1], $values);
        $this->assertSame(0, $this->connection->getTransactionLevel());
        $this->assertFalse($this->connection->inTransaction());
    }

    public function testBeginCommitRollback(): void
    {
        $this->connection->execute('CREATE TABLE IF NOT EXISTS `conn_tx_test` (`v` INT)');

        $this->connection->begin();
        $this->connection->execute("INSERT INTO `conn_tx_test` VALUES (42)");
        $this->connection->commit();

        $result = $this->connection->fetchOne('SELECT `v` FROM `conn_tx_test`');
        $this->assertSame('42', (string) $result['v']);

        $this->connection->begin();
        $this->connection->execute("INSERT INTO `conn_tx_test` VALUES (99)");
        $this->connection->rollback();

        $rows = $this->connection->fetchAll('SELECT `v` FROM `conn_tx_test`');
        $this->assertCount(1, $rows);

        $this->connection->execute('DROP TABLE `conn_tx_test`');
    }

    public function testConnectIsIdempotent(): void
    {
        $this->connection->connect();
        $this->connection->connect();

        $this->assertTrue($this->connection->isConnected());
    }

    public function testFailedConnectionGivesDatabaseError(): void
    {
        $connection = Connection::fromConfig($this->config(['dbname' => 'no_such_database']));

        try {
            $connection->connect();
            $this->fail('No exception for a database that does not exist');
        } catch (DatabaseError $exception) {
            $this->assertHasTheErrorOfPdo($exception);
        }
    }

    public function testFetchErrorGivesDatabaseError(): void
    {
        try {
            $this->connection->fetchAll('SELECT * FROM no_such_table');
            $this->fail('No exception for a table that does not exist');
        } catch (DatabaseError $exception) {
            $this->assertHasTheErrorOfPdo($exception);
        }
    }

    public function testFetchPairsReturnsKeyValueArray(): void
    {
        $this->connection->execute('CREATE TABLE IF NOT EXISTS `conn_pairs_test` (`k` VARCHAR(10), `v` VARCHAR(10))');
        $this->connection->execute("INSERT INTO `conn_pairs_test` VALUES ('a', '1'), ('b', '2')");

        $result = $this->connection->fetchPairs('SELECT `k`, `v` FROM `conn_pairs_test`');

        $this->connection->execute('DROP TABLE `conn_pairs_test`');

        $this->assertSame(['a' => '1', 'b' => '2'], $result);
    }

    public function testFetchValueReturnsScalar(): void
    {
        $result = $this->connection->fetchValue('SELECT 1');

        $this->assertSame('1', (string) $result);
    }

    public function testFromConfigAcceptsAdapterNameInUpperCase(): void
    {
        $connection = Connection::fromConfig($this->config(['adapter' => 'MySQL']));

        $this->assertSame('mysql', $connection->getDriverName());
    }

    public function testFromConfigThrowsOnUnsupportedAdapter(): void
    {
        $this->expectException(UnsupportedDatabaseAdapter::class);

        Connection::fromConfig(Config::fromArray([
            'database' => ['adapter' => 'oracle', 'host' => 'localhost', 'dbname' => 'test'],
        ]));
    }

    public function testFromConfigUsesDefaultPort(): void
    {
        // The test server listens on the default port 3306
        $connection = Connection::fromConfig($this->config(['port' => null]));

        $this->assertSame('1', (string) $connection->fetchValue('SELECT 1'));
    }

    public function testFromConfigUsesPortOfConfig(): void
    {
        $connection = Connection::fromConfig($this->config(['port' => 1]));

        $this->expectException(PDOException::class);

        $connection->connect();
    }

    public function testGetDriverName(): void
    {
        $this->assertSame('mysql', $this->connection->getDriverName());
    }

    public function testIsConnectedReturnsFalseBeforeConnect(): void
    {
        $connection = Connection::fromConfig(static::getMigrationsConfig());

        $this->assertFalse($connection->isConnected());
    }

    public function testIsConnectedReturnsTrueAfterConnect(): void
    {
        $this->assertTrue($this->connection->isConnected());
    }

    /**
     * The query of iterate() is not buffered on MySQL: after an error, the connection runs the
     * next query
     */
    public function testIterateErrorKeepsTheConnectionUsable(): void
    {
        try {
            iterator_to_array($this->connection->iterate('SELECT * FROM no_such_table'));
            $this->fail('No exception for a table that does not exist');
        } catch (DatabaseError $exception) {
            $this->assertStringContainsString('no_such_table', $exception->getMessage());
            $this->assertHasTheErrorOfPdo($exception);
        }

        $this->assertSame('1', (string) $this->connection->fetchValue('SELECT 1'));
    }

    /**
     * After an error of the query, iterate() puts back the buffered attribute of MySQL
     */
    public function testIterateErrorPutsBackTheBufferedAttribute(): void
    {
        $this->assertTrue($this->bufferedAttribute());
        try {
            iterator_to_array($this->connection->iterate('SELECT * FROM no_such_table'));
            $this->fail('No exception for a table that does not exist');
        } catch (DatabaseError $exception) {
            $this->assertStringContainsString('no_such_table', $exception->getMessage());
        }

        $this->assertTrue($this->bufferedAttribute());
    }

    /**
     * On MySQL, the query of iterate() is not buffered: the connection runs no
     * other query until the end of the rows, and runs queries again after it
     *
     * @see https://github.com/phalcon/migrations/issues/329
     */
    public function testIterateIsUnbufferedOnMysql(): void
    {
        foreach ($this->connection->iterate('SELECT 1 AS n UNION SELECT 2') as $row) {
            try {
                $this->connection->fetchValue('SELECT 3');
                $this->fail('The query of iterate() is buffered');
            } catch (PDOException $exception) {
                $this->assertStringContainsString('unbuffered', $exception->getMessage());
            }

            break;
        }

        $this->assertSame('3', (string) $this->connection->fetchValue('SELECT 3'));
    }

    /**
     * A loop that stops before the last row ends the generator: the buffered attribute comes back
     */
    public function testIterateStoppedEarlyPutsBackTheBufferedAttribute(): void
    {
        foreach ($this->connection->iterate('SELECT 1 AS n UNION SELECT 2') as $row) {
            // The test reads the correct attribute: it is off in the loop
            $this->assertFalse($this->bufferedAttribute());
            break;
        }

        $this->assertTrue($this->bufferedAttribute());
    }

    public function testIterateYieldsRows(): void
    {
        $rows = [];
        foreach ($this->connection->iterate('SELECT 1 AS n UNION SELECT 2') as $row) {
            $rows[] = $row;
        }

        $this->assertCount(2, $rows);
    }

    /**
     * An inner rollback is a savepoint: the work of the outer level stays (#350)
     */
    public function testNestedRollbackKeepsTheOuterWork(): void
    {
        $this->connection->execute('DROP TABLE IF EXISTS `conn_tx_nested`');
        $this->connection->execute('CREATE TABLE `conn_tx_nested` (`v` INT) ENGINE=InnoDB');

        $this->connection->begin();
        $this->connection->execute('INSERT INTO `conn_tx_nested` VALUES (1)');
        $this->connection->begin();
        $this->connection->execute('INSERT INTO `conn_tx_nested` VALUES (2)');
        $this->connection->rollback();
        $this->connection->commit();

        $values = array_map(
            'intval',
            array_column($this->connection->fetchAll('SELECT `v` FROM `conn_tx_nested` ORDER BY `v`'), 'v')
        );
        $this->connection->execute('DROP TABLE `conn_tx_nested`');

        $this->assertSame([1], $values);
        $this->assertSame(0, $this->connection->getTransactionLevel());
        $this->assertFalse($this->connection->inTransaction());
    }

    /**
     * Each level has its own savepoint: on MySQL, a savepoint with the name of an older one
     * replaces it. The rollback of each inner level keeps the work of the first level (#350)
     */
    public function testNestedRollbackOfEachLevelKeepsTheFirstLevel(): void
    {
        $this->connection->execute('DROP TABLE IF EXISTS `conn_tx_levels`');
        $this->connection->execute('CREATE TABLE `conn_tx_levels` (`v` INT) ENGINE=InnoDB');

        $this->connection->begin();
        $this->connection->execute('INSERT INTO `conn_tx_levels` VALUES (1)');
        $this->connection->begin();
        $this->connection->execute('INSERT INTO `conn_tx_levels` VALUES (2)');
        $this->connection->begin();
        $this->connection->execute('INSERT INTO `conn_tx_levels` VALUES (3)');
        $this->connection->rollback();
        $this->connection->rollback();
        $this->connection->commit();

        $values = array_map(
            'intval',
            array_column($this->connection->fetchAll('SELECT `v` FROM `conn_tx_levels` ORDER BY `v`'), 'v')
        );
        $this->connection->execute('DROP TABLE `conn_tx_levels`');

        $this->assertSame([1], $values);
        $this->assertSame(0, $this->connection->getTransactionLevel());
    }

    /**
     * The quote of a name is a rule of the dialect: it needs no connection
     *
     * @see https://github.com/phalcon/migrations/issues/343
     */
    public function testQuoteIdentifierDoesNotConnect(): void
    {
        $connection = Connection::fromConfig(static::getMigrationsConfig());

        $this->assertSame('`a``b`', $connection->quoteIdentifier('a`b'));
        $this->assertFalse($connection->isConnected());
    }

    public function testQuoteIdentifierForMysqlDoublesBacktick(): void
    {
        $this->assertSame('`a``b`', $this->connection->quoteIdentifier('a`b'));
    }

    public function testQuoteIdentifierForMysqlUseBackticks(): void
    {
        $result = $this->connection->quoteIdentifier('column_name');

        $this->assertSame('`column_name`', $result);
    }

    public function testQuoteWrapsString(): void
    {
        $result = $this->connection->quote('hello');

        $this->assertStringContainsString('hello', $result);
    }

    public function testSetLoggerIsInvokedOnEachQuery(): void
    {
        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });

        $this->connection->fetchAll('SELECT 1 AS a, 2 AS b');
        $this->connection->fetchColumn('SELECT 1 AS a, 3 AS b');
        $this->connection->fetchOne('SELECT 1 AS a, 4 AS b');
        $this->connection->fetchPairs('SELECT 1 AS a, 5 AS b');
        $this->connection->fetchValue('SELECT 1 AS a, 6 AS b');
        iterator_to_array($this->connection->iterate('SELECT 1 AS a, 7 AS b'));
        $this->connection->setLogger(null);

        $this->assertSame(
            [
                'SELECT 1 AS a, 2 AS b',
                'SELECT 1 AS a, 3 AS b',
                'SELECT 1 AS a, 4 AS b',
                'SELECT 1 AS a, 5 AS b',
                'SELECT 1 AS a, 6 AS b',
                'SELECT 1 AS a, 7 AS b',
            ],
            $logged
        );
    }

    public function testSetLoggerIsInvokedOnExecute(): void
    {
        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });

        $this->connection->execute('SELECT 1');

        $this->assertNotEmpty($logged);
        $this->assertStringContainsString('SELECT 1', $logged[0]);

        $this->connection->setLogger(null);
    }

    public function testSqlErrorGivesDatabaseError(): void
    {
        try {
            $this->connection->execute('SELECT * FROM no_such_table');
            $this->fail('No exception for a table that does not exist');
        } catch (DatabaseError $exception) {
            $this->assertSame('42S02', $exception->getCode());
            $this->assertInstanceOf(PDOException::class, $exception->getPrevious());
            $this->assertNotInstanceOf(DatabaseError::class, $exception->getPrevious());
        }
    }

    /**
     * The buffered attribute of the PDO of the connection: no public method shows it
     */
    private function bufferedAttribute(): bool
    {
        $pdo = (new ReflectionProperty(Connection::class, 'pdo'))->getValue($this->connection);
        assert($pdo instanceof PDO);
        $prefix = class_exists('Pdo\\Mysql') ? 'Pdo\\Mysql::ATTR_' : 'PDO::MYSQL_ATTR_';

        return (bool) $pdo->getAttribute((int) constant($prefix . 'USE_BUFFERED_QUERY'));
    }

    /**
     * The config of the test database, with other values for the keys of the database block
     */
    private function config(array $database): Config
    {
        return Config::fromArray([
            'database' => $database + [
                'adapter'  => 'mysql',
                'host'     => $_ENV['MYSQL_TEST_DB_HOST'],
                'port'     => $_ENV['MYSQL_TEST_DB_PORT'],
                'username' => $_ENV['MYSQL_TEST_DB_USER'],
                'password' => $_ENV['MYSQL_TEST_DB_PASSWORD'],
                'dbname'   => $_ENV['MYSQL_TEST_DB_DATABASE'],
            ],
        ]);
    }
}
