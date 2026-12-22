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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;

use function array_map;
use function bin2hex;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function ob_end_clean;
use function ob_start;
use function preg_replace;
use function preg_replace_callback;
use function range;
use function str_replace;
use function strrev;
use function strtoupper;

/**
 * The data load wrote each value with quote(): a value of a BLOB column came back as a text, cut
 * at its first 0x00 byte, and on PHP 8.5 and later the run stopped. Now a value of a BLOB column
 * with a 0x00 byte, or with bytes that are not valid UTF-8, is a blob literal. Another value is a
 * text, as before.
 *
 * @see https://github.com/phalcon/migrations/issues/607
 */
final class Issue607Test extends AbstractSqliteTestCase
{
    private const DIR   = 'sqlite-test/issue-607';
    private const TABLE = 'issue_607';

    /**
     * A column with no type has the BLOB affinity: a blob in it comes back as a blob, and a text
     * comes back as a text
     */
    public function testRunGivesATextOfAColumnWithNoTypeBackAsAText(): void
    {
        $this->createTable();

        $this->roundTrip();

        $this->assertSame(
            [
                ['id' => 1, 'n' => '00', 'nt' => 'blob'],
                ['id' => 2, 'n' => '616263', 'nt' => 'text'],
                ['id' => 3, 'n' => '', 'nt' => 'null'],
            ],
            $this->getPhalconDb()->fetchAll(
                'SELECT id, hex(n) AS n, typeof(n) AS nt FROM ' . self::TABLE . ' WHERE id <= 3 ORDER BY id'
            )
        );
    }

    /**
     * The data file does not keep the storage class: a value of a BLOB column with valid UTF-8
     * bytes and no 0x00 byte, for example an empty blob, a text or a number, comes back as a text
     * with the same bytes, not as NULL
     */
    public function testRunGivesUtf8BytesOfABlobColumnBackAsATextWithTheSameBytes(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, b BLOB)');
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, X''), (2, X'616263'), (3, 'abc'), (4, 5), (5, 1.5)"
        );

        $this->roundTrip();

        $this->assertSame(
            [
                ['id' => 1, 'b' => '', 'bt' => 'text'],
                ['id' => 2, 'b' => '616263', 'bt' => 'text'],
                ['id' => 3, 'b' => '616263', 'bt' => 'text'],
                ['id' => 4, 'b' => '35', 'bt' => 'text'],
                ['id' => 5, 'b' => '312E35', 'bt' => 'text'],
            ],
            $db->fetchAll('SELECT id, hex(b) AS b, typeof(b) AS bt FROM ' . self::TABLE . ' ORDER BY id')
        );
    }

    public function testRunKeepsALongBlob(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, b BLOB)');
        $db->execute('INSERT INTO ' . self::TABLE . ' VALUES (1, zeroblob(1000000))');

        $this->roundTrip();

        $this->assertSame(
            ['l' => 1000000, 'bt' => 'blob'],
            $db->fetchOne('SELECT length(b) AS l, typeof(b) AS bt FROM ' . self::TABLE)
        );
    }

    /**
     * Each byte value, in both orders, the bytes of the text NULL, and a carriage return, a line
     * feed, a comma and a double quote: the CSV file keeps them
     */
    public function testRunKeepsEachByteValue(): void
    {
        $bytes = implode('', array_map('chr', range(0, 255)));
        $db    = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, b BLOB)');
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, X'" . bin2hex($bytes) . "'), (2, X'"
            . bin2hex(strrev($bytes)) . "'), (3, X'4E554C4C'), (4, X'0D0A2C22')"
        );

        $this->roundTrip();

        $this->assertSame(
            [
                ['id' => 1, 'b' => strtoupper(bin2hex($bytes)), 'bt' => 'blob'],
                ['id' => 2, 'b' => strtoupper(bin2hex(strrev($bytes))), 'bt' => 'blob'],
                ['id' => 3, 'b' => '4E554C4C', 'bt' => 'text'],
                ['id' => 4, 'b' => '0D0A2C22', 'bt' => 'text'],
            ],
            $db->fetchAll('SELECT id, hex(b) AS b, typeof(b) AS bt FROM ' . self::TABLE . ' ORDER BY id')
        );
    }

    /**
     * SQLite ignores the case of a column name: a hand-written file can give it in another case
     */
    public function testRunOfAFileWithAFieldInAnotherCaseKeepsTheBytes(): void
    {
        $this->createTable();
        $this->generate();
        $code = $this->changeFields(
            static fn (string $fields): string => str_replace("'b'", '\'"B"\'', $fields)
        );
        $this->assertStringContainsString("'\"B\"'", $code);
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration();

        $this->assertSame(
            ['b' => '00FF0A22', 'bt' => 'blob'],
            $this->getPhalconDb()->fetchOne(
                'SELECT hex(b) AS b, typeof(b) AS bt FROM ' . self::TABLE . ' WHERE id = 1'
            )
        );
    }

    /**
     * A hand-written file can give the names of the fields in quotes
     */
    public function testRunOfAFileWithFieldsInQuotesKeepsTheBytes(): void
    {
        $this->createTable();
        $this->generate();
        $code = $this->changeFields(
            static fn (string $fields): string => (string) preg_replace("/'(\\w+)'/", '\'"$1"\'', $fields)
        );
        $this->assertStringContainsString("'\"b\"'", $code);
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration();

        $this->assertSame(
            ['b' => '00FF0A22', 'bt' => 'blob'],
            $this->getPhalconDb()->fetchOne(
                'SELECT hex(b) AS b, typeof(b) AS bt FROM ' . self::TABLE . ' WHERE id = 1'
            )
        );
    }

    public function testRunOfTheGeneratedFileKeepsTheBytes(): void
    {
        $this->createTable();
        $before = $this->rows();

        $this->roundTrip();

        $this->assertSame($before, $this->rows());
    }

    /**
     * Changes the list of the fields of batchInsert() in the generated file, and gives the code
     */
    private function changeFields(callable $change): string
    {
        $path = $this->getOutputPath(self::DIR . '/1.0.0/' . self::TABLE . '.php');
        $code = (string) preg_replace_callback(
            '/(batchInsert\([^\[]*\[)([^\]]*)(\])/',
            static fn (array $match): string => $match[1] . $change($match[2]) . $match[3],
            (string) file_get_contents($path)
        );
        file_put_contents($path, $code);

        return $code;
    }

    /**
     * A BLOB column with a 0x00 byte at the start, in the middle and at the end, with bytes that
     * are not valid UTF-8, with quotes and a backslash, and NULL; a column with no type; a TEXT
     * column
     */
    private function createTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, b BLOB, n, t TEXT)');
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, X'00FF0A22', X'00', 'a'), (2, X'6100FF', 'abc', 'b'),"
            . " (3, X'61FF00', NULL, 'c'), (4, X'01FF', 'x', 'd'), (5, X'27225CFF', 'y', 'e'),"
            . " (6, X'C3', 'z', 'f'), (7, NULL, 'w', 'g')"
        );
    }

    private function generate(): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir(self::DIR),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
                'exportData'    => 'always',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * generate with the data, drop the table, then run
     */
    private function roundTrip(): void
    {
        $this->generate();
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);
        $this->runMigration();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        return $this->getPhalconDb()->fetchAll(
            'SELECT id, hex(b) AS b, typeof(b) AS bt, t, typeof(t) AS tt FROM ' . self::TABLE . ' ORDER BY id'
        );
    }

    private function runMigration(): void
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath(self::DIR),
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
