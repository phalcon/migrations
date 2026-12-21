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
    private const TABLE = 'issue_547';

    public function testGenerateWithDataStops(): void
    {
        $this->createTable();
        $path = $this->getOutputPath(__FUNCTION__) . '/1.0.0/' . self::TABLE;

        try {
            $this->generate(__FUNCTION__, 'always');
            $this->fail('generate did not stop');
        } catch (TableHasOnlyGeneratedColumns $e) {
            $this->assertStringContainsString("'" . self::TABLE . "'", $e->getMessage());
        }

        $this->assertFileDoesNotExist($path . '.dat');
        $this->assertFileDoesNotExist($path . '.php');
    }

    public function testGenerateWithNoDataWritesTheFile(): void
    {
        $this->createTable();

        $this->generate(__FUNCTION__, null);

        $path = $this->getOutputPath(__FUNCTION__) . '/1.0.0/' . self::TABLE;
        $this->assertMatchesRegularExpression(
            "/'g',\s*\[[^\]]*'generated' => /",
            (string) file_get_contents($path . '.php')
        );
        $this->assertFileDoesNotExist($path . '.dat');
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

    private function generate(string $name, ?string $data): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($name),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
                'exportData'    => $data,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
