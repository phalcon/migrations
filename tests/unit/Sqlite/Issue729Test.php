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
use PHPUnit\Framework\Attributes\TestWith;

use function array_column;
use function array_map;
use function basename;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function ob_get_clean;
use function ob_start;
use function str_replace;
use function substr_count;
use function unlink;

/**
 * SQLite ignores the case of a table name: Users.php and users.php are files of one table
 *
 * @see https://github.com/phalcon/migrations/issues/729
 */
final class Issue729Test extends AbstractSqliteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->getOutputDir('issue-729');
    }

    /**
     * The definition of the newest file, and one CREATE TABLE
     */
    #[TestWith(['Users', 'users'])]
    #[TestWith(['users', 'Users'])]
    public function testExportOfTwoNamesPrintsTheNewestFile(string $first, string $second): void
    {
        $this->writeMigrationFile($this->dir, '1.0.0', $first, ['id'], false);
        $this->writeMigrationFile($this->dir, '1.0.1', $second, ['id', 'c'], false);

        foreach (['@', 'USERS'] as $tableName) {
            $output = $this->quiet(fn () => Migrations::export([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->dir,
                'tableName'     => $tableName,
            ]));

            $this->assertSame(1, substr_count($output, 'CREATE TABLE'), $output);
            $this->assertStringContainsString('"c"', $output);
        }
    }

    /**
     * The newest file of the table has another name and another definition: the database is different from it
     */
    public function testGenerateComparesWithTheNewestFileOfTheTable(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE "Users" (id INTEGER NOT NULL PRIMARY KEY)');
        $this->generate('@');
        $this->writeMigrationFile($this->dir, '1.0.1', 'users', ['id', 'c'], false);

        $this->generate('@');

        $this->assertSame(['1.0.0/Users.php', '1.0.1/users.php', '1.0.2/Users.php'], $this->files());

        $this->generate('users');

        $this->assertCount(3, $this->files());
    }

    /**
     * A table that the database does not have any more: one drop, and no second one
     */
    public function testGenerateDropsTheTableOneTime(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE "roles" (id INTEGER NOT NULL PRIMARY KEY)');
        $this->generate('@');
        $this->writeMigrationFile($this->dir, '1.0.0', 'Users', ['id'], false);
        $this->writeMigrationFile($this->dir, '1.0.1', 'users', ['id', 'c'], false);

        $this->generate('@');
        $this->generate('@');

        $this->assertSame(
            ['1.0.0/Users.php', '1.0.0/roles.php', '1.0.1/users.php', '1.0.2/Users.php', '1.0.2/roles.php'],
            $this->files()
        );
        $this->assertStringContainsString(
            "TABLE_NAME = 'Users'",
            (string) file_get_contents($this->dir . '/1.0.2/Users.php')
        );
    }

    #[TestWith(['users'])]
    #[TestWith(['Users'])]
    #[TestWith(['USERS, users'])]
    public function testGenerateUsesTheNameOfTheDatabase(string $tableName): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE "Users" (id INTEGER NOT NULL PRIMARY KEY)');

        $this->generate($tableName);

        $this->assertSame(['1.0.0/Users.php'], $this->files());
        $this->assertStringContainsString(
            "TABLE_NAME = 'Users'",
            (string) file_get_contents($this->dir . '/1.0.0/Users.php')
        );
    }

    /**
     * The file of an earlier version of the package, with the name of the option: the letter case of the name is no
     * change of the table
     */
    public function testGenerateWithAFileOfTheOldNameMakesNoVersion(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE "Users" (id INTEGER NOT NULL PRIMARY KEY)');
        $this->generate('@');
        $file = $this->dir . '/1.0.0/Users.php';
        $code = str_replace("'Users'", "'users'", (string) file_get_contents($file));
        unlink($file);
        file_put_contents($this->dir . '/1.0.0/users.php', $code);

        $this->generate('@');
        $this->generate('users');

        $this->assertSame(['1.0.0/users.php'], $this->files());

        $this->getPhalconDb()->execute('ALTER TABLE "Users" ADD COLUMN c INTEGER');
        $this->generate('users');

        $this->assertSame(['1.0.0/users.php', '1.0.1/Users.php'], $this->files());
    }

    /**
     * The rollback takes the table to the older file: it does not drop the table
     */
    #[TestWith(['Users', 'users', false])]
    #[TestWith(['users', 'Users', false])]
    #[TestWith(['Accounts', 'accounts', true])]
    public function testRollbackFindsTheOlderFile(string $first, string $second, bool $classFile): void
    {
        $this->writeMigrationFile($this->dir, '1.0.0', $first, ['id'], $classFile);
        $this->writeMigrationFile($this->dir, '1.0.1', $second, ['id', 'c'], $classFile);
        $this->runVersions([]);
        $this->getPhalconDb()->execute('INSERT INTO "' . $first . '" (id, c) VALUES (1, 2)');

        $this->runVersions(['version' => '1.0.0']);

        $this->assertSame([['id' => 1]], array_map(
            static fn (array $row): array => ['id' => (int) $row['id']] + $row,
            $this->getPhalconDb()->fetchAll('SELECT * FROM "' . $first . '"')
        ));
        $this->assertSame(
            ['1.0.0'],
            array_column($this->getPhalconDb()->fetchAll('SELECT version FROM phalcon_migrations'), 'version')
        );
    }

    /**
     * @return list<string> Each file as <version>/<name>
     */
    private function files(): array
    {
        return array_map(
            static fn (string $file): string => basename(dirname($file)) . '/' . basename($file),
            (array) glob($this->dir . '/*/*.php')
        );
    }

    private function generate(string $tableName): void
    {
        $this->quiet(fn () => Migrations::generate([
            'config'        => static::getMigrationsConfig(),
            'migrationsDir' => $this->dir,
            'tableName'     => $tableName,
        ]));
    }

    private function quiet(callable $action): string
    {
        ob_start();
        try {
            $action();
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    private function runVersions(array $options): void
    {
        $this->quiet(fn () => Migrations::run($options + [
            'config'         => static::getMigrationsConfig(),
            'migrationsDir'  => [$this->dir],
            'migrationsInDb' => true,
        ]));
    }
}
