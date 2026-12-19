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

namespace Phalcon\Migrations\Tests\Unit\Mysql;

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;

use function file_get_contents;
use function ob_end_clean;
use function ob_start;
use function preg_match_all;
use function preg_split;

use const PREG_SPLIT_NO_EMPTY;

/**
 * The data of a table with a generated column: the database calculates the value of the
 * generated column, so the data file has no field of it
 *
 * @see https://github.com/phalcon/migrations/issues/543
 */
final class Issue543Test extends AbstractMysqlTestCase
{
    private const ROWS = [
        ['id' => 1, 'a' => 5, 'b' => 10, 'c' => 6],
        ['id' => 2, 'a' => 7, 'b' => 14, 'c' => 8],
    ];

    private const TABLE = 'issue_543';

    public function testGenerateWritesNoDataOfAGeneratedColumn(): void
    {
        $this->generate(__FUNCTION__);
        $dir = $this->getOutputPath(__FUNCTION__) . '/1.0.0/' . self::TABLE;

        $this->assertSame("1,5\n2,7\n", file_get_contents($dir . '.dat'));

        $code = (string) file_get_contents($dir . '.php');
        $this->assertGreaterThan(
            0,
            preg_match_all('/batchInsert\(self::TABLE_NAME, \[([^\]]*)\]\)/', $code, $matches)
        );
        foreach ($matches[1] as $fields) {
            $this->assertSame(["'id'", "'a'"], preg_split('/[\s,]+/', $fields, -1, PREG_SPLIT_NO_EMPTY));
        }
    }

    public function testRunCreatesTableAndLoadsTheData(): void
    {
        $this->generate(__FUNCTION__);
        $db = $this->getPhalconDb();
        $db->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration(__FUNCTION__);

        $this->assertEquals(self::ROWS, $db->fetchAll('SELECT id, a, b, c FROM ' . self::TABLE . ' ORDER BY id'));
        $this->assertSame(
            [
                ['name' => 'b', 'extra' => 'VIRTUAL GENERATED'],
                ['name' => 'c', 'extra' => 'STORED GENERATED'],
            ],
            $db->fetchAll(
                "SELECT column_name AS name, extra AS extra FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = '" . self::TABLE . "'
                 AND column_name IN ('b', 'c') ORDER BY ordinal_position"
            )
        );
    }

    /**
     * The table has its generated columns and no rows: the run loads the data file
     */
    public function testRunLoadsTheDataIntoTheTable(): void
    {
        $this->generate(__FUNCTION__);
        $db = $this->getPhalconDb();
        $db->execute('DELETE FROM ' . self::TABLE);

        $this->runMigration(__FUNCTION__);

        $this->assertEquals(self::ROWS, $db->fetchAll('SELECT id, a, b, c FROM ' . self::TABLE . ' ORDER BY id'));
    }

    /**
     * The export query lists the columns, so the data file also has an INVISIBLE column
     */
    public function testRunLoadsTheDataOfAnInvisibleColumn(): void
    {
        $table = 'issue_543_invisible';
        $db    = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE ' . $table . ' (id INT PRIMARY KEY, a INT, i INT INVISIBLE, b INT AS (a * 2) VIRTUAL)'
        );
        $db->execute('INSERT INTO ' . $table . ' (id, a, i) VALUES (1, 5, 9)');
        $this->generateFiles(__FUNCTION__, $table);
        $file = $this->getOutputPath(__FUNCTION__) . '/1.0.0/' . $table . '.dat';
        $this->assertSame("1,5,9\n", file_get_contents($file));
        $db->execute('DELETE FROM ' . $table);

        $this->runMigration(__FUNCTION__);

        $this->assertEquals(
            [['id' => 1, 'a' => 5, 'i' => 9, 'b' => 10]],
            $db->fetchAll('SELECT id, a, i, b FROM ' . $table)
        );
    }

    /**
     * The table with two rows, and the files of generate with the data
     */
    private function generate(string $name): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE ' . self::TABLE
            . ' (id INT PRIMARY KEY, a INT, b INT AS (a * 2) VIRTUAL, c INT AS (a + 1) STORED)'
        );
        $db->execute('INSERT INTO ' . self::TABLE . ' (id, a) VALUES (1, 5), (2, 7)');

        $this->generateFiles($name, self::TABLE);
    }

    /**
     * The files of generate with the data
     */
    private function generateFiles(string $name, string $table): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($name),
                'tableName'     => $table,
                'version'       => '1.0.0',
                'exportData'    => 'always',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    private function runMigration(string $name): void
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath($name),
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
