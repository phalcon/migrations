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

    /**
     * The snapshot is REPEATABLE READ also when the default of the server is READ COMMITTED
     */
    public function testSnapshotHidesARowAlsoWithReadCommitted(): void
    {
        $server   = $this->getPhalconDb();
        $previous = (string) $server->fetchOne('SELECT @@GLOBAL.transaction_isolation AS level')['level'];
        $server->execute('SET GLOBAL TRANSACTION ISOLATION LEVEL READ COMMITTED');

        try {
            // A new connection gets the default of the server
            $adapter = $this->snapshotAdapter();
            $this->assertSame(
                'READ-COMMITTED',
                $adapter->fetchOne('SELECT @@SESSION.transaction_isolation AS level')['level']
            );

            $this->assertSnapshotHidesARowOfAnotherConnection($adapter);
        } finally {
            $server->execute("SET GLOBAL transaction_isolation = '" . $previous . "'");
        }
    }

    public function testSnapshotHidesARowThatAnotherConnectionCommits(): void
    {
        $this->assertSnapshotHidesARowOfAnotherConnection($this->snapshotAdapter());
    }
}
