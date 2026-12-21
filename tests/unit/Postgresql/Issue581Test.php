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

use Phalcon\Migrations\Exception\FailedToModifyColumn;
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
use function str_replace;
use function substr_count;

/**
 * PostgreSQL 15 and later accept a negative scale: NUMERIC(10,-2) rounds a value to hundreds.
 * information_schema shows a negative scale s as 2048 + s.
 *
 * @see https://github.com/phalcon/migrations/issues/581
 */
final class Issue581Test extends AbstractPostgresqlTestCase
{
    private const DIR   = 'pg-test/issue-581';
    private const TABLE = 'issue_581';

    /**
     * The type of the column, the type as PostgreSQL shows it, a value and the value that the
     * column keeps
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function negativeProvider(): array
    {
        return [
            'hundreds' => ['NUMERIC(10,-2)', 'numeric(10,-2)', '1234', '1200'],
            'tens'     => ['NUMERIC(10,-1)', 'numeric(10,-1)', '1234', '1230'],
            'smallest' => ['NUMERIC(5,-1000)', 'numeric(5,-1000)', '1234', '0'],
        ];
    }

    /**
     * The type of the column and the scale of the read
     *
     * @return array<string, array{0: string, 1: int|null}>
     */
    public static function scaleProvider(): array
    {
        return [
            'hundreds'     => ['NUMERIC(10,-2)', -2],
            'tens'         => ['NUMERIC(10,-1)', -1],
            'smallest'     => ['NUMERIC(5,-1000)', -1000],
            'largest'      => ['NUMERIC(2,1000)', 1000],
            'positive'     => ['NUMERIC(10,2)', 2],
            'zero'         => ['NUMERIC(10)', 0],
            'no precision' => ['NUMERIC', null],
        ];
    }

    #[DataProvider('scaleProvider')]
    public function testListColumnsGivesTheScale(string $type, ?int $scale): void
    {
        $this->createTable($type);

        $column = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::TABLE)['n'];

        $this->assertSame($scale, $column->getScale());
    }

    /**
     * The live table has no column n: the run adds it with the negative scale
     */
    public function testRunOfAFileWithANegativeScaleAddsTheColumn(): void
    {
        $this->createTable('NUMERIC(10,-2)');
        $this->generate();
        $this->getPhalconDb()->execute('ALTER TABLE ' . self::TABLE . ' DROP COLUMN n');

        $output = $this->runMigration();

        $this->assertStringContainsString('ADD COLUMN "n" NUMERIC(10,-2)', $output);
        $this->assertSame('numeric(10,-2)', $this->columnType());
    }

    /**
     * The live column has the scale 2, and the file has -2: the run of 1.0.0 changes the column.
     * The run of 1.0.1, with the same file, finds no change.
     */
    public function testRunOfAFileWithANegativeScaleChangesTheColumn(): void
    {
        $this->createTable('NUMERIC(10,2)');
        $this->generate();
        $dir   = $this->getOutputPath(self::DIR);
        $count = 0;
        $code  = str_replace(
            "'scale' => 2,",
            "'scale' => -2,",
            (string) file_get_contents($dir . '/1.0.0/' . self::TABLE . '.php'),
            $count
        );
        $this->assertSame(1, $count);
        file_put_contents($dir . '/1.0.0/' . self::TABLE . '.php', $code);
        mkdir($dir . '/1.0.1');
        file_put_contents($dir . '/1.0.1/' . self::TABLE . '.php', $code);

        $output = $this->runMigration();

        $this->assertSame(1, substr_count($output, 'ALTER COLUMN "n" TYPE NUMERIC(10,-2)'));
        $this->assertSame(1, substr_count($output, 'ALTER COLUMN'));
        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertSame('numeric(10,-2)', $this->columnType());
    }

    /**
     * A file that an earlier version wrote has the scale 2046 for NUMERIC(10,-2). The read now
     * gives -2, so a run of the file on the live table changes the column to the scale 2046, and
     * PostgreSQL refuses it. The column does not change.
     */
    public function testRunOfAnOldFileStops(): void
    {
        $this->createTable('NUMERIC(10,-2)');
        $this->generate();
        $file  = $this->getOutputPath(self::DIR . '/1.0.0/' . self::TABLE . '.php');
        $count = 0;
        $code  = preg_replace(
            "/'scale' => (?:-2|2046),/",
            "'scale' => 2046,",
            (string) file_get_contents($file),
            -1,
            $count
        );
        $this->assertSame(1, $count);
        file_put_contents($file, $code);

        try {
            $this->runMigration();
            $this->fail('The run of the old file did not stop');
        } catch (FailedToModifyColumn $exception) {
            $this->assertStringContainsString(
                'NUMERIC scale 2046 must be between -1000 and 1000',
                $exception->getMessage()
            );
        }

        $this->assertSame('numeric(10,-2)', $this->columnType());
    }

    #[DataProvider('negativeProvider')]
    public function testRunOfTheGeneratedFileMakesTheColumn(
        string $type,
        string $shown,
        string $value,
        string $kept
    ): void {
        $this->createTable($type);
        $this->generate();
        $dir = $this->getOutputPath(self::DIR);
        mkdir($dir . '/1.0.1');
        copy($dir . '/1.0.0/' . self::TABLE . '.php', $dir . '/1.0.1/' . self::TABLE . '.php');
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('ALTER COLUMN', $output);
        $this->assertSame($shown, $this->columnType());
        $this->getPhalconDb()->execute(sprintf('INSERT INTO %s (id, n) VALUES (1, %s)', self::TABLE, $value));
        $this->assertSame($kept, (string) $this->getPhalconDb()->fetchOne('SELECT n FROM ' . self::TABLE)['n']);
    }

    /**
     * The type of the column n, as PostgreSQL shows it
     */
    private function columnType(): string
    {
        return (string) $this->getPhalconDb()->fetchOne(
            sprintf(
                "SELECT format_type(a.atttypid, a.atttypmod) AS t FROM pg_catalog.pg_attribute a
                 WHERE a.attrelid = '%s.%s'::regclass AND a.attname = 'n'",
                $this->getDefaultSchema(),
                self::TABLE
            )
        )['t'];
    }

    private function createTable(string $type): void
    {
        $this->getPhalconDb()->execute(
            sprintf('CREATE TABLE %s (id INTEGER PRIMARY KEY, n %s)', self::TABLE, $type)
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
