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
use PHPUnit\Framework\Attributes\DataProvider;

use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_start;
use function preg_replace;
use function str_repeat;

/**
 * The read finds AUTOINCREMENT only out of texts, names in quotes and comments: a quote in a
 * name or a comment hid the keyword, and the word in a name or a comment gave it to a table that
 * has none
 *
 * @see https://github.com/phalcon/migrations/issues/586
 */
final class Issue586Test extends AbstractSqliteTestCase
{
    private const DIR   = 'sqlite-test/issue-586';
    private const TABLE = 'issue_586';

    /**
     * @return array<string, array{0: string}>
     */
    public static function autoIncrementProvider(): array
    {
        return [
            'a quote in a name'               => [
                "(\"it's\" TEXT DEFAULT 'x', id INTEGER PRIMARY KEY AUTOINCREMENT, y TEXT DEFAULT 'z')",
            ],
            'a quote in a line comment'       => [
                "(a TEXT, -- don't\n id INTEGER PRIMARY KEY AUTOINCREMENT, y TEXT DEFAULT 'z')",
            ],
            'a quote in a block comment'      => [
                "(a TEXT /* don't */, id INTEGER PRIMARY KEY AUTOINCREMENT, y TEXT DEFAULT 'z')",
            ],
            'a quote in back quotes'          => [
                "(`it's` TEXT, id INTEGER PRIMARY KEY AUTOINCREMENT, y TEXT DEFAULT 'z')",
            ],
            'a quote in brackets'             => [
                "([it's] TEXT, id INTEGER PRIMARY KEY AUTOINCREMENT, y TEXT DEFAULT 'z')",
            ],
            'lower case after a quote'        => [
                "(\"it's\" TEXT, id INTEGER PRIMARY KEY autoincrement, y TEXT DEFAULT 'z')",
            ],
            'a line comment start in a text'  => ["(y TEXT DEFAULT '--', id INTEGER PRIMARY KEY AUTOINCREMENT)"],
            'a block comment start in a name' => ['("/*" TEXT, id INTEGER PRIMARY KEY AUTOINCREMENT)'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function noAutoIncrementProvider(): array
    {
        return [
            'a block comment'            => ['(id INTEGER PRIMARY KEY /* AUTOINCREMENT */, y TEXT)'],
            'a line comment'             => ["(id INTEGER PRIMARY KEY, -- AUTOINCREMENT\n y TEXT)"],
            'a name in double quotes'    => ['(id INTEGER PRIMARY KEY, "AUTOINCREMENT" TEXT)'],
            'a name in back quotes'      => ['(id INTEGER PRIMARY KEY, `AUTOINCREMENT` TEXT)'],
            'a name in brackets'         => ['(id INTEGER PRIMARY KEY, [AUTOINCREMENT] TEXT)'],
            'a text'                     => ["(id INTEGER PRIMARY KEY, y TEXT DEFAULT 'AUTOINCREMENT')"],
            'a name with a dollar sign'  => ['(id INTEGER PRIMARY KEY, x$autoincrement TEXT)'],
            'a name with a byte over 7F' => ["(id INTEGER PRIMARY KEY, \u{e9}autoincrement TEXT)"],
        ];
    }

    public function testGenerateWritesTheAutoIncrement(): void
    {
        $this->createTable(self::autoIncrementProvider()['a quote in a name'][0]);

        $this->generate();

        $this->assertMatchesRegularExpression(
            "/'id',\s*\[[^\]]*'notNull' => true,\s*'autoIncrement' => true,/",
            $this->fileText()
        );
    }

    #[DataProvider('noAutoIncrementProvider')]
    public function testListColumnsGivesNoAutoIncrement(string $columns): void
    {
        $this->createTable($columns);

        $this->assertFalse($this->getPhalconDb()->listColumns('', self::TABLE)['id']->isAutoIncrement());
    }

    #[DataProvider('autoIncrementProvider')]
    public function testListColumnsGivesTheAutoIncrement(string $columns): void
    {
        $this->createTable($columns);

        $this->assertTrue($this->getPhalconDb()->listColumns('', self::TABLE)['id']->isAutoIncrement());
    }

    /**
     * The pattern of a comment is possessive: else it fails on a long comment
     */
    public function testListColumnsGivesTheAutoIncrementAfterALongComment(): void
    {
        $this->createTable('(a TEXT /* ' . str_repeat('x', 1000000) . ' */, id INTEGER PRIMARY KEY AUTOINCREMENT)');

        $this->assertTrue($this->getPhalconDb()->listColumns('', self::TABLE)['id']->isAutoIncrement());
    }

    /**
     * A file that an earlier version wrote has autoIncrement and notNull: its run keeps the table
     */
    public function testRunOfAnOldFileKeepsTheTable(): void
    {
        $this->createTable(self::noAutoIncrementProvider()['a name in double quotes'][0]);
        $db = $this->getPhalconDb();
        $db->execute('INSERT INTO ' . self::TABLE . " (\"AUTOINCREMENT\") VALUES ('a'), ('b')");
        $this->generate();
        $path = $this->getOutputPath(self::DIR . '/1.0.0/' . self::TABLE . '.php');
        file_put_contents(
            $path,
            preg_replace(
                "/('id',\s*\[\s*'type' => Column::TYPE_INTEGER,)/",
                "\$1\n                        'notNull' => true,\n                        'autoIncrement' => true,",
                $this->fileText()
            )
        );
        $this->assertStringContainsString("'autoIncrement' => true", $this->fileText());
        $before = $this->tableSql();

        $this->runMigration();

        $this->assertSame($before, $this->tableSql());
        $this->assertEquals(
            [['id' => 1, 'AUTOINCREMENT' => 'a'], ['id' => 2, 'AUTOINCREMENT' => 'b']],
            $db->fetchAll('SELECT id, "AUTOINCREMENT" FROM ' . self::TABLE . ' ORDER BY id')
        );
    }

    public function testRunOfTheGeneratedFileMakesNoAutoIncrement(): void
    {
        $this->createTable(self::noAutoIncrementProvider()['a name in double quotes'][0]);
        $this->generate();
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration();

        $this->assertDoesNotMatchRegularExpression('/(?<!")AUTOINCREMENT(?!")/', $this->tableSql());
    }

    /**
     * A table that a run of an old file made has AUTOINCREMENT: a run of the new file keeps it
     */
    public function testRunOfTheNewFileKeepsTheAutoIncrement(): void
    {
        $this->createTable(self::noAutoIncrementProvider()['a name in double quotes'][0]);
        $this->generate();
        $db = $this->getPhalconDb();
        $db->execute('DROP TABLE ' . self::TABLE);
        $this->createTable('(id INTEGER PRIMARY KEY AUTOINCREMENT, "AUTOINCREMENT" TEXT)');
        $db->execute('INSERT INTO ' . self::TABLE . " (\"AUTOINCREMENT\") VALUES ('a'), ('b')");
        $before = $this->tableSql();

        $this->runMigration();

        $this->assertSame($before, $this->tableSql());
        $this->assertEquals(
            [['id' => 1, 'AUTOINCREMENT' => 'a'], ['id' => 2, 'AUTOINCREMENT' => 'b']],
            $db->fetchAll('SELECT id, "AUTOINCREMENT" FROM ' . self::TABLE . ' ORDER BY id')
        );
    }

    private function createTable(string $columns): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' ' . $columns);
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
