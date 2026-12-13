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

use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Issue348Trait;

use function md5;
use function str_repeat;
use function strlen;

/**
 * @see https://github.com/phalcon/migrations/issues/348
 */
final class Issue348Test extends AbstractMysqlTestCase
{
    use Issue348Trait;

    /**
     * A name of 64 characters, the limit of MySQL, is the name that an
     * administrator sees: the database and the log table
     */
    public function testLockNameHasTheDatabaseAndTheLogTable(): void
    {
        $logTable = str_repeat('a', 64 - strlen($this->lockName('')));
        $lock     = $this->lock($logTable);
        try {
            $this->assertTrue($lock->acquire(0));
            $this->assertSame(64, strlen($this->lockName($logTable)));
            $this->assertTrue($this->lockIsUsed($this->lockName($logTable)));
        } finally {
            $lock->release();
        }
    }

    /**
     * A name over 64 characters becomes the prefix and the hash of the name
     */
    public function testLongLockNameIsAHashOfTheName(): void
    {
        $logTable = str_repeat('a', 65 - strlen($this->lockName('')));
        $lock     = $this->lock($logTable);
        try {
            $this->assertTrue($lock->acquire(0));
            $this->assertTrue($this->lockIsUsed('phalcon-migrations:' . md5($this->lockName($logTable))));
        } finally {
            $lock->release();
        }
    }

    /**
     * Two runs with another log table each do not stop each other
     */
    public function testOtherLogTableIsAnotherLock(): void
    {
        $this->assertTrue($this->lockOfOtherLogTable());
    }

    /**
     * True when a session of the server holds the MySQL lock of the name
     */
    private function lockIsUsed(string $name): bool
    {
        return Connection::fromConfig(static::getMigrationsConfig())
            ->fetchValue('SELECT IS_USED_LOCK(?)', [$name]) !== null;
    }

    /**
     * The name of the lock of the test database and the log table
     */
    private function lockName(string $logTable): string
    {
        return 'phalcon-migrations:' . static::getMigrationsConfig()->dbname . ':' . $logTable;
    }
}
