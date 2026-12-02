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

namespace Phalcon\Migrations\Tests\RoundTrip;

use function basename;
use function count;
use function dirname;
use function explode;
use function file;
use function file_put_contents;
use function glob;
use function is_dir;
use function is_file;
use function json_decode;
use function json_encode;
use function mkdir;
use function preg_match;
use function sort;
use function sprintf;
use function str_contains;
use function strpos;
use function substr;
use function var_export;

/**
 * The records of the round-trip steps (one JSON line for each step) and the
 * report of the changes that the lists of known failures need
 *
 * @see https://github.com/phalcon/migrations/issues/396
 */
final class RoundTripReport
{
    private const NO_CHANGES = ['remove' => [], 'correct' => [], 'add' => []];

    /**
     * Adds one record to the file, as one JSON line
     *
     * @param array<string, mixed> $record
     */
    public static function append(string $file, array $record): void
    {
        $folder = dirname($file);
        if (!is_dir($folder)) {
            mkdir($folder, 0777, true);
        }

        // A byte that is not UTF-8 becomes U+FFFD: the record must not stop a test
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;
        $line  = json_encode($record, $flags);
        file_put_contents($file, $line . "\n", FILE_APPEND);
    }

    /**
     * The changes that the list needs: the entries of the steps that pass, the
     * entries whose text is not in the failure message, and the failures with
     * no entry (with a suggested text)
     *
     * @param list<array{key: string, result: string, message: ?string, entry: ?array}> $records
     *
     * @return array{remove: list<string>, correct: array<string, string>, add: array<string, string>}
     */
    public static function changes(array $records): array
    {
        $changes = self::NO_CHANGES;
        foreach ($records as $record) {
            $entry   = $record['entry'];
            $message = (string) $record['message'];
            if ($entry !== null && $record['result'] === 'pass') {
                $changes['remove'][] = $record['key'];
            } elseif ($entry !== null && !str_contains($message, $entry['text'])) {
                $changes['correct'][$record['key']] = self::suggestText($message);
            } elseif ($entry === null && $record['result'] === 'fail') {
                $changes['add'][$record['key']] = self::suggestText($message);
            }
        }

        return $changes;
    }

    /**
     * The records of a file, in order; none when the file does not exist
     *
     * @return list<array{key: string, result: string, message: ?string, entry: ?array}>
     */
    public static function read(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }

        $records = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $records[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        }

        return $records;
    }

    /**
     * The report of each record file of the folder. "changed" is true when a
     * list needs a change, or when the folder has no record file.
     *
     * @return array{text: string, changed: bool}
     */
    public static function report(string $folder): array
    {
        $files = glob($folder . '/*.jsonl') ?: [];
        if ($files === []) {
            return ['text' => 'No records in ' . $folder . ": run composer test-round-trip first\n", 'changed' => true];
        }

        sort($files);
        $text    = '';
        $changed = false;
        foreach ($files as $file) {
            $records  = self::read($file);
            $changes  = self::changes($records);
            $text    .= self::format(basename($file, '.jsonl'), count($records), $changes);
            $changed  = $changed || $changes !== self::NO_CHANGES;
        }

        return ['text' => $text, 'changed' => $changed];
    }

    /**
     * A text for an entry, from the line of the failure message that names the
     * cause: the drop of a column (a rename that lost the data), a change of a
     * column, a general database error (its native code and text), a database
     * error code, or the first line
     */
    public static function suggestText(string $message): string
    {
        $lines = explode("\n", $message);
        foreach ($lines as $line) {
            $position = strpos($line, 'DROP COLUMN');
            if ($position !== false) {
                return substr($line, $position);
            }
        }

        foreach ($lines as $line) {
            if (preg_match('/(?:CHANGE|ALTER) COLUMN .*?(?= AFTER |$)/', $line, $match) === 1) {
                return $match[0];
            }
        }

        // HY000 is the general class: the native code and the text of the error name the cause
        if (preg_match('/SQLSTATE\[HY000\]: General error: (.+)/', $message, $match) === 1) {
            return $match[1];
        }

        if (preg_match('/SQLSTATE\[\w+\]/', $message, $match) === 1) {
            return $match[0];
        }

        return $lines[0];
    }

    /**
     * @param array{remove: list<string>, correct: array<string, string>, add: array<string, string>} $changes
     */
    private static function format(string $adapter, int $steps, array $changes): string
    {
        $text = sprintf('%s: %d %s', $adapter, $steps, $steps === 1 ? 'step' : 'steps');
        if ($changes === self::NO_CHANGES) {
            return $text . ", no change\n";
        }

        $text .= "\n";
        if ($changes['remove'] !== []) {
            $text .= "  Remove (the step passes):\n";
            foreach ($changes['remove'] as $key) {
                $text .= '    ' . $key . "\n";
            }
        }

        if ($changes['correct'] !== []) {
            $text .= "  Correct (the text is not in the failure message), with a suggested text:\n";
            foreach ($changes['correct'] as $key => $suggested) {
                $text .= '    ' . $key . ': ' . var_export($suggested, true) . "\n";
            }
        }

        if ($changes['add'] !== []) {
            $text .= "  Add (a failure with no entry; write the issues and the cause):\n";
            foreach ($changes['add'] as $key => $suggested) {
                $text .= "            '" . $key . "' => [\n"
                    . "                'issues' => [],\n"
                    . "                'text'   => " . var_export($suggested, true) . ",\n"
                    . "                'cause'  => '',\n"
                    . "            ],\n";
            }
        }

        return $text;
    }
}
