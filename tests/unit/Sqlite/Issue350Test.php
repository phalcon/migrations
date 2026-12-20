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
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Exception\TransactionEndedBySql;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Issue350TransactionTestsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhp;

use function file_put_contents;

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
     * @return array<string, array{string}>
     */
    public static function endingSqlProvider(): array
    {
        return ['COMMIT' => ['COMMIT'], 'ROLLBACK' => ['ROLLBACK']];
    }

    /**
     * @return array<string, array{array<string, bool>}>
     */
    public static function transactionProvider(): array
    {
        return [
            'the version transaction' => [[]],
            'skip-transaction'        => [['skip-transaction' => true]],
        ];
    }

    /**
     * The database ends the transaction by itself (a trigger with RAISE(ROLLBACK)): the rollback
     * of batchInsert() cannot replace the first error
     *
     * @param array<string, bool> $options
     */
    #[DataProvider('transactionProvider')]
    public function testDatabaseThatEndsTheTransactionGivesTheFirstError(array $options): void
    {
        $this->writeTable('1.0.0', 'issue_350_a', [
            'afterCreateTable' => '$this->getConnection()->execute("CREATE TRIGGER issue_350_stop BEFORE INSERT ON'
                . " issue_350_a BEGIN SELECT RAISE(ROLLBACK, 'the load stops'); END\");",
            'up'               => "\$this->batchInsert('issue_350_a', ['id']);",
        ]);
        file_put_contents($this->dir . '/1.0.0/issue_350_a.dat', "1\n2\n");

        [, $error] = $this->runVersions($options);

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertStringContainsString('the load stops', $error->getMessage());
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
        // 1.0.0 also has issue_350_b: a rollback drops a table that 1.0.1 created first (#347)
        $this->writeTable('1.0.0', 'issue_350_b');
        $this->writeTable('1.0.1', 'issue_350_a', [], ['id', 'qty']);
        $this->writeFailingTable('1.0.1', 'down');
        $this->assertNull($this->runVersions()[1]);

        [$output, $error] = $this->runVersions(['version' => '1.0.0', 'skip-transaction' => true]);

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertSame(['id'], $this->columns('issue_350_a'));
        $this->assertStringContainsString($this->stoppedRollbackMessage('1.0.1'), $output);
        $this->assertSame(['1.0.0', '1.0.1'], $this->logged());
    }

    /**
     * SQL ends the version transaction before the morph drops a column: the drop (in a savepoint
     * on SQLite) stops with TransactionEndedBySql itself, not in FailedToDropColumn, as it is not
     * an error of the database (PHP 8.2 and 8.3 keep the flag of PDO)
     */
    #[RequiresPhp('>= 8.4')]
    public function testSqlThatEndsTheVersionTransactionStopsTheDropOfAColumn(): void
    {
        Migration::setup(static::getMigrationsConfig());
        $connection = Migration::getAdapter()->getConnection();
        $migration  = new class extends Migration {
        };
        $id = new Column('id', ['notNull' => true, 'primary' => true, 'type' => Column::TYPE_INTEGER]);
        $a  = new Column('a', ['type' => Column::TYPE_INTEGER]);
        $migration->morphTable(
            'issue_350_a',
            ['columns' => [$id, $a, new Column('b', ['type' => Column::TYPE_INTEGER])]]
        );

        $connection->begin();
        $connection->setTransactionFloor(1);
        $connection->execute('COMMIT');

        $this->expectException(TransactionEndedBySql::class);

        $migration->morphTable('issue_350_a', ['columns' => [$id, $a]]);
    }

    /**
     * From PHP 8.4, PDO reads the state of SQLite: SQL that ends the version transaction stops
     * the version (PHP 8.2 and 8.3 keep the flag of PDO)
     */
    #[DataProvider('endingSqlProvider')]
    #[RequiresPhp('>= 8.4')]
    public function testSqlThatEndsTheVersionTransactionStopsTheVersion(string $sql): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeTable('1.0.0', 'issue_350_b', ['up' => "\$this->getConnection()->execute('" . $sql . "');"]);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(RuntimeException::class, $error);
        $this->assertSame((new TransactionEndedBySql())->getMessage(), $error->getMessage());
        $this->assertSame([], $this->logged());
        $this->assertSame(0, $this->level());
        $this->assertFalse($this->inTransaction());
    }
}
