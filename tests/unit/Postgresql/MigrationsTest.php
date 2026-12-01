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

use function array_map;
use function count;
use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function str_repeat;
use function substr_count;

final class MigrationsTest extends AbstractPostgresqlTestCase
{
    protected function tearDown(): void
    {
        $this->removeDir($this->getOutputPath('pg-import-log'));
        $this->removeDir($this->getOutputPath('pg-skip-foreign-checks'));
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

    public function testRunWithSkipForeignChecksAddsRowWithNoParent(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE "pg_skip_parent" ("id" INTEGER NOT NULL PRIMARY KEY)');
        $db->execute(
            'CREATE TABLE "pg_skip_child" ("id" INTEGER NOT NULL PRIMARY KEY, "parent_id" INTEGER NOT NULL,'
            . ' CONSTRAINT "fk_pg_skip" FOREIGN KEY ("parent_id") REFERENCES "pg_skip_parent" ("id"))'
        );

        // The migration adds a row with no parent row
        $migrationsDir = $this->getOutputDir('pg-skip-foreign-checks');
        mkdir($migrationsDir . '/1.0.0');
        file_put_contents(
            $migrationsDir . '/1.0.0/pg_skip_child.php',
            <<<'PHP'
            <?php

            use Phalcon\Migrations\Mvc\Model\Migration;

            return new class extends Migration {
                public function up(): void
                {
                    $this->getConnection()->execute('INSERT INTO "pg_skip_child" VALUES (1, 99)');
                }
            };
            PHP
        );
        $options = [
            'migrationsDir'  => $migrationsDir,
            'config'         => static::getMigrationsConfig(),
            'migrationsInDb' => true,
        ];

        // With the checks, the database stops the row
        $code = null;
        try {
            $this->runQuiet($options);
        } catch (PDOException $exception) {
            $code = $exception->getCode();
        }
        $this->assertSame('23503', $code);

        $this->runQuiet($options + ['skip-foreign-checks' => true]);

        $this->assertSame(['99'], array_map('strval', $this->grabColumnFromDatabase('pg_skip_child', 'parent_id')));
        $this->assertSame(['1.0.0'], $this->grabColumnFromDatabase(Migrations::MIGRATION_LOG_TABLE, 'version'));
    }

    private function runQuiet(array $options): void
    {
        ob_start();
        try {
            Migrations::run($options);
        } finally {
            ob_end_clean();
        }
    }
}
