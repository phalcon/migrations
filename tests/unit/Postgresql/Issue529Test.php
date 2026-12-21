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

use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;
use function str_replace;

/**
 * The default of a REAL or DOUBLE PRECISION column: the read keeps the text
 *
 * @see https://github.com/phalcon/migrations/issues/529
 */
final class Issue529Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_529';

    public function testListColumnsKeepsTheText(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::TABLE);

        $this->assertSame('1.5', $columns['r']->getDefault());
        $this->assertSame('NaN', $columns['n']->getDefault());
        $this->assertSame('0.30000000000000004', $columns['d']->getDefault());
    }

    /**
     * A person can write another form of the same value: no change. Before, the read of a
     * DOUBLE PRECISION default was a text, and the compare was a text compare.
     */
    public function testRunOfAFileWithAnotherFormOfTheValueChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $file = $this->getOutputPath(__FUNCTION__) . '/1.0.0/' . self::TABLE . '.php';
        $code = (string) file_get_contents($file);
        $this->assertStringContainsString('"0.30000000000000004"', $code);
        $this->assertStringContainsString('"1.5"', $code);
        file_put_contents(
            $file,
            str_replace(['"0.30000000000000004"', '"1.5"'], ['"0.300000000000000040"', '"1.50"'], $code)
        );

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER COLUMN', $output);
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
                "CREATE TABLE %s (id INTEGER PRIMARY KEY, r REAL DEFAULT 1.5, n REAL DEFAULT 'NaN',"
                . ' d DOUBLE PRECISION DEFAULT 0.30000000000000004)',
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
}
