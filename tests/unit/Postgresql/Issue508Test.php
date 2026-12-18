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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function array_column;
use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;
use function str_replace;

/**
 * A function default, for example pg_backend_pid(): the read keeps its text
 *
 * @see https://github.com/phalcon/migrations/issues/508
 */
final class Issue508Test extends AbstractPostgresqlTestCase
{
    public function testListColumnsKeepsAFunctionDefaultWithACast(): void
    {
        $table = 'issue_508_cast';
        $this->createTable($table);

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), $table);

        // The server shows each function with a cast
        $this->assertSame("abs('-5'::integer)", $columns['neg']->getDefault());
        $this->assertTrue($columns['neg']->isDefaultExpression());
        $this->assertSame("timezone('utc'::text, now())", $columns['stamp']->getDefault());
        $this->assertTrue($columns['stamp']->isDefaultExpression());
    }

    public function testListColumnsKeepsTheFunctionDefaultOfAFloatColumn(): void
    {
        $table = 'issue_508_float';
        $this->createTable($table);

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), $table);

        $this->assertSame('random()', $columns['rate']->getDefault());
        $this->assertTrue($columns['rate']->isDefaultExpression());
    }

    public function testListColumnsKeepsTheFunctionDefaultOfAnIntegerColumn(): void
    {
        $table = 'issue_508_read';
        $this->createTable($table);

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), $table);

        $this->assertSame('pg_backend_pid()', $columns['pid']->getDefault());
        $this->assertTrue($columns['pid']->isDefaultExpression());
        // A plain number is not an expression, and a serial column has no default
        $this->assertSame(5, $columns['qty']->getDefault());
        $this->assertFalse($columns['qty']->isDefaultExpression());
        $this->assertNull($columns['id']->getDefault());
        $this->assertTrue($columns['id']->isAutoIncrement());
    }

    public function testRunAppliesTheFunctionDefaults(): void
    {
        $table = 'issue_508_change';
        $this->createTable($table);
        $expected = $this->describeTable($table);
        $this->generate($table);

        // The database at another version: no defaults
        $this->getPhalconDb()->execute(
            sprintf(
                'ALTER TABLE %s ALTER COLUMN pid DROP DEFAULT, ALTER COLUMN neg DROP DEFAULT,
                 ALTER COLUMN stamp DROP DEFAULT',
                $table
            )
        );

        $this->runMigration($table);

        $this->assertSame($expected, $this->describeTable($table));
    }

    public function testRunCreatesTableWithTheFunctionDefaults(): void
    {
        $table = 'issue_508_create';
        $this->createTable($table);
        $expected = $this->describeTable($table);
        $this->generate($table);

        $this->getPhalconDb()->dropTable($table, $this->getDefaultSchema());
        $this->runMigration($table);

        $this->assertSame($expected, $this->describeTable($table));
    }

    /**
     * A file of an earlier version has the default "0" for the column: the
     * file wins (upgrade step 31)
     */
    public function testRunOfAnOlderFileChangesTheFunctionDefaultToZero(): void
    {
        $table = 'issue_508_older';
        $this->createTable($table);
        $this->generate($table);

        $file = $this->getOutputPath($table) . '/1.0.0/' . $table . '.php';
        file_put_contents(
            $file,
            str_replace("'default' => \"pg_backend_pid()\"", "'default' => \"0\"", (string) file_get_contents($file))
        );

        $this->runMigration($table);

        $this->assertSame('0', array_column($this->describeTable($table), 'def', 'name')['pid']);
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $table = 'issue_508_same';
        $this->createTable($table);
        $this->generate($table);

        $output = $this->runMigration($table);

        $this->assertStringNotContainsString('ALTER COLUMN', $output);
    }

    private function createTable(string $table): void
    {
        $this->getPhalconDb()->execute(
            sprintf(
                "CREATE TABLE %s (
                    id    SERIAL PRIMARY KEY,
                    pid   INTEGER NOT NULL DEFAULT pg_backend_pid(),
                    rate  REAL DEFAULT random(),
                    qty   INTEGER DEFAULT 5,
                    neg   INTEGER DEFAULT abs(-5),
                    stamp TIMESTAMP DEFAULT timezone('utc', now())
                )",
                $table
            )
        );
    }

    /**
     * The default and the null flag of each column, from the server
     */
    private function describeTable(string $table): array
    {
        return $this->getPhalconDb()->fetchAll(
            sprintf(
                "SELECT column_name AS name, column_default AS def, is_nullable AS nullable
                 FROM information_schema.columns
                 WHERE table_schema = '%s' AND table_name = '%s'
                 ORDER BY ordinal_position",
                $this->getDefaultSchema(),
                $table
            )
        );
    }

    /**
     * Each test uses its own table, because the class name comes from the
     * table name.
     */
    private function generate(string $table): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($table),
                'tableName'     => $table,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The output of the run, with the SQL that it sends
     */
    private function runMigration(string $table): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath($table),
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }
}
