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

use Phalcon\Migrations\Exception\TableHasOnlyGeneratedColumns;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function file_get_contents;
use function ob_end_clean;
use function ob_start;

/**
 * A table with only generated columns: generate with the data stops with a package exception.
 * PostgreSQL accepts the query with no field, so before, the data file was empty and a run lost
 * the rows with no message.
 *
 * @see https://github.com/phalcon/migrations/issues/547
 */
final class Issue547Test extends AbstractPostgresqlTestCase
{
    /**
     * A table with data, before the table with only generated columns in the order of the names
     */
    private const DATA_TABLE = 'data_547';
    private const TABLE      = 'issue_547';

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function exportOptionProvider(): array
    {
        return [
            'always'                  => [['exportData' => 'always']],
            'oncreate'                => [['exportData' => 'oncreate']],
            'export-data-from-tables' => [['exportDataFromTables' => [self::TABLE]]],
        ];
    }

    public function testDryGenerateWithDataWritesNoFile(): void
    {
        $this->createTable();

        $this->generate(__FUNCTION__, ['exportData' => 'always', 'dry' => true]);

        $this->assertDirectoryDoesNotExist($this->getOutputPath(__FUNCTION__) . '/1.0.0');
    }

    /**
     * The stop removes the version folder that the run made, also with the data file of a table
     * before the table with only generated columns
     */
    public function testGenerateOfAllTablesWithDataWritesNoFile(): void
    {
        $this->createTable();
        $this->createDataTable();

        try {
            $this->generate(__FUNCTION__, ['exportData' => 'always'], '@');
            $this->fail('generate did not stop');
        } catch (TableHasOnlyGeneratedColumns $e) {
            $this->assertStringContainsString("'" . self::TABLE . "'", $e->getMessage());
        }

        $this->assertDirectoryDoesNotExist($this->getOutputPath(__FUNCTION__) . '/1.0.0');
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('exportOptionProvider')]
    public function testGenerateWithDataStops(array $options): void
    {
        $this->createTable();

        try {
            $this->generate(__FUNCTION__, $options);
            $this->fail('generate did not stop');
        } catch (TableHasOnlyGeneratedColumns $e) {
            $this->assertStringContainsString("'" . self::TABLE . "'", $e->getMessage());
        }

        $this->assertDirectoryDoesNotExist($this->getOutputPath(__FUNCTION__) . '/1.0.0');
    }

    public function testGenerateWithNoDataWritesTheFile(): void
    {
        $this->createTable();

        $this->generate(__FUNCTION__, []);

        $path = $this->getOutputPath(__FUNCTION__) . '/1.0.0/' . self::TABLE;
        $this->assertMatchesRegularExpression(
            "/'g',\s*\[[^\]]*'generated' => /",
            (string) file_get_contents($path . '.php')
        );
        $this->assertFileDoesNotExist($path . '.dat');
    }

    /**
     * The advice of the message: the data of the other tables only
     */
    public function testGenerateWithTheDataOfTheOtherTablesWritesTheFiles(): void
    {
        $this->createTable();
        $this->createDataTable();

        $this->generate(
            __FUNCTION__,
            ['exportDataFromTables' => [self::DATA_TABLE]],
            self::TABLE . ',' . self::DATA_TABLE
        );

        $path = $this->getOutputPath(__FUNCTION__) . '/1.0.0/';
        $this->assertSame("7\n", file_get_contents($path . self::DATA_TABLE . '.dat'));
        $this->assertStringNotContainsString(
            'batchInsert',
            (string) file_get_contents($path . self::TABLE . '.php')
        );
        $this->assertFileDoesNotExist($path . self::TABLE . '.dat');
    }

    /**
     * The table with data, and one row
     */
    private function createDataTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::DATA_TABLE . ' (id INTEGER)');
        $db->execute('INSERT INTO ' . self::DATA_TABLE . ' VALUES (7)');
    }

    /**
     * The table with only a generated column, and two rows
     */
    private function createTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (g INTEGER GENERATED ALWAYS AS (1) STORED)');
        $db->execute('INSERT INTO ' . self::TABLE . ' DEFAULT VALUES');
        $db->execute('INSERT INTO ' . self::TABLE . ' DEFAULT VALUES');
    }

    /**
     * @param array<string, mixed> $options
     */
    private function generate(string $name, array $options, string $tables = self::TABLE): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($name),
                'tableName'     => $tables,
                'version'       => '1.0.0',
            ] + $options);
        } finally {
            ob_end_clean();
        }
    }
}
