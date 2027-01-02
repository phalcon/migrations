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

use Phalcon\Migrations\Exception\DatabaseTableNotFound;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Exception\TableNotInMigrations;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use PHPUnit\Framework\Attributes\TestWith;

use function array_column;
use function file_put_contents;
use function ob_get_clean;
use function ob_start;
use function preg_match_all;

/**
 * The tables of clean and export: a name that finds no table stops the action before it changes or prints something
 *
 * @see https://github.com/phalcon/migrations/issues/806
 */
final class Issue806Test extends AbstractSqliteTestCase
{
    private string $dir;

    private string $output = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->getOutputDir('issue-806');
        $this->writeMigrationFile($this->dir, '1.0.0', 'Users', ['id'], false);
        $this->writeMigrationFile($this->dir, '1.0.0', 'roles', ['id'], false);
        $this->writeMigrationFile($this->dir, '1.0.1', 'posts', ['id'], false);
        $this->act('run', '@');
        $this->getPhalconDb()->execute('INSERT INTO "Users" VALUES (1)');
        $this->getPhalconDb()->execute('CREATE TABLE "only_db" (id INTEGER)');
    }

    #[TestWith(['users,Users', ['roles', 'posts', 'only_db']])]
    #[TestWith(['only_db, roles', ['Users', 'posts']])]
    public function testCleanFindsEachTableOfTheDatabase(string $tableName, array $expected): void
    {
        $this->act('clean', $tableName);

        $this->assertSame($expected, $this->tables());
    }

    /**
     * Also a name with a table next to it, and the log table: clean changes nothing
     */
    #[TestWith(['user', 'user'])]
    #[TestWith(['Users,nope', 'nope'])]
    #[TestWith(['nope,Users', 'nope'])]
    #[TestWith(['Users,', ''])]
    #[TestWith(['', ''])]
    #[TestWith([' ', ''])]
    #[TestWith(['us*', 'us*'])]
    #[TestWith(['Users,phalcon_migrations', 'phalcon_migrations'])]
    #[TestWith(['Users,sqlite_master', 'sqlite_master'])]
    public function testCleanStopsForANameThatIsNotATable(string $tableName, string $missing): void
    {
        foreach ([[], ['data-only' => true]] as $options) {
            $this->assertStops(new DatabaseTableNotFound($missing), 'clean', $tableName, $options);

            $this->assertSame(['Users', 'roles', 'posts', 'only_db'], $this->tables());
            $this->assertCount(1, $this->getPhalconDb()->fetchAll('SELECT id FROM "Users"'));
        }
    }

    /**
     * The name is correct, but the version has no such table
     */
    #[TestWith(['posts', '1.0.0', []])]
    #[TestWith(['posts,users', '1.0.0', ['Users']])]
    #[TestWith(['roles', '1.0.2', []])]
    public function testExportDoesNotStopForATableOfAnotherVersion(
        string $tableName,
        string $version,
        array $expected
    ): void {
        $this->writeMigrationFile($this->dir, '1.0.2', 'posts', ['id'], false);
        file_put_contents(
            $this->dir . '/1.0.2/roles.php',
            "<?php\n\nreturn new class extends \\Phalcon\\Migrations\\Mvc\\Model\\Migration {\n"
            . "    public function morph(): void\n    {\n        \$this->dropTable('roles');\n    }\n};\n"
        );

        $this->act('export', $tableName, ['version' => $version]);

        preg_match_all('/CREATE TABLE "(\w+)"/', $this->output, $matches);
        $this->assertSame($expected, $matches[1]);
    }

    public function testExportFindsTheTableOfEachFolder(): void
    {
        $second = $this->getOutputDir('issue-806-second');
        $this->writeMigrationFile($second, '1.0.2', 'tags', ['id'], false);

        $this->act('export', 'tags', ['migrationsDir' => [$this->dir, $second]]);

        $this->assertStringStartsWith('CREATE TABLE "tags"', $this->output);
    }

    /**
     * The folder can be a wrong folder: an empty SQL file with no message would hide this
     */
    public function testExportStopsForANameInAFolderWithNoVersion(): void
    {
        $this->assertStops(
            new TableNotInMigrations('Users'),
            'export',
            'Users,roles',
            ['migrationsDir' => $this->getOutputDir('issue-806-empty')]
        );
    }

    /**
     * A table of the database with no file is not in the SQL
     */
    #[TestWith(['user', 'user'])]
    #[TestWith(['Users,nope', 'nope'])]
    #[TestWith(['nope,Users', 'nope'])]
    #[TestWith(['Users,', ''])]
    #[TestWith(['', ''])]
    #[TestWith(['us*', 'us*'])]
    #[TestWith(['only_db', 'only_db'])]
    public function testExportStopsForANameInNoFile(string $tableName, string $missing): void
    {
        foreach ([[], ['version' => '1.0.0']] as $options) {
            $this->assertStops(new TableNotInMigrations($missing), 'export', $tableName, $options);
        }
    }

    private function act(string $action, string $tableName, array $options = []): void
    {
        ob_start();
        try {
            Migrations::$action($options + [
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => [$this->dir],
                'migrationsInDb' => true,
                'tableName'      => $tableName,
            ]);
        } finally {
            $this->output = (string) ob_get_clean();
        }
    }

    private function assertStops(
        RuntimeException $expected,
        string $action,
        string $tableName,
        array $options
    ): void {
        $actual = null;
        try {
            $this->act($action, $tableName, $options);
        } catch (RuntimeException $actual) {
        }

        $this->assertInstanceOf($expected::class, $actual);
        $this->assertSame($expected->getMessage(), $actual->getMessage());
        $this->assertSame('', $this->output);
    }

    /**
     * @return list<string> The tables in the order of their CREATE TABLE
     */
    private function tables(): array
    {
        return array_column($this->getPhalconDb()->fetchAll(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name <> 'phalcon_migrations' ORDER BY rowid"
        ), 'name');
    }
}
