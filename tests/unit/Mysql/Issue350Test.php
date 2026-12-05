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

use LogicException;
use PDOException;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Issue350Trait;

use function implode;

/**
 * MySQL DDL commits by itself, so a version has no transaction: a version that fails prints how
 * to finish it, and a new table whose create fails is dropped
 *
 * @see https://github.com/phalcon/migrations/issues/350
 */
final class Issue350Test extends AbstractMysqlTestCase
{
    use Issue350Trait;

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
     * The next run creates the table again and loads its rows one time
     */
    public function testFailedLoadOfANewTableDropsTheTable(): void
    {
        $this->writeLoadedTable('1.0.0', ['id'], "1\n1\n", 'afterCreateTable');

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertNotContains('issue_350_a', $this->tables());

        $this->writeLoadedTable('1.0.0', ['id'], "1\n2\n", 'afterCreateTable');
        $this->assertNull($this->runVersions()[1]);
        $this->assertSame([1, 2], $this->ids('issue_350_a'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * A begin() of the method with no end is not the version transaction: the table is dropped
     */
    public function testFailedLoadWithAnOpenBeginDropsTheTable(): void
    {
        $this->writeTable('1.0.0', 'issue_350_a', ['afterCreateTable' => implode("\n        ", [
            '$this->getConnection()->begin();',
            "throw new \\LogicException('the load fails');",
        ])]);

        [$output, $error] = $this->runVersions();

        $this->assertInstanceOf(LogicException::class, $error);
        $this->assertSame('the load fails', $error->getMessage());
        $this->assertStringContainsString($this->stoppedMessage('1.0.0'), $output);
        $this->assertNotContains('issue_350_a', $this->tables());
    }

    public function testFailedRollbackPrintsTheMessage(): void
    {
        $this->writeTable('1.0.0', 'issue_350_a');
        $this->writeTable('1.0.1', 'issue_350_a', [], ['id', 'qty']);
        $this->writeFailingTable('1.0.1', 'down');
        $this->assertNull($this->runVersions()[1]);

        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertStringContainsString($this->stoppedRollbackMessage('1.0.1'), $output);
        $this->assertSame(['1.0.0', '1.0.1'], $this->logged());
    }

    public function testFailedVersionPrintsTheMessage(): void
    {
        $this->writeLoadedTable('1.0.0');
        $this->writeFailingTable('1.0.0');

        [$output, $error] = $this->runVersions();

        $this->assertInstanceOf(PDOException::class, $error);
        $this->assertStringContainsString($this->stoppedMessage('1.0.0'), $output);
        $this->assertSame([1, 2], $this->ids('issue_350_a'));
        $this->assertSame([], $this->logged());
    }
}
