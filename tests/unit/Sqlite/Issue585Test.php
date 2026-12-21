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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function str_repeat;
use function str_replace;
use function var_export;

/**
 * The read gives a long default text as a text: the pattern of the text failed on a text of 8190
 * bytes or more, and the read gave an expression with the quotes
 *
 * @see https://github.com/phalcon/migrations/issues/585
 */
final class Issue585Test extends AbstractSqliteTestCase
{
    private const DIR   = 'sqlite-test/issue-585';
    private const TABLE = 'issue_585';

    /**
     * The quote of the default and the text, with one quote in a long text
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function textProvider(): array
    {
        return [
            'single quote'                     => ["'", self::longText("'")],
            'double quote'                     => ['"', self::longText('"')],
            'backtick'                         => ['`', self::longText('`')],
            'single quote, 8190 bytes'         => ["'", str_repeat('x', 8190)],
            'single quote, the time function'  => ["'", str_repeat('x', 10000) . ' CURRENT_TIMESTAMP'],
        ];
    }

    /**
     * A text of 100001 characters, with the quote in it
     */
    private static function longText(string $quote): string
    {
        return str_repeat('x', 50000) . $quote . str_repeat('y', 50000);
    }

    public function testGenerateWritesThePlainText(): void
    {
        $this->createTable("'", self::longText("'"));

        $this->generate();

        $text = $this->fileText();
        $this->assertMatchesRegularExpression("/'t',\s*\[[^\]]*'default' => \"x{100}/", $text);
        $this->assertStringNotContainsString("'defaultExpression' => true", $text);
    }

    /**
     * A name in [] is a text too (#511): the other pattern of the read
     */
    public function testListColumnsGivesALongTextInBrackets(): void
    {
        $text = str_repeat('x', 100000);
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, t TEXT DEFAULT [' . $text . '])'
        );

        $column = $this->getPhalconDb()->listColumns('', self::TABLE)['t'];

        $this->assertSame($text, $column->getDefault());
        $this->assertFalse($column->isDefaultExpression());
    }

    #[DataProvider('textProvider')]
    public function testListColumnsGivesTheLongText(string $quote, string $text): void
    {
        $this->createTable($quote, $text);

        $column = $this->getPhalconDb()->listColumns('', self::TABLE)['t'];

        $this->assertSame($text, $column->getDefault());
        $this->assertFalse($column->isDefaultExpression());
    }

    /**
     * A file that an earlier version wrote has the text in quotes as an expression: its run
     * keeps the live table
     */
    public function testRunOfAnOldFileKeepsTheLiveTable(): void
    {
        $this->createTable("'", str_repeat('x', 10000));
        $before = $this->tableSql();
        $this->writeOldFile();

        $output = $this->runMigration();

        $this->assertStringNotContainsString('ALTER TABLE', $output);
        $this->assertSame($before, $this->tableSql());
    }

    /**
     * A file that an earlier version wrote: a table that its run makes has the same default value
     */
    public function testRunOfAnOldFileMakesTheDefault(): void
    {
        $this->writeOldFile();

        $this->runMigration();

        $db = $this->getPhalconDb();
        $db->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');
        $this->assertSame(str_repeat('x', 10000), $db->fetchOne('SELECT t FROM ' . self::TABLE)['t']);
    }

    public function testRunOfTheGeneratedFileMakesTheTextDefault(): void
    {
        $this->createTable("'", self::longText("'"));
        $this->generate();
        $db = $this->getPhalconDb();
        $db->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration();

        $this->assertStringNotContainsString("DEFAULT ('", $this->tableSql());
        $db->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');
        $this->assertSame(self::longText("'"), $db->fetchOne('SELECT t FROM ' . self::TABLE)['t']);
    }

    /**
     * The table with the text as the default, in the quote; a quote in the text is two quotes
     */
    private function createTable(string $quote, string $text): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, t TEXT DEFAULT ' . $quote
            . str_replace($quote, $quote . $quote, $text) . $quote . ')'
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

    /**
     * The output of the run, with the SQL that it sends
     */
    private function runMigration(): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath(self::DIR),
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    private function tableSql(): string
    {
        return (string) $this->getPhalconDb()->fetchOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = '" . self::TABLE . "'"
        )['sql'];
    }

    /**
     * The file of the table as an earlier version wrote it: the text in quotes, as an expression
     */
    private function writeOldFile(): void
    {
        $t = var_export([
            'type'              => Column::TYPE_TEXT,
            'default'           => "'" . str_repeat('x', 10000) . "'",
            'defaultExpression' => true,
        ], true);
        $dir = $this->getOutputDir(self::DIR) . '/1.0.0';
        mkdir($dir);
        file_put_contents(
            $dir . '/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n"
            . "            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),\n"
            . "            new Column('t', " . $t . "),\n"
            . "        ]]);\n    }\n};\n"
        );
    }
}
