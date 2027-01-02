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

namespace Phalcon\Migrations\Tests\Unit\Console\Commands;

use Phalcon\Cop\Parser;
use Phalcon\Migrations\Console\Color;
use Phalcon\Migrations\Console\Commands\MigrateFiles;
use Phalcon\Migrations\Exception\CannotWriteFile;
use Phalcon\Migrations\Exception\DirectoryNotFound;
use Phalcon\Migrations\Exception\InvalidBooleanOption;
use Phalcon\Migrations\Exception\MigrationsDirectoryRequired;
use Phalcon\Migrations\Exception\OptionNeedsValue;
use Phalcon\Migrations\Exception\UnknownOption;
use Phalcon\Migrations\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\TestWith;

use function array_merge;
use function chmod;
use function dirname;
use function escapeshellarg;
use function file_get_contents;
use function file_put_contents;
use function function_exists;
use function is_link;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function posix_geteuid;
use function preg_replace;
use function shell_exec;
use function sprintf;
use function str_pad;
use function symlink;
use function unlink;

use const PHP_BINARY;
use const PHP_EOL;

final class MigrateFilesTest extends AbstractTestCase
{
    public function testGetHelp(): void
    {
        $command = new MigrateFiles($this->makeParser([]));

        ob_start();
        $command->getHelp();
        // The text with no colors
        $output = (string) preg_replace('/\e\[[0-9;]*m/', '', (string) ob_get_clean());

        $this->assertStringEqualsFile(__DIR__ . '/../../../_data/console/migrate-files-help.txt', $output);
    }

