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

namespace Phalcon\Migrations\Tests\Unit\RoundTrip;

use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Tests\RoundTrip\RoundTripReport;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The report of the round-trip records
 *
 * @see https://github.com/phalcon/migrations/issues/396
 */
final class RoundTripReportTest extends AbstractTestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->getOutputDir('round-trip-report');
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->dir);

        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function messageProvider(): array
    {
        return [
            'MySQL change'            => [
                "ALTER TABLE `phalcon`.`rt_bit` CHANGE COLUMN `field` `field` BIT NOT NULL AFTER `id`\n"
                . 'Failed asserting that two arrays are identical.',
                'CHANGE COLUMN `field` `field` BIT NOT NULL',
            ],
            'PostgreSQL alter'        => [
                'ALTER TABLE "s"."rt_blob" ALTER COLUMN "field" TYPE BYTEA',
                'ALTER COLUMN "field" TYPE BYTEA',
            ],
            'rename drops the column' => [
                "ALTER TABLE `phalcon`.`rt_text` ADD `field_renamed` TEXT NOT NULL AFTER `id`\n"
                . "ALTER TABLE `phalcon`.`rt_text` DROP COLUMN `field`\n"
                . 'Failed asserting that two strings are identical.',
                'DROP COLUMN `field`',
            ],
            // HY000 is the general class: the code alone matches any error of SQLite
            'general error'           => [
                "Failed to add column 'id_renamed' in table 't'. DB error: SQLSTATE[HY000]: General error: 1"
                . ' Cannot add a PRIMARY KEY column',
                '1 Cannot add a PRIMARY KEY column',
            ],
            'database error'          => [
                "Failed to add column 'field_renamed' in table 'rt_bit'. DB error: SQLSTATE[23502]: Not null"
                . ' violation',
                'SQLSTATE[23502]',
            ],
            'assertion'               => [
                "Failed asserting that null is not null.\nThe second line",
                'Failed asserting that null is not null.',
            ],
        ];
    }

    public function testAppendAndReadKeepTheRecords(): void
    {
        $file   = $this->dir . '/records/mysql.jsonl';
        $first  = ['key' => 'S:a', 'result' => 'pass', 'message' => null, 'entry' => null];
        $second = [
            'key'     => 'G:a',
            'result'  => 'fail',
            'message' => "Two\nlines",
            'entry'   => ['issues' => ['#1'], 'text' => 'Two', 'cause' => 'The cause'],
        ];

        $this->assertSame([], RoundTripReport::read($file));

        RoundTripReport::append($file, $first);
        RoundTripReport::append($file, $second);

        $this->assertSame([$first, $second], RoundTripReport::read($file));
    }

    /**
     * A failure message with bytes that are not UTF-8 (for example a binary
     * value) does not stop the record, so the record cannot change a result
     */
    public function testAppendKeepsAMessageThatIsNotUtf8(): void
    {
        $file = $this->dir . '/sqlite.jsonl';

        $record = ['key' => 'R:a', 'result' => 'fail', 'message' => "Value \xFF", 'entry' => null];

        RoundTripReport::append($file, $record);

        $this->assertSame("Value \u{FFFD}", RoundTripReport::read($file)[0]['message']);
    }

    public function testChangesListTheEntriesToRemoveCorrectAndAdd(): void
    {
        $entry   = static fn (string $text): array => ['issues' => ['#1'], 'text' => $text, 'cause' => 'The cause'];
        $changes = RoundTripReport::changes([
            ['key' => 'S:a', 'result' => 'pass', 'message' => null, 'entry' => $entry('x')],
            ['key' => 'S:b', 'result' => 'fail', 'message' => 'It has x', 'entry' => $entry('x')],
            [
                'key'     => 'S:c',
                'result'  => 'fail',
                'message' => 'ALTER TABLE t ALTER COLUMN "f" TYPE TEXT',
                'entry'   => $entry('x'),
            ],
            ['key' => 'S:d', 'result' => 'fail', 'message' => 'SQLSTATE[42P16]: Invalid table', 'entry' => null],
            ['key' => 'S:e', 'result' => 'pass', 'message' => null, 'entry' => null],
        ]);

        $this->assertSame(
            [
                'remove'  => ['S:a'],
                'correct' => ['S:c' => 'ALTER COLUMN "f" TYPE TEXT'],
                'add'     => ['S:d' => 'SQLSTATE[42P16]'],
            ],
            $changes
        );
    }

    public function testReportPrintsTheCountAndTheChanges(): void
    {
        $pass = static fn (string $key): array => [
            'key'     => $key,
            'result'  => 'pass',
            'message' => null,
            'entry'   => null,
        ];
        RoundTripReport::append($this->dir . '/changed/mysql.jsonl', $pass('S:a'));
        RoundTripReport::append($this->dir . '/changed/mysql.jsonl', $pass('S:b'));
        RoundTripReport::append($this->dir . '/changed/mysql.jsonl', [
            'key'     => 'R:c',
            'result'  => 'fail',
            'message' => "Failed asserting that 'it's' is \\ok.",
            'entry'   => null,
        ]);
        RoundTripReport::append($this->dir . '/changed/sqlite.jsonl', $pass('S:a'));
        RoundTripReport::append($this->dir . '/same/sqlite.jsonl', $pass('S:a'));

        $changed = RoundTripReport::report($this->dir . '/changed');
        $same    = RoundTripReport::report($this->dir . '/same');

        $this->assertTrue($changed['changed']);
        $this->assertStringContainsString("mysql: 3 steps\n", $changed['text']);
        // A PHP entry to paste into the list, with the quote and the backslash escaped
        $this->assertStringContainsString(
            "            'R:c' => [\n"
            . "                'issues' => [],\n"
            . "                'text'   => 'Failed asserting that \\'it\\'s\\' is \\\\ok.',\n"
            . "                'cause'  => '',\n"
            . "            ],\n",
            $changed['text']
        );
        $this->assertStringContainsString("sqlite: 1 step, no change\n", $changed['text']);
        $this->assertFalse($same['changed']);
        $this->assertSame("sqlite: 1 step, no change\n", $same['text']);
    }

    public function testReportWithNoRecords(): void
    {
        $report = RoundTripReport::report($this->dir);

        $this->assertTrue($report['changed']);
        $this->assertSame('No records in ' . $this->dir . ": run composer test-round-trip first\n", $report['text']);
    }

    #[DataProvider('messageProvider')]
    public function testSuggestTextNamesTheCause(string $message, string $expected): void
    {
        $this->assertSame($expected, RoundTripReport::suggestText($message));
    }
}
