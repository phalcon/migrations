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

namespace Phalcon\Migrations\Tests\Unit\Postgresql;

use Phalcon\Migrations\Db\DataFile;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function array_map;
use function bin2hex;
use function implode;
use function iterator_to_array;
use function ob_end_clean;
use function ob_start;
use function range;
use function strrev;

/**
 * PDO gives a BYTEA value as a stream: the data file had the text "Resource id #N" for each
 * value, and a run stored that text. Now the data file has the bytes, and the load writes each
 * value as a hex literal.
 *
 * @see https://github.com/phalcon/migrations/issues/609
 */
final class Issue609Test extends AbstractPostgresqlTestCase
{
    private const DIR   = 'pg-test/issue-609';
    private const TABLE = 'issue_609';

    public function testGenerateWritesTheBytesOfEachValue(): void
    {
        $this->createTable();

        $this->generate();

        $rows = iterator_to_array(
            (new DataFile($this->getOutputPath(self::DIR . '/1.0.0/' . self::TABLE . '.dat')))->read()
        );
        $this->assertSame(['1', "\x00\xff\n\"", 'a'], $rows[0]);
        $this->assertSame(['6', null, 'f'], $rows[5]);
        $this->assertSame(['7', '', 'g'], $rows[6]);
        $this->assertSame(['8', 'NULL', 'h'], $rows[7]);
    }

    public function testRunKeepsALongValue(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, b BYTEA)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (1, decode(repeat('00ff', 500000), 'hex'))");
        $before = $db->fetchOne('SELECT length(b) AS l, md5(b) AS m FROM ' . self::TABLE);

        $this->roundTrip();

        $this->assertSame(1000000, $before['l']);
        $this->assertSame($before, $db->fetchOne('SELECT length(b) AS l, md5(b) AS m FROM ' . self::TABLE));
    }

    /**
     * Each byte value, in both orders
     */
    public function testRunKeepsEachByteValue(): void
    {
        $bytes = implode('', array_map('chr', range(0, 255)));
        $db    = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, b BYTEA)');
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, decode('" . bin2hex($bytes) . "', 'hex')),"
            . " (2, decode('" . bin2hex(strrev($bytes)) . "', 'hex'))"
        );

        $this->roundTrip();

        $this->assertSame(
            [
                ['id' => 1, 'b' => bin2hex($bytes)],
                ['id' => 2, 'b' => bin2hex(strrev($bytes))],
            ],
            $db->fetchAll('SELECT id, encode(b, \'hex\') AS b FROM ' . self::TABLE . ' ORDER BY id')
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
     * With standard_conforming_strings off, a backslash in a text is an escape: the literal has
     * the E prefix, so the bytes are the same. A new connection gets the setting of the role:
     * the run has it, the connection of the test does not.
     */
    public function testRunWithNoStandardConformingStringsKeepsTheBytes(): void
    {
        $this->createTable();
        $before = $this->rows();
        $this->generate();
        $db = $this->getPhalconDb();
        $db->execute('DROP TABLE ' . self::TABLE);
        $db->execute('ALTER ROLE CURRENT_USER SET standard_conforming_strings = off');
        try {
            $this->runMigration();
        } finally {
            $db->execute('ALTER ROLE CURRENT_USER RESET standard_conforming_strings');
        }

        $this->assertSame($before, $this->rows());
    }

    /**
     * A 0x00 byte at the start, in the middle and at the end, bytes that are not valid UTF-8,
     * quotes and a backslash, NULL, an empty value, the bytes of the text NULL, a text, a
     * backslash before a double quote, a carriage return before a line feed, and only a backslash
     */
    private function createTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, b BYTEA, t TEXT)');
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, '\\x00FF0A22', 'a'), (2, '\\x6100FF', 'b'),"
            . " (3, '\\x61FF00', 'c'), (4, '\\x01FF', 'd'), (5, '\\x27225C', 'e'), (6, NULL, 'f'),"
            . " (7, '\\x', 'g'), (8, '\\x4E554C4C', 'h'), (9, '\\x616263', 'i'), (10, '\\x5C22', 'j'),"
            . " (11, '\\x0D0A', 'k'), (12, '\\x5C', 'l')"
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
            'SELECT id, encode(b, \'hex\') AS b, b IS NULL AS n, t FROM ' . self::TABLE . ' ORDER BY id'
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
