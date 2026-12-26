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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;

use function array_column;
use function array_map;
use function basename;
use function file_get_contents;
use function glob;
use function ob_get_clean;
use function ob_start;

/**
 * SQLite ignores the case of a table name: the prefix user* is also the prefix of the table Users
 *
 * @see https://github.com/phalcon/migrations/issues/733
 */
final class Issue733Test extends AbstractSqliteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->getOutputDir('issue-733');
    }

    public function testGenerateFindsTheTablesAndTheDroppedTablesOfThePrefix(): void
    {
        foreach (['Users', 'user_roles', 'user.old', 'items'] as $table) {
            $this->getPhalconDb()->execute('CREATE TABLE "' . $table . '" (id INTEGER NOT NULL PRIMARY KEY)');
        }

        $this->quiet(fn () => Migrations::generate($this->options('user*')));

        $this->assertSame(['Users.php', 'user.old.php', 'user_roles.php'], $this->files('1.0.0'));

        $this->getPhalconDb()->execute('DROP TABLE "Users"');
        $this->quiet(fn () => Migrations::generate($this->options('USER*')));

        $this->assertSame(['Users.php', 'user.old.php', 'user_roles.php'], $this->files('1.0.1'));
        $this->assertStringContainsString(
            '->dropTable(',
            (string) file_get_contents($this->dir . '/1.0.1/Users.php')
        );
    }

    /**
     * In the order of the names, as with no --table
     */
    public function testRunFindsTheFilesOfThePrefix(): void
    {
        foreach (['user_roles', 'items', 'user.old', 'Users'] as $table) {
            $this->writeMigrationFile($this->dir, '1.0.0', $table, ['id'], false);
        }

        $this->quiet(fn () => Migrations::run($this->options('user*') + ['migrationsInDb' => true]));

        $this->assertSame(
            ['Users', 'user.old', 'user_roles'],
            array_column($this->getPhalconDb()->fetchAll(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name <> 'phalcon_migrations' ORDER BY rowid"
            ), 'name')
        );
    }

    /**
     * The last file is the table, as with no --table
     */
    public function testRunTakesTheTwoFilesOfATable(): void
    {
        $this->writeMigrationFile($this->dir, '1.0.0', 'Users', ['id', 'a'], false);
        $this->writeMigrationFile($this->dir, '1.0.0', 'users', ['id', 'b'], false);

        $this->quiet(fn () => Migrations::run($this->options('user*') + ['migrationsInDb' => true]));

        $this->assertSame(
            ['id', 'b'],
            array_column($this->getPhalconDb()->fetchAll('PRAGMA table_info("users")'), 'name')
        );
    }

    /**
     * @return list<string>
     */
    private function files(string $version): array
    {
        return array_map(basename(...), (array) glob($this->dir . '/' . $version . '/*.php'));
    }

    private function options(string $tableName): array
    {
        return [
            'config'        => static::getMigrationsConfig(),
            'migrationsDir' => $this->dir,
            'tableName'     => $tableName,
        ];
    }

    private function quiet(callable $action): void
    {
        ob_start();
        try {
            $action();
        } finally {
            ob_get_clean();
        }
    }
}
