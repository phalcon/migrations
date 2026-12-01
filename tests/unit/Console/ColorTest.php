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

namespace Phalcon\Migrations\Tests\Unit\Console;

use Phalcon\Migrations\Console\Color;
use Phalcon\Migrations\Tests\AbstractTestCase;

use function getenv;
use function posix_isatty;
use function putenv;
use function str_repeat;
use function strlen;
use function substr_count;

use const PHP_EOL;
use const STDOUT;

final class ColorTest extends AbstractTestCase
{
    public function testColorizeReturnsOriginalStringWhenShellNotSupported(): void
    {
        if (Color::isSupportedShell()) {
            $this->markTestSkipped('Shell supports colors in this environment');
        }

        $result = Color::colorize('hello');

        $this->assertSame('hello', $result);
    }

    public function testColorizeWithColorsWhenShellSupported(): void
    {
        if (!Color::isSupportedShell()) {
            $this->markTestSkipped('Shell does not support colors in this environment');
        }

        $result = Color::colorize('hello', Color::FG_GREEN, Color::AT_BOLD, Color::BG_RED);

        $this->assertSame("\033[0;32m\033[41m\033[1mhello\033[0m", $result);
    }

    public function testErrorContainsMessage(): void
    {
        $result = Color::error('something went wrong');

        $this->assertStringContainsString('Error: something went wrong', $result);
    }

    public function testErrorReturnsThreeLines(): void
    {
        $result = Color::error('msg');

        $this->assertSame(3, substr_count($result, PHP_EOL));
    }

    public function testErrorWithCustomPrefix(): void
    {
        $result = Color::error('something went wrong', 'Prefix: ');

        $this->assertStringContainsString('Prefix: something went wrong', $result);
    }

    public function testFatalContainsMessage(): void
    {
        $result = Color::fatal('critical failure');

        $this->assertStringContainsString('Fatal Error: critical failure', $result);
    }

    public function testFatalReturnsThreeLines(): void
    {
        $result = Color::fatal('msg');

        $this->assertSame(3, substr_count($result, PHP_EOL));
    }

    public function testFatalWithCustomPrefix(): void
    {
        $result = Color::fatal('critical failure', 'Custom: ');

        $this->assertStringContainsString('Custom: critical failure', $result);
    }

    public function testHeadContainsMessage(): void
    {
        $result = Color::head('test message');

        $this->assertStringContainsString('test message', $result);
    }

    public function testInfoContainsMessage(): void
    {
        $result = Color::info('some info');

        $this->assertStringContainsString('Info: some info', $result);
    }

    public function testInfoReturnsThreeLines(): void
    {
        $result = Color::info('msg');

        $this->assertSame(3, substr_count($result, PHP_EOL));
    }

    public function testIsSupportedShellIsTheTerminalOfStdout(): void
    {
        $term = getenv('TERM');
        try {
            // TERM is for Windows only: on other systems, only a terminal gives colors
            putenv('TERM=xterm');

            $this->assertSame(posix_isatty(STDOUT), Color::isSupportedShell());
        } finally {
            putenv($term === false ? 'TERM' : 'TERM=' . $term);
        }
    }

    public function testIsSupportedShellReturnsBool(): void
    {
        $this->assertIsBool(Color::isSupportedShell());
    }

    public function testMessagesOfEachStyle(): void
    {
        if (Color::isSupportedShell()) {
            $this->markTestSkipped('Shell supports colors in this environment');
        }

        // The message, two spaces at each side, and a line of spaces above and below
        $box = static fn (string $text): string => str_repeat(' ', strlen($text) + 4) . PHP_EOL
            . '  ' . $text . '  ' . PHP_EOL
            . str_repeat(' ', strlen($text) + 4) . PHP_EOL;

        $this->assertSame($box('Error: x'), Color::error('x'));
        $this->assertSame($box('Warning: x'), Color::error('x', 'Warning: '));
        $this->assertSame($box('Fatal Error: x'), Color::fatal('x'));
        $this->assertSame($box('Info: x'), Color::info('x'));
        $this->assertSame($box('Success: x'), Color::success('x'));
    }

    public function testSuccessContainsMessage(): void
    {
        $result = Color::success('all done');

        $this->assertStringContainsString('Success: all done', $result);
    }

    public function testSuccessReturnsThreeLines(): void
    {
        $result = Color::success('msg');

        $this->assertSame(3, substr_count($result, PHP_EOL));
    }
}
