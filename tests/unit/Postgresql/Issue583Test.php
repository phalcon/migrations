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
use PHPUnit\Framework\Attributes\DataProvider;

use function copy;
use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_replace;
use function sprintf;
use function str_contains;

/**
 * An expression default with CURRENT_TIMESTAMP in it: the read gives it, so the file has it and a
 * table that run makes has it
 *
 * @see https://github.com/phalcon/migrations/issues/583
 */
final class Issue583Test extends AbstractPostgresqlTestCase
{
    private const DIR   = 'pg-test/issue-583';
    private const TABLE = 'issue_583';

    /**
     * The type of the column, the default in the SQL and the default as PostgreSQL shows it
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function expressionProvider(): array
    {
        return [
            'plus an interval' => [
                'TIMESTAMP',
                "(CURRENT_TIMESTAMP + INTERVAL '1 day')",
                "(CURRENT_TIMESTAMP + '1 day'::interval)",
            ],
            'at a time zone'   => [
                'TIMESTAMP',
                "(CURRENT_TIMESTAMP AT TIME ZONE 'UTC')",
                "(CURRENT_TIMESTAMP AT TIME ZONE 'UTC'::text)",
            ],
            'cast to a date'   => ['DATE', 'CURRENT_TIMESTAMP::date', '(CURRENT_TIMESTAMP)::date'],
        ];
    }

    /**
     * The defaults that the file had before: the type, the default in the SQL, the default in the
     * file and its flag
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool}>
     */
    public static function timeFunctionProvider(): array
    {
        return [
            'the time function'           => ['TIMESTAMP', 'CURRENT_TIMESTAMP', 'CURRENT_TIMESTAMP', false],
            'the time function, 3 digits' => ['TIMESTAMP(3)', 'CURRENT_TIMESTAMP(3)', 'CURRENT_TIMESTAMP(3)', false],
            'now()'                       => ['TIMESTAMP', 'now()', 'now()', false],
            'the local time'              => ['TIMESTAMP', 'LOCALTIMESTAMP', 'LOCALTIMESTAMP', true],
            'a text with the name'        => ['TEXT', "'Not CURRENT_TIMESTAMP'", 'Not CURRENT_TIMESTAMP', false],
        ];
    }

    #[DataProvider('timeFunctionProvider')]
    public function testGenerateKeepsTheTimeFunctions(
        string $type,
        string $default,
        string $file,
        bool $expression
    ): void {
        $this->createTable($type, $default);
        $this->generate();

        $code = (string) file_get_contents($this->getOutputPath(self::DIR . '/1.0.0/' . self::TABLE . '.php'));

        $this->assertStringContainsString("'default' => \"" . $file . '",', $code);
        $this->assertSame($expression, str_contains($code, "'defaultExpression' => true"));
    }

    #[DataProvider('expressionProvider')]
    public function testListColumnsGivesTheExpressionDefault(string $type, string $default, string $shown): void
    {
        $this->createTable($type, $default);

        $column = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::TABLE)['d'];

        $this->assertSame($shown, $column->getDefault());
        $this->assertTrue($column->isDefaultExpression());
    }

    /**
     * A file that an earlier version wrote has no default for the column: its run removes the
     * default of the live column
     */
    public function testRunOfAnOldFileRemovesTheDefault(): void
    {
        $this->createTable('TIMESTAMP', "(CURRENT_TIMESTAMP + INTERVAL '1 day')");
        $this->generate();
        $file = $this->getOutputPath(self::DIR . '/1.0.0/' . self::TABLE . '.php');
        $old  = (string) preg_replace(
            "/\n\s*'default' => [^\n]*\n\s*'defaultExpression' => true,/",
            '',
            (string) file_get_contents($file)
        );
        $this->assertStringNotContainsString("'default' =>", $old);
        file_put_contents($file, $old);

        $output = $this->runMigration();

        $this->assertStringContainsString('ALTER COLUMN "d" DROP DEFAULT', $output);
        $this->assertNull($this->columnDefault());
    }

    #[DataProvider('expressionProvider')]
    public function testRunOfTheGeneratedFileMakesTheDefault(string $type, string $default, string $shown): void
    {
        $this->createTable($type, $default);
        $this->generate();
        $dir = $this->getOutputPath(self::DIR);
        mkdir($dir . '/1.0.1');
        copy($dir . '/1.0.0/' . self::TABLE . '.php', $dir . '/1.0.1/' . self::TABLE . '.php');
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $output = $this->runMigration();

        $this->assertSame($shown, $this->columnDefault());
        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('ALTER COLUMN', $output);
    }

    /**
     * The default of the column d, as PostgreSQL shows it
     */
    private function columnDefault(): ?string
    {
        return $this->getPhalconDb()->fetchOne(
            sprintf(
                "SELECT column_default AS d FROM information_schema.columns
                 WHERE table_schema = '%s' AND table_name = '%s' AND column_name = 'd'",
                $this->getDefaultSchema(),
                self::TABLE
            )
        )['d'];
    }

    private function createTable(string $type, string $default): void
    {
        $this->getPhalconDb()->execute(
            sprintf('CREATE TABLE %s (id INTEGER PRIMARY KEY, d %s DEFAULT %s)', self::TABLE, $type, $default)
        );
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
}
