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
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;

use function array_column;
use function array_map;

/**
 * The savepoints and the floor of the connection (#350)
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

    public function testCommitOrRollbackAtTheFloorThrows(): void
    {
        $this->connection->begin();
        $this->connection->setTransactionFloor(1);

        foreach (['commit', 'rollback'] as $method) {
            try {
                $this->connection->$method();
                $this->fail($method . '() did not throw');
            } catch (RuntimeException $exception) {
                $this->assertSame(
                    RuntimeException::transactionEndsVersion()->getMessage(),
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
