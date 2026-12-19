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
use function str_repeat;
use function str_replace;

/**
 * A text default with a quote or with :: in it: the read gives the real text
 *
 * @see https://github.com/phalcon/migrations/issues/517
 */
final class Issue517Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_517';

    public function testCreateTableSqlHasTheRealText(): void
    {
        $this->createTable();
        $schema  = $this->getDefaultSchema();
        $columns = $this->getPhalconDb()->listColumns($schema, self::TABLE);

        $sql = $this->getPhalconDb()->getCreateTableSql(
            'issue_517_copy',
            $schema,
            ['columns' => array_values($columns)]
        )['tables'][0];

        $this->assertStringContainsString('"quote" TEXT DEFAULT \'it\'\'s\'', $sql);
        $this->assertStringContainsString('"colons" TEXT DEFAULT \'a::b\'', $sql);
        $this->assertStringContainsString('"mixed" CHARACTER VARYING(20) DEFAULT \'x\'\'::y\'', $sql);
    }

    /**
     * A long text must not stop the regex (the JIT stack of PCRE)
     */
    public function testListColumnsReadsALongText(): void
    {
        $text = str_repeat("it's ", 5000);
        $this->getPhalconDb()->execute(
            sprintf("CREATE TABLE issue_517_long (id INTEGER, t TEXT DEFAULT '%s')", str_replace("'", "''", $text))
        );

        $column = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), 'issue_517_long')['t'];

        $this->assertSame($text, $column->getDefault());
        $this->assertFalse($column->isDefaultExpression());
    }

    /**
     * A table that run creates has no default in place of NULL::character
     * varying (#305), so the run tests do not have the NULL column
     */
    public function testListColumnsReadsAnEmptyTextAndANull(): void
    {
        $this->getPhalconDb()->execute(
            "CREATE TABLE issue_517_empty (id INTEGER, e TEXT DEFAULT '', n VARCHAR(10) DEFAULT NULL)"
        );

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), 'issue_517_empty');

        $this->assertSame('', $columns['e']->getDefault());
        $this->assertFalse($columns['e']->isDefaultExpression());
        $this->assertNull($columns['n']->getDefault());
    }

    public function testListColumnsReadsTheRealText(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::TABLE);

        $expected = [
            'quote'  => ["it's", false],
            'colons' => ['a::b', false],
            'mixed'  => ["x'::y", false],
            'single' => ["'", false],
            'doc'    => ['{"a": "it\'s"}', false],
            'cat'    => ["('it''s'::text || 'x'::text)", true],
            'plain'  => ['abc', false],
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
    }

    /**
     * A file of an earlier version has two quotes for each quote: the run
     * makes the default the text with two quotes (upgrade step 36)
     */
    public function testRunOfAnOlderFileDoublesTheQuote(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(__FUNCTION__, '/\'default\' => "it\'s",/', '\'default\' => "it\'\'s",');

        $this->runMigration(__FUNCTION__);

        $this->assertSame("'it''''s'::text", array_column($this->describeTable(), 'def', 'name')['quote']);
    }

    /**
     * A file of an earlier version has no quote at the start or at the end of
     * the text: the file has "" for the text '. The run makes the default an
     * empty text (upgrade step 36)
     */
    public function testRunOfAnOlderFileRemovesTheEndQuotes(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(__FUNCTION__, '/\'default\' => "\'",/', '\'default\' => "",');

        $this->runMigration(__FUNCTION__);

        $this->assertSame("''::text", array_column($this->describeTable(), 'def', 'name')['single']);
    }

    /**
     * A file of an earlier version has the full literal of the server: the run
     * makes the default this text (upgrade step 36)
     */
    public function testRunOfAnOlderFileSetsTheFullLiteral(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(__FUNCTION__, '/\'default\' => "a::b",/', '\'default\' => "\'a::b\'::text",');

        $this->runMigration(__FUNCTION__);

        $this->assertSame("'''a::b''::text'::text", array_column($this->describeTable(), 'def', 'name')['colons']);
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
                    quote  TEXT DEFAULT 'it''s',
                    colons TEXT DEFAULT 'a::b',
                    mixed  VARCHAR(20) DEFAULT 'x''::y',
                    single TEXT DEFAULT '''',
                    doc    JSONB DEFAULT '{"a": "it''s"}',
                    cat    TEXT DEFAULT 'it''s' || 'x',
                    plain  TEXT DEFAULT 'abc'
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
