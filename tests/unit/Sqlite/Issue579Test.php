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
use function str_repeat;

/**
 * The read finds AUTOINCREMENT also next to a long text in quotes: the pattern that removes the
 * texts in quotes failed on a long text, and the read found no AUTOINCREMENT
 *
 * @see https://github.com/phalcon/migrations/issues/579
 */
final class Issue579Test extends AbstractSqliteTestCase
{
    private const DIR   = 'sqlite-test/issue-579';
    private const TABLE = 'issue_579';

    /**
     * A text of 100000 characters, with a doubled quote in it
     */
    private static function longText(): string
    {
        return str_repeat('x', 50000) . "''" . str_repeat('y', 50000);
    }

    public function testGenerateWritesTheAutoIncrement(): void
    {
        $this->createTable();

        $this->generate();

        $this->assertMatchesRegularExpression(
            "/'id',\s*\[[^\]]*'notNull' => true,\s*'autoIncrement' => true,/",
            $this->fileText()
        );
    }

    public function testListColumnsGivesNoAutoIncrementFromALongText(): void
    {
        $this->getPhalconDb()->execute(
            "CREATE TABLE issue_579_text (id INTEGER PRIMARY KEY, t TEXT DEFAULT '"
            . self::longText() . " AUTOINCREMENT')"
        );

        $this->assertFalse($this->getPhalconDb()->listColumns('', 'issue_579_text')['id']->isAutoIncrement());
    }

    public function testListColumnsGivesTheAutoIncrementNextToALongText(): void
    {
        $this->createTable();

        $this->assertTrue($this->getPhalconDb()->listColumns('', self::TABLE)['id']->isAutoIncrement());
    }

    /**
     * A file that an earlier version wrote has no autoIncrement and no notNull: its run keeps the
     * table
     */
    public function testRunOfAnOldFileKeepsTheTable(): void
    {
        $this->createTable();
        $db = $this->getPhalconDb();
        $db->execute('INSERT INTO ' . self::TABLE . " (t) VALUES ('a'), ('b')");
        $this->generate();
        $path = $this->getOutputPath(self::DIR . '/1.0.0/' . self::TABLE . '.php');
        file_put_contents($path, preg_replace("/\s*'(?:notNull|autoIncrement)' => true,/", '', $this->fileText()));
        $before = $this->tableSql();

        $this->runMigration();

        $this->assertSame($before, $this->tableSql());
        $this->assertEquals(
            [['id' => 1, 't' => 'a'], ['id' => 2, 't' => 'b']],
            $db->fetchAll('SELECT id, t FROM ' . self::TABLE . ' ORDER BY id')
        );
    }

    public function testRunOfTheGeneratedFileMakesTheAutoIncrement(): void
    {
        $this->createTable();
        $this->generate();
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration();

        $this->assertStringContainsString('AUTOINCREMENT', $this->tableSql());
    }

    /**
     * A table that a run of an old file made has no AUTOINCREMENT: a run of the new file does not
     * add it
     */
    public function testRunOfTheNewFileAddsNoAutoIncrement(): void
    {
        $this->createTable();
        $this->generate();
        $db = $this->getPhalconDb();
        $db->execute('DROP TABLE ' . self::TABLE);
        $db->execute(
            'CREATE TABLE ' . self::TABLE . " (id INTEGER PRIMARY KEY, t TEXT DEFAULT '" . self::longText() . "')"
        );
        $db->execute('INSERT INTO ' . self::TABLE . " (t) VALUES ('a'), ('b')");
        $before = $this->tableSql();

        $this->runMigration();

        $this->assertSame($before, $this->tableSql());
        $this->assertStringNotContainsString('AUTOINCREMENT', $this->tableSql());
        $this->assertEquals(
            [['id' => 1, 't' => 'a'], ['id' => 2, 't' => 'b']],
            $db->fetchAll('SELECT id, t FROM ' . self::TABLE . ' ORDER BY id')
        );
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INTEGER PRIMARY KEY AUTOINCREMENT, t TEXT DEFAULT '"
            . self::longText() . "')"
        );
    }

    private function fileText(): string
    {
        return (string) file_get_contents($this->getOutputPath(self::DIR . '/1.0.0/' . self::TABLE . '.php'));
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
            ]);
        } finally {
            ob_end_clean();
        }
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

    private function tableSql(): string
    {
        return (string) $this->getPhalconDb()->fetchOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = '" . self::TABLE . "'"
        )['sql'];
    }
}