    public function testGetPossibleParams(): void
    {
        $command = new MigrateFiles($this->makeParser([]));

        $params = $command->getPossibleParams();

        $this->assertIsArray($params);
        $this->assertArrayHasKey('migrations=s', $params);
        $this->assertArrayHasKey('dry-run', $params);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/753
     */
    public function testRunKeepsALink(): void
    {
        $target = $this->getOutputDir('migrate-files-target') . '/users.php';
        $dir    = $this->getOutputDir('migrate-files-link');
        $link   = $dir . '/users.php';
        file_put_contents($target, "<?php\nuse Phalcon\\Db\\Column;\n");
        symlink($target, $link);
        try {
            $this->runCommand(['--migrations=' . $dir]);

            $this->assertTrue(is_link($link));
            $this->assertStringEqualsFile($target, "<?php\nuse Phalcon\\Migrations\\Db\\Column;\n");
        } finally {
            unlink($link);
        }
    }

    /**
     * The new text is 11 bytes longer, and the disk does not take the end of it. The limit of the file size is for
     * one process, so the command is in a second one.
     *
     * @see https://github.com/phalcon/migrations/issues/753
     */
    public function testRunKeepsTheFileOnAFullDisk(): void
    {
        $dir  = $this->getOutputDir('migrate-files-full-disk');
        $file = $dir . '/users.php';
        $text = str_pad("<?php\nuse Phalcon\\Db\\Column;\n", 1020, '#');
        file_put_contents($file, $text);

        $output = (string) shell_exec(sprintf(
            "trap '' XFSZ; ulimit -f 1; %s %s migrate-files --migrations=%s 2>&1",
            escapeshellarg(PHP_BINARY),
            escapeshellarg(dirname(__DIR__, 4) . '/bin/phalcon-migrations'),
            escapeshellarg($dir)
        ));

        $this->assertStringContainsString("Unable to write '$file' file.", $output);
        $this->assertStringContainsString('File too large', $output);
        $this->assertStringNotContainsString('Updated', $output);
        $this->assertStringEqualsFile($file, $text);
    }

    public function testRunPrintsEachUpdatedFile(): void
    {
        $dir = $this->getOutputDir('migrate-files-print');
        mkdir($dir . '/1.0.0');
        // Files with no old names, and one file in a folder with old names
        foreach (['a', 'b', 'c', 'd', 'e'] as $name) {
            file_put_contents($dir . '/' . $name . '.php', "<?php\nuse Phalcon\\Migrations\\Db\\Column;\n");
        }
        file_put_contents($dir . '/1.0.0/users.php', "<?php\nuse Phalcon\\Db\\Column;\n");

        $output = $this->runCommand(['--migrations=' . $dir]);
        $dryRun = $this->runCommand(['--migrations=' . $dir, '--dry-run']);

        $this->assertSame(
            Color::success('Updated: 1.0.0/users.php') . PHP_EOL
            . PHP_EOL . Color::colorize('Updated 1 file(s) out of 6 scanned.') . PHP_EOL,
            $output
        );
        $this->assertSame(PHP_EOL . Color::colorize('Would update 0 file(s) out of 6 scanned.') . PHP_EOL, $dryRun);
    }

    public function testRunSkipsFilesWithoutMatches(): void
    {
        $dir  = $this->getOutputDir('migrate-files-no-match');
        $file = $dir . '/clean.php';
        file_put_contents($file, "<?php\necho 'hello';\n");

        $command = new MigrateFiles($this->makeParser(['--migrations=' . $dir]));

        ob_start();
        $command->run();
        $output = ob_get_clean();

        $this->assertStringContainsString('0 file(s)', $output);
    }

    public function testRunSkipsNonPhpFiles(): void
    {
        $dir = $this->getOutputDir('migrate-files-non-php');
        file_put_contents($dir . '/migration.txt', "use Phalcon\\Db\\Column;\n");

        $command = new MigrateFiles($this->makeParser(['--migrations=' . $dir]));

        ob_start();
        $command->run();
        $output = ob_get_clean();

        $this->assertStringContainsString('0 file(s)', $output);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/753
     */
    public function testRunStopsForAFileThatIsNotWritable(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('The root user can write each file');
        }

        $dir  = $this->getOutputDir('migrate-files-read-only');
        $file = $dir . '/users.php';
        $text = "<?php\nuse Phalcon\\Db\\Column;\n";
        file_put_contents($file, $text);
        chmod($file, 0444);

        $this->expectOutputString('');
        try {
            (new MigrateFiles($this->makeParser(['--migrations=' . $dir])))->run();
            $this->fail('The command did not stop');
        } catch (CannotWriteFile $error) {
            $this->assertSame("Unable to write '$file' file. Permission denied", $error->getMessage());
        }

        $this->assertStringEqualsFile($file, $text);
    }

    /**
     * --dry is an option of generate and run
     *
     * @see https://github.com/phalcon/migrations/issues/804
     */
    public function testRunStopsForAnUnknownOption(): void
    {
        $dir  = $this->getOutputDir('migrate-files-unknown');
        $text = "<?php\nuse Phalcon\\Db\\Column;\n";
        file_put_contents($dir . '/users.php', $text);

        $error = null;
        try {
            $this->runCommand(['--migrations=' . $dir, '--dry']);
        } catch (UnknownOption $exception) {
            $error = $exception->getMessage();
        }

        $this->assertSame("Unknown option '--dry'. Did you mean '--dry-run'?", $error);
        $this->assertStringEqualsFile($dir . '/users.php', $text);
    }

    public function testRunThrowsWhenDirectoryNotFound(): void
    {
        $command = new MigrateFiles($this->makeParser(['--migrations=/nonexistent/path/xyz']));

        $this->expectException(DirectoryNotFound::class);
        $this->expectExceptionMessage('Directory not found');

        $command->run();
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/737
     */
    public function testRunThrowsWhenMigrationsHasNoValue(): void
    {
        $this->expectException(OptionNeedsValue::class);
        $this->expectExceptionMessage('The option --migrations needs a value, for example --migrations=<value>');

        $this->runCommand(['--migrations']);
    }

    public function testRunThrowsWhenMigrationsNotProvided(): void
    {
        $command = new MigrateFiles($this->makeParser([]));

        $this->expectException(MigrationsDirectoryRequired::class);
        $this->expectExceptionMessage('Migrations directory is required');

        $command->run();
    }

    public function testRunUpdatesMatchingFiles(): void
    {
        $dir  = $this->getOutputDir('migrate-files-update');
        $file = $dir . '/migration.php';
        file_put_contents($file, "<?php\nuse Phalcon\\Db\\Column;\nuse Phalcon\\Db\\Index;\n");

        $command = new MigrateFiles($this->makeParser(['--migrations=' . $dir]));

        ob_start();
        $command->run();
        ob_end_clean();

        $content = file_get_contents($file);
        $this->assertStringContainsString('use Phalcon\\Migrations\\Db\\Column;', $content);
        $this->assertStringContainsString('use Phalcon\\Migrations\\Db\\Index;', $content);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/82
     */
    public function testRunWithDryRunFalseWritesFiles(): void
    {
        $dir  = $this->getOutputDir('migrate-files-dry-false');
        $file = $dir . '/migration.php';
        file_put_contents($file, "<?php\nuse Phalcon\\Db\\Column;\n");

        $command = new MigrateFiles($this->makeParser(['--migrations=' . $dir, '--dry-run=false']));

        ob_start();
        $command->run();
        ob_end_clean();

        $this->assertStringContainsString('use Phalcon\\Migrations\\Db\\Column;', (string) file_get_contents($file));
    }

    public function testRunWithDryRunPrintsEachFile(): void
    {
        $dir = $this->getOutputDir('migrate-files-dry-print');
        file_put_contents($dir . '/users.php', "<?php\nuse Phalcon\\Db\\Column;\n");

        $output = $this->runCommand(['--migrations=' . $dir, '--dry-run']);

        $this->assertSame(
            Color::info('[dry-run] Would update: users.php') . PHP_EOL
            . PHP_EOL . Color::colorize('Would update 1 file(s) out of 1 scanned.') . PHP_EOL,
            $output
        );
    }

    public function testRunWithDryRunReportsChanges(): void
    {
        $dir = $this->getOutputDir('migrate-files-dry');
        file_put_contents($dir . '/migration.php', "<?php\nuse Phalcon\\Db\\Column;\n");

        $command = new MigrateFiles($this->makeParser(['--migrations=' . $dir, '--dry-run']));

        ob_start();
        $command->run();
        $output = ob_get_clean();

        $this->assertStringContainsString('dry-run', $output);
        $this->assertStringContainsString('migration.php', $output);
        $this->assertStringContainsString('1 file(s)', $output);
    }

    public function testRunWithDryRunUnknownValueThrows(): void
    {
        $dir     = $this->getOutputDir('migrate-files-dry-unknown');
        $command = new MigrateFiles($this->makeParser(['--migrations=' . $dir, '--dry-run=maybe']));

        $this->expectException(InvalidBooleanOption::class);
        $this->expectExceptionMessage(
            "The value 'maybe' of --dry-run is not valid. Use --dry-run, or --dry-run=<value>"
            . ' with true, false, yes, no, y, n, on, off, 1 or 0.'
        );

        $command->run();
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/804
     */
    #[TestWith(['--help'])]
    #[TestWith(['-h'])]
    public function testRunWithHelpOptionPrintsHelp(string $flag): void
    {
        $dir  = $this->getOutputDir('migrate-files-help');
        $text = "<?php\nuse Phalcon\\Db\\Column;\n";
        file_put_contents($dir . '/users.php', $text);

        $output = $this->runCommand(['--migrations=' . $dir, $flag]);

        $this->assertStringContainsString('Updates migration files', $output);
        $this->assertStringEqualsFile($dir . '/users.php', $text);
    }

    public function testRunWithPositionalArgument(): void
    {
        $dir = $this->getOutputDir('migrate-files-positional');
        file_put_contents($dir . '/m.php', "<?php\nuse Phalcon\\Db\\Reference;\n");

        $parser = new Parser();
        $parser->parse(['script', 'migrate-files', $dir]);

        $command = new MigrateFiles($parser);

        ob_start();
        $command->run();
        ob_end_clean();

        $content = file_get_contents($dir . '/m.php');
        $this->assertStringContainsString('use Phalcon\\Migrations\\Db\\Reference;', $content);
    }

    private function makeParser(array $argv): Parser
    {
        $parser = new Parser();
        $parser->parse(array_merge(['script'], $argv));

        return $parser;
    }

    /**
     * The output of the command
     */
    private function runCommand(array $argv): string
    {
        ob_start();
        try {
            (new MigrateFiles($this->makeParser($argv)))->run();
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }
}
