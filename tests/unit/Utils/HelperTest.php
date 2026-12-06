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

namespace Phalcon\Migrations\Tests\Unit\Utils;

use Phalcon\Migrations\Exception\MigrationsDirectoryNotDefined;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Tests\Fakes\Utils\FakeStdinWrapper;
use Phalcon\Migrations\Tests\Fakes\Utils\FakeStdoutFilter;
use Phalcon\Migrations\Utils\Helper;
use Phalcon\Migrations\Version\IncrementalItem;

use function fileperms;
use function in_array;
use function is_dir;
use function mkdir;
use function restore_error_handler;
use function rtrim;
use function set_error_handler;
use function stream_filter_append;
use function stream_filter_register;
use function stream_filter_remove;
use function stream_get_filters;
use function stream_wrapper_register;
use function stream_wrapper_restore;
use function stream_wrapper_unregister;
use function umask;

use const DIRECTORY_SEPARATOR;
use const E_WARNING;
use const PHP_EOL;
use const STDOUT;
use const STREAM_FILTER_WRITE;

final class HelperTest extends AbstractTestCase
{
    private Helper $helper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->helper = new Helper();
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->getOutputPath('helper-choice'));
        $this->removeDir($this->getOutputPath('helper-path-missing'));

        parent::tearDown();
    }

    public function testGetMigrationsDirAbortsOnUnknownChoice(): void
    {
        $baseDir = $this->getOutputDir('helper-choice');
        $dirs    = [$baseDir . DIRECTORY_SEPARATOR . 'a', $baseDir . DIRECTORY_SEPARATOR . 'b'];

        $this->expectOutputString("ABORTING!\n");

        $this->assertFalse($this->askMigrationsDir($dirs, "2\n"));
    }

    public function testGetMigrationsDirAsksWhichDirectory(): void
    {
        $baseDir = $this->getOutputDir('helper-choice');
        $first   = $baseDir . DIRECTORY_SEPARATOR . 'a';
        $second  = $baseDir . DIRECTORY_SEPARATOR . 'b';

        FakeStdoutFilter::$output = '';
        if (!in_array(FakeStdoutFilter::NAME, stream_get_filters(), true)) {
            stream_filter_register(FakeStdoutFilter::NAME, FakeStdoutFilter::class);
        }

        // With a filter, posix_isatty() cannot use STDOUT: a warning, and no colors
        set_error_handler(static fn (): bool => true, E_WARNING);
        $filter = stream_filter_append(STDOUT, FakeStdoutFilter::NAME, STREAM_FILTER_WRITE);
        try {
            $this->askMigrationsDir([$first, $second], "0\n");
        } finally {
            stream_filter_remove($filter);
            restore_error_handler();
        }

        $this->assertStringContainsString(
            'Info: Which migrations path would you like to use?' . PHP_EOL
            . ' [0] ' . $first . PHP_EOL
            . ' [1] ' . $second . PHP_EOL . '  ',
            FakeStdoutFilter::$output
        );
    }

    public function testGetMigrationsDirCreatesNonExistentDirectory(): void
    {
        $baseDir = $this->getOutputDir('helper-create');
        $newDir  = $baseDir . DIRECTORY_SEPARATOR . 'new-subdir';

        $umask = umask(0022);
        try {
            $result = $this->helper->getMigrationsDir($newDir);
        } finally {
            umask($umask);
        }

        $this->assertSame($newDir, $result);
        $this->assertTrue(is_dir($newDir));
        $this->assertSame(0755, fileperms($newDir) & 0777);
    }

    public function testGetMigrationsDirThrowsOnEmptyString(): void
    {
        $this->expectException(MigrationsDirectoryNotDefined::class);
        $this->expectExceptionMessage('Migrations directory is not defined. Cannot proceed');

        $this->helper->getMigrationsDir('');
    }

    public function testGetMigrationsDirUsesChosenDirectory(): void
    {
        $baseDir = $this->getOutputDir('helper-choice');
        $first   = $baseDir . DIRECTORY_SEPARATOR . 'a';
        $second  = $baseDir . DIRECTORY_SEPARATOR . 'b';

        $result = $this->askMigrationsDir([$first, $second], "1\n");

        $this->assertSame($second, $result);
        $this->assertTrue(is_dir($second));
        $this->assertFalse(is_dir($first));
    }

    public function testGetMigrationsDirWithSingleElementArray(): void
    {
        $dir = $this->getOutputDir('helper-array');

        // No question for one folder: the answer is not read
        $result = $this->askMigrationsDir([$dir], "5\n");

        $this->assertSame($dir, $result);
    }

    public function testGetMigrationsDirWithString(): void
    {
        $dir = $this->getOutputDir('helper-string');

        $result = $this->helper->getMigrationsDir($dir);

        $this->assertSame($dir, $result);
    }

    public function testGetMigrationsPathCreatesVersionDirectory(): void
    {
        $baseDir = $this->getOutputDir('helper-path-create');
        $version = new IncrementalItem('1.0.0');

        $result = $this->helper->getMigrationsPath($version, $baseDir, false, false);

        $expected = rtrim($baseDir, '\\/') . DIRECTORY_SEPARATOR . '1.0.0';
        $this->assertSame($expected, $result);
        $this->assertTrue(is_dir($result));
    }

    public function testGetMigrationsPathThrowsWhenParentIsNotWritable(): void
    {
        // A missing folder is not writable
        $baseDir = $this->getOutputDir('helper-path-missing') . DIRECTORY_SEPARATOR . 'missing';
        $version = new IncrementalItem('1.0.0');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            "Unable to write '" . $baseDir . DIRECTORY_SEPARATOR . "1.0.0' directory. Permission denied"
        );

        $this->helper->getMigrationsPath($version, $baseDir, false, false);
    }

    public function testGetMigrationsPathThrowsWhenVersionExists(): void
    {
        $baseDir    = $this->getOutputDir('helper-path-exists');
        $version    = new IncrementalItem('1.0.0');
        $versionDir = $baseDir . DIRECTORY_SEPARATOR . '1.0.0';

        mkdir($versionDir);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Version 1.0.0 already exists');

        $this->helper->getMigrationsPath($version, $baseDir, false, false);
    }

    public function testGetMigrationsPathTrimsSeparatorAtEndOfDirectory(): void
    {
        $baseDir = $this->getOutputDir('helper-path-trim');
        $version = new IncrementalItem('1.0.0');

        $result = $this->helper->getMigrationsPath($version, $baseDir . DIRECTORY_SEPARATOR, false, false);

        $this->assertSame($baseDir . DIRECTORY_SEPARATOR . '1.0.0', $result);
    }

    public function testGetMigrationsPathVerboseSkipsDirectoryCreation(): void
    {
        $baseDir  = $this->getOutputDir('helper-path-verbose');
        $version  = new IncrementalItem('1.0.0');
        $expected = rtrim($baseDir, '\\/') . DIRECTORY_SEPARATOR . '1.0.0';

        $result = $this->helper->getMigrationsPath($version, $baseDir, true, false);

        $this->assertSame($expected, $result);
        $this->assertFalse(is_dir($result));
    }

    public function testGetMigrationsPathWithForceAllowsExistingVersion(): void
    {
        $baseDir    = $this->getOutputDir('helper-path-force');
        $version    = new IncrementalItem('1.0.0');
        $versionDir = $baseDir . DIRECTORY_SEPARATOR . '1.0.0';

        mkdir($versionDir);

        $result = $this->helper->getMigrationsPath($version, $baseDir, false, true);

        $this->assertSame($versionDir, $result);
    }

    /**
     * Calls getMigrationsDir() with $input as php://stdin
     */
    private function askMigrationsDir(array $dirs, string $input): string|false
    {
        FakeStdinWrapper::$input = $input;
        stream_wrapper_unregister('php');
        stream_wrapper_register('php', FakeStdinWrapper::class);

        try {
            return $this->helper->getMigrationsDir($dirs);
        } finally {
            stream_wrapper_restore('php');
        }
    }
}
