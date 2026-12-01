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

namespace Phalcon\Migrations\Tests\Unit\Version;

use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Version\ItemCollection;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

use function chmod;
use function define;
use function file_get_contents;
use function file_put_contents;
use function function_exists;
use function posix_geteuid;
use function restore_error_handler;
use function set_error_handler;

use const E_WARNING;

/**
 * The option "log-path" sets the path of the file log, so that each database
 * can have its own log.
 *
 * @see https://github.com/phalcon/migrations/issues/5
 */
final class Issue5Test extends AbstractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
    }

    protected function tearDown(): void
    {
        Migrations::resetStorage();
        $this->removeDir($this->getOutputPath('issue-5-log'));
        parent::tearDown();
    }

    public function testFileLogCreatesFolderOfLogPath(): void
    {
        $directory = $this->getOutputDir('issue-5-folder');
        $logPath   = $directory . '/logs/migrations.log';

        Migrations::addCurrentVersion(
            ['directory' => $directory, 'log-path' => $logPath, 'migrationsInDb' => false],
            '1.0.1'
        );

        $this->assertSame('1.0.1', file_get_contents($logPath));
    }

    /**
     * A constant stays to the end of the process: this test has its own process
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testFileLogInBasePathWhenNoDirectory(): void
    {
        $directory = $this->getOutputDir('issue-5-log/base-path');
        define('BASE_PATH', $directory);

        Migrations::addCurrentVersion(['migrationsInDb' => false], '1.0.1');

        $this->assertSame('1.0.1', file_get_contents($directory . '/.phalcon/migration-version'));
    }

    /**
     * A constant stays to the end of the process: this test has its own process
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testFileLogInParentOfAppPathWhenNoDirectory(): void
    {
        $directory = $this->getOutputDir('issue-5-log/app-path');
        define('APP_PATH', $directory . '/app');

        Migrations::addCurrentVersion(['migrationsInDb' => false], '1.0.1');

        $this->assertSame('1.0.1', file_get_contents($directory . '/.phalcon/migration-version'));
    }

    public function testFileLogStopsForFileInPlaceOfLogFolder(): void
    {
        $directory = $this->getOutputDir('issue-5-log/file');
        file_put_contents($directory . '/logs', 'notes');

        // mkdir() gives a PHP warning before the exception
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            $error = $this->errorOf(fn () => Migrations::addCurrentVersion(
                ['log-path' => $directory . '/logs/migration-version', 'migrationsInDb' => false],
                '1.0.1'
            ));
        } finally {
            restore_error_handler();
        }

        $this->assertSame('Directory "' . $directory . '/logs" was not created', $error);
        $this->assertSame('notes', file_get_contents($directory . '/logs'));
    }

    /**
     * A file .phalcon is a file of the user: the file log does not delete it,
     * and stops with an error (decision D6.5)
     *
     * @see https://github.com/phalcon/migrations/issues/336
     */
    public function testFileLogStopsForPhalconFile(): void
    {
        $directory = $this->getOutputDir('issue-5-log/phalcon-file');
        file_put_contents($directory . '/.phalcon', 'notes');

        $error = $this->errorOf(fn () => Migrations::addCurrentVersion(
            ['directory' => $directory, 'migrationsInDb' => false],
            '1.0.1'
        ));

        $this->assertSame(
            "The file log needs the folder '" . $directory . "/.phalcon', but it is a file."
            . ' Move the file, or set the option log-path',
            $error
        );
        $this->assertSame('notes', file_get_contents($directory . '/.phalcon'));
    }

    public function testFileLogStopsForReadOnlyLogFolder(): void
    {
        $this->skipForRoot();
        $directory = $this->getOutputDir('issue-5-log/read-only');
        chmod($directory, 0555);
        try {
            $error = $this->errorOf(fn () => Migrations::addCurrentVersion(
                ['log-path' => $directory . '/migration-version', 'migrationsInDb' => false],
                '1.0.1'
            ));
        } finally {
            chmod($directory, 0755);
        }

        $this->assertSame("Unable to write '" . $directory . "/migration-version' file. Permission denied", $error);
        $this->assertFileDoesNotExist($directory . '/migration-version');
    }

    public function testFileLogStopsForReadOnlyParentOfLogFolder(): void
    {
        $this->skipForRoot();
        $directory = $this->getOutputDir('issue-5-log/read-only-parent');
        chmod($directory, 0555);
        try {
            $error = $this->errorOf(fn () => Migrations::addCurrentVersion(
                ['log-path' => $directory . '/logs/migration-version', 'migrationsInDb' => false],
                '1.0.1'
            ));
        } finally {
            chmod($directory, 0755);
        }

        $this->assertSame("Unable to write '" . $directory . "/logs' directory. Permission denied", $error);
        $this->assertDirectoryDoesNotExist($directory . '/logs');
    }

    public function testFileLogUsesLogPath(): void
    {
        $directory = $this->getOutputDir('issue-5-path');
        $logPath   = $directory . '/db1-migrations.log';

        Migrations::addCurrentVersion(
            ['directory' => $directory, 'log-path' => $logPath, 'migrationsInDb' => false],
            '1.0.1'
        );

        $this->assertSame('1.0.1', file_get_contents($logPath));
        $this->assertDirectoryDoesNotExist($directory . '/.phalcon');
    }

    public function testTwoDatabasesHaveSeparateFileLogs(): void
    {
        $directory = $this->getOutputDir('issue-5-two-logs');
        $first     = ['directory' => $directory, 'log-path' => $directory . '/first.log', 'migrationsInDb' => false];
        $second    = ['directory' => $directory, 'log-path' => $directory . '/second.log', 'migrationsInDb' => false];

        Migrations::addCurrentVersion($first, '1.0.1');
        Migrations::resetStorage();
        Migrations::addCurrentVersion($second, '1.0.2');
        Migrations::resetStorage();

        $this->assertSame('1.0.1', Migrations::getCurrentVersion($first)->getVersion());
        Migrations::resetStorage();
        $this->assertSame('1.0.2', Migrations::getCurrentVersion($second)->getVersion());
    }

    /**
     * The message of the RuntimeException of the call, or null
     */
    private function errorOf(callable $run): ?string
    {
        try {
            $run();
        } catch (RuntimeException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * The root user can write to a read-only folder
     */
    private function skipForRoot(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('The root user can write to a read-only folder');
        }
    }
}
