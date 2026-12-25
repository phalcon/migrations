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

use function file_exists;
use function file_get_contents;
use function ob_get_clean;
use function ob_start;
use function str_contains;

/**
 * SQLite does not count the case of a table name: the options of export and generate also do not
 *
 * @see https://github.com/phalcon/migrations/issues/709
 */
final class Issue709Test extends AbstractSqliteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Users', 'roles'] as $table) {
            $this->getPhalconDb()->execute('CREATE TABLE "' . $table . '" ("id" INTEGER)');
            $this->getPhalconDb()->execute('INSERT INTO "' . $table . '" VALUES (1)');
        }
    }

    public function testExportDataFromTablesFindsTheNameInAnotherCase(): void
    {
        $this->generate(['none', 'USERS']);

        $this->assertTrue($this->hasData('Users'));
        $this->assertFalse($this->hasData('roles'));
    }

    public function testExportFindsTheNameInAnotherCase(): void
    {
        $this->generate([]);

        $output = $this->export('none, users');

        $this->assertStringContainsString('CREATE TABLE "Users"', $output);
        $this->assertStringNotContainsString('roles', $output);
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
}
