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
use function implode;
use function ob_end_clean;
use function ob_start;
use function range;
use function strrev;

/**
 * The data load wrote a value of a column that is not a BLOB column with quote(): a value with a
 * 0x00 byte was cut at that byte, and on PHP 8.5 and later the run stopped. A blob in such a
 * column came back as a text. Now a value of a text column with a 0x00 byte is a cast of a blob
 * literal to a text, and a value of another column with a 0x00 byte, or with bytes that are not
 * valid UTF-8, is a blob literal.
 *
 * @see https://github.com/phalcon/migrations/issues/611
 */
final class Issue611Test extends AbstractSqliteTestCase
{
    private const DIR   = 'sqlite-test/issue-611';
    private const TABLE = 'issue_611';

    /**
     * A BINARY(16) column has the numeric affinity: a blob with a 0x00 byte or with bytes that are
     * not valid UTF-8 comes back as a blob, a blob with valid UTF-8 bytes comes back as a text
     * (#607), a number stays a number, and a value that ends with a backslash does not break the
     * data file
     */
    public function testRunGivesABlobInABinaryColumnBackAsABlob(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, u BINARY(16))');
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, X'00112233445566778899AABBCCDDEEFF'), (2, X'61FF62'),"
            . " (3, X'616263'), (4, 5), (5, X'5C')"
        );

        $this->roundTrip();

        $this->assertSame(
            [
                ['id' => 1, 'u' => '00112233445566778899AABBCCDDEEFF', 'ut' => 'blob'],
                ['id' => 2, 'u' => '61FF62', 'ut' => 'blob'],
                ['id' => 3, 'u' => '616263', 'ut' => 'text'],
                ['id' => 4, 'u' => '35', 'ut' => 'integer'],
                ['id' => 5, 'u' => '5C', 'ut' => 'text'],
            ],
            $db->fetchAll('SELECT id, hex(u) AS u, typeof(u) AS ut FROM ' . self::TABLE . ' ORDER BY id')
        );
    }

    /**
     * A DATETIME column is not a text column: a text with bytes that are not valid UTF-8, or with a
     * 0x00 byte, comes back as a blob with the same bytes. Another text comes back as a text.
     */
    public function testRunGivesATextInADatetimeColumnBackAsABlob(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, d DATETIME)');
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, CAST(X'61FF' AS TEXT)), (2, 'a' || char(0)), (3, '2020-01-01')"
        );

        $this->roundTrip();

        $this->assertSame(
            [
                ['id' => 1, 'd' => '61FF', 'dt' => 'blob'],
                ['id' => 2, 'd' => '6100', 'dt' => 'blob'],
                ['id' => 3, 'd' => '323032302D30312D3031', 'dt' => 'text'],
            ],
            $db->fetchAll('SELECT id, hex(d) AS d, typeof(d) AS dt FROM ' . self::TABLE . ' ORDER BY id')
        );
    }

    /**
     * An INTEGER column can hold a text: a backslash, the text NULL and a backslash at the end come
     * back
     */
    public function testRunGivesATextInAnIntegerColumnBackAsAText(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, n INTEGER)');
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, 'a\\b'), (2, 'NULL'), (3, 'ends\\'), (4, 5)"
        );
        $sql    = 'SELECT id, hex(n) AS n, typeof(n) AS nt FROM ' . self::TABLE . ' ORDER BY id';
        $before = $db->fetchAll($sql);

        $this->roundTrip();

        $this->assertSame(
            [
                ['id' => 1, 'n' => '615C62', 'nt' => 'text'],
                ['id' => 2, 'n' => '4E554C4C', 'nt' => 'text'],
                ['id' => 3, 'n' => '656E64735C', 'nt' => 'text'],
                ['id' => 4, 'n' => '35', 'nt' => 'integer'],
            ],
            $before
        );
        $this->assertSame($before, $db->fetchAll($sql));
    }

    /**
     * A text with a 0x00 byte at the start, in the middle and at the end, a text of one 0x00 byte,
     * and texts with bytes that are not valid UTF-8 come back as texts with the same bytes
     */
    public function testRunGivesATextWithANulByteBackAsAText(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, t TEXT, v VARCHAR(10))');
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, 'a' || char(0) || 'b', char(0)), (2, char(0), 'v'),"
            . " (3, CAST(X'00FF' AS TEXT), 'w' || char(0)), (4, 'plain', CAST(X'61FF' AS TEXT))"
        );
        $sql    = 'SELECT id, hex(t) AS t, typeof(t) AS tt, hex(v) AS v, typeof(v) AS vt FROM ' . self::TABLE
            . ' ORDER BY id';
        $before = $db->fetchAll($sql);

        $this->roundTrip();

        $this->assertSame(
            [
                ['id' => 1, 't' => '610062', 'tt' => 'text', 'v' => '00', 'vt' => 'text'],
                ['id' => 2, 't' => '00', 'tt' => 'text', 'v' => '76', 'vt' => 'text'],
                ['id' => 3, 't' => '00FF', 'tt' => 'text', 'v' => '7700', 'vt' => 'text'],
                ['id' => 4, 't' => '706C61696E', 'tt' => 'text', 'v' => '61FF', 'vt' => 'text'],
            ],
            $before
        );
        $this->assertSame($before, $db->fetchAll($sql));
    }

    /**
     * A text of 1000000 0x00 bytes loads in one statement and keeps each byte
     */
    public function testRunKeepsALongTextWithNulBytes(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, t TEXT)');
        $db->execute('INSERT INTO ' . self::TABLE . ' VALUES (1, CAST(zeroblob(1000000) AS TEXT))');
        $sql = 'SELECT length(CAST(t AS BLOB)) AS l, typeof(t) AS tt, hex(t) = hex(zeroblob(1000000)) AS same FROM '
            . self::TABLE;

        $this->roundTrip();

        $this->assertSame(['l' => 1000000, 'tt' => 'text', 'same' => 1], $db->fetchOne($sql));
    }

    /**
     * Each byte value, in a text column and in a BINARY(16) column
     */
    public function testRunKeepsEachByteValue(): void
    {
        $bytes = implode('', array_map('chr', range(0, 255)));
        $db    = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, t TEXT, u BINARY(16))');
        foreach ([1 => $bytes, 2 => strrev($bytes)] as $id => $value) {
            $hex = bin2hex($value);
            $db->execute(
                'INSERT INTO ' . self::TABLE . ' VALUES (' . $id . ", CAST(X'" . $hex . "' AS TEXT), X'" . $hex . "')"
            );
        }
        $sql    = 'SELECT id, hex(t) AS t, typeof(t) AS tt, hex(u) AS u, typeof(u) AS ut FROM ' . self::TABLE
            . ' ORDER BY id';
        $before = $db->fetchAll($sql);

        $this->roundTrip();

        $this->assertSame(['text', 'blob'], [$before[0]['tt'], $before[0]['ut']]);
        $this->assertSame($before, $db->fetchAll($sql));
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
