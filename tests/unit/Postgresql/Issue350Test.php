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

use LogicException;
use PDOException;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Exception\TransactionEndedBySql;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Issue350TransactionTestsTrait;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_intersect;
use function implode;

/**
 * A version is one transaction on PostgreSQL: a version that fails leaves no change
 *
 * @see https://github.com/phalcon/migrations/issues/350
 */
final class Issue350Test extends AbstractPostgresqlTestCase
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
    public static function foreignChecksProvider(): array
    {
        return [
            'the checks on'       => [[]],
            'skip-foreign-checks' => [['skip-foreign-checks' => true]],
        ];
    }

    /**
     * The COMMIT itself fails (a deferred foreign key): the version leaves no change
     */
    public function testFailedCommitLeavesNoChange(): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeTable('1.0.0', 'issue_350_b', ['up' => implode("\n        ", [
            '$connection = $this->getConnection();',
            "\$connection->execute('CREATE TABLE issue_350_c (id INTEGER REFERENCES issue_350_a (id)"
                . " DEFERRABLE INITIALLY DEFERRED)');",
            "\$connection->execute('INSERT INTO issue_350_c VALUES (99)');",
        ])]);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertStringContainsString('23503', $error->getMessage());
        $this->assertSame([], array_intersect(['issue_350_a', 'issue_350_b', 'issue_350_c'], $this->tables()));
        $this->assertSame([], $this->logged());
        $this->assertSame(0, $this->level());
        $this->assertFalse($this->inTransaction());
    }

    /**
     * With no transaction, the drop of a new table whose create fails can also fail (here, a
     * table of afterCreateTable() refers to it): the caller gets the first error
     */
    public function testFailedDropOfANewTableGivesTheFirstError(): void
    {
        Migration::setup(static::getMigrationsConfig());
        $migration = new class extends Migration {
            public function afterCreateTable(): void
            {
                $this->getConnection()->execute(
                    'CREATE TABLE issue_350_b (id INTEGER REFERENCES issue_350_a (id))'
                );

                throw new LogicException('the load fails');
            }
        };

        try {
            $migration->morphTable('issue_350_a', ['columns' => [
                new Column('id', ['notNull' => true, 'primary' => true, 'type' => Column::TYPE_INTEGER]),
            ]]);
            $this->fail('The morph did not stop');
        } catch (LogicException $exception) {
            $this->assertSame('the load fails', $exception->getMessage());
        }

        $this->assertContains('issue_350_a', $this->tables());
    }

    /**
     * The rollback of a failed version can also fail (here, the connection is gone): the caller
     * gets the first error. With skip-foreign-checks, the put-back of the checks also fails.
     *
     * @param array<string, bool> $options
     */
    #[DataProvider('foreignChecksProvider')]
    public function testFailedRollbackOfAVersionGivesTheFirstError(array $options): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeTable('1.0.0', 'issue_350_b', [
            'up' => "\$this->getConnection()->execute('SELECT pg_terminate_backend(pg_backend_pid())');",
        ]);

        [, $error] = $this->runVersions($options);

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertStringContainsString('terminating connection due to administrator command', $error->getMessage());

        $this->closeRun();
        $this->assertNotContains('issue_350_a', $this->tables());
        $this->assertSame([], $this->logged());
    }

    /**
     * A method that ends its own error with a rollback() of its own begin() goes on: the
     * rollback is a savepoint
     */
    public function testMethodThatRollsBackItsOwnErrorGoesOn(): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeTable('1.0.0', 'issue_350_b', ['up' => implode("\n        ", [
            '$connection = $this->getConnection();',
            '$connection->begin();',
            'try {',
            "    \$connection->execute('INSERT INTO issue_350_missing VALUES (1)');",
            '} catch (\PDOException $exception) {',
            '    $connection->rollback();',
            '}',
            "\$connection->execute('INSERT INTO issue_350_b (id) VALUES (5)');",
        ])]);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame([5], $this->ids('issue_350_b'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The checks go off before the transaction and come back after the rollback: the error is
     * the first error, not "current transaction is aborted" (25P02)
     */
    public function testSkipForeignChecksWithAFailureGivesTheFirstError(): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeFailingTable('1.0.0');

        [, $error] = $this->runVersions(['skip-foreign-checks' => true]);

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertSame('42P01', $error->getCode());
        $this->assertNotContains('issue_350_a', $this->tables());
        $this->assertSame(
            'origin',
            Migration::getAdapter()->getConnection()->fetchValue("SELECT current_setting('session_replication_role')")
        );
    }

    /**
     * With no transaction, an index of a new table that fails drops the table: the create sends
     * CREATE TABLE, then CREATE INDEX
     */
    public function testSkipTransactionDropsANewTableWhoseIndexFails(): void
    {
        // An index name is unique in a schema of PostgreSQL
        $this->getPhalconDb()->execute('CREATE TABLE issue_350_other (id INT)');
        $this->getPhalconDb()->execute('CREATE INDEX issue_350_idx ON issue_350_other (id)');
        $this->writeTable('1.0.0', 'issue_350_a', [], ['id'], ['issue_350_idx']);

        [$output, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertInstanceOf(RuntimeException::class, $error);
        $this->assertStringContainsString($this->stoppedMessage('1.0.0'), $output);
        $this->assertNotContains('issue_350_a', $this->tables());
    }

    /**
     * The next begin() finds SQL that ended the version transaction: the changes before the
     * COMMIT stay
     */
    public function testSqlThatEndsTheVersionTransactionStopsTheNextBegin(): void
    {
        $this->writeTable('1.0.0', 'issue_350_a', ['up' => "\$this->getConnection()->execute('COMMIT');"]);
        $this->writeTable('1.0.0', 'issue_350_b', ['up' => '$this->getConnection()->begin();']);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(RuntimeException::class, $error);
        $this->assertSame((new TransactionEndedBySql())->getMessage(), $error->getMessage());
        $this->assertContains('issue_350_a', $this->tables());
        $this->assertSame([], $this->logged());
        $this->assertSame(0, $this->level());
        $this->assertFalse($this->inTransaction());
    }

    /**
     * SQL ends the version transaction, and no call of the connection comes after it: the check
     * of applyVersion() finds it
     */
    #[DataProvider('endingSqlProvider')]
    public function testSqlThatEndsTheVersionTransactionStopsTheVersion(string $sql): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeTable('1.0.0', 'issue_350_b', ['up' => "\$this->getConnection()->execute('" . $sql . "');"]);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(RuntimeException::class, $error);
        $this->assertSame(
            'SQL ended the transaction of the version, for example a COMMIT that execute() sent. Some changes of'
            . ' the version can stay, and the version is not in the log. Use begin(), commit() and rollback() of'
            . ' the adapter.',
            $error->getMessage()
        );
        $this->assertSame([], $this->logged());
        $this->assertSame(0, $this->level());
        $this->assertFalse($this->inTransaction());
    }
}
