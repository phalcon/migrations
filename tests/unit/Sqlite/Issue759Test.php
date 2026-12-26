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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Exception\TablePrefixNoMatch;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use PHPUnit\Framework\Attributes\TestWith;

use function array_column;
use function array_map;
use function basename;
use function file_get_contents;
use function glob;
use function ob_end_clean;
use function ob_start;

/**
 * For PHP, the text 0 is empty: run took the table 0 as no table name, and the prefix 0* was not a prefix
 *
 * @see https://github.com/phalcon/migrations/issues/759
 */
final class Issue759Test extends AbstractSqliteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->getOutputDir('issue-759');
    }

    public function testGenerateFindsTheTablesAndTheDroppedTablesOfThePrefixZero(): void
    {
        foreach (['0', '0abc', '10', 'users'] as $table) {
            $this->getPhalconDb()->execute('CREATE TABLE "' . $table . '" (id INTEGER NOT NULL PRIMARY KEY)');
        }

        $this->quiet(fn () => Migrations::generate($this->options('0*')));

        $this->assertSame(['0.php', '0abc.php'], $this->files('1.0.0'));

        // The table users is not in the prefix: no drop file
        $this->writeMigrationFile($this->dir, '1.0.0', 'users', ['id'], false);
        $this->getPhalconDb()->execute('DROP TABLE "0"');
        $this->getPhalconDb()->execute('DROP TABLE "users"');
        $this->quiet(fn () => Migrations::generate($this->options('0*')));

        $this->assertSame(['0.php', '0abc.php'], $this->files('1.0.1'));
        $this->assertStringContainsString('->dropTable(', (string) file_get_contents($this->dir . '/1.0.1/0.php'));
    }

    /**
     * @param list<string> $expected
     */
    #[TestWith(['0', ['0']])]
    #[TestWith([0, ['0']])]
    #[TestWith(['0*', ['0', '0abc']])]
    #[TestWith(['0,users', ['0', 'users']])]
    #[TestWith(['', ['0', '0abc', '10', 'users']])]
    #[TestWith([null, ['0', '0abc', '10', 'users']])]
    public function testRunMakesOnlyTheTablesOfTheOption(int|string|null $tableName, array $expected): void
    {
        foreach (['0', '0abc', '10', 'users'] as $table) {
            $this->writeMigrationFile($this->dir, '1.0.0', $table, ['id'], false);
        }

        $this->quiet(fn () => Migrations::run($this->options($tableName)));

        $this->assertSame(
            $expected,
            array_column($this->getPhalconDb()->fetchAll(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name <> 'phalcon_migrations' ORDER BY name"
            ), 'name')
        );
    }

    public function testRunStopsWhenNoFileHasThePrefixZero(): void
    {
        $this->writeMigrationFile($this->dir, '1.0.0', 'users', ['id'], false);

        $this->expectException(TablePrefixNoMatch::class);

        $this->quiet(fn () => Migrations::run($this->options('0*')));
    }

    /**
     * @return list<string>
     */
    private function files(string $version): array
    {
        return array_map(basename(...), (array) glob($this->dir . '/' . $version . '/*.php'));
    }

    /**
     * @return array<string, mixed>
     */
    private function options(int|string|null $tableName): array
    {
        return [
            'config'         => static::getMigrationsConfig(),
            'migrationsDir'  => $this->dir,
            'migrationsInDb' => true,
            'tableName'      => $tableName,
        ];
    }

    private function quiet(callable $action): void
    {
        ob_start();
        try {
            $action();
        } finally {
            ob_end_clean();
        }
    }
}
