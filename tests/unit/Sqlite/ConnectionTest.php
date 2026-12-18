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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use PDOException;
use Phalcon\Migrations\Db\Adapter\AbstractAdapter;
use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\Sqlite;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Dialect\SqliteDialect;
use Phalcon\Migrations\Exception\DatabaseError;
use Phalcon\Migrations\Exception\TransactionEndsVersion;
use Phalcon\Migrations\Observer\Profiler;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use ReflectionProperty;

use function array_column;
use function array_map;
use function iterator_to_array;
use function ob_get_clean;
use function ob_start;

use const PHP_EOL;

/**
 * The connection: the savepoints and the floor (#350), the errors (#420) and the line of the
 * profiler (#503)
 */
final class ConnectionTest extends AbstractTestCase
{
    private Connection $connection;
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir        = $this->getOutputDir('sqlite-connection');
        $this->connection = Connection::fromConfig(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => $this->dir . '/db.sqlite'],
        ]));
        $this->connection->execute('CREATE TABLE conn_tx (v INTEGER)');
    }

    protected function tearDown(): void
    {
        unset($this->connection);
        $this->removeDir($this->dir);
        parent::tearDown();
    }

    public function testAdapterFactoryCreatesSqliteAdapter(): void
    {
        $adapter = AdapterFactory::create($this->connection);

        $this->assertInstanceOf(Sqlite::class, $adapter);
    }

    /**
     * The error of the connection comes when the adapter is made, not at the first query
     */
    public function testAdapterFactoryOfAFailedConnectionGivesDatabaseError(): void
    {
        $connection = Connection::fromConfig(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => $this->dir . '/missing/db.sqlite'],
        ]));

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
            SqliteDialect::class,
            (new ReflectionProperty(AbstractAdapter::class, 'dialect'))->getValue($adapter)
        );
        $this->assertInstanceOf(SqliteDialect::class, $this->connection->getDialect());
    }

    /**
     * The catch of the example of migration-methods.mdx
     */
    public function testCatchOfPdoExceptionGetsTheDatabaseError(): void
    {
        try {
            $this->connection->execute('SELECT * FROM no_such_table');
            $this->fail('No exception for a table that does not exist');
        } catch (PDOException $exception) {
            $this->assertInstanceOf(DatabaseError::class, $exception);
        }
    }

    public function testCommitOfASavepointReleasesIt(): void
    {
        $this->connection->begin();
        $this->connection->begin();
        $this->connection->commit();

        try {
            $this->connection->execute('RELEASE SAVEPOINT savepoint_2');
            $this->fail('The savepoint exists after its commit');
        } catch (DatabaseError $exception) {
            $this->assertStringContainsString('no such savepoint: savepoint_2', $exception->getMessage());
        } finally {
            $this->connection->rollbackAll();
        }
    }

    public function testCommitOrRollbackAtTheFloorThrows(): void
    {
        $this->connection->begin();
        $this->connection->setTransactionFloor(1);

        foreach (['commit', 'rollback'] as $method) {
            try {
                $this->connection->$method();
                $this->fail($method . '() did not throw');
            } catch (TransactionEndsVersion $exception) {
                $this->assertSame(
                    (new TransactionEndsVersion())->getMessage(),
                    $exception->getMessage()
                );
            }
        }

        $this->assertSame(1, $this->connection->getTransactionLevel());

        $this->connection->rollbackAll();

        $this->assertSame(0, $this->connection->getTransactionLevel());
        $this->assertFalse($this->connection->inTransaction());
    }

    public function testCommitWithNoTransactionThrowsAsBefore(): void
    {
        $this->expectException(PDOException::class);

        $this->connection->commit();
    }

    /**
     * The connect fails in the first query: the line of that query ends before the error text
     *
     * @see https://github.com/phalcon/migrations/issues/503
     */
    public function testFailedConnectEndsItsProfilerLine(): void
    {
        $connection = Connection::fromConfig(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => $this->dir . '/missing/db.sqlite'],
        ]));
        $connection->setProfiler(new Profiler());

        $failed = false;
        ob_start();
        try {
            $connection->execute('SELECT 1');
        } catch (DatabaseError) {
            $failed = true;
        }
        $output = (string) ob_get_clean();

        $this->assertTrue($failed);
        $this->assertMatchesRegularExpression('/^' . $this->profilerLine('SELECT 1') . '\z/', $output);
    }

    public function testFailedConnectionGivesDatabaseError(): void
    {
        $connection = Connection::fromConfig(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => $this->dir . '/missing/db.sqlite'],
        ]));

        $this->expectException(DatabaseError::class);

        $connection->connect();
    }

    /**
     * The line of a failed query ends, so the next query starts a new line
     *
     * @see https://github.com/phalcon/migrations/issues/503
     */
    public function testFailedQueryEndsItsProfilerLine(): void
    {
        $this->connection->setProfiler(new Profiler());

        $failed = false;
        ob_start();
        try {
            $this->connection->execute('SELECT * FROM no_such_table');
        } catch (DatabaseError) {
            // A caller that goes on, as the put-back of the keys (#318)
            $failed = true;
        }
        $this->connection->execute('SELECT 2');
        $output = (string) ob_get_clean();

        $this->assertTrue($failed);
        $this->assertMatchesRegularExpression(
            '/^' . $this->profilerLine('SELECT \* FROM no_such_table') . $this->profilerLine('SELECT 2') . '\z/',
            $output
        );
    }

    public function testFetchErrorGivesDatabaseError(): void
    {
        $this->expectException(DatabaseError::class);

        $this->connection->fetchAll('SELECT * FROM no_such_table');
    }

    public function testIterateErrorGivesDatabaseError(): void
    {
        try {
            iterator_to_array($this->connection->iterate('SELECT * FROM no_such_table'));
            $this->fail('No exception for a table that does not exist');
        } catch (DatabaseError $exception) {
            // The error of PDO, not a DatabaseError in a DatabaseError
            $this->assertNotInstanceOf(DatabaseError::class, $exception->getPrevious());
        }
    }

    /**
     * The error of the second row comes from fetch(), not from the query
     */
    public function testIterateErrorOfARowGivesDatabaseError(): void
    {
        $rows = [];
        try {
            $sql = 'SELECT abs(x) AS v FROM (SELECT 1 AS x UNION ALL SELECT -9223372036854775807 - 1)';
            foreach ($this->connection->iterate($sql) as $row) {
                $rows[] = $row;
            }

            $this->fail('No exception for the integer overflow of the second row');
        } catch (DatabaseError $exception) {
            $this->assertStringContainsString('integer overflow', $exception->getMessage());
            $this->assertCount(1, $rows);
        }
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/503
     */
    public function testIterateOfAFailedQueryEndsItsProfilerLine(): void
    {
        $this->connection->setProfiler(new Profiler());

        $failed = false;
        ob_start();
        try {
            iterator_to_array($this->connection->iterate('SELECT * FROM no_such_table'));
        } catch (DatabaseError) {
            $failed = true;
        }
        $output = (string) ob_get_clean();

        $this->assertTrue($failed);
        $this->assertMatchesRegularExpression(
            '/^' . $this->profilerLine('SELECT \* FROM no_such_table') . '\z/',
            $output
        );
    }

    public function testNestedCommitKeepsBothLevels(): void
    {
        $this->connection->begin();
        $this->connection->execute('INSERT INTO conn_tx VALUES (1)');
        $this->connection->begin();
        $this->connection->execute('INSERT INTO conn_tx VALUES (2)');
        $this->connection->commit();
        $this->connection->commit();

        $this->assertSame([1, 2], $this->values());
        $this->assertSame(0, $this->connection->getTransactionLevel());
        $this->assertFalse($this->connection->inTransaction());
    }

    public function testNestedRollbackKeepsTheOuterWork(): void
    {
        $this->connection->begin();
        $this->connection->execute('INSERT INTO conn_tx VALUES (1)');
        $this->connection->begin();
        $this->connection->execute('INSERT INTO conn_tx VALUES (2)');
        $this->connection->rollback();
        $this->connection->commit();

        $this->assertSame([1], $this->values());
        $this->assertSame(0, $this->connection->getTransactionLevel());
        $this->assertFalse($this->connection->inTransaction());
    }

    public function testRollbackAllEndsEachLevel(): void
    {
        $this->connection->begin();
        $this->connection->begin();
        $this->connection->begin();
        $this->connection->execute('INSERT INTO conn_tx VALUES (1)');
        $this->connection->rollbackAll();

        $this->assertSame(0, $this->connection->getTransactionLevel());
        $this->assertFalse($this->connection->inTransaction());
        $this->assertSame([], $this->values());

        // PDO has no open transaction: a new one starts and ends
        $this->connection->begin();
        $this->connection->commit();
        $this->assertSame(0, $this->connection->getTransactionLevel());
        $this->assertFalse($this->connection->inTransaction());
    }

    public function testRollbackOfASavepointReleasesIt(): void
    {
        $this->connection->begin();
        $this->connection->begin();
        $this->connection->rollback();

        try {
            $this->connection->execute('RELEASE SAVEPOINT savepoint_2');
            $this->fail('The savepoint exists after its rollback');
        } catch (DatabaseError $exception) {
            $this->assertStringContainsString('no such savepoint: savepoint_2', $exception->getMessage());
        } finally {
            $this->connection->rollbackAll();
        }
    }

    public function testSqlErrorGivesDatabaseError(): void
    {
        try {
            $this->connection->execute('SELECT * FROM no_such_table');
            $this->fail('No exception for a table that does not exist');
        } catch (DatabaseError $exception) {
            $this->assertInstanceOf(PDOException::class, $exception->getPrevious());
            $this->assertNotInstanceOf(DatabaseError::class, $exception->getPrevious());
        }
    }

    /**
     * The pattern of one line of the profiler: the start, the SQL, the end and a new line
     */
    private function profilerLine(string $sql): string
    {
        return '[0-9.]+: ' . $sql . '  => [0-9.]+ \([0-9.E-]+\)' . PHP_EOL;
    }

    /**
     * @return int[]
     */
    private function values(): array
    {
        return array_map(
            'intval',
            array_column($this->connection->fetchAll('SELECT v FROM conn_tx ORDER BY v'), 'v')
        );
    }
}
