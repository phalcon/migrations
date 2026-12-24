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

use PDOException;
use Phalcon\Migrations\Db\Adapter\AbstractAdapter;
use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\Postgresql;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Dialect\PostgresqlDialect;
use Phalcon\Migrations\Exception\DatabaseError;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Exception\TransactionEndedBySql;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

use function array_column;
use function array_map;
use function iterator_to_array;

final class ConnectionTest extends AbstractPostgresqlTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = Connection::fromConfig(static::getMigrationsConfig());
        $this->connection->connect();
    }

    /**
     * Closes the connection: a test that fails in a transaction must not lock the schema of the
     * next test
     */
    protected function tearDown(): void
    {
        unset($this->connection);
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function endingSqlProvider(): array
    {
        return [
            'COMMIT, begin()'    => ['COMMIT', 'begin'],
            'COMMIT, commit()'   => ['COMMIT', 'commit'],
            'COMMIT, rollback()' => ['COMMIT', 'rollback'],
            'ROLLBACK, begin()'  => ['ROLLBACK', 'begin'],
        ];
    }

    public function testAdapterFactoryCreatesPostgresqlAdapter(): void
    {
        $adapter = AdapterFactory::create($this->connection);

        $this->assertInstanceOf(Postgresql::class, $adapter);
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
            PostgresqlDialect::class,
            (new ReflectionProperty(AbstractAdapter::class, 'dialect'))->getValue($adapter)
        );
        $this->assertInstanceOf(PostgresqlDialect::class, $this->connection->getDialect());
    }

    /**
     * SQL ended the transaction, and no floor is set: the next begin() starts a new transaction
     * (#350)
     */
    public function testBeginAfterSqlEndedTheTransactionStartsANewOne(): void
    {
        $this->connection->execute('CREATE TABLE conn_tx_pg (v INT)');
        $this->connection->begin();
        $this->connection->execute('COMMIT');
        $this->connection->begin();
        $this->connection->execute('INSERT INTO conn_tx_pg VALUES (1)');
        $this->connection->commit();

        $this->assertSame([1], $this->values());
        $this->assertSame(0, $this->connection->getTransactionLevel());
        $this->assertFalse($this->connection->inTransaction());
    }

    public function testBeginCommitRollback(): void
    {
        $this->connection->execute('CREATE TABLE IF NOT EXISTS conn_tx_pg (v INT)');

        $this->connection->begin();
        $this->connection->execute('INSERT INTO conn_tx_pg VALUES (42)');
        $this->connection->commit();

        $result = $this->connection->fetchOne('SELECT v FROM conn_tx_pg');
        $this->assertSame('42', (string) $result['v']);

        $this->connection->begin();
        $this->connection->execute('INSERT INTO conn_tx_pg VALUES (99)');
        $this->connection->rollback();

        $rows = $this->connection->fetchAll('SELECT v FROM conn_tx_pg');
        $this->assertCount(1, $rows);

        $this->connection->execute('DROP TABLE conn_tx_pg');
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
        $this->connection->execute(
            'CREATE TABLE IF NOT EXISTS conn_pairs_pg (k VARCHAR(10), v VARCHAR(10))'
        );
        $this->connection->execute("INSERT INTO conn_pairs_pg VALUES ('a', '1'), ('b', '2')");

        $result = $this->connection->fetchPairs('SELECT k, v FROM conn_pairs_pg');

        $this->connection->execute('DROP TABLE conn_pairs_pg');

        $this->assertSame(['a' => '1', 'b' => '2'], $result);
    }

    public function testFetchValueReturnsScalar(): void
    {
        $result = $this->connection->fetchValue('SELECT 1');

        $this->assertSame('1', (string) $result);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/474
     */
    public function testFromConfigQuotesASchemaWithAQuote(): void
    {
        $this->connection->execute('DROP SCHEMA IF EXISTS "conn""quote" CASCADE');
        $this->connection->execute('CREATE SCHEMA "conn""quote"');

        try {
            $connection = Connection::fromConfig($this->config(['schema' => 'conn"quote']));

            $this->assertSame('conn"quote', $connection->fetchValue('SELECT current_schema()'));
        } finally {
            $this->connection->execute('DROP SCHEMA IF EXISTS "conn""quote" CASCADE');
        }
    }

    /**
     * A schema with no quote in its name is quoted too: the search path keeps the case of its
     * letters
     *
     * @see https://github.com/phalcon/migrations/issues/474
     */
    public function testFromConfigQuotesASchemaWithNoQuote(): void
    {
        $this->connection->execute('DROP SCHEMA IF EXISTS "Conn_Case" CASCADE');
        $this->connection->execute('CREATE SCHEMA "Conn_Case"');

        try {
            $connection = Connection::fromConfig($this->config(['schema' => 'Conn_Case']));

            $this->assertSame('Conn_Case', $connection->fetchValue('SELECT current_schema()'));
        } finally {
            $this->connection->execute('DROP SCHEMA IF EXISTS "Conn_Case" CASCADE');
        }
    }

    public function testFromConfigUsesDefaultPort(): void
    {
        // The test server listens on the default port 5432
        $connection = Connection::fromConfig($this->config(['port' => null]));

        $this->assertSame('1', (string) $connection->fetchValue('SELECT 1'));
    }

    public function testFromConfigUsesPortOfConfig(): void
    {
        $connection = Connection::fromConfig($this->config(['port' => 1]));

        $this->expectException(PDOException::class);

        $connection->connect();
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/326
     */
    public function testFromConfigWithPgsqlAlias(): void
    {
        $connection = Connection::fromConfig($this->config(['adapter' => 'pgsql']));

        $this->assertSame('pgsql', $connection->getDriverName());
        $this->assertInstanceOf(Postgresql::class, AdapterFactory::create($connection));
    }

    public function testGetDriverName(): void
    {
        $this->assertSame('pgsql', $this->connection->getDriverName());
    }

    public function testIterateErrorGivesDatabaseError(): void
    {
        try {
            iterator_to_array($this->connection->iterate('SELECT * FROM no_such_table'));
            $this->fail('No exception for a table that does not exist');
        } catch (DatabaseError $exception) {
            $this->assertSame('42P01', $exception->getCode());
            // The error of PDO, not a DatabaseError in a DatabaseError
            $this->assertNotInstanceOf(DatabaseError::class, $exception->getPrevious());
        }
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
        $this->connection->execute('CREATE TABLE conn_tx_pg (v INT)');

        $this->connection->begin();
        $this->connection->execute('INSERT INTO conn_tx_pg VALUES (1)');
        $this->connection->begin();
        $this->connection->execute('INSERT INTO conn_tx_pg VALUES (2)');
        $this->connection->rollback();
        $this->connection->commit();

        $this->assertSame([1], $this->values());
        $this->assertSame(0, $this->connection->getTransactionLevel());
        $this->assertFalse($this->connection->inTransaction());
    }

    public function testQuoteIdentifierForPgsqlDoublesQuote(): void
    {
        $this->assertSame('"a""b"', $this->connection->quoteIdentifier('a"b'));
    }

    public function testQuoteIdentifierForPgsqlUsesDoubleQuotes(): void
    {
        $result = $this->connection->quoteIdentifier('column_name');

        $this->assertSame('"column_name"', $result);
    }

    /**
     * A rollback of a savepoint ends the error of its level: the outer level goes on (#350)
     */
    public function testRollbackOfASavepointAfterAnErrorGoesOn(): void
    {
        $this->connection->execute('CREATE TABLE conn_tx_pg (v INT)');

        $this->connection->begin();
        $this->connection->execute('INSERT INTO conn_tx_pg VALUES (1)');
        $this->connection->begin();
        try {
            $this->connection->execute('INSERT INTO conn_tx_missing VALUES (1)');
        } catch (PDOException) {
            // The error stays in the savepoint: the rollback() below ends it
        }
        $this->connection->rollback();
        $this->connection->execute('INSERT INTO conn_tx_pg VALUES (2)');
        $this->connection->commit();

        $this->assertSame([1, 2], $this->values());
    }

    public function testSetLoggerIsInvokedOnExecute(): void
    {
        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });

        $this->connection->execute('SELECT 1');

        $this->assertNotEmpty($logged);

        $this->connection->setLogger(null);
    }

    public function testSqlErrorGivesDatabaseErrorWithSqlState(): void
    {
        try {
            $this->connection->execute('SELECT * FROM no_such_table');
            $this->fail('No exception for a table that does not exist');
        } catch (DatabaseError $exception) {
            $this->assertSame('42P01', $exception->getCode());
        }
    }

    /**
     * SQL ended the version transaction (a floor is set): the next call of the connection throws,
     * and the level and the floor go to 0 (#350)
     */
    #[DataProvider('endingSqlProvider')]
    public function testSqlThatEndsTheVersionTransactionThrows(string $sql, string $method): void
    {
        $this->connection->begin();
        $this->connection->setTransactionFloor(1);
        $this->assertSame(1, $this->connection->getTransactionFloor());
        $this->assertTrue($this->connection->inTransaction());
        $this->connection->execute($sql);

        try {
            $this->connection->$method();
            $this->fail($method . '() did not throw');
        } catch (RuntimeException $exception) {
            $this->assertSame((new TransactionEndedBySql())->getMessage(), $exception->getMessage());
        }

        $this->assertSame(0, $this->connection->getTransactionLevel());
        $this->assertFalse($this->connection->inTransaction());
        $this->assertSame(0, $this->connection->getTransactionFloor());
        $this->assertFalse($this->connection->inTransaction());
    }

    /**
     * The config of the test database, with other values for the keys of the database block
     */
    private function config(array $database): Config
    {
        return Config::fromArray([
            'database' => $database + [
                'adapter'  => 'postgresql',
                'host'     => $_ENV['POSTGRES_TEST_DB_HOST'],
                'port'     => $_ENV['POSTGRES_TEST_DB_PORT'],
                'username' => $_ENV['POSTGRES_TEST_DB_USER'],
                'password' => $_ENV['POSTGRES_TEST_DB_PASSWORD'],
                'dbname'   => $_ENV['POSTGRES_TEST_DB_DATABASE'],
            ],
        ]);
    }

    /**
     * @return int[]
     */
    private function values(): array
    {
        return array_map(
            'intval',
            array_column($this->connection->fetchAll('SELECT v FROM conn_tx_pg ORDER BY v'), 'v')
        );
    }
}
