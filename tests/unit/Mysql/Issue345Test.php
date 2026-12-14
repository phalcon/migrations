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

use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Issue345Trait;

/**
 * @see https://github.com/phalcon/migrations/issues/345
 */
final class Issue345Test extends AbstractMysqlTestCase
{
    use Issue345Trait;

    public function testErrorOfTheRollbackDoesNotReplaceTheErrorOfTheCallback(): void
    {
        $this->assertRollbackErrorDoesNotReplaceTheErrorOfTheCallback();
    }

    /**
     * The snapshot is REPEATABLE READ also when the session level is READ COMMITTED
     */
    public function testSnapshotHidesARowAlsoWithReadCommitted(): void
    {
        $adapter = $this->snapshotAdapter();
        $adapter->execute('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

        $this->assertSnapshotHidesARowOfAnotherConnection($adapter);
    }

    public function testSnapshotHidesARowThatAnotherConnectionCommits(): void
    {
        $this->assertSnapshotHidesARowOfAnotherConnection($this->snapshotAdapter());
    }
}
