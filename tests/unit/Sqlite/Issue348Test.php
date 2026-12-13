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

use Phalcon\Migrations\Db\RunLock;
use Phalcon\Migrations\Exception\CannotWriteFile;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Issue348Trait;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;

use function chmod;
use function function_exists;
use function glob;
use function is_file;
use function posix_geteuid;
use function symlink;
use function touch;
use function unlink;

/**
 * @see https://github.com/phalcon/migrations/issues/348
 */
final class Issue348Test extends AbstractSqliteTestCase
{
    use Issue348Trait;

    /**
     * The URI names of a database in memory
     */
    public static function uriMemoryProvider(): array
    {
        return [
            'the memory name' => ['file::memory:?cache=shared'],
            'the memory mode' => ['file:issue_348_memory?mode=memory&cache=shared'],
        ];
    }

    /**
     * No folder, no database: no lock, and the connection gives its own error
     */
    public function testFolderThatDoesNotExistTakesNoLock(): void
    {
        $folder = $this->getOutputDir('issue-348-no-folder');
        $lock   = $this->lockOfFile($folder . '/missing/db.sqlite');
        try {
            $this->assertTrue($lock->acquire(0));
            $this->assertDirectoryDoesNotExist($folder . '/missing');
        } finally {
            $lock->release();
            $this->removeDir($folder);
        }
    }

    /**
     * A symbolic link to the database has the lock file of the database
     */
    public function testLinkToTheDatabaseHasTheLockOfTheDatabase(): void
    {
        $folder = $this->getOutputDir('issue-348-link');
        touch($folder . '/db.sqlite');
        symlink($folder . '/db.sqlite', $folder . '/link.sqlite');
        $first  = $this->lockOfFile($folder . '/db.sqlite');
        $second = $this->lockOfFile($folder . '/link.sqlite');
        try {
            $this->assertTrue($first->acquire(0));
            $this->assertFalse($second->acquire(0));
        } finally {
            $first->release();
            $second->release();
            unlink($folder . '/link.sqlite');
            $this->removeDir($folder);
        }
    }

    public function testLockFileInAFolderWithNoWriteAccessStops(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('The root user can write to a read-only folder');
        }

        $folder = $this->getOutputDir('issue-348-read-only');
        $lock   = $this->lockOfFile($folder . '/db.sqlite');
        chmod($folder, 0555);
        try {
            $this->expectException(CannotWriteFile::class);
            $this->expectExceptionMessage(
                "Unable to write '" . $folder . "/db.sqlite.phalcon_migrations.lock' file. Permission denied"
            );

            $lock->acquire(0);
        } finally {
            chmod($folder, 0755);
            $this->removeDir($folder);
        }
    }

    /**
     * The lock file stays after the run: an empty file next to the database,
     * with the name of the log table
     */
    public function testLockFileIsNextToTheDatabase(): void
    {
        $file = static::getMigrationsConfig()->dbname . '.phalcon_migrations.lock';
        $lock = $this->lock();
        try {
            $this->assertTrue($lock->acquire(0));
            $this->assertFileExists($file);
        } finally {
            $lock->release();
        }

        $this->assertFileExists($file);
    }

    /**
     * A lock file of another user can have no write access: the lock needs
     * only read access
     */
    public function testLockFileWithNoWriteAccessLocks(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('The root user can write to a read-only file');
        }

        $folder = $this->getOutputDir('issue-348-read-only-file');
        touch($folder . '/db.sqlite.phalcon_migrations.lock');
        chmod($folder . '/db.sqlite.phalcon_migrations.lock', 0444);
        $first  = $this->lockOfFile($folder . '/db.sqlite');
        $second = $this->lockOfFile($folder . '/db.sqlite');
        try {
            $this->assertTrue($first->acquire(0));
            $this->assertFalse($second->acquire(0));
        } finally {
            $first->release();
            $second->release();
            $this->removeDir($folder);
        }
    }

    /**
     * The test removes a lock file that an older test run left in the working
     * folder
     */
    public function testMemoryDatabaseTakesNoLock(): void
    {
        $file = ':memory:.phalcon_migrations.lock';
        if (is_file($file)) {
            unlink($file);
        }

        $first  = $this->lockOfFile(':memory:');
        $second = $this->lockOfFile(':memory:');
        try {
            $this->assertTrue($first->acquire(0));
            $this->assertTrue($second->acquire(0));
            $this->assertFileDoesNotExist($file);
        } finally {
            $first->release();
            $second->release();
        }
    }

    #[DataProvider('uriMemoryProvider')]
    public function testUriNameInMemoryTakesNoLock(string $dbname): void
    {
        $first  = $this->lockOfFile($dbname);
        $second = $this->lockOfFile($dbname);
        try {
            $this->assertTrue($first->acquire(0));
            $this->assertTrue($second->acquire(0));
            $this->assertSame([], glob('file*.lock'));
        } finally {
            $first->release();
            $second->release();
        }
    }

    /**
     * A URI name (file:) has the lock file of the file of the URI
     */
    public function testUriNameLocksTheFileOfTheUri(): void
    {
        $folder = $this->getOutputDir('issue-348-uri');
        $first  = $this->lockOfFile('file:' . $folder . '/db.sqlite?mode=rwc');
        $second = $this->lockOfFile('file://localhost' . $folder . '/db.sqlite');
        try {
            $this->assertTrue($first->acquire(0));
            $this->assertFalse($second->acquire(0));
            $this->assertFileExists($folder . '/db.sqlite.phalcon_migrations.lock');
        } finally {
            $first->release();
            $second->release();
            $this->removeDir($folder);
        }
    }

    /**
     * The lock of the log table phalcon_migrations on a SQLite database
     */
    private function lockOfFile(string $dbname): RunLock
    {
        return $this->lock(
            'phalcon_migrations',
            Config::fromArray(['database' => ['adapter' => 'sqlite', 'dbname' => $dbname]])
        );
    }
}
