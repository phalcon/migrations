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

use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\RunLock;
use Phalcon\Migrations\Exception\CannotWriteFile;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Issue348Trait;
use Phalcon\Migrations\Utils\Config;

use function chmod;
use function function_exists;
use function posix_geteuid;

/**
 * @see https://github.com/phalcon/migrations/issues/348
 */
final class Issue348Test extends AbstractSqliteTestCase
{
    use Issue348Trait;

    public function testLockFileInAFolderWithNoWriteAccessStops(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('The root user can write to a read-only folder');
        }

        $folder = $this->getOutputDir('issue-348-read-only');
        $config = Config::fromArray(['database' => ['adapter' => 'sqlite', 'dbname' => $folder . '/db.sqlite']]);
        $lock   = new RunLock(Connection::fromConfig($config), $config, 'phalcon_migrations');
        chmod($folder, 0555);
        try {
            $this->expectException(CannotWriteFile::class);
            $this->expectExceptionMessage("Unable to write '" . $folder . "/db.sqlite.lock' file. Permission denied");

            $lock->acquire(0);
        } finally {
            chmod($folder, 0755);
            $this->removeDir($folder);
        }
    }

    /**
     * The lock file stays after the run: an empty file next to the database
     */
    public function testLockFileIsNextToTheDatabase(): void
    {
        $file = static::getMigrationsConfig()->dbname . '.lock';
        $lock = $this->lock();
        try {
            $this->assertTrue($lock->acquire(0));
            $this->assertFileExists($file);
        } finally {
            $lock->release();
        }

        $this->assertFileExists($file);
    }

    public function testMemoryDatabaseTakesNoLock(): void
    {
        $config = Config::fromArray(['database' => ['adapter' => 'sqlite', 'dbname' => ':memory:']]);
        $first  = new RunLock(Connection::fromConfig($config), $config, 'phalcon_migrations');
        $second = new RunLock(Connection::fromConfig($config), $config, 'phalcon_migrations');
        try {
            $this->assertTrue($first->acquire(0));
            $this->assertTrue($second->acquire(0));
            $this->assertFileDoesNotExist(':memory:.lock');
        } finally {
            $first->release();
            $second->release();
        }
    }

    /**
     * One lock file for the database file, for all the log tables
     */
    public function testOtherLogTableHasTheSameLockFile(): void
    {
        $this->assertFalse($this->lockOfOtherLogTable());
    }
}
