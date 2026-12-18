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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Exception\FailedToModifyColumn;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use ReflectionMethod;

use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_replace_callback;
use function sprintf;

/**
 * An expression default: DEFAULT_GENERATED in extra, and column_default with
 * a backslash before each quote and each backslash
 *
 * @see https://github.com/phalcon/migrations/issues/511
 */
final class Issue511Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_511';

    /**
     * A text that is correct UTF-8, for example from another version of
     * MySQL, does not change
     */
    public function testBuildColumnKeepsAnExpressionInCorrectUtf8(): void
    {
        $method = new ReflectionMethod($this->getPhalconDb(), 'buildColumn');

        foreach (["_utf8mb4\\'日本\\'" => "_utf8mb4'日本'", "_utf8mb4\\'é\\'" => "_utf8mb4'é'"] as $raw => $expected) {
            /** @var Column $column */
            $column = $method->invoke(
                $this->getPhalconDb(),
                ['name' => 'txt', 'type' => 'varchar', 'default_value' => $raw, 'is_default_expression' => 1],
                true,
                null
            );

            $this->assertSame($expected, $column->getDefault());
        }
    }

    /**
     * A row with no flag, for example from an override of getListColumnSql(),
     * keeps the text of its default
     */
    public function testBuildColumnOfARowWithNoFlagKeepsTheText(): void
    {
        $method = new ReflectionMethod($this->getPhalconDb(), 'buildColumn');

        /** @var Column $column */
        $column = $method->invoke(
            $this->getPhalconDb(),
            ['name' => 'txt', 'type' => 'varchar', 'default_value' => "it\\'s"],
            true,
            null
        );

        $this->assertSame("it\\'s", $column->getDefault());
        $this->assertFalse($column->isDefaultExpression());
    }

    public function testListColumnsKeepsTheExpressionDefaults(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $expected = [
            'num'   => ['floor((rand() * 10))', true],
            'txt'   => [
                <<<'SQL'
                concat(_utf8mb4'it\'s',_utf8mb4'\\n')
                SQL,
                true,
            ],
            'blb'   => ["_utf8mb4'abc'", true],
            'day'   => ['curdate()', true],
            'lit'   => ['floor(1)', false],
            'stamp' => ['CURRENT_TIMESTAMP', false],
            'dnow'  => ['now()', true],
            'bnow'  => ['now()', true],
            'uni'   => ["_utf8mb4'é€日本'", true],
        ];
        foreach ($expected as $name => [$default, $isExpression]) {
            $this->assertSame($default, $columns[$name]->getDefault(), $name);
            $this->assertSame($isExpression, $columns[$name]->isDefaultExpression(), $name);
        }
    }

    public function testRunCreatesTableWithTheSameDefaults(): void
    {
        $this->createTable();
        $expected = $this->describeTable();
        $this->generate(__FUNCTION__);

        $this->getPhalconDb()->dropTable(self::TABLE, $_ENV['MYSQL_TEST_DB_DATABASE']);
        $this->runMigration(__FUNCTION__);

        $this->assertSame($expected, $this->describeTable());
    }

    /**
     * A file of an earlier version has the default 0 for the number column:
     * the file wins (upgrade step 34)
     */
    public function testRunOfAnOlderFileChangesTheDefault(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(
            __FUNCTION__,
            '/\'default\' => "floor\(\(rand\(\) \* 10\)\)",\s*\'defaultExpression\' => true,/',
            '\'default\' => "0",'
        );

        $this->runMigration(__FUNCTION__);

        $columns = $this->describeTable();
        $this->assertSame(['name' => 'num', 'def' => '0', 'extra' => ''], $columns[1]);
    }

    /**
     * A file of an earlier version has the text of column_default for the TEXT
     * column: MySQL does not accept a text default there (upgrade step 34)
     */
    public function testRunOfAnOlderFileStopsOnATextColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(
            __FUNCTION__,
            '/\'default\' => "_utf8mb4\'abc\'",\s*\'defaultExpression\' => true,/',
            <<<'PHP'
            'default' => "_utf8mb4\\'abc\\'",
            PHP
        );

        $this->expectException(FailedToModifyColumn::class);

        $this->runMigration(__FUNCTION__);
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            sprintf(
                <<<'SQL'
                CREATE TABLE %s (
                    id    INT NOT NULL PRIMARY KEY,
                    num   INT DEFAULT (FLOOR(RAND() * 10)),
                    txt   VARCHAR(20) DEFAULT (CONCAT('it''s', '\\n')),
                    blb   TEXT DEFAULT ('abc'),
                    day   DATE DEFAULT (CURRENT_DATE),
                    lit   VARCHAR(20) DEFAULT 'floor(1)',
                    stamp TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                    dnow  DATE DEFAULT (NOW()),
                    bnow  BIGINT DEFAULT (NOW()),
                    uni   VARCHAR(20) DEFAULT ('é€日本')
                )
                SQL,
                self::TABLE
            )
        );
    }

    /**
     * The default and the extra of each column, from the server
     */
    private function describeTable(): array
    {
        return $this->getPhalconDb()->fetchAll(
            "SELECT column_name AS name, column_default AS def, extra AS extra
             FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = '" . self::TABLE . "'
             ORDER BY ordinal_position"
        );
    }

    private function generate(string $name): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($name),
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
    private function runMigration(string $name): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath($name),
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * The default of one column in the form of an earlier version: no flag
     */
    private function writeOlderFile(string $name, string $pattern, string $older): void
    {
        $file = $this->getOutputPath($name) . '/1.0.0/' . self::TABLE . '.php';
        file_put_contents(
            $file,
            (string) preg_replace_callback($pattern, static fn(): string => $older, (string) file_get_contents($file))
        );
    }
}
