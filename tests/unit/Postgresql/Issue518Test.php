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
use function array_values;
use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_replace_callback;
use function sprintf;

/**
 * The default NaN, Infinity or -Infinity of a number column: the read keeps the value
 *
 * @see https://github.com/phalcon/migrations/issues/518
 */
final class Issue518Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_518';

    public function testCreateTableSqlKeepsTheValue(): void
    {
        $this->createTable();
        $schema  = $this->getDefaultSchema();
        $columns = $this->getPhalconDb()->listColumns($schema, self::TABLE);

        $sql = $this->getPhalconDb()->getCreateTableSql(
            'issue_518_copy',
            $schema,
            ['columns' => array_values($columns)]
        )['tables'][0];

        $this->assertStringContainsString('"nan" NUMERIC DEFAULT \'NaN\'', $sql);
        $this->assertStringContainsString('"inf" NUMERIC DEFAULT \'Infinity\'', $sql);
        $this->assertStringContainsString('"ninf" NUMERIC DEFAULT \'-Infinity\'', $sql);
        $this->assertStringContainsString('"nanp" NUMERIC(5,2) DEFAULT \'NaN\'', $sql);
    }

    public function testListColumnsKeepsTheValue(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::TABLE);

        $expected = [
            'nan'  => ['NaN', false],
            'inf'  => ['Infinity', false],
            'ninf' => ['-Infinity', false],
            'nanp' => ['NaN', false],
            'dnan' => ['NaN', false],
            'num'  => [100000.0, false],
            'neg'  => [-1.5, false],
        ];
        foreach ($expected as $name => [$default, $isExpression]) {
            $this->assertSame($default, $columns[$name]->getDefault(), $name);
            $this->assertSame($isExpression, $columns[$name]->isDefaultExpression(), $name);
        }
    }

    /**
     * A table that run creates has a double precision column for REAL (B26),
     * so the run tests do not have a REAL column
     */
    public function testListColumnsKeepsTheValueOfAReal(): void
    {
        $this->getPhalconDb()->execute(
            "CREATE TABLE issue_518_real (id INTEGER, r REAL DEFAULT 'NaN', s REAL DEFAULT '-Infinity')"
        );

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), 'issue_518_real');

        $this->assertSame('NaN', $columns['r']->getDefault());
        $this->assertFalse($columns['r']->isDefaultExpression());
        $this->assertSame('-Infinity', $columns['s']->getDefault());
        $this->assertFalse($columns['s']->isDefaultExpression());
    }

    public function testRunCreatesTableWithTheSameDefaults(): void
    {
        $this->createTable();
        $expected = $this->describeTable();
        $this->generate(__FUNCTION__);

        $this->getPhalconDb()->dropTable(self::TABLE, $this->getDefaultSchema());
        $this->runMigration(__FUNCTION__);

        $this->assertSame($expected, $this->describeTable());
    }

    /**
     * A file of an earlier version has "0" for NaN, Infinity and -Infinity:
     * the run makes the default 0 (upgrade step 37)
     */
    public function testRunOfAnOlderFileSetsZero(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(__FUNCTION__, '/\'default\' => "Infinity",/', '\'default\' => "0",');

        $this->runMigration(__FUNCTION__);

        $this->assertSame("'0'::numeric", array_column($this->describeTable(), 'def', 'name')['inf']);
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER COLUMN', $output);
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            sprintf(
                <<<'SQL'
                CREATE TABLE %s (
                    id   SERIAL PRIMARY KEY,
                    nan  NUMERIC DEFAULT 'NaN',
                    inf  NUMERIC DEFAULT 'Infinity',
                    ninf NUMERIC DEFAULT '-Infinity',
                    nanp NUMERIC(5,2) DEFAULT 'NaN',
                    dnan DOUBLE PRECISION DEFAULT 'NaN',
                    num  NUMERIC DEFAULT '1e5',
                    neg  NUMERIC DEFAULT -1.5
                )
                SQL,
                self::TABLE
            )
        );
    }

    /**
     * The default and the null flag of each column, from the server
     */
    private function describeTable(): array
    {
        return $this->getPhalconDb()->fetchAll(
            sprintf(
                "SELECT column_name AS name, column_default AS def, is_nullable AS nullable
                 FROM information_schema.columns
                 WHERE table_schema = '%s' AND table_name = '%s'
                 ORDER BY ordinal_position",
                $this->getDefaultSchema(),
                self::TABLE
            )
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
     * The default of one column in the form of an earlier version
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
