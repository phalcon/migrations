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
}
