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

use Phalcon\Migrations\Exception\DatabaseTableHasNoColumns;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;

use function file_put_contents;
use function implode;
use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * PostgreSQL accepts a table with no column. The file of such a table had no columns, so a run of
 * it made no table and lost the rows with no message. Now generate stops.
 *
 * @see https://github.com/phalcon/migrations/issues/576
 */
final class Issue576Test extends AbstractPostgresqlTestCase
{
    /**
     * The tables with data, before and after the table with no column in the order of the names
     */
    private const DATA_TABLES = ['issue_575_data', 'issue_577_data'];
    private const ROLE        = 'mig_issue_576';
    private const TABLE       = 'issue_576';

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function optionProvider(): array
    {
        return [
            'no data'                 => [[]],
            'always'                  => [['exportData' => 'always']],
            'oncreate'                => [['exportData' => 'oncreate']],
            'export-data-from-tables' => [['exportDataFromTables' => [self::TABLE]]],
            'dry'                     => [['exportData' => 'always', 'dry' => true]],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function scopeProvider(): array
    {
        return [
            'all tables' => ['@'],
            'a prefix'   => ['issue_57*'],
        ];
    }

    /**
     * The run did not make the folder: the stop does not remove it, or a file of the user in it
     */
    public function testGenerateKeepsAFolderThatWasThere(): void
    {
        $this->createTable();
        $dir    = $this->getOutputDir(__FUNCTION__);
        $folder = $dir . '/1.0.0';
        mkdir($folder);
        file_put_contents($folder . '/notes.txt', 'a file of the user');

        try {
            $this->generate($dir, ['exportData' => 'always', 'force' => true]);
            $this->fail('generate did not stop');
        } catch (DatabaseTableHasNoColumns) {
            $this->assertStringEqualsFile($folder . '/notes.txt', 'a file of the user');
        }
    }

    /**
     * A table that does not exist also gives no column, but it is not a table with no column
     */
    public function testGenerateOfATableThatDoesNotExistDoesNotStop(): void
    {
        $this->generate($this->getOutputDir(__FUNCTION__), []);

        $this->assertFileExists($this->getOutputPath(__FUNCTION__) . '/1.0.0/' . self::TABLE . '.php');
    }

    /**
     * The stop removes the version folder that the run made, also with the data file of a table
     * before the table with no column
     */
    #[DataProvider('scopeProvider')]
    public function testGenerateOfManyTablesWritesNoFile(string $tables): void
    {
        $this->createTable();
        $db = $this->getPhalconDb();
        foreach (self::DATA_TABLES as $table) {
            $db->execute('CREATE TABLE ' . $table . ' (id INTEGER)');
            $db->execute('INSERT INTO ' . $table . ' VALUES (7)');
        }

        try {
            $this->generate($this->getOutputDir(__FUNCTION__), ['exportData' => 'always'], $tables);
            $this->fail('generate did not stop');
        } catch (DatabaseTableHasNoColumns $e) {
            $this->assertStringContainsString("'" . self::TABLE . "'", $e->getMessage());
        }

        $this->assertDirectoryDoesNotExist($this->getOutputPath(__FUNCTION__) . '/1.0.0');
    }

    /**
     * The advice of the message: a list of the other tables
     */
    public function testGenerateOfTheOtherTablesWritesTheFiles(): void
    {
        $this->createTable();
        foreach (self::DATA_TABLES as $table) {
            $this->getPhalconDb()->execute('CREATE TABLE ' . $table . ' (id INTEGER)');
        }

        $this->generate($this->getOutputDir(__FUNCTION__), [], implode(',', self::DATA_TABLES));

        foreach (self::DATA_TABLES as $table) {
            $this->assertFileExists($this->getOutputPath(__FUNCTION__) . '/1.0.0/' . $table . '.php');
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('optionProvider')]
    public function testGenerateStops(array $options): void
    {
        $this->createTable();

        try {
            $this->generate($this->getOutputDir(__FUNCTION__), $options);
            $this->fail('generate did not stop');
        } catch (DatabaseTableHasNoColumns $e) {
            $this->assertStringContainsString("'" . self::TABLE . "'", $e->getMessage());
        }

        $this->assertDirectoryDoesNotExist($this->getOutputPath(__FUNCTION__) . '/1.0.0');
    }

    /**
     * A role with only DELETE on a table sees the table, but not its columns: the message also
     * names this cause
     */
    public function testGenerateStopsForARoleThatDoesNotSeeTheColumns(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER)');
        $db->execute('CREATE ROLE ' . self::ROLE . " LOGIN NOSUPERUSER PASSWORD '" . self::ROLE . "'");
        $db->execute('GRANT USAGE ON SCHEMA "' . $this->getDefaultSchema() . '" TO ' . self::ROLE);
        $db->execute('GRANT DELETE ON ' . self::TABLE . ' TO ' . self::ROLE);

        try {
            $this->generate(
                $this->getOutputDir(__FUNCTION__),
                ['config' => $this->roleConfig()]
            );
            $this->fail('generate did not stop');
        } catch (DatabaseTableHasNoColumns $e) {
            $this->assertStringContainsString('the user of the connection has no right', $e->getMessage());
        } finally {
            // Close the connection of the role before the drop of the role
            Migration::setup(static::getMigrationsConfig());
            $db->execute('DROP OWNED BY ' . self::ROLE);
            $db->execute('DROP ROLE ' . self::ROLE);
        }
    }

    /**
     * The table with no column, and two rows
     */
    private function createTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' ()');
        $db->execute('INSERT INTO ' . self::TABLE . ' DEFAULT VALUES');
        $db->execute('INSERT INTO ' . self::TABLE . ' DEFAULT VALUES');
    }

    /**
     * @param array<string, mixed> $options
     */
    private function generate(string $dir, array $options, string $tables = self::TABLE): void
    {
        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
                'tableName'     => $tables,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    private function roleConfig(): Config
    {
        return Config::fromArray([
            'database' => [
                'adapter'  => 'postgresql',
                'host'     => $_ENV['POSTGRES_TEST_DB_HOST'],
                'port'     => $_ENV['POSTGRES_TEST_DB_PORT'],
                'username' => self::ROLE,
                'password' => self::ROLE,
                'dbname'   => $_ENV['POSTGRES_TEST_DB_DATABASE'],
                'schema'   => $_ENV['POSTGRES_TEST_DB_SCHEMA'],
            ],
        ]);
    }
}
