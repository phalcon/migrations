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
 * A text default that is the name of the time function: the read keeps the literal with the
 * expression flag. With no flag, the default is the function.
 *
 * @see https://github.com/phalcon/migrations/issues/526
 */
final class Issue526Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_526';

    public function testCreateTableSqlKeepsTheText(): void
    {
        $this->createTable();
        $schema  = $this->getDefaultSchema();
        $columns = $this->getPhalconDb()->listColumns($schema, self::TABLE);

        $sql = $this->getPhalconDb()->getCreateTableSql(
            'issue_526_copy',
            $schema,
            ['columns' => array_values($columns)]
        )['tables'][0];

        $this->assertStringContainsString('"txt" TEXT DEFAULT \'CURRENT_TIMESTAMP\'::text', $sql);
        $this->assertStringContainsString(
            '"var" CHARACTER VARYING(30) DEFAULT \'CURRENT_TIMESTAMP\'::character varying',
            $sql
        );
        $this->assertStringContainsString('"func" TEXT DEFAULT CURRENT_TIMESTAMP', $sql);
    }

    public function testListColumnsKeepsTheText(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::TABLE);

        $expected = [
            'txt'   => ["'CURRENT_TIMESTAMP'::text", true],
            'low'   => ["'current_timestamp'::text", true],
            'fn'    => ["'now()'::text", true],
            'prec'  => ["'CURRENT_TIMESTAMP(3)'::text", true],
            'var'   => ["'CURRENT_TIMESTAMP'::character varying", true],
            'chr'   => ["'now()'::bpchar", true],
            'func'  => ['CURRENT_TIMESTAMP', false],
            'ts'    => ['CURRENT_TIMESTAMP', false],
            'quote' => ["it's", false],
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

        $this->getPhalconDb()->dropTable(self::TABLE, $this->getDefaultSchema());
        $this->runMigration(__FUNCTION__);

        $this->assertSame($expected, $this->describeTable());
        $this->getPhalconDb()->execute(sprintf('INSERT INTO %s DEFAULT VALUES', self::TABLE));
        $row = $this->getPhalconDb()->fetchOne(sprintf('SELECT txt, fn FROM %s', self::TABLE));
        $this->assertSame(['txt' => 'CURRENT_TIMESTAMP', 'fn' => 'now()'], $row);
    }

    /**
     * A file of an earlier version has the name with no flag, which is the function: the run
     * makes the function the default (upgrade step 39)
     */
    public function testRunOfAnOlderFileSetsTheFunction(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(
            __FUNCTION__,
            '/\'default\' => "\'CURRENT_TIMESTAMP\'::text",\s+\'defaultExpression\' => true,/',
            '\'default\' => "CURRENT_TIMESTAMP",'
        );

        $this->runMigration(__FUNCTION__);

        $this->assertSame('CURRENT_TIMESTAMP', array_column($this->describeTable(), 'def', 'name')['txt']);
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
                    id    SERIAL PRIMARY KEY,
                    txt   TEXT DEFAULT 'CURRENT_TIMESTAMP',
                    low   TEXT DEFAULT 'current_timestamp',
                    fn    TEXT DEFAULT 'now()',
                    prec  TEXT DEFAULT 'CURRENT_TIMESTAMP(3)',
                    var   VARCHAR(30) DEFAULT 'CURRENT_TIMESTAMP',
                    chr   CHAR(10) DEFAULT 'now()',
                    func  TEXT DEFAULT CURRENT_TIMESTAMP,
                    ts    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    quote TEXT DEFAULT 'it''s'
                )
                SQL,
                self::TABLE
            )
        );
        // A column with a comment: the comment has its own SQL
        $this->getPhalconDb()->execute(sprintf("COMMENT ON COLUMN %s.txt IS 'a note'", self::TABLE));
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
