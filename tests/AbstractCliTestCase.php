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

use FilesystemIterator;

use function exec;
use function fclose;
use function implode;
use function is_dir;
use function proc_close;
use function proc_open;
use function stream_get_contents;
use function unlink;

abstract class AbstractCliTestCase extends AbstractMysqlTestCase
{
    private string $lastOutput  = '';
    private int    $lastExitCode = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $outputDir = $this->getOutputDir();
        if (is_dir($outputDir)) {
            foreach (new FilesystemIterator($outputDir, FilesystemIterator::SKIP_DOTS) as $item) {
                if ($item->getFileName() === '.gitignore') {
                    continue;
                }
                $item->isDir() ? $this->removeDir($item->getRealPath()) : unlink($item->getRealPath());
            }
        }
    }

    protected function assertInOutput(string $text): void
    {
        $this->assertStringContainsString($text, $this->lastOutput);
    }

    protected function assertNotInOutput(string $text): void
    {
        $this->assertStringNotContainsString($text, $this->lastOutput);
    }

    protected function assertOutputMatches(string $pattern): void
    {
        $this->assertMatchesRegularExpression($pattern, $this->lastOutput);
    }

    protected function assertExitCode(int $expected): void
    {
        $this->assertSame($expected, $this->lastExitCode);
    }

    protected function runCommand(string $command): void
    {
        $output = [];
        exec($command . ' 2>&1', $output, $exitCode);
        $this->lastOutput   = implode("\n", $output);
        $this->lastExitCode = $exitCode;
    }

    /**
     * Runs a command and returns its stdout and its stderr, each on its own
     *
     * @return array{0: string, 1: string}
     */
    protected function runCommandSplit(string $command): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $stdout  = (string) stream_get_contents($pipes[1]);
        $stderr  = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->lastExitCode = proc_close($process);

        return [$stdout, $stderr];
    }
}
