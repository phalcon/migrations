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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function file_exists;
use function file_get_contents;
use function ob_get_clean;
use function ob_start;
use function str_contains;

/**
 * PostgreSQL compares the exact names of the tables: the options of export and generate do the same
 *
 * @see https://github.com/phalcon/migrations/issues/709
 */
final class Issue709Test extends AbstractPostgresqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Users', 'users'] as $table) {
            $this->getPhalconDb()->execute('CREATE TABLE "' . $table . '" ("id" INTEGER)');
            $this->getPhalconDb()->execute('INSERT INTO "' . $table . '" VALUES (1)');
        }
    }

    public function testExportDataFromTablesFindsOnlyTheExactName(): void
    {
        $this->generate(['users']);

        $this->assertTrue($this->hasData('users'));
        $this->assertFalse($this->hasData('Users'));
    }

    public function testExportFindsOnlyTheExactName(): void
    {
        $this->generate([]);

        $output = $this->export('users');

        $this->assertStringContainsString('CREATE TABLE "users"', $output);
        $this->assertStringNotContainsString('Users', $output);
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
