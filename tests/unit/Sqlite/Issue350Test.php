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

use LogicException;
use PDOException;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Issue350TransactionTestsTrait;

/**
 * A version is one transaction on SQLite: a version that fails leaves no change
 *
 * @see https://github.com/phalcon/migrations/issues/350
 */
final class Issue350Test extends AbstractSqliteTestCase
{
    use Issue350TransactionTestsTrait;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->getOutputDir('issue-350');
    }

    protected function tearDown(): void
    {
        $this->closeRun();
        $this->removeDir($this->dir);

        parent::tearDown();
    }

    /**
     * In the version transaction, a failed create sends no drop: the rollback removes the table
     * (PostgreSQL refuses SQL in a transaction that has an error)
     */
    public function testFailedCreateInTheVersionTransactionLeavesTheTableToTheRollback(): void
    {
        Migration::setup(static::getMigrationsConfig());
        $connection = Migration::getAdapter()->getConnection();
        $migration  = new class extends Migration {
            public function afterCreateTable(): void
            {
                throw new LogicException('the load fails');
            }
        };

        $connection->begin();
        $connection->setTransactionFloor(1);
        try {
            $migration->morphTable('issue_350_a', ['columns' => [
                new Column('id', ['notNull' => true, 'primary' => true, 'type' => Column::TYPE_INTEGER]),
            ]]);
            $this->fail('The morph did not stop');
        } catch (LogicException $exception) {
            $this->assertSame('the load fails', $exception->getMessage());
        }

        $this->assertContains('issue_350_a', $this->tables());

        $connection->rollbackAll();

        $this->assertNotContains('issue_350_a', $this->tables());
    }

    /**
     * In a transaction, the rollback removes the new table: no drop, and no message
     */
    public function testFailedLoadOfANewTableInATransactionLeavesNoTableAndNoMessage(): void
    {
        $this->writeLoadedTable('1.0.0', ['id'], "1\n1\n", 'afterCreateTable');

        [$output, $error] = $this->runVersions();

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertNotContains('issue_350_a', $this->tables());
        $this->assertStringNotContainsString('stopped with no transaction', $output);
    }

    /**
     * The checks go off before the transaction and come back after it. Inside run(), the foreign
     * keys of SQLite are off (a new connection), so the test cannot show the toggle itself.
     */
    public function testSkipForeignChecksWithAFailureLeavesNoChange(): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeFailingTable('1.0.0');

        [, $error] = $this->runVersions(['skip-foreign-checks' => true]);

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertNotContains('issue_350_a', $this->tables());
        $this->assertSame([], $this->logged());

        $this->writeTable('1.0.0', 'issue_350_b');
        $this->assertNull($this->runVersions(['skip-foreign-checks' => true])[1]);
        $this->assertSame([1, 2], $this->ids('issue_350_a'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    public function testSkipTransactionDropsANewTableWhoseLoadFails(): void
    {
        $this->writeLoadedTable('1.0.0', ['id'], "1\n1\n", 'afterCreateTable');

        [$output, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertStringContainsString($this->stoppedMessage('1.0.0'), $output);
        $this->assertNotContains('issue_350_a', $this->tables());

        $this->writeLoadedTable('1.0.0', ['id'], "1\n2\n", 'afterCreateTable');
        $this->assertNull($this->runVersions(['skip-transaction' => true])[1]);
        $this->assertSame([1, 2], $this->ids('issue_350_a'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    public function testSkipTransactionPrintsTheMessageAndKeepsTheChange(): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeFailingTable('1.0.0');

        [$output, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertStringContainsString($this->stoppedMessage('1.0.0'), $output);
        $this->assertSame([1, 2], $this->ids('issue_350_a'));
        $this->assertSame([], $this->logged());
    }

    /**
     * With no transaction, a rollback that fails prints how to finish it, and the version stays
     * in the log
     */
    public function testSkipTransactionWithAFailedRollbackPrintsTheMessage(): void
    {
        $this->writeTable('1.0.0', 'issue_350_a');
        $this->writeTable('1.0.1', 'issue_350_a', [], ['id', 'qty']);
        $this->writeFailingTable('1.0.1', 'down');
        $this->assertNull($this->runVersions()[1]);

        [$output, $error] = $this->runVersions(['version' => '1.0.0', 'skip-transaction' => true]);

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertStringContainsString($this->stoppedRollbackMessage('1.0.1'), $output);
        $this->assertSame(['1.0.0', '1.0.1'], $this->logged());
    }
}
