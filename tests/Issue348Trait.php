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

use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\RunLock;

use function str_repeat;

/**
 * The tests of the run lock: two runs on one database do not apply versions
 * at the same time
 *
 * @see https://github.com/phalcon/migrations/issues/348
 */
trait Issue348Trait
{
    use VersionFilesTrait;

    public function testLongLockNameLocks(): void
    {
        $first  = $this->lock(str_repeat('a', 70));
        $second = $this->lock(str_repeat('a', 70));
        try {
            $this->assertTrue($first->acquire(0));
            $this->assertFalse($second->acquire(0));
        } finally {
            $first->release();
            $second->release();
        }
    }

    public function testReleaseWithNoLockDoesNothing(): void
    {
        $first  = $this->lock();
        $second = $this->lock();
        try {
            $first->release();

            $this->assertTrue($second->acquire(0));
        } finally {
            $second->release();
        }
    }

    public function testSecondLockOnTheDatabaseIsRefused(): void
    {
        $first  = $this->lock();
        $second = $this->lock();
        try {
            $this->assertTrue($first->acquire(0));
            $this->assertFalse($second->acquire(0));

            $first->release();

            $this->assertTrue($second->acquire(0));
        } finally {
            $first->release();
            $second->release();
        }
    }

    /**
     * A lock on a new connection of the test database, as a second process
     * takes it
     */
    private function lock(string $logTable = 'phalcon_migrations'): RunLock
    {
        $config = static::getMigrationsConfig();

        return new RunLock(Connection::fromConfig($config), $config, $logTable);
    }

    /**
     * Two locks with another log table each: true when the second lock is
     * given
     */
    private function lockOfOtherLogTable(): bool
    {
        $first  = $this->lock();
        $second = $this->lock('issue_348_other_log');
        try {
            $this->assertTrue($first->acquire(0));

            return $second->acquire(0);
        } finally {
            $first->release();
            $second->release();
        }
    }
}
