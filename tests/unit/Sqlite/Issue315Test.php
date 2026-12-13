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

use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Issue315Trait;

use function dirname;
use function file;

use const FILE_IGNORE_NEW_LINES;

/**
 * @see https://github.com/phalcon/migrations/issues/315
 */
final class Issue315Test extends AbstractSqliteTestCase
{
    use Issue315Trait;

    /**
     * The list of the logged versions comes from the log file, as from the log table
     */
    public function testFileLogRollbackOverAVersionThatIsNotInTheLog(): void
    {
        $file = $this->getOutputDir('issue-315-log') . '/migration-version';
        $log  = ['migrationsInDb' => false, 'log-path' => $file];
        $this->runItemVersions($log);
        $this->writeTable('1.0.1', 'issue_315_items', ['id', 'b']);

        [, $error] = $this->runVersions(['version' => '1.0.0'] + $log);

        $this->assertNull($error);
        $this->assertSame(['id'], $this->columnNames('issue_315_items'));
        $this->assertSame(['1.0.0'], file($file, FILE_IGNORE_NEW_LINES));

        $this->removeDir(dirname($file));
    }
}
