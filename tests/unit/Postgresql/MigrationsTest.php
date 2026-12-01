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

use Exception;
use PDOException;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function count;
use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_start;
use function str_repeat;
use function substr_count;

final class MigrationsTest extends AbstractPostgresqlTestCase
{
    protected function tearDown(): void
    {
        $this->removeDir($this->getOutputPath('pg-import-log'));
        parent::tearDown();
    }

    /**
     * @throws Exception
     */
    public function testGenerateWithExportOnCreate(): void
    {
        $tableName     = 'on_create';
        $migrationsDir = $this->getOutputDir(__FUNCTION__);

        $this->getPhalconDb()->createTable($tableName, $this->getDefaultSchema(), [
            'columns' => [
                new Column('id', [
                    'type'          => Column::TYPE_INTEGER,
                    'size'          => 10,
                    'notNull'       => true,
                    'first'         => true,
                    'primary'       => true,
                    'autoIncrement' => true,
                ]),
            ],
        ]);

        $this->insertRow($tableName, [1], ['id']);
        $this->insertRow($tableName, [2], ['id']);
        $this->insertRow($tableName, [3], ['id']);

        ob_start();
        try {
            Migrations::generate([
                'migrationsDir'   => $migrationsDir,
                'config'          => static::getMigrationsConfig(),
                'tableName'       => '@',
                'noAutoIncrement' => true,
                'exportData'      => 'oncreate',
            ]);
        } finally {
            ob_end_clean();
        }

        $migrationContents = file_get_contents($migrationsDir . '/1.0.0/' . $tableName . '.php');

        $this->assertSame(1, substr_count($migrationContents, 'this->batchInsert'));
        $this->assertStringContainsString(
            '3',
            file_get_contents($migrationsDir . '/1.0.0/' . $tableName . '.dat')
        );
    }

    public function testImportLogCopiesNoVersionWhenOneFails(): void
    {
        $this->getPhalconDb()->createTable('pg_import_log', $this->getDefaultSchema(), [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true])],
        ]);
        // The second version is longer than the version column (191 characters)
        $file = $this->getOutputDir('pg-import-log') . '/migration-version';
        file_put_contents($file, "1.0.0\n1795874588275612_" . str_repeat('a', 200) . "\n");

        $code = null;
        ob_start();
        try {
            Migrations::importLog(['config' => static::getMigrationsConfig(), 'log-path' => $file]);
        } catch (PDOException $exception) {
            $code = $exception->getCode();
        } finally {
            ob_end_clean();
        }

        // 22001: the value is too long for the column
        $this->assertSame('22001', $code);
        $this->assertSame([], $this->grabColumnFromDatabase(Migrations::MIGRATION_LOG_TABLE, 'version'));
    }

    /**
     * @throws Exception
     */
    public function testPostgresPhalconMigrationsTable(): void
    {
        $tableName     = 'pg_phalcon_migrations';
        $migrationsDir = $this->getOutputDir(__FUNCTION__);

        $this->getPhalconDb()->createTable($tableName, $this->getDefaultSchema(), [
            'columns' => [
                new Column('column_name', [
                    'type'    => Column::TYPE_INTEGER,
                    'size'    => 10,
                    'notNull' => true,
                    'first'   => true,
                ]),
            ],
        ]);

        ob_start();
        try {
            Migrations::generate([
                'migrationsDir' => [$migrationsDir],
                'config'        => static::getMigrationsConfig(),
                'tableName'     => '@',
            ]);
            $this->getPhalconDb()->dropTable($tableName, $this->getDefaultSchema());
            Migrations::run([
                'migrationsDir'  => $migrationsDir,
                'config'         => static::getMigrationsConfig(),
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }

        $indexes = $this->describeIndexes(Migrations::MIGRATION_LOG_TABLE);

        $this->assertTrue(
            $this->getPhalconDb()->tableExists($tableName, $this->getDefaultSchema())
        );
        $this->assertTrue(
            $this->getPhalconDb()->tableExists(Migrations::MIGRATION_LOG_TABLE, $this->getDefaultSchema())
        );
        $this->assertSame(1, count($indexes));
    }
}
