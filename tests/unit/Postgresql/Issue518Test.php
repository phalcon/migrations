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
    private const REAL_TABLE = 'issue_518_real';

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
            // A NUMERIC default is the text of the database (#528)
            'num'  => ['100000', false],
            'neg'  => ['-1.5', false],
        ];
        foreach ($expected as $name => [$default, $isExpression]) {
            $this->assertSame($default, $columns[$name]->getDefault(), $name);
            $this->assertSame($isExpression, $columns[$name]->isDefaultExpression(), $name);
        }
    }

    /**
     * A REAL column that run creates or changes is double precision (B26), so
     * the REAL columns have their own table
     */
    public function testListColumnsKeepsTheValueOfAReal(): void
    {
        $this->createRealTable();

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::REAL_TABLE);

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

    /**
     * The same for a REAL column (B26, upgrade step 37). The column keeps its type: the normal
     * form of REAL is the type of the file (#541).
     */
    public function testRunOfAnOlderFileSetsZeroForAReal(): void
    {
        $this->createRealTable();
        $this->generate(__FUNCTION__, self::REAL_TABLE);
        $this->writeOlderFile(__FUNCTION__, '/\'default\' => "NaN",/', '\'default\' => "0",', self::REAL_TABLE);

        $this->runMigration(__FUNCTION__);

        $this->assertSame(
            "'0'::real",
            array_column($this->describeTable(self::REAL_TABLE), 'def', 'name')['r']
        );
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER COLUMN', $output);
    }

    public function testRunOfTheGeneratedFileChangesNoRealColumn(): void
    {
        $this->createRealTable();
        $this->generate(__FUNCTION__, self::REAL_TABLE);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER COLUMN', $output);
    }

    private function createRealTable(): void
    {
        $this->getPhalconDb()->execute(
            sprintf(
                "CREATE TABLE %s (id INTEGER, r REAL DEFAULT 'NaN', s REAL DEFAULT '-Infinity')",
                self::REAL_TABLE
            )
        );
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
    private function describeTable(string $table = self::TABLE): array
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

    private function generate(string $name, string $table = self::TABLE): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($name),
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
    private function writeOlderFile(string $name, string $pattern, string $older, string $table = self::TABLE): void
    {
        $file = $this->getOutputPath($name) . '/1.0.0/' . $table . '.php';
        file_put_contents(
            $file,
            (string) preg_replace_callback($pattern, static fn(): string => $older, (string) file_get_contents($file))
        );
    }
}
