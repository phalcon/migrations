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

use function array_values;
use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_replace_callback;
use function sprintf;
use function str_repeat;

/**
 * The default of a NUMERIC column: the read keeps each digit
 *
 * @see https://github.com/phalcon/migrations/issues/528
 */
final class Issue528Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_528';

    public function testCreateTableSqlKeepsEachDigit(): void
    {
        $this->createTable();
        $schema  = $this->getDefaultSchema();
        $columns = $this->getPhalconDb()->listColumns($schema, self::TABLE);

        $sql = $this->getPhalconDb()->getCreateTableSql(
            'issue_528_copy',
            $schema,
            ['columns' => array_values($columns)]
        )['tables'][0];

        $this->assertStringContainsString('"prec" NUMERIC(30,9) DEFAULT \'12345678901234567890.123456789\'', $sql);
        $this->assertStringContainsString('"huge" NUMERIC DEFAULT \'1' . str_repeat('0', 400) . '\'', $sql);
    }

    public function testListColumnsKeepsEachDigit(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::TABLE);

        $expected = [
            'scaled' => '1.5',
            'neg'    => '-1.5',
            'tiny'   => '-0.000001',
            'wide'   => '123456789012.3456',
            'prec'   => '12345678901234567890.123456789',
            'huge'   => '1' . str_repeat('0', 400),
        ];
        foreach ($expected as $name => $default) {
            $this->assertSame($default, $columns[$name]->getDefault(), $name);
            $this->assertFalse($columns[$name]->isDefaultExpression(), $name);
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
     * A file of an earlier version has the default as a float: the run makes
     * the default the rounded value (upgrade step 38)
     */
    public function testRunOfAnOlderFileSetsTheRoundedValue(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(
            __FUNCTION__,
            '/\'default\' => "12345678901234567890\.123456789",/',
            '\'default\' => "1.2345678901235E+19",'
        );

        $this->runMigration(__FUNCTION__);

        $this->getPhalconDb()->execute(sprintf('INSERT INTO %s DEFAULT VALUES', self::TABLE));
        $row = $this->getPhalconDb()->fetchOne(sprintf('SELECT prec FROM %s', self::TABLE));
        $this->assertSame('12345678901235000000.000000000', $row['prec']);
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
                    scaled NUMERIC(5,2) DEFAULT 1.5,
                    neg    NUMERIC DEFAULT -1.5,
                    tiny   NUMERIC DEFAULT '-0.000001',
                    wide   NUMERIC(20,4) DEFAULT 123456789012.3456,
                    prec   NUMERIC(30,9) DEFAULT 12345678901234567890.123456789,
                    huge   NUMERIC DEFAULT 1e400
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
