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

namespace Phalcon\Migrations\Tests\Unit\Mysql;

use Phalcon\Migrations\Exception\TableNotInMigrations;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;

use function file_exists;
use function file_get_contents;
use function ob_get_clean;
use function ob_start;
use function str_contains;

/**
 * MySQL counts the case of a table name only with lower_case_table_names 0: the options of export
 * and generate do the same
 *
 * @see https://github.com/phalcon/migrations/issues/709
 */
final class Issue709Test extends AbstractMysqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->getPhalconDb()->execute('CREATE TABLE `Users` (`id` INT)');
        $this->getPhalconDb()->execute('INSERT INTO `Users` VALUES (1)');
    }

    public function testExportComparesTheNameAsTheServer(): void
    {
        $this->generate([]);

        $this->assertStringContainsString('CREATE TABLE', $this->export($this->table()));

        if (!$this->ignoresTheCase()) {
            $this->expectException(TableNotInMigrations::class);
        }

        $this->assertStringContainsString('CREATE TABLE', $this->export('USERS'));
    }

    public function testExportDataFromTablesComparesTheNameAsTheServer(): void
    {
        $this->generate(['USERS']);
        $this->assertSame($this->ignoresTheCase(), $this->hasData($this->table()));

        $this->generate([$this->table()]);
        $this->assertTrue($this->hasData($this->table()));
    }

    private function export(string $tableName): string
    {
        ob_start();
        try {
            Migrations::export([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputPath('issue-709'),
                'tableName'     => $tableName,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * Generate version 1.0.0 of all the tables, with the data of the tables in the list
     *
     * @param list<string> $exportTables
     */
    private function generate(array $exportTables): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'               => static::getMigrationsConfig(),
                'exportDataFromTables' => $exportTables,
                'migrationsDir'        => $this->getOutputDir('issue-709'),
                'tableName'            => '@',
                'version'              => '1.0.0',
            ]);
        } finally {
            ob_get_clean();
        }
    }

    /**
     * The data file and the code of the data
     */
    private function hasData(string $table): bool
    {
        $file = $this->getOutputPath('issue-709/1.0.0/' . $table);
        $code = str_contains((string) file_get_contents($file . '.php'), 'batchInsert(');
        $this->assertSame($code, file_exists($file . '.dat'));

        return $code;
    }

    /**
     * The CI has a server with the value 0
     */
    private function ignoresTheCase(): bool
    {
        $row = $this->getPhalconDb()->fetchOne('SELECT @@lower_case_table_names AS value');

        return (int) $row['value'] !== 0;
    }

    /**
     * The name that the server has: with the value 1, it is in lower case
     */
    private function table(): string
    {
        return $this->getPhalconDb()->listTables($_ENV['MYSQL_TEST_DB_DATABASE'])[0];
    }
}
