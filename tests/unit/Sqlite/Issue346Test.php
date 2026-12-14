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

use Phalcon\Migrations\Exception\MissedVersionSharesTables;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Issue346Trait;

use function mkdir;

/**
 * @see https://github.com/phalcon/migrations/issues/346
 */
final class Issue346Test extends AbstractSqliteTestCase
{
    use Issue346Trait;

    /**
     * The missed version is in a second migrations folder: the plan sees the versions of all the
     * folders
     */
    public function testMissedVersionOfASecondFolderThatSharesATableStops(): void
    {
        $folders = ['migrationsDir' => [$this->dir . '/a', $this->dir . '/b']];
        $this->writeTable('a/1.0.0', 'issue_346_t', ['id']);
        $this->writeTable('a/1.1.0', 'issue_346_t', ['id', 'x']);
        mkdir($this->dir . '/b', 0755, true);

        [, $error] = $this->runVersions($folders);
        $this->assertNull($error);

        $this->writeTable('b/1.0.5', 'issue_346_t', ['id']);

        [, $error] = $this->runVersions($folders);

        $this->assertInstanceOf(MissedVersionSharesTables::class, $error);
        $this->assertSame($this->sharedTableMessage(), $error->getMessage());
        $this->assertSame(['id', 'x'], $this->columnNames('issue_346_t'));
    }

    /**
     * A run with a table prefix: the plan takes the tables of each version from the prefix
     */
    public function testMissedVersionWithAPrefixThatSharesATableStops(): void
    {
        $prefix = ['tableName' => 'issue_346_*'];
        $this->runTwoVersions($prefix);
        $this->writeTable('1.0.5', 'issue_346_t', ['id']);

        [, $error] = $this->runVersions($prefix);

        $this->assertInstanceOf(MissedVersionSharesTables::class, $error);
        $this->assertSame($this->sharedTableMessage(), $error->getMessage());
    }
}
