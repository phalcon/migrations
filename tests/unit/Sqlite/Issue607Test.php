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

use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_start;
use function preg_replace;
use function preg_replace_callback;

/**
 * The data load wrote each value with quote(): a value of a BLOB column came back as a text, cut
 * at its first 0x00 byte, and on PHP 8.5 and later the run stopped. Now a value of a BLOB column
 * is a blob literal.
 *
 * @see https://github.com/phalcon/migrations/issues/607
 */
final class Issue607Test extends AbstractSqliteTestCase
{
    private const DIR   = 'sqlite-test/issue-607';
    private const TABLE = 'issue_607';

    /**
     * A column with no type has the BLOB affinity: a text in it comes back as a blob
     */
    public function testRunGivesATextOfAColumnWithNoTypeAsABlob(): void
    {
        $this->createTable();

        $this->roundTrip();

        $this->assertSame(
            [
                ['id' => 1, 'n' => '00', 'nt' => 'blob'],
                ['id' => 2, 'n' => '616263', 'nt' => 'blob'],
                ['id' => 3, 'n' => '', 'nt' => 'null'],
            ],
            $this->getPhalconDb()->fetchAll(
                'SELECT id, hex(n) AS n, typeof(n) AS nt FROM ' . self::TABLE . ' WHERE id <= 3 ORDER BY id'
            )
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
     * A hand-written file can give the names of the fields in quotes
     */
    public function testRunOfAFileWithFieldsInQuotesKeepsTheBytes(): void
    {
        $this->createTable();
        $this->generate();
        $path = $this->getOutputPath(self::DIR . '/1.0.0/' . self::TABLE . '.php');
        file_put_contents(
            $path,
            preg_replace_callback(
                '/(batchInsert\([^\[]*\[)([^\]]*)(\])/',
                static fn (array $match): string => $match[1]
                    . preg_replace("/'(\\w+)'/", '\'"$1"\'', $match[2])
                    . $match[3],
                (string) file_get_contents($path)
            )
        );
        $this->assertStringContainsString("'\"b\"'", (string) file_get_contents($path));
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
     * A BLOB column and a column with no type, with a 0x00 byte at the start, in the middle and
     * at the end, with no 0x00 byte, with quotes and a backslash, an empty blob and NULL
     */
    private function createTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, b BLOB, n, t TEXT)');
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, X'00FF0A22', X'00', 'a'), (2, X'6100FF', 'abc', 'b'),"
            . " (3, X'61FF00', NULL, 'c'), (4, X'01FF', 'x', 'd'), (5, X'27225C', 'y', 'e'),"
            . " (6, X'', 'z', 'f'), (7, NULL, 'w', 'g')"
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
