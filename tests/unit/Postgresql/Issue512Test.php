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

use Phalcon\Migrations\Exception\FailedToCreateTable;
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
 * An expression default that is not one function call: the read keeps its text
 *
 * @see https://github.com/phalcon/migrations/issues/512
 */
final class Issue512Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_512';

    public function testCreateTableSqlHasTheExpressions(): void
    {
        $this->createTable();
        $schema  = $this->getDefaultSchema();
        $columns = $this->getPhalconDb()->listColumns($schema, self::TABLE);

        $sql = $this->getPhalconDb()->getCreateTableSql(
            'issue_512_copy',
            $schema,
            ['columns' => array_values($columns)]
        )['tables'][0];

        $this->assertStringContainsString('"sum" INTEGER DEFAULT (1 + 2)', $sql);
        $this->assertStringContainsString('"today" DATE DEFAULT CURRENT_DATE', $sql);
        $this->assertStringContainsString('"quoted" TEXT DEFAULT \'(1 + 2)\'', $sql);
    }

    /**
     * The file is also for MySQL and SQLite, which do not take the text "true"
     *
     * @see https://github.com/phalcon/migrations/issues/687
     */
    public function testGenerateWritesABooleanDefaultAsANumber(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $file = (string) file_get_contents($this->getOutputPath(__FUNCTION__) . '/1.0.0/' . self::TABLE . '.php');

        $this->assertMatchesRegularExpression("/TYPE_BOOLEAN,\s*'default' => \"1\",/", $file);
        $this->assertMatchesRegularExpression("/TYPE_BOOLEAN,\s*'default' => \"0\",/", $file);
    }

    /**
     * The server shows a quote in a text as two quotes: 'it''s'::text. The
     * value of the read is #517.
     */
    public function testListColumnsGivesNoFlagToATextWithAQuote(): void
    {
        $this->getPhalconDb()->execute("CREATE TABLE issue_512_quote (id INTEGER, q TEXT DEFAULT 'it''s')");

        $column = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), 'issue_512_quote')['q'];

        $this->assertFalse($column->isDefaultExpression());
    }

    public function testListColumnsKeepsATextWithANewLine(): void
    {
        $this->getPhalconDb()->execute("CREATE TABLE issue_512_nl (id INTEGER, nl TEXT DEFAULT E'a\\nb')");

        $column = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), 'issue_512_nl')['nl'];

        $this->assertSame("a\nb", $column->getDefault());
        $this->assertFalse($column->isDefaultExpression());
    }

    public function testListColumnsKeepsTheExpressionDefaults(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::TABLE);

        $expected = [
            'sum'    => ['(1 + 2)', true],
            'pid'    => ['(pg_backend_pid() + 1)', true],
            'day'    => ['(now())::date', true],
            'today'  => ['CURRENT_DATE', true],
            'who'    => ['CURRENT_USER', true],
            'cat'    => ["('a'::text || 'b'::text)", true],
            'rnd'    => ['((random() * (10)::double precision))::integer', true],
            'big'    => ['(5)::bigint', true],
            'quoted' => ['(1 + 2)', false],
            'num'    => [5, false],
            'neg'    => [-5, false],
            // A NUMERIC default is the text of the database (#528)
            'dec'    => ['1.5', false],
            // The text of a boolean is 1 or 0, for the other servers (#687)
            'yes'    => [1, false],
            'no'     => [0, false],
            'bits'   => ['101', false],
            'stamp'  => ['CURRENT_TIMESTAMP', false],
        ];
        foreach ($expected as $name => [$default, $isExpression]) {
            $this->assertSame($default, $columns[$name]->getDefault(), $name);
            $this->assertSame($isExpression, $columns[$name]->isDefaultExpression(), $name);
        }

        // A serial column has no default
        $this->assertNull($columns['id']->getDefault());
    }

    public function testRunAppliesTheExpressionDefaults(): void
    {
        $this->createTable();
        $expected = $this->describeTable();
        $this->generate(__FUNCTION__);

        // The database at another version: no defaults
        $this->getPhalconDb()->execute(
            sprintf(
                'ALTER TABLE %s ALTER COLUMN sum DROP DEFAULT, ALTER COLUMN day DROP DEFAULT,
                 ALTER COLUMN today DROP DEFAULT, ALTER COLUMN cat DROP DEFAULT',
                self::TABLE
            )
        );

        $this->runMigration(__FUNCTION__);

        $this->assertSame($expected, $this->describeTable());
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
     * A file of an earlier version has the default 0 for the number column:
     * the file wins (upgrade step 35)
     */
    public function testRunOfAnOlderFileChangesTheDefaultToZero(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(
            __FUNCTION__,
            '/\'default\' => "\(1 \+ 2\)",\s*\'defaultExpression\' => true,/',
            '\'default\' => "0",'
        );

        $this->runMigration(__FUNCTION__);

        $this->assertSame('0', array_column($this->describeTable(), 'def', 'name')['sum']);
    }

    /**
     * A file of an earlier version has the text before the cast for the date
     * column. PostgreSQL reads the text '(now())' as the date of today, so the
     * default becomes that fixed date (upgrade step 35)
     */
    public function testRunOfAnOlderFileSetsTheDateOfTheRun(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(
            __FUNCTION__,
            '/\'default\' => "\(now\(\)\)::date",\s*\'defaultExpression\' => true,/',
            '\'default\' => "(now())",'
        );

        $this->runMigration(__FUNCTION__);

        $this->assertMatchesRegularExpression(
            "/^'\d{4}-\d{2}-\d{2}'::date$/",
            (string) array_column($this->describeTable(), 'def', 'name')['day']
        );
    }

    /**
     * A file of an earlier version has the expression as a text with no flag:
     * a run that creates the table stops, because CURRENT_DATE is not a date
     * text (upgrade step 35)
     */
    public function testRunOfAnOlderFileStopsTheCreate(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(
            __FUNCTION__,
            '/\'default\' => "CURRENT_DATE",\s*\'defaultExpression\' => true,/',
            '\'default\' => "CURRENT_DATE",'
        );
        $this->getPhalconDb()->dropTable(self::TABLE, $this->getDefaultSchema());

        $this->expectException(FailedToCreateTable::class);

        $this->runMigration(__FUNCTION__);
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
                    id     SERIAL PRIMARY KEY,
                    sum    INTEGER DEFAULT (1 + 2),
                    pid    INTEGER DEFAULT pg_backend_pid() + 1,
                    day    DATE DEFAULT now()::date,
                    today  DATE DEFAULT CURRENT_DATE,
                    who    TEXT DEFAULT CURRENT_USER,
                    cat    TEXT DEFAULT 'a' || 'b',
                    rnd    INTEGER DEFAULT (random() * 10)::integer,
                    big    BIGINT DEFAULT 5::bigint,
                    quoted TEXT DEFAULT '(1 + 2)',
                    num    INTEGER DEFAULT 5,
                    neg    INTEGER DEFAULT -5,
                    dec    NUMERIC(5,2) DEFAULT 1.5,
                    yes    BOOLEAN DEFAULT true,
                    no     BOOLEAN DEFAULT false,
                    bits   BIT(3) DEFAULT B'101',
                    stamp  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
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
