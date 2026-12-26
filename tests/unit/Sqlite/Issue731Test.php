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

use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Exception\TableNotInMigrations;
use Phalcon\Migrations\Exception\TablePrefixNoMatch;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use PHPUnit\Framework\Attributes\TestWith;

use function array_column;
use function file_get_contents;
use function file_put_contents;
use function is_file;
use function ob_get_clean;
use function ob_start;
use function str_replace;

/**
 * The tables of run: a name finds the files as the database compares the names, and a name with no file stops the run
 *
 * @see https://github.com/phalcon/migrations/issues/731
 */
final class Issue731Test extends AbstractSqliteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->getOutputDir('issue-731');
        $this->writeMigrationFile($this->dir, '1.0.0', 'Users', ['id'], false);
        $this->writeMigrationFile($this->dir, '1.0.0', 'roles', ['id'], false);
        $this->writeMigrationFile($this->dir, '1.0.1', 'roles', ['id', 'c'], false);
    }

    /**
     * The folder of 1.0.1 has no file of the table: with one folder for two databases, this is correct
     */
    #[TestWith(['Users'])]
    #[TestWith(['users'])]
    #[TestWith([' USERS '])]
    public function testRunFindsTheFileAsTheDatabaseComparesTheNames(string $tableName): void
    {
        $this->runVersions($tableName);

        $this->assertSame(['Users'], $this->tables());
        $this->assertSame(['1.0.0', '1.0.1'], $this->log());

        $this->runVersions($tableName, ['version' => '1.0.0']);

        $this->assertSame(['Users'], $this->tables());
        $this->assertSame(['1.0.0'], $this->log());
    }

    #[TestWith(['Users,roles', ['Users', 'roles']])]
    #[TestWith(['roles,users', ['roles', 'Users']])]
    #[TestWith(['ro*', ['roles']])]
    public function testRunKeepsTheOrderOfTheNames(string $tableName, array $expected): void
    {
        $this->runVersions($tableName);

        $this->assertSame($expected, $this->tables());
    }

    #[TestWith(['Users,Users'])]
    #[TestWith(['users,Users'])]
    public function testRunOfTheNameTwoTimesRunsTheFileOneTime(string $tableName): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE "runs" (id INTEGER)');
        $file = $this->dir . '/1.0.0/Users.php';
        file_put_contents($file, str_replace(
            'public function morph(): void',
            "public function up(): void\n    {\n"
            . "        self::getAdapter()->execute('INSERT INTO \"runs\" VALUES (1)');\n    }\n\n"
            . '    public function morph(): void',
            (string) file_get_contents($file)
        ));

        $this->runVersions($tableName);

        $this->assertCount(1, $this->getPhalconDb()->fetchAll('SELECT id FROM "runs"'));
    }

    public function testRunStopsBeforeTheFileLog(): void
    {
        $file = $this->dir . '/.phalcon/migration-version';

        $this->assertRunStops(
            new TableNotInMigrations('user'),
            'user',
            ['directory' => $this->dir, 'migrationsInDb' => false]
        );

        $this->assertSame('', is_file($file) ? file_get_contents($file) : '');
    }

    /**
     * Also a name with a file next to it: the run changes nothing
     */
    #[TestWith(['user', new TableNotInMigrations('user')])]
    #[TestWith(['Users,rolse', new TableNotInMigrations('rolse')])]
    #[TestWith(['Users,', new TableNotInMigrations('')])]
    #[TestWith(['*', new TableNotInMigrations('*')])]
    #[TestWith(['xx*', new TablePrefixNoMatch()])]
    public function testRunStopsBeforeTheLogForANameInNoFile(string $tableName, RuntimeException $expected): void
    {
        foreach ([[], ['dry' => true], ['version' => '1.0.0']] as $options) {
            $this->assertRunStops($expected, $tableName, $options);
            $this->assertSame([], $this->tables());
            $this->assertSame([], $this->log());
        }

        $this->runVersions('@');

        $this->assertRunStops($expected, $tableName, ['version' => '1.0.0']);
        $this->assertSame(['1.0.0', '1.0.1'], $this->log());
    }

    private function assertRunStops(RuntimeException $expected, string $tableName, array $options): void
    {
        $actual = null;
        try {
            $this->runVersions($tableName, $options);
        } catch (RuntimeException $actual) {
        }

        $this->assertInstanceOf($expected::class, $actual);
        $this->assertSame($expected->getMessage(), $actual->getMessage());
    }

    /**
     * @return list<string>
     */
    private function log(): array
    {
        return $this->getPhalconDb()->tableExists('phalcon_migrations')
            ? array_column(
                $this->getPhalconDb()->fetchAll('SELECT version FROM phalcon_migrations ORDER BY version'),
                'version'
            )
            : [];
    }

    private function runVersions(string $tableName, array $options = []): void
    {
        ob_start();
        try {
            Migrations::run($options + [
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => [$this->dir],
                'migrationsInDb' => true,
                'tableName'      => $tableName,
            ]);
        } finally {
            ob_get_clean();
        }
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
