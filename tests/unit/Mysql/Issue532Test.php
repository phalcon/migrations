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
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use ReflectionMethod;

use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_replace;
use function sprintf;

/**
 * A text default in parentheses with CURRENT_TIMESTAMP in it is an expression default. MySQL
 * shows a function call in an expression as now(), so CURRENT_TIMESTAMP in an expression is a
 * text.
 *
 * @see https://github.com/phalcon/migrations/issues/532
 */
final class Issue532Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_532';

    /**
     * Only the time function itself is the plain default: an expression with the name of the
     * function at its end is an expression
     */
    public function testBuildColumnOfAnExpressionThatEndsWithTheFunctionName(): void
    {
        $method = new ReflectionMethod($this->getPhalconDb(), 'buildColumn');

        /** @var Column $column */
        $column = $method->invoke(
            $this->getPhalconDb(),
            [
                'name'                  => 'txt',
                'type'                  => 'varchar',
                'default_value'         => 'x CURRENT_TIMESTAMP',
                'is_default_expression' => 1,
            ],
            true,
            null
        );

        $this->assertSame('x CURRENT_TIMESTAMP', $column->getDefault());
        $this->assertTrue($column->isDefaultExpression());
    }

    public function testListColumnsKeepsTheTextExpressions(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $expressions = [
            't_name' => "_utf8mb4'CURRENT_TIMESTAMP'",
            'v_name' => "_utf8mb4'current_timestamp'",
            'v_in'   => "_utf8mb4'Not CURRENT_TIMESTAMP'",
            'v_abc'  => "_utf8mb4'abc'",
            'v_cat'  => "concat(_utf8mb4'CURRENT_TIMESTAMP',_utf8mb4'x')",
            'v_now'  => 'now()',
            'dt_add' => '(now() + interval 1 day)',
        ];
        foreach ($expressions as $name => $default) {
            $this->assertSame($default, $columns[$name]->getDefault(), $name);
            $this->assertTrue($columns[$name]->isDefaultExpression(), $name);
        }

        // The time function stays the plain default (#339)
        $this->assertSame('CURRENT_TIMESTAMP', $columns['dt']->getDefault());
        $this->assertFalse($columns['dt']->isDefaultExpression());
        $this->assertSame('CURRENT_TIMESTAMP(6)', $columns['dt6']->getDefault());
        $this->assertFalse($columns['dt6']->isDefaultExpression());
    }

    public function testRunCreatesTableWithTheSameDefaults(): void
    {
        $this->createTable();
        $expected = $this->describeTable();
        $this->generate(__FUNCTION__);

        $this->getPhalconDb()->dropTable(self::TABLE, $_ENV['MYSQL_TEST_DB_DATABASE']);
        $this->runMigration(__FUNCTION__);

        $this->assertSame($expected, $this->describeTable());
        $this->getPhalconDb()->execute(sprintf('INSERT INTO %s (id) VALUES (1)', self::TABLE));
        $row = $this->getPhalconDb()->fetchOne(sprintf('SELECT t_name, v_name, v_in, v_cat FROM %s', self::TABLE));
        $this->assertSame(
            [
                't_name' => 'CURRENT_TIMESTAMP',
                'v_name' => 'current_timestamp',
                'v_in'   => 'Not CURRENT_TIMESTAMP',
                'v_cat'  => 'CURRENT_TIMESTAMPx',
            ],
            $row
        );
    }

    /**
     * A file of an earlier version has no default for such a column: the run removes the
     * default (upgrade step 54)
     */
    public function testRunOfAnOlderFileRemovesTheDefault(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $file  = $this->getOutputPath(__FUNCTION__) . '/1.0.0/' . self::TABLE . '.php';
        $count = 0;
        $code  = preg_replace(
            '/\'default\' => "_utf8mb4\'CURRENT_TIMESTAMP\'",\s*\'defaultExpression\' => true,\s*/',
            '',
            (string) file_get_contents($file),
            -1,
            $count
        );
        $this->assertSame(1, $count);
        file_put_contents($file, $code);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringContainsString('CHANGE COLUMN `t_name`', $output);
        $this->assertNull($this->describeTable()[1]['def']);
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
                    id     INT NOT NULL PRIMARY KEY,
                    t_name TEXT DEFAULT ('CURRENT_TIMESTAMP'),
                    v_name VARCHAR(30) DEFAULT ('current_timestamp'),
                    v_in   VARCHAR(30) DEFAULT ('Not CURRENT_TIMESTAMP'),
                    v_abc  VARCHAR(30) DEFAULT ('abc'),
                    v_cat  VARCHAR(30) DEFAULT (CONCAT('CURRENT_TIMESTAMP', 'x')),
                    v_now  VARCHAR(30) DEFAULT (now()),
                    dt     DATETIME DEFAULT CURRENT_TIMESTAMP,
                    dt6    DATETIME(6) DEFAULT CURRENT_TIMESTAMP(6),
                    dt_add DATETIME DEFAULT (CURRENT_TIMESTAMP + INTERVAL 1 DAY)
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
}
