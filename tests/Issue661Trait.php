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

namespace Phalcon\Migrations\Tests;

use Phalcon\Migrations\Exception\DatabaseTableNotFound;
use Phalcon\Migrations\Migrations;
use PHPUnit\Framework\Attributes\DataProvider;

use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * generate with the name of a table that the database does not have wrote a file with no columns,
 * or stopped with the SQL error of the export. Now it stops before it writes a file.
 *
 * @see https://github.com/phalcon/migrations/issues/661
 */
trait Issue661Trait
{
    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function optionProvider(): array
    {
        return [
            'no data'                 => [[]],
            'always'                  => [['exportData' => 'always']],
            'oncreate'                => [['exportData' => 'oncreate']],
            'export-data-from-tables' => [['exportDataFromTables' => ['issue_661_missing']]],
            'dry'                     => [['dry' => true]],
        ];
    }

    /**
     * The run did not make the folder: the stop does not remove it, or a file of the user in it
     */
    public function testGenerateKeepsAFolderThatWasThere(): void
    {
        $dir    = $this->getOutputDir(__FUNCTION__);
        $folder = $dir . '/1.0.0';
        mkdir($folder);
        file_put_contents($folder . '/notes.txt', 'a file of the user');

        $this->assertStops($dir, '1.0.0', 'issue_661_missing', 'issue_661_missing', [
            'exportData' => 'always',
            'force'      => true,
        ]);

        $this->assertStringEqualsFile($folder . '/notes.txt', 'a file of the user');
    }

    /**
     * The first generate after the drop writes the drop file (#347). In the next one, the list still
     * has the name of the table.
     */
    public function testGenerateOfADroppedTableStopsAfterItsDropFile(): void
    {
        $this->createTables('issue_661_a', 'issue_661_b');
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->generate($dir, '1.0.0', 'issue_661_a,issue_661_b');
        $this->getPhalconDb()->execute('DROP TABLE issue_661_b');

        $this->generate($dir, '1.0.1', 'issue_661_a,issue_661_b');

        $this->assertStringContainsString(
            'dropTable',
            (string) file_get_contents($dir . '/1.0.1/issue_661_b.php')
        );
        $this->assertStops($dir, '1.0.2', 'issue_661_a,issue_661_b', 'issue_661_b');
        $this->assertDirectoryDoesNotExist($dir . '/1.0.2');
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('optionProvider')]
    public function testGenerateOfAMissingTableStops(array $options): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);

        $this->assertStops($dir, '1.0.0', 'issue_661_missing', 'issue_661_missing', $options);

        $this->assertDirectoryDoesNotExist($dir . '/1.0.0');
    }

    /**
     * With data, the table before the missing table can have a data file when generate stops
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('optionProvider')]
    public function testGenerateOfATableAndAMissingTableWritesNoFile(array $options): void
    {
        $this->createTables('issue_661_a');
        $dir = $this->getOutputDir(__FUNCTION__);

        $this->assertStops($dir, '1.0.0', 'issue_661_a,issue_661_missing', 'issue_661_missing', $options);

        $this->assertDirectoryDoesNotExist($dir . '/1.0.0');
    }

    /**
     * A view is not a table, but the database shows its columns: as before, it gets a file
     */
    public function testGenerateOfAViewWritesItsFile(): void
    {
        $this->createTables('issue_661_a');
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->getPhalconDb()->execute('CREATE VIEW issue_661_view AS SELECT id FROM issue_661_a');

        try {
            $this->generate($dir, '1.0.0', 'issue_661_view');
        } finally {
            $this->getPhalconDb()->execute('DROP VIEW issue_661_view');
        }

        $this->assertStringContainsString(
            "'columns'",
            (string) file_get_contents($dir . '/1.0.0/issue_661_view.php')
        );
    }

    /**
     * The name after the last comma is empty: generate wrote a file with the name .php
     */
    public function testGenerateWithACommaAtTheEndStops(): void
    {
        $this->createTables('issue_661_a');
        $dir = $this->getOutputDir(__FUNCTION__);

        $this->assertStops($dir, '1.0.0', 'issue_661_a,', '');

        $this->assertDirectoryDoesNotExist($dir . '/1.0.0');
    }

    /**
     * @param array<string, mixed> $options
     */
    private function assertStops(
        string $dir,
        string $version,
        string $tables,
        string $missing,
        array $options = []
    ): void {
        try {
            $this->generate($dir, $version, $tables, $options);
        } catch (DatabaseTableNotFound $e) {
            $this->assertStringContainsString("'{$missing}'", $e->getMessage());

            return;
        }

        $this->fail('generate did not stop');
    }

    private function createTables(string ...$tables): void
    {
        foreach ($tables as $table) {
            $this->getPhalconDb()->execute("CREATE TABLE {$table} (id INTEGER NOT NULL PRIMARY KEY)");
            $this->getPhalconDb()->execute("INSERT INTO {$table} VALUES (7)");
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    private function generate(string $dir, string $version, string $tables, array $options = []): void
    {
        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
                'tableName'     => $tables,
                'version'       => $version,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
