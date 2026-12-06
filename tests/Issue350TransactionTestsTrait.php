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

namespace Phalcon\Migrations\Tests;

use PDOException;
use Phalcon\Migrations\Exception\TransactionEndsVersion;
use Phalcon\Migrations\Exception\TransactionLeftOpen;

use function dirname;
use function file;

use const FILE_IGNORE_NEW_LINES;

/**
 * The tests of a database with a transaction for each version (PostgreSQL and SQLite): a version
 * that fails leaves no change
 *
 * @see https://github.com/phalcon/migrations/issues/350
 */
trait Issue350TransactionTestsTrait
{
    use Issue350Trait;

    public function testFailedRollbackKeepsTheVersion(): void
    {
        $this->writeTable('1.0.0', 'issue_350_a');
        $this->writeTable('1.0.1', 'issue_350_a', [], ['id', 'qty']);
        $this->writeFailingTable('1.0.1', 'down');
        $this->assertNull($this->runVersions()[1]);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertSame(['id', 'qty'], $this->columns('issue_350_a'));
        $this->assertSame(['1.0.0', '1.0.1'], $this->logged());
    }

    public function testFailedRunOfListedTablesLeavesNoChange(): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeFailingTable('1.0.0');

        [, $error] = $this->runVersions(['tableName' => 'issue_350_a,issue_350_b']);

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertNotContains('issue_350_a', $this->tables());
        $this->assertSame([], $this->logged());
    }

    public function testFailedVersionLeavesNoChange(): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeFailingTable('1.0.0');

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertNotContains('issue_350_a', $this->tables());
        $this->assertSame([], $this->logged());

        // The second run, after the correction, loads the rows one time
        $this->writeTable('1.0.0', 'issue_350_b');
        $this->assertNull($this->runVersions()[1]);
        $this->assertSame([1, 2], $this->ids('issue_350_a'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    public function testFailedVersionUndoesTheChangeOfAnExistingTable(): void
    {
        $this->writeTable('1.0.0', 'issue_350_a');
        $this->assertNull($this->runVersions()[1]);
        $this->writeTable('1.0.1', 'issue_350_a', [], ['id', 'qty']);
        $this->writeFailingTable('1.0.1');

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertSame(['id'], $this->columns('issue_350_a'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    public function testFailureInsideTheDataLoadLeavesNoOpenTransaction(): void
    {
        $this->writeLoadedTable('1.0.0', ['id'], "1\n1\n");

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertNotContains('issue_350_a', $this->tables());
        $this->assertSame(0, $this->level());
        $this->assertFalse($this->inTransaction());
    }

    public function testFileLogHasNoLineForAFailedVersion(): void
    {
        $file = $this->getOutputDir('issue-350-log') . '/migration-version';
        $this->writeLoadedTable('1.0.0');
        $this->writeFailingTable('1.0.1');

        [, $error] = $this->runVersions(['migrationsInDb' => false, 'log-path' => $file]);

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertSame(['1.0.0'], file($file, FILE_IGNORE_NEW_LINES));
        $this->assertSame([1, 2], $this->ids('issue_350_a'));
        $this->assertNotContains('issue_350_b', $this->tables());

        $this->removeDir(dirname($file));
    }

    public function testMethodWithBeginAndNoEndFailsTheVersion(): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeTable('1.0.0', 'issue_350_b', ['up' => '$this->getConnection()->begin();']);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(TransactionLeftOpen::class, $error);
        $this->assertSame(
            "A migration method of the version '1.0.0' called begin() with no commit() or rollback()."
            . ' End each transaction that a migration method starts.',
            $error->getMessage()
        );
        $this->assertSame(0, $this->level());
        $this->assertFalse($this->inTransaction());
        $this->assertNotContains('issue_350_a', $this->tables());
        $this->assertSame([], $this->logged());
    }

    public function testMethodWithCommitFailsTheVersion(): void
    {
        $this->assertMethodCannotEndTheVersion('commit');
    }

    public function testMethodWithRollbackFailsTheVersion(): void
    {
        $this->assertMethodCannotEndTheVersion('rollback');
    }

    public function testSecondVersionFailsAndTheFirstStays(): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeFailingTable('1.0.1');

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertSame([1, 2], $this->ids('issue_350_a'));
        $this->assertNotContains('issue_350_b', $this->tables());
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * A commit() or rollback() with no begin() of the method fails the version
     */
    private function assertMethodCannotEndTheVersion(string $call): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeTable('1.0.0', 'issue_350_b', ['up' => '$this->getConnection()->' . $call . '();']);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(TransactionEndsVersion::class, $error);
        $this->assertSame(
            'commit() or rollback() has no begin() before it.'
            . ' A migration method cannot end the transaction of the version.',
            $error->getMessage()
        );
        $this->assertNotContains('issue_350_a', $this->tables());
        $this->assertSame([], $this->logged());
    }
}
