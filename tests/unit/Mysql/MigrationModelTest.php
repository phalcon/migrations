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

use PDOException;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\ColumnNotValid;
use Phalcon\Migrations\Exception\DatabaseAdapterNotSet;
use Phalcon\Migrations\Exception\FailedToAddForeignKey;
use Phalcon\Migrations\Exception\IndexNotValid;
use Phalcon\Migrations\Exception\ReferenceNotValid;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Exception\TableHasNoColumns;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Db\FakeColumn as PhalconColumn;
use Phalcon\Migrations\Tests\Fakes\Db\FakeIndex as PhalconIndex;
use Phalcon\Migrations\Tests\Fakes\Db\FakeReference as PhalconReference;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\IncrementalItem;
use Phalcon\Migrations\Version\ItemCollection;
use stdClass;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_match;
use function sort;
use function str_starts_with;
use function substr_count;
use function touch;

final class MigrationModelTest extends AbstractMysqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());
    }

    protected function tearDown(): void
    {
        // A failed batch method can leave the transaction of the migration
        // open. It locks the tables, and parent::tearDown() cannot drop them.
        try {
            Migration::getAdapter()->rollback();
        } catch (PDOException) {
        }

        Migrations::resetStorage();
        parent::tearDown();
    }

    public function testBatchDeleteClearsTable(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $table  = 'mm_batch_delete';

        $this->getPhalconDb()->createTable($table, $schema, [
            'columns' => [
                new Column('id', [
                    'type'    => Column::TYPE_INTEGER,
                    'size'    => 11,
                    'notNull' => true,
                    'first'   => true,
                ]),
            ],
        ]);

        $this->getPhalconDb()->execute("INSERT INTO `{$table}` VALUES (1), (2), (3)");

        $dir = $this->getOutputDir('mm-batch-delete-data');
        mkdir($dir . '/1.0.0', 0755);
        file_put_contents($dir . '/1.0.0/' . $table . '.dat', "1\n2\n3\n");

        Migration::setMigrationPath($dir . '/');
        $fake = new MigrationFake();
        $fake->setVersion('1.0.0');
        $fake->batchDelete($table);

        $this->assertNumRecords(0, $table);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/223
     */
    public function testBatchDeleteClearsTableWithNoIdColumn(): void
    {
        $table = 'mm_batch_delete_no_id';

        $this->getPhalconDb()->createTable($table, $_ENV['MYSQL_TEST_DB_DATABASE'], [
            'columns' => [
                new Column('code', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true]),
            ],
        ]);
        $this->getPhalconDb()->execute("INSERT INTO `{$table}` VALUES ('A'), ('B')");

        $this->migrationWithData(__FUNCTION__, $table, "A\nB\n")->batchDelete($table);

        $this->assertNumRecords(0, $table);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/223
     */
    public function testBatchDeleteQuotesTheTableName(): void
    {
        $table = 'order';

        $this->getPhalconDb()->createTable($table, $_ENV['MYSQL_TEST_DB_DATABASE'], [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
        ]);
        $this->getPhalconDb()->execute("INSERT INTO `{$table}` VALUES (1), (2)");

        $this->migrationWithData(__FUNCTION__, $table, "1\n2\n")->batchDelete($table);

        $this->assertNumRecords(0, $table);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/223
     */
    public function testBatchDeleteRollsBackOnError(): void
    {
        $migration = $this->migrationWithData(__FUNCTION__, 'mm_batch_delete_missing', "1\n");

        try {
            $migration->batchDelete('mm_batch_delete_missing');
            $this->fail('batchDelete() must throw for a table that does not exist');
        } catch (PDOException) {
        }

        $this->assertNoOpenTransaction();
    }

    public function testBatchDeleteSkipsWhenNoDatFile(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->getPhalconDb()->createTable('mm_batch_del_skip', $schema, [
            'columns' => [
                new Column('id', [
                    'type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true,
                ]),
            ],
        ]);

        $dir = $this->getOutputDir('mm-batch-delete-skip');
        mkdir($dir . '/1.0.0', 0755);

        Migration::setMigrationPath($dir . '/');
        $fake = new MigrationFake();
        $fake->setVersion('1.0.0');
        $this->getPhalconDb()->execute('INSERT INTO `mm_batch_del_skip` VALUES (1)');
        $fake->batchDelete('mm_batch_del_skip');

        $this->assertNumRecords(1, 'mm_batch_del_skip');
    }

    public function testBatchInsertInsertsRowsFromDatFile(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $table  = 'mm_batch_insert';

        $this->getPhalconDb()->createTable($table, $schema, [
            'columns' => [
                new Column('id', [
                    'type'    => Column::TYPE_INTEGER,
                    'size'    => 11,
                    'notNull' => true,
                    'first'   => true,
                ]),
                new Column('name', [
                    'type'    => Column::TYPE_VARCHAR,
                    'size'    => 100,
                    'notNull' => true,
                ]),
            ],
        ]);

        $dir = $this->getOutputDir('mm-batch-insert-data');
        mkdir($dir . '/1.0.0', 0755);
        file_put_contents($dir . '/1.0.0/' . $table . '.dat', "1,Alice\n2,Bob\n3,Carol\n");

        Migration::setMigrationPath($dir . '/');
        $fake = new MigrationFake();
        $fake->setVersion('1.0.0');
        $fake->batchInsert($table, ['`id`', '`name`']);

        $this->assertNumRecords(3, $table);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/327
     */
    public function testBatchInsertQuotesTheColumnNames(): void
    {
        $table = 'mm_batch_columns';
        $this->getPhalconDb()->execute("CREATE TABLE `{$table}` (`id` INT NOT NULL, `order` INT NOT NULL)");

        // A reserved word as a column name
        $this->migrationWithData(__FUNCTION__, $table, "1,5\n")->batchInsert($table, ['id', 'order']);

        $row = $this->getPhalconDb()->fetchOne("SELECT `order` FROM `{$table}`");
        $this->assertSame(['order' => 5], array_map('intval', $row));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/223
     */
    public function testBatchInsertQuotesTheTableName(): void
    {
        $table = 'order';

        $this->getPhalconDb()->createTable($table, $_ENV['MYSQL_TEST_DB_DATABASE'], [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
        ]);

        $this->migrationWithData(__FUNCTION__, $table, "1\n2\n")->batchInsert($table, ['id']);

        $this->assertNumRecords(2, $table);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/223
     */
    public function testBatchInsertRollsBackOnError(): void
    {
        $table = 'mm_batch_insert_error';

        $this->getPhalconDb()->createTable($table, $_ENV['MYSQL_TEST_DB_DATABASE'], [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);

        // One row for each INSERT: the second INSERT fails on the duplicate key
        $migration = $this->migrationWithData(__FUNCTION__, $table, "1\n1\n");
        try {
            $migration->batchInsert($table, ['id'], 1);
            $this->fail('batchInsert() must throw for a duplicate key');
        } catch (PDOException $exception) {
            $this->assertStringContainsString('Duplicate entry', $exception->getMessage());
        }

        $this->assertNoOpenTransaction();

        // The connection of the migration does not see the first row: it was rolled back
        $count = Migration::getAdapter()->fetchOne("SELECT COUNT(*) AS cnt FROM `{$table}`");
        $this->assertSame(0, (int) $count['cnt']);
    }

    // -------------------------------------------------------------------------
    // batchInsert / batchDelete
    // -------------------------------------------------------------------------

    public function testBatchInsertSkipsWhenNoDatFile(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->getPhalconDb()->createTable('mm_batch_skip', $schema, [
            'columns' => [
                new Column('id', [
                    'type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true,
                ]),
            ],
        ]);

        $dir = $this->getOutputDir('mm-batch-insert');
        mkdir($dir . '/1.0.0', 0755);

        Migration::setMigrationPath($dir . '/');
        $fake = new MigrationFake();
        $fake->setVersion('1.0.0');
        $fake->batchInsert('mm_batch_skip', ['id']);

        $this->assertNumRecords(0, 'mm_batch_skip');
    }

    /**
     * The test server has lower_case_table_names 0. With the connection of the model for the
     * config, the case of a table name matters; with no connection for the config, it does not
     * (#347, #478).
     */
    public function testDatabaseComparesTheTableNamesAsIsSameTable(): void
    {
        $config = static::getMigrationsConfig();
        Migration::setup($config);
        $server = Migration::getAdapter()->fetchOne('SELECT @@lower_case_table_names AS value');
        $this->assertSame(0, (int) $server['value']);

        $other    = Config::fromArray(['database' => ['adapter' => 'mysql']]);
        $database = new Database(Migration::getAdapter(), $config);

        $this->assertFalse(Migration::isSameTable($config, 'Users', 'users'));
        $this->assertTrue(Migration::isSameTable($config, 'users', 'users'));
        $this->assertTrue(Migration::isSameTable($other, 'Users', 'users'));
        $this->assertTrue(Migration::isSameTable($other, 'users', 'users'));
        $this->assertFalse($database->isSameTable('Users', 'users'));
        $this->assertTrue($database->isSameTable('users', 'users'));
    }

    /**
     * generate() prints the normal form of each column: the read gives sizes
     * that MySQL does not store (#342, #389)
     */
    public function testGeneratePrintsTheNormalForm(): void
    {
        Migration::getAdapter()->execute(
            'CREATE TABLE `mm_gen_normal` (`id` INT NOT NULL, `body` TEXT NOT NULL, `rate` DOUBLE NOT NULL,'
            . ' PRIMARY KEY (`id`))'
        );

        $code = Migration::generate(new IncrementalItem('1.0.0'), 'mm_gen_normal');

        $this->assertStringContainsString("'type' => Column::TYPE_TEXT", $code);
        $this->assertStringNotContainsString("'size' => 65535", $code);
        $this->assertStringNotContainsString("'size' => 22", $code);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testGenerateWritesAnIndexOnAnExpression(): void
    {
        $this->createExpressionIndexTable();

        ob_start();
        try {
            $code = Migration::generate(new IncrementalItem('1.0.0'), 'mm_expr_index');
        } finally {
            $output = (string) ob_get_clean();
        }

        $this->assertStringContainsString(
            "use Phalcon\\Migrations\\Db\\Index;\nuse Phalcon\\Migrations\\Db\\IndexExpression;\n",
            $code
        );
        $this->assertStringContainsString(
            "new Index('mm_expr_index_lower', [new IndexExpression('lower(`email`)')], '')",
            $code
        );
        $this->assertStringContainsString(
            "new Index('mm_expr_index_mixed', ['id', new IndexExpression('lower(`email`)')], '')",
            $code
        );
        $this->assertStringNotContainsString('has a part on an expression', $output);
    }

    /**
     * The use line of IndexExpression is only in a file that needs it (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testGenerateWritesNoIndexExpressionUseLineWithNoExpression(): void
    {
        Migration::getAdapter()->execute(
            'CREATE TABLE `mm_gen_plain` (`id` INT NOT NULL, `email` VARCHAR(100) NOT NULL, PRIMARY KEY (`id`),'
            . ' KEY `mm_gen_plain_email` (`email`))'
        );

        $code = Migration::generate(new IncrementalItem('1.0.0'), 'mm_gen_plain');

        $this->assertStringContainsString("'mm_gen_plain_email'", $code);
        $this->assertStringNotContainsString('IndexExpression', $code);
    }

    public function testGenerateWritesReferencedSchemaByDefault(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->createParentAndChild('mm_gen_parent', 'mm_gen_child');

        $code = Migration::generate(new IncrementalItem('1.0.0'), 'mm_gen_child');
        $all  = Migration::generateAll(new IncrementalItem('1.0.0'));

        $this->assertStringContainsString("'referencedSchema' => '{$schema}'", $code);
        $this->assertStringContainsString("'referencedSchema' => '{$schema}'", $all['mm_gen_child']);
    }

    public function testGetAdapterReturnsAdapter(): void
    {
        $adapter = Migration::getAdapter();

        $this->assertNotNull($adapter);
    }

    public function testGetConnectionReturnsAdapter(): void
    {
        $fake = new MigrationFake();

        $this->assertSame(Migration::getAdapter(), $fake->getConnection());
    }

    public function testGetSchemaReturnsDatabaseName(): void
    {
        $schema = Migration::getSchema();

        $this->assertSame($_ENV['MYSQL_TEST_DB_DATABASE'], $schema);
    }

    /**
     * The test server has lower_case_table_names 0: it keeps the case of a
     * table name (decision D2.4)
     *
     * @see https://github.com/phalcon/migrations/issues/343
     */
    public function testIsSameTableFollowsTheServer(): void
    {
        $config = static::getMigrationsConfig();
        Migration::setup($config);
        $server = Migration::getAdapter()->fetchOne('SELECT @@lower_case_table_names AS value');
        $this->assertSame(0, (int) $server['value']);

        $this->assertFalse(Migration::isSameTable($config, 'Phalcon_Migrations', 'phalcon_migrations'));
        $this->assertTrue(Migration::isSameTable($config, 'users', 'users'));
    }

    /**
     * A config that is not the config of setup() uses the adapter of the
     * caller. With no adapter, the case does not matter, as before. The
     * adapter of the caller comes before the adapter of setup().
     *
     * @see https://github.com/phalcon/migrations/issues/343
     */
    public function testIsSameTableUsesTheAdapterOfTheCaller(): void
    {
        $config = Config::fromArray(['database' => ['adapter' => 'mysql']]);

        $this->assertFalse(Migration::isSameTable($config, 'Users', 'users', Migration::getAdapter()));
        $this->assertTrue(Migration::isSameTable($config, 'Users', 'users'));

        // A server with lower_case_table_names 1, and the config of setup() (0)
        $setup = static::getMigrationsConfig();
        Migration::setup($setup);
        $caller = $this->createMock(AdapterInterface::class);
        $caller->method('fetchOne')->willReturn(['value' => '1']);

        $this->assertTrue(Migration::isSameTable($setup, 'Users', 'users', $caller));
        $this->assertFalse(Migration::isSameTable($setup, 'Users', 'users'));
    }

    public function testMigrateWithoutSkipForeignChecksChecksTheForeignKeys(): void
    {
        $this->createParentAndChild('mm_fk_on_parent', 'mm_fk_on_child');
        $dir = $this->getOutputDir('mm-migrate-fk-on');
        mkdir($dir . '/1.0.0');
        // A row of the child with no parent
        file_put_contents(
            $dir . '/1.0.0/mm_fk_on_child.php',
            "<?php\n\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\nreturn new class extends Migration {\n"
            . "    public function up(): void\n    {\n"
            . "        \$this->getConnection()->execute('INSERT INTO mm_fk_on_child VALUES (1, 99)');\n    }\n};\n"
        );
        Migration::setMigrationPath($dir);

        $this->expectException(PDOException::class);

        Migration::migrate('mm_fk_on_child', new IncrementalItem('0.0.0'), new IncrementalItem('1.0.0'));
    }

    public function testMigrateWithoutSkipForeignChecksKeepsTheChecks(): void
    {
        $dir = $this->getOutputDir('mm-migrate-checks');
        $this->writeMigrationFile($dir, '1.0.0', 'mm_migrate_checks', ['id'], false);
        Migration::setMigrationPath($dir);

        $adapter = Migration::getAdapter();
        $adapter->execute('SET FOREIGN_KEY_CHECKS=0');
        try {
            Migration::migrate('mm_migrate_checks', new IncrementalItem('0.0.0'), new IncrementalItem('1.0.0'));

            $this->assertSame(0, (int) $adapter->fetchOne('SELECT @@FOREIGN_KEY_CHECKS AS checks')['checks']);
        } finally {
            $adapter->execute('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    /**
     * With skip-foreign-checks, the checks get back the value of before the
     * migration, also when it was off, and also after an error
     *
     * @see https://github.com/phalcon/migrations/issues/323
     */
    public function testMigrateWithSkipForeignChecksPutsBackTheChecks(): void
    {
        $dir = $this->getOutputDir('mm-migrate-skip-checks');
        $this->writeMigrationFile($dir, '1.0.0', 'mm_skip_checks', ['id'], false);
        mkdir($dir . '/1.0.1');
        file_put_contents(
            $dir . '/1.0.1/mm_skip_checks.php',
            "<?php\n\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\nreturn new class extends Migration {\n"
            . "    public function morph(): void\n    {\n"
            . "        throw new \\RuntimeException('Morph failed');\n    }\n};\n"
        );
        Migration::setMigrationPath($dir);
        $adapter = Migration::getAdapter();
        $checks  = fn (): int => (int) $adapter->fetchOne('SELECT @@FOREIGN_KEY_CHECKS AS checks')['checks'];

        try {
            $adapter->execute('SET FOREIGN_KEY_CHECKS=0');
            Migration::migrate('mm_skip_checks', new IncrementalItem('0.0.0'), new IncrementalItem('1.0.0'), true);
            $this->assertSame(0, $checks());

            $adapter->execute('SET FOREIGN_KEY_CHECKS=1');
            try {
                Migration::migrate('mm_skip_checks', new IncrementalItem('1.0.0'), new IncrementalItem('1.0.1'), true);
                $this->fail('No exception for the morph');
            } catch (\RuntimeException $exception) {
                $this->assertSame('Morph failed', $exception->getMessage());
            }
            $this->assertSame(1, $checks());
        } finally {
            $adapter->execute('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    /**
     * The file has the texts of the database: no line, and a second morph
     * changes nothing (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphCreatesAnIndexOnAnExpressionWithNoLine(): void
    {
        $definition = $this->expressionIndexDefinition('lower(`email`)');

        $this->assertStringNotContainsString('the database gives', $this->morphOutput('mm_expr_index', $definition));
        $this->assertSame([], $this->morphWrites('mm_expr_index', $definition));
    }

    /**
     * MySQL refuses to drop a column that an index on an expression uses: the
     * morph drops the index first (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphDropsAnIndexOnAnExpressionBeforeTheDropOfItsColumn(): void
    {
        $this->createExpressionIndexTable();
        $definition = [
            'columns' => [$this->intColumn('id')],
            'indexes' => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY)],
        ];

        ob_start();
        try {
            $this->morphWrites('mm_expr_index', $definition);
        } finally {
            $output = ob_get_clean();
        }

        $this->assertSame(['id'], $this->columnNames('mm_expr_index'));
        $indexes = Migration::getAdapter()->listIndexes($_ENV['MYSQL_TEST_DB_DATABASE'], 'mm_expr_index');
        $this->assertArrayNotHasKey('mm_expr_index_plain', $indexes);
        $this->assertArrayNotHasKey('mm_expr_index_lower', $indexes);
        $this->assertArrayNotHasKey('mm_expr_index_mixed', $indexes);
        $this->assertStringContainsString($this->expressionDropLine('mm_expr_index_lower'), $output);
        $this->assertStringContainsString($this->expressionDropLine('mm_expr_index_mixed'), $output);
    }

    /**
     * The files can have an index on an expression: the morph drops one that
     * the file does not have (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphDropsAnIndexOnAnExpressionThatTheFileDoesNotHave(): void
    {
        $this->createExpressionIndexTable();
        $definition = [
            'columns' => [
                $this->intColumn('id'),
                new Column('email', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('mm_expr_index_plain', ['email']),
            ],
        ];

        ob_start();
        try {
            $this->morphWrites('mm_expr_index', $definition);
        } finally {
            $output = ob_get_clean();
        }

        $indexes = Migration::getAdapter()->listIndexes($_ENV['MYSQL_TEST_DB_DATABASE'], 'mm_expr_index');
        $this->assertArrayHasKey('mm_expr_index_plain', $indexes);
        $this->assertArrayNotHasKey('mm_expr_index_lower', $indexes);
        $this->assertArrayNotHasKey('mm_expr_index_mixed', $indexes);
        $this->assertStringContainsString($this->expressionDropLine('mm_expr_index_lower'), $output);
        $this->assertStringContainsString($this->expressionDropLine('mm_expr_index_mixed'), $output);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphKeepsAnIndexOnAnExpressionWithTheSameText(): void
    {
        $this->createExpressionIndexTable();

        $this->assertSame([], $this->morphWrites('mm_expr_index', $this->expressionIndexDefinition('lower(`email`)')));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphPrintsTheTextOfTheDatabaseForANewTable(): void
    {
        $output = $this->morphOutput('mm_expr_index', $this->expressionIndexDefinition('lower(email)'));

        $this->assertSame(1, substr_count($output, $this->expressionTextLine('lower(`email`)', 'lower(email)')));
    }

    /**
     * The database gives another text for the expression of the file: each morph makes the index
     * again, and prints a line (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphPrintsTheTextOfTheDatabaseForAnotherText(): void
    {
        $this->createExpressionIndexTable();
        $definition = $this->expressionIndexDefinition('lower(email)');
        $line       = $this->expressionTextLine('lower(`email`)', 'lower(email)');

        $this->assertStringContainsString($line, $this->morphOutput('mm_expr_index', $definition));
        $this->assertStringContainsString($line, $this->morphOutput('mm_expr_index', $definition));
    }

    /**
     * The line also comes for an expression that is after a column in the index (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphPrintsTheTextOfTheDatabaseForAPartAfterAColumn(): void
    {
        $this->createExpressionIndexTable();
        $definition               = $this->expressionIndexDefinition('lower(`email`)');
        $definition['indexes'][3] = new Index('mm_expr_index_mixed', ['id', new IndexExpression('lower(email)')]);

        $this->assertStringContainsString(
            "The index mm_expr_index_mixed of the table mm_expr_index: the database gives the expression"
            . " 'lower(`email`)' for 'lower(email)'.",
            $this->morphOutput('mm_expr_index', $definition)
        );
    }

    /**
     * MySQL refuses to rename a column that an index on an expression uses:
     * the morph drops the index first, and adds the index of the file after
     * the rename (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphRenamesAColumnOfAnIndexOnAnExpression(): void
    {
        Migration::getAdapter()->execute(
            'CREATE TABLE `mm_expr_rename` (`id` INT NOT NULL, `email` VARCHAR(100) NOT NULL, PRIMARY KEY (`id`),'
            . ' KEY `mm_expr_rename_lower` ((lower(`email`))))'
        );
        $definition = [
            'columns' => [
                $this->intColumn('id'),
                new Column('mail', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('mm_expr_rename_lower', [new IndexExpression('lower(`mail`)')]),
            ],
        ];

        $this->morphWrites('mm_expr_rename', $definition);

        $this->assertSame(['id', 'mail'], $this->columnNames('mm_expr_rename'));
        $indexes = Migration::getAdapter()->listIndexes($_ENV['MYSQL_TEST_DB_DATABASE'], 'mm_expr_rename');
        $this->assertEquals([new IndexExpression('lower(`mail`)')], $indexes['mm_expr_rename_lower']->getColumns());
    }

    public function testMorphTableAddsOldFormatReferenceToExistingTable(): void
    {
        $this->createParentAndChild('mm_old_add_parent', 'mm_old_add_child', false);

        (new MigrationFake())->morphTable('mm_old_add_child', [
            'columns'    => [$this->intColumn('id'), $this->intColumn('parent_id')],
            'references' => [
                new PhalconReference('fk_mm_old_add', [
                    'referencedSchema'  => $_ENV['MYSQL_TEST_DB_DATABASE'],
                    'referencedTable'   => 'mm_old_add_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                    'onUpdate'          => 'CASCADE',
                    'onDelete'          => 'CASCADE',
                ]),
            ],
        ]);

        $reference = $this->describeReferences('mm_old_add_child')['fk_mm_old_add'];
        $this->assertSame('CASCADE', $reference->getOnUpdate());
        $this->assertSame('CASCADE', $reference->getOnDelete());
    }

    public function testMorphTableAddsPrimaryKey(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE `mm_add_pk` (`id` INT NOT NULL)');

        (new MigrationFake())->morphTable('mm_add_pk', [
            'columns' => [$this->intColumn('id')],
            'indexes' => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY)],
        ]);

        $this->assertSame(['id'], $this->describeIndexes('mm_add_pk')['PRIMARY']->getColumns());
    }

    public function testMorphTableAddsPrimaryKeyFromNameOrType(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `mm_pk_name` (`id` INT NOT NULL)');
        $db->execute('CREATE TABLE `mm_pk_type` (`id` INT NOT NULL)');

        // The name PRIMARY with no type, and the type with another name
        (new MigrationFake())->morphTable('mm_pk_name', [
            'columns' => [$this->intColumn('id')],
            'indexes' => [new Index('PRIMARY', ['id'], '')],
        ]);
        (new MigrationFake())->morphTable('mm_pk_type', [
            'columns' => [$this->intColumn('id')],
            'indexes' => [new Index('pk_mm_pk_type', ['id'], Index::TYPE_PRIMARY)],
        ]);

        $this->assertSame(['id'], $this->describeIndexes('mm_pk_name')['PRIMARY']->getColumns());
        $this->assertSame(['id'], $this->describeIndexes('mm_pk_type')['PRIMARY']->getColumns());
    }

    public function testMorphTableAddsTwoForeignKeys(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `mm_two_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
        $db->execute('CREATE TABLE `mm_two_child` (`id` INT NOT NULL, `a_id` INT NOT NULL, `b_id` INT NOT NULL)');

        (new MigrationFake())->morphTable('mm_two_child', [
            'columns'    => [$this->intColumn('id'), $this->intColumn('a_id'), $this->intColumn('b_id')],
            'references' => [
                $this->reference('fk_mm_two_a', 'mm_two_parent', ['a_id'], ['id']),
                $this->reference('fk_mm_two_b', 'mm_two_parent', ['b_id'], ['id']),
            ],
        ]);

        $this->assertSame(['fk_mm_two_a', 'fk_mm_two_b'], array_keys($this->describeReferences('mm_two_child')));
    }

    public function testMorphTableAltersExistingTableWithNewFormatColumns(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $table  = 'mm_alter_new';

        $this->getPhalconDb()->createTable($table, $schema, [
            'columns' => [
                new Column('id', [
                    'type'    => Column::TYPE_INTEGER,
                    'size'    => 11,
                    'notNull' => true,
                    'first'   => true,
                ]),
            ],
        ]);

        $fake = new MigrationFake();
        $fake->morphTable($table, [
            'columns' => [
                new Column('id', [
                    'type'    => Column::TYPE_INTEGER,
                    'size'    => 11,
                    'notNull' => true,
                    'first'   => true,
                ]),
                new Column('name', [
                    'type'    => Column::TYPE_VARCHAR,
                    'size'    => 100,
                    'notNull' => true,
                ]),
            ],
        ]);

        $columns = $this->describeColumns($table);
        $this->assertCount(2, $columns);
    }

    public function testMorphTableAltersExistingTableWithOldFormatColumns(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $table  = 'mm_alter_old';

        $this->getPhalconDb()->createTable($table, $schema, [
            'columns' => [
                new Column('id', [
                    'type'    => Column::TYPE_INTEGER,
                    'size'    => 11,
                    'notNull' => true,
                    'first'   => true,
                ]),
            ],
        ]);

        $fake = new MigrationFake();
        $fake->morphTable($table, [
            'columns' => [
                new PhalconColumn('id', [
                    'type'    => PhalconColumn::TYPE_INTEGER,
                    'size'    => 11,
                    'notNull' => true,
                    'first'   => true,
                ]),
                new PhalconColumn('name', [
                    'type'    => PhalconColumn::TYPE_VARCHAR,
                    'size'    => 100,
                    'notNull' => true,
                ]),
            ],
        ]);

        $columns = $this->describeColumns($table);
        $this->assertCount(2, $columns);
    }

    public function testMorphTableChangesColumnsOfIndex(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE `mm_index_columns` (`id` INT NOT NULL, `a` INT NOT NULL, `b` INT NOT NULL,'
            . ' PRIMARY KEY (`id`), KEY `mm_index_columns_key` (`a`))'
        );

        // The index has one column in the file and in the table, but not the same column
        (new MigrationFake())->morphTable('mm_index_columns', [
            'columns' => [$this->intColumn('id'), $this->intColumn('a'), $this->intColumn('b')],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('mm_index_columns_key', ['b']),
            ],
        ]);

        $this->assertSame(['b'], $this->describeIndexes('mm_index_columns')['mm_index_columns_key']->getColumns());
    }

    public function testMorphTableChangesColumnsOfPrimaryKey(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE `mm_primary_columns` (`id` INT NOT NULL, `b` INT NOT NULL, PRIMARY KEY (`id`))'
        );

        (new MigrationFake())->morphTable('mm_primary_columns', [
            'columns' => [$this->intColumn('id'), $this->intColumn('b')],
            'indexes' => [new Index('PRIMARY', ['id', 'b'], Index::TYPE_PRIMARY)],
        ]);

        $this->assertSame(['id', 'b'], $this->describeIndexes('mm_primary_columns')['PRIMARY']->getColumns());
    }

    public function testMorphTableChangesPrimaryKeyNamedPrimaryWithNoType(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE `mm_pk_no_type` (`id` INT NOT NULL, `b` INT NOT NULL, PRIMARY KEY (`id`))'
        );

        (new MigrationFake())->morphTable('mm_pk_no_type', [
            'columns' => [$this->intColumn('id'), $this->intColumn('b')],
            'indexes' => [new Index('PRIMARY', ['id', 'b'], '')],
        ]);

        $this->assertSame(['id', 'b'], $this->describeIndexes('mm_pk_no_type')['PRIMARY']->getColumns());
    }

    public function testMorphTableChangesReferencedColumnOfForeignKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE `mm_ref_parent` (`id` INT NOT NULL, `code` INT NOT NULL, PRIMARY KEY (`id`),'
            . ' UNIQUE KEY `mm_ref_parent_code` (`code`))'
        );
        $db->execute(
            'CREATE TABLE `mm_ref_child` (`id` INT NOT NULL, `parent_id` INT NOT NULL, PRIMARY KEY (`id`),'
            . ' CONSTRAINT `fk_mm_ref` FOREIGN KEY (`parent_id`) REFERENCES `mm_ref_parent` (`id`))'
        );

        // Only the referenced column changes
        (new MigrationFake())->morphTable('mm_ref_child', [
            'columns'    => [$this->intColumn('id'), $this->intColumn('parent_id')],
            'references' => [$this->reference('fk_mm_ref', 'mm_ref_parent', ['parent_id'], ['code'])],
        ]);

        $reference = $this->describeReferences('mm_ref_child')['fk_mm_ref'];
        $this->assertSame('mm_ref_parent', $reference->getReferencedTable());
        $this->assertSame(['parent_id'], $reference->getColumns());
        $this->assertSame(['code'], $reference->getReferencedColumns());
    }

    // -------------------------------------------------------------------------
    // morphTable() — new format (Phalcon\Migrations\Db\Column)
    // -------------------------------------------------------------------------

    public function testMorphTableChangesReferencedTableOfForeignKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `mm_fkt_a` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
        $db->execute('CREATE TABLE `mm_fkt_b` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
        $db->execute(
            'CREATE TABLE `mm_fkt_child` (`id` INT NOT NULL, `a_id` INT NOT NULL, PRIMARY KEY (`id`),'
            . ' CONSTRAINT `fk_mm_fkt` FOREIGN KEY (`a_id`) REFERENCES `mm_fkt_a` (`id`))'
        );

        // Only the referenced table changes. A change of the columns: see #361 (MySQL) and the PostgreSQL test.
        (new MigrationFake())->morphTable('mm_fkt_child', [
            'columns'    => [$this->intColumn('id'), $this->intColumn('a_id')],
            'references' => [$this->reference('fk_mm_fkt', 'mm_fkt_b', ['a_id'], ['id'])],
        ]);

        $this->assertSame('mm_fkt_b', $this->describeReferences('mm_fkt_child')['fk_mm_fkt']->getReferencedTable());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testMorphTableChangesTheActionsOfAForeignKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `mm_fka_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
        $db->execute(
            'CREATE TABLE `mm_fka_child` (`id` INT NOT NULL, `parent_id` INT NOT NULL, PRIMARY KEY (`id`),'
            . ' CONSTRAINT `fk_mm_fka` FOREIGN KEY (`parent_id`) REFERENCES `mm_fka_parent` (`id`) ON DELETE RESTRICT)'
        );
        $definition = [
            'columns'    => [$this->intColumn('id'), $this->intColumn('parent_id')],
            'references' => [
                new Reference('fk_mm_fka', [
                    'referencedSchema'  => $_ENV['MYSQL_TEST_DB_DATABASE'],
                    'referencedTable'   => 'mm_fka_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                    'onDelete'          => 'CASCADE',
                ]),
            ],
        ];

        (new MigrationFake())->morphTable('mm_fka_child', $definition);

        $this->assertSame('CASCADE', $this->describeReferences('mm_fka_child')['fk_mm_fka']->getOnDelete());
        $this->assertSame([], $this->morphWrites('mm_fka_child', $definition));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testMorphTableChangesTheColumnOrderOfAnIndex(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE `mm_index_order` (`id` INT NOT NULL, `a` INT NOT NULL, `b` INT NOT NULL,'
            . ' PRIMARY KEY (`id`), KEY `mm_index_order_key` (`a`, `b`))'
        );
        $definition = [
            'columns' => [$this->intColumn('id'), $this->intColumn('a'), $this->intColumn('b')],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('mm_index_order_key', ['b', 'a']),
            ],
        ];

        (new MigrationFake())->morphTable('mm_index_order', $definition);

        $this->assertSame(['b', 'a'], $this->describeIndexes('mm_index_order')['mm_index_order_key']->getColumns());
        $this->assertSame([], $this->morphWrites('mm_index_order', $definition));
    }

    /**
     * MySQL keeps the index of the old foreign key: the morph drops it, so
     * that the new foreign key can make its own
     *
     * @see https://github.com/phalcon/migrations/issues/361
     */
    public function testMorphTableChangesTheColumnsOfAForeignKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `mm_fkc_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
        $db->execute(
            'CREATE TABLE `mm_fkc_child` (`id` INT NOT NULL, `a_id` INT NOT NULL, `b_id` INT NOT NULL,'
            . ' PRIMARY KEY (`id`), CONSTRAINT `fk_mm_fkc` FOREIGN KEY (`a_id`) REFERENCES `mm_fkc_parent` (`id`))'
        );
        $definition = [
            'columns'    => [$this->intColumn('id'), $this->intColumn('a_id'), $this->intColumn('b_id')],
            'references' => [$this->reference('fk_mm_fkc', 'mm_fkc_parent', ['b_id'], ['id'])],
        ];

        (new MigrationFake())->morphTable('mm_fkc_child', $definition);

        $this->assertSame(['b_id'], $this->describeReferences('mm_fkc_child')['fk_mm_fkc']->getColumns());
        $this->assertSame([], $this->morphWrites('mm_fkc_child', $definition));
    }

    /**
     * The parent of the new foreign key is in another database
     *
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testMorphTableChangesTheReferencedSchemaOfAForeignKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('DROP DATABASE IF EXISTS `mm_other`');
        $db->execute('CREATE DATABASE `mm_other`');
        try {
            $db->execute('CREATE TABLE `mm_other`.`mm_fks_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
            $db->execute('CREATE TABLE `mm_fks_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
            $db->execute(
                'CREATE TABLE `mm_fks_child` (`id` INT NOT NULL, `parent_id` INT NOT NULL, PRIMARY KEY (`id`),'
                . ' CONSTRAINT `fk_mm_fks` FOREIGN KEY (`parent_id`) REFERENCES `mm_fks_parent` (`id`))'
            );
            $definition = [
                'columns'    => [$this->intColumn('id'), $this->intColumn('parent_id')],
                'references' => [
                    new Reference('fk_mm_fks', [
                        'referencedSchema'  => 'mm_other',
                        'referencedTable'   => 'mm_fks_parent',
                        'columns'           => ['parent_id'],
                        'referencedColumns' => ['id'],
                    ]),
                ],
            ];

            (new MigrationFake())->morphTable('mm_fks_child', $definition);

            $reference = $this->describeReferences('mm_fks_child')['fk_mm_fks'];
            $this->assertSame('mm_other', $reference->getReferencedSchema());
            $this->assertSame([], $this->morphWrites('mm_fks_child', $definition));
        } finally {
            // The parent of another database cannot be dropped while the child refers to it
            $db->execute('DROP TABLE IF EXISTS `mm_fks_child`');
            $db->execute('DROP DATABASE IF EXISTS `mm_other`');
        }
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testMorphTableChangesTheTypeOfAnIndex(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE `mm_index_type` (`id` INT NOT NULL, `a` INT NOT NULL,'
            . ' PRIMARY KEY (`id`), KEY `mm_index_type_key` (`a`))'
        );
        $definition = [
            'columns' => [$this->intColumn('id'), $this->intColumn('a')],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('mm_index_type_key', ['a'], Index::TYPE_UNIQUE),
            ],
        ];

        (new MigrationFake())->morphTable('mm_index_type', $definition);

        $index = $this->describeIndexes('mm_index_type')['mm_index_type_key'];
        $this->assertSame(Index::TYPE_UNIQUE, $index->getType());
        $this->assertSame([], $this->morphWrites('mm_index_type', $definition));
    }

    /**
     * The check goes on after an Index, and an object with no getName() is not an index
     */
    public function testMorphTableChecksEachIndexItem(): void
    {
        $this->expectException(IndexNotValid::class);
        $this->expectExceptionMessage(
            "The item '1' of the indexes of the table 'mm_bad_index2' is not an Index object."
        );

        (new MigrationFake())->morphTable('mm_bad_index2', [
            'columns' => [$this->intColumn('id')],
            'indexes' => [new Index('mm_bad_index2_id', ['id']), new stdClass()],
        ]);
    }

    /**
     * The check goes on after a Reference, and an object with no getName() is not a reference
     */
    public function testMorphTableChecksEachReferenceItem(): void
    {
        $this->expectException(ReferenceNotValid::class);
        $this->expectExceptionMessage(
            "The item '1' of the references of the table 'mm_bad_reference2' is not a Reference object."
        );

        (new MigrationFake())->morphTable('mm_bad_reference2', [
            'columns'    => [$this->intColumn('id')],
            'references' => [
                new Reference('fk_mm_bad_reference2', [
                    'referencedTable'   => 'mm_bad_reference2_parent',
                    'columns'           => ['id'],
                    'referencedColumns' => ['id'],
                ]),
                new stdClass(),
            ],
        ]);
    }

    /**
     * The indexes are checked when the definition has no columns key
     */
    public function testMorphTableChecksIndexesWithNoColumnsKey(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE `mm_keys_only` (`id` INT NOT NULL, `code` INT NOT NULL, PRIMARY KEY (`id`),'
            . ' KEY `mm_keys_only_code` (`code`))'
        );
        $before = $this->describeIndexes('mm_keys_only');

        try {
            (new MigrationFake())->morphTable('mm_keys_only', ['indexes' => ['not-an-index']]);
            $this->fail('No exception for an index that is not an Index object');
        } catch (IndexNotValid $exception) {
            $this->assertSame(
                "The item '0' of the indexes of the table 'mm_keys_only' is not an Index object.",
                $exception->getMessage()
            );
        }

        $this->assertEquals($before, $this->describeIndexes('mm_keys_only'));
    }

    /**
     * The indexes are checked first, also when the references come first in the definition
     */
    public function testMorphTableChecksTheIndexesBeforeTheReferences(): void
    {
        $this->expectException(IndexNotValid::class);

        (new MigrationFake())->morphTable('mm_check_order', [
            'references' => ['not-a-reference'],
            'indexes'    => ['not-an-index'],
            'columns'    => [$this->intColumn('id')],
        ]);
    }

    /**
     * An item that is not valid stops the morph before the check of an empty column list
     */
    public function testMorphTableChecksTheReferencesBeforeTheCountOfTheColumns(): void
    {
        $this->expectException(ReferenceNotValid::class);

        (new MigrationFake())->morphTable('mm_check_order', [
            'columns'    => [],
            'references' => ['not-a-reference'],
        ]);
    }

    /**
     * An old Phalcon index changes to an Index when the definition has no columns key
     */
    public function testMorphTableConvertsOldPhalconIndexWithNoColumnsKey(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE `mm_old_index` (`name` VARCHAR(50) NOT NULL)');

        (new MigrationFake())->morphTable('mm_old_index', [
            'indexes' => [new PhalconIndex('mm_old_index_name', ['name'])],
        ]);

        $this->assertArrayHasKey('mm_old_index_name', $this->describeIndexes('mm_old_index'));
    }

    /**
     * An old Phalcon reference keeps its referenced schema when it changes to a Reference
     */
    public function testMorphTableConvertsOldPhalconReferenceWithItsSchema(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('DROP DATABASE IF EXISTS `mig_other`');
        $db->execute('CREATE DATABASE `mig_other`');
        try {
            $db->execute('CREATE TABLE `mig_other`.`mm_old_schema_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))');

            (new MigrationFake())->morphTable('mm_old_schema_child', [
                'columns'    => [$this->intColumn('id', ['first' => true]), $this->intColumn('parent_id')],
                'indexes'    => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY)],
                'references' => [
                    new PhalconReference('fk_mm_old_schema', [
                        'referencedSchema'  => 'mig_other',
                        'referencedTable'   => 'mm_old_schema_parent',
                        'columns'           => ['parent_id'],
                        'referencedColumns' => ['id'],
                        'onUpdate'          => 'NO ACTION',
                        'onDelete'          => 'NO ACTION',
                    ]),
                ],
            ]);

            $reference = $this->describeReferences('mm_old_schema_child')['fk_mm_old_schema'];
            $this->assertSame('mig_other', $reference->getReferencedSchema());
            $this->assertSame('mm_old_schema_parent', $reference->getReferencedTable());
        } finally {
            $db->execute('DROP TABLE IF EXISTS `mm_old_schema_child`');
            $db->execute('DROP DATABASE IF EXISTS `mig_other`');
        }
    }

    public function testMorphTableCreatesTableWithNewFormatColumns(): void
    {
        $fake = new MigrationFake();
        $fake->morphTable('mm_new_create', [
            'columns' => [
                new Column('id', [
                    'type'    => Column::TYPE_INTEGER,
                    'size'    => 11,
                    'notNull' => true,
                    'first'   => true,
                ]),
                new Column('name', [
                    'type'    => Column::TYPE_VARCHAR,
                    'size'    => 100,
                    'notNull' => true,
                ]),
            ],
        ]);

        $this->assertTrue($this->getPhalconDb()->tableExists('mm_new_create'));
        $columns = $this->describeColumns('mm_new_create');
        $this->assertCount(2, $columns);
    }

    // -------------------------------------------------------------------------
    // morphTable() — old format (Phalcon\Db\Column) backwards compatibility
    // -------------------------------------------------------------------------

    public function testMorphTableCreatesTableWithOldFormatColumns(): void
    {
        $fake = new MigrationFake();
        $fake->morphTable('mm_old_create', [
            'columns' => [
                new PhalconColumn('id', [
                    'type'    => PhalconColumn::TYPE_INTEGER,
                    'size'    => 11,
                    'notNull' => true,
                    'first'   => true,
                ]),
                new PhalconColumn('username', [
                    'type'    => PhalconColumn::TYPE_VARCHAR,
                    'size'    => 100,
                    'notNull' => true,
                ]),
            ],
            'indexes' => [
                new PhalconIndex('PRIMARY', ['id'], 'PRIMARY'),
            ],
        ]);

        $this->assertTrue($this->getPhalconDb()->tableExists('mm_old_create'));
        $columns = $this->describeColumns('mm_old_create');
        $this->assertCount(2, $columns);
    }

    public function testMorphTableCreatesTableWithOldFormatReference(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE `mm_old_ref_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))');

        (new MigrationFake())->morphTable('mm_old_ref_child', [
            'columns'    => [
                new PhalconColumn('id', ['type' => PhalconColumn::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new PhalconColumn('parent_id', ['type' => PhalconColumn::TYPE_INTEGER, 'notNull' => true]),
            ],
            'indexes'    => [
                new PhalconIndex('PRIMARY', ['id'], 'PRIMARY'),
            ],
            'references' => [
                new PhalconReference('fk_mm_old_ref', [
                    'referencedSchema'  => $_ENV['MYSQL_TEST_DB_DATABASE'],
                    'referencedTable'   => 'mm_old_ref_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                    'onUpdate'          => 'NO ACTION',
                    'onDelete'          => 'CASCADE',
                ]),
            ],
        ]);

        $reference = $this->describeReferences('mm_old_ref_child')['fk_mm_old_ref'];
        $this->assertSame('mm_old_ref_parent', $reference->getReferencedTable());
        $this->assertSame(['parent_id'], $reference->getColumns());
        $this->assertSame(['id'], $reference->getReferencedColumns());
        $this->assertSame('CASCADE', $reference->getOnDelete());
    }

    public function testMorphTableDropsColumnOfSecondForeignKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `mm_drop2_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
        $db->execute(
            'CREATE TABLE `mm_drop2_child` (`id` INT NOT NULL, `a_id` INT NOT NULL, `b_id` INT NOT NULL,'
            . ' PRIMARY KEY (`id`),'
            . ' CONSTRAINT `fk_mm_drop2_a` FOREIGN KEY (`a_id`) REFERENCES `mm_drop2_parent` (`id`),'
            . ' CONSTRAINT `fk_mm_drop2_b` FOREIGN KEY (`b_id`) REFERENCES `mm_drop2_parent` (`id`))'
        );

        // The first foreign key stays, the column of the second one is dropped
        (new MigrationFake())->morphTable('mm_drop2_child', [
            'columns'    => [$this->intColumn('id'), $this->intColumn('a_id')],
            'references' => [$this->reference('fk_mm_drop2_a', 'mm_drop2_parent', ['a_id'], ['id'])],
        ]);

        $this->assertSame(['id', 'a_id'], $this->columnNames('mm_drop2_child'));
        $this->assertSame(['fk_mm_drop2_a'], array_keys($this->describeReferences('mm_drop2_child')));
    }

    /**
     * The morph drops in the schema of the config, the same schema as it adds
     * in, also when it is not the database of the connection
     *
     * @see https://github.com/phalcon/migrations/issues/324
     */
    public function testMorphTableDropsInTheSchemaOfTheConfig(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('DROP DATABASE IF EXISTS `mig_other`');
        $db->execute('CREATE DATABASE `mig_other`');
        try {
            $db->execute('CREATE TABLE `mig_other`.`mm_schema_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
            $db->execute(
                'CREATE TABLE `mig_other`.`mm_schema_child` (`id` INT NOT NULL, `parent_id` INT NOT NULL,'
                . ' `old` INT NOT NULL, PRIMARY KEY (`id`), KEY `mm_schema_old` (`old`),'
                . ' CONSTRAINT `fk_mm_schema` FOREIGN KEY (`parent_id`)'
                . ' REFERENCES `mig_other`.`mm_schema_parent` (`id`))'
            );
            Migration::setup(Config::fromArray([
                'database' => [
                    'adapter'  => 'mysql',
                    'host'     => $_ENV['MYSQL_TEST_DB_HOST'],
                    'port'     => $_ENV['MYSQL_TEST_DB_PORT'],
                    'username' => $_ENV['MYSQL_TEST_DB_USER'],
                    'password' => $_ENV['MYSQL_TEST_DB_PASSWORD'],
                    'dbname'   => $_ENV['MYSQL_TEST_DB_DATABASE'],
                    'schema'   => 'mig_other',
                ],
            ]));

            // The file has no column "old", no index "mm_schema_old" and no foreign key
            (new MigrationFake())->morphTable('mm_schema_child', [
                'columns'    => [$this->intColumn('id'), $this->intColumn('parent_id')],
                'indexes'    => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY)],
                'references' => [],
            ]);

            $adapter = Migration::getAdapter();
            $this->assertSame(['id', 'parent_id'], array_keys($adapter->listColumns('mig_other', 'mm_schema_child')));
            $this->assertSame(['PRIMARY'], array_keys($adapter->listIndexes('mig_other', 'mm_schema_child')));
            $this->assertSame([], $adapter->listReferences('mig_other', 'mm_schema_child'));
        } finally {
            $db->execute('DROP DATABASE IF EXISTS `mig_other`');
        }
    }

    public function testMorphTableKeepsForeignKeyOfColumnThatStays(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `mm_keep_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
        $db->execute(
            'CREATE TABLE `mm_keep_child` (`id` INT NOT NULL, `parent_id` INT NOT NULL, `extra` INT NULL,'
            . ' PRIMARY KEY (`id`),'
            . ' CONSTRAINT `fk_mm_keep` FOREIGN KEY (`parent_id`) REFERENCES `mm_keep_parent` (`id`))'
        );

        // The file drops the column "extra", not the column of the foreign key
        (new MigrationFake())->morphTable('mm_keep_child', [
            'columns' => [$this->intColumn('id'), $this->intColumn('parent_id')],
        ]);

        $this->assertSame(['id', 'parent_id'], $this->columnNames('mm_keep_child'));
        $this->assertSame(['fk_mm_keep'], array_keys($this->describeReferences('mm_keep_child')));
    }

    public function testMorphTableThrowsWhenAddForeignKeyFails(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE `mm_add_fk` (`id` INT NOT NULL, `other_id` INT NOT NULL, PRIMARY KEY (`id`))'
        );

        try {
            (new MigrationFake())->morphTable('mm_add_fk', [
                'columns'    => [$this->intColumn('id'), $this->intColumn('other_id')],
                'references' => [$this->reference('fk_mm_add', 'mm_add_fk_missing', ['other_id'], ['id'])],
            ]);
            $this->fail('No exception for a foreign key that the database rejects');
        } catch (FailedToAddForeignKey $exception) {
            $this->assertSame(
                "Failed to add foreign key 'fk_mm_add' in 'mm_add_fk'. In '" . MigrationFake::class . "' migration. "
                . "DB error: SQLSTATE[HY000]: General error: 1824 Failed to open the referenced table "
                . "'mm_add_fk_missing'",
                $exception->getMessage()
            );
            $this->assertInstanceOf(PDOException::class, $exception->getPrevious());
        }
        $this->assertSame([], $this->describeReferences('mm_add_fk'));
    }

    public function testMorphTableThrowsWhenAddIndexFails(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `mm_add_index` (`id` INT NOT NULL, `code` INT NOT NULL, PRIMARY KEY (`id`))');
        $db->execute('INSERT INTO `mm_add_index` VALUES (1, 5), (2, 5)');

        // Two rows have the same code: the unique index is not possible
        $message = $this->morphTableError('mm_add_index', [
            'columns' => [$this->intColumn('id'), $this->intColumn('code')],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('mm_add_index_code', ['code'], Index::TYPE_UNIQUE),
            ],
        ]);

        $this->assertStringStartsWith(
            "Failed to add index 'mm_add_index_code' in 'mm_add_index'. In '" . MigrationFake::class . "' migration. "
            . "DB error: SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '5' for key '",
            (string) $message
        );
        $this->assertSame(['PRIMARY'], array_keys($this->describeIndexes('mm_add_index')));
    }

    public function testMorphTableThrowsWhenAddPrimaryKeyFails(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `mm_add_pk_fail` (`id` INT NOT NULL)');
        $db->execute('INSERT INTO `mm_add_pk_fail` VALUES (1), (1)');

        $message = $this->morphTableError('mm_add_pk_fail', [
            'columns' => [$this->intColumn('id')],
            'indexes' => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY)],
        ]);

        $this->assertStringStartsWith(
            "Failed to add primary key 'PRIMARY' in 'mm_add_pk_fail'. In '" . MigrationFake::class . "' migration. "
            . "DB error: SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '1' for key '",
            (string) $message
        );
        $this->assertSame([], $this->describeIndexes('mm_add_pk_fail'));
    }

    /**
     * An array is not an object: the check stops before method_exists()
     */
    public function testMorphTableThrowsWhenAnIndexIsAnArray(): void
    {
        $this->expectException(IndexNotValid::class);
        $this->expectExceptionMessage(
            "The item '0' of the indexes of the table 'mm_array_index' is not an Index object."
        );

        (new MigrationFake())->morphTable('mm_array_index', [
            'columns' => [$this->intColumn('id')],
            'indexes' => [['id']],
        ]);
    }

    /**
     * An Index has getType(), but it is not an old Phalcon column
     */
    public function testMorphTableThrowsWhenAnIndexIsInColumns(): void
    {
        $this->expectException(ColumnNotValid::class);
        $this->expectExceptionMessage(
            "The item '1' of the columns of the table 'mm_index_in_columns' is not a Column object."
        );

        (new MigrationFake())->morphTable('mm_index_in_columns', [
            'columns' => [$this->intColumn('id'), new Index('mm_index_in_columns_id', ['id'])],
        ]);
    }

    public function testMorphTableThrowsWhenAnIndexIsInReferences(): void
    {
        $this->expectException(ReferenceNotValid::class);
        $this->expectExceptionMessage(
            "The item '0' of the references of the table 'mm_index_in_refs' is not a Reference object."
        );

        (new MigrationFake())->morphTable('mm_index_in_refs', [
            'columns'    => [$this->intColumn('id')],
            'references' => [new Index('mm_index_in_refs_id', ['id'])],
        ]);
    }

    /**
     * A Reference has getName() and getColumns(), but it is not an index
     */
    public function testMorphTableThrowsWhenAReferenceIsInIndexes(): void
    {
        $this->expectException(IndexNotValid::class);
        $this->expectExceptionMessage(
            "The item '0' of the indexes of the table 'mm_ref_in_indexes' is not an Index object."
        );

        (new MigrationFake())->morphTable('mm_ref_in_indexes', [
            'columns' => [$this->intColumn('id')],
            'indexes' => [
                new Reference('fk_mm_ref_in_indexes', [
                    'referencedTable'   => 'mm_ref_in_indexes_parent',
                    'columns'           => ['id'],
                    'referencedColumns' => ['id'],
                ]),
            ],
        ]);
    }

    public function testMorphTableThrowsWhenChangedForeignKeyCannotBeAdded(): void
    {
        $db = $this->getPhalconDb();
        // The column "code" has no index: a foreign key cannot refer to it
        $db->execute(
            'CREATE TABLE `mm_fk_change_parent` (`id` INT NOT NULL, `code` INT NOT NULL, PRIMARY KEY (`id`))'
        );
        $db->execute(
            'CREATE TABLE `mm_fk_change_child` (`id` INT NOT NULL, `parent_id` INT NOT NULL, PRIMARY KEY (`id`),'
            . ' CONSTRAINT `fk_mm_fk_change` FOREIGN KEY (`parent_id`) REFERENCES `mm_fk_change_parent` (`id`))'
        );

        $message = $this->morphTableError('mm_fk_change_child', [
            'columns'    => [$this->intColumn('id'), $this->intColumn('parent_id')],
            'references' => [$this->reference('fk_mm_fk_change', 'mm_fk_change_parent', ['parent_id'], ['code'])],
        ]);

        $this->assertSame(
            "Failed to add foreign key 'fk_mm_fk_change' in 'mm_fk_change_child'. In '" . MigrationFake::class
            . "' migration. DB error: SQLSTATE[HY000]: General error: 6125 Failed to add the foreign key constraint."
            . " Missing unique key for constraint 'fk_mm_fk_change' in the referenced table 'mm_fk_change_parent'",
            $message
        );
    }

    public function testMorphTableThrowsWhenColumnIsNotAnObject(): void
    {
        $fake = new MigrationFake();

        $this->expectException(ColumnNotValid::class);
        $this->expectExceptionMessage("The item '0' of the columns of the table 'mm_invalid' is not a Column object.");

        $fake->morphTable('mm_invalid', [
            'columns' => ['not-a-column-object'],
        ]);
    }

    public function testMorphTableThrowsWhenDropColumnFails(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE `mm_drop_col_parent` (`id` INT NOT NULL, `code` INT NOT NULL, PRIMARY KEY (`id`),'
            . ' UNIQUE KEY `mm_drop_col_code` (`code`))'
        );
        $db->execute(
            'CREATE TABLE `mm_drop_col_child` (`id` INT NOT NULL, `parent_code` INT NOT NULL, PRIMARY KEY (`id`),'
            . ' CONSTRAINT `fk_mm_drop_col` FOREIGN KEY (`parent_code`) REFERENCES `mm_drop_col_parent` (`code`))'
        );

        // The foreign key of the other table needs the column "code"
        $message = $this->morphTableError('mm_drop_col_parent', ['columns' => [$this->intColumn('id')]]);

        $this->assertSame(
            "Failed to drop column 'code' in table 'mm_drop_col_parent'. In '" . MigrationFake::class
            . "' migration. DB error: SQLSTATE[HY000]: General error: 1829 Cannot drop column 'code':"
            . " needed in a foreign key constraint 'fk_mm_drop_col' of table 'mm_drop_col_child'",
            $message
        );
        $this->assertSame(['id', 'code'], $this->columnNames('mm_drop_col_parent'));
    }

    public function testMorphTableThrowsWhenDropIndexFails(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `mm_drop_index_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
        $db->execute(
            'CREATE TABLE `mm_drop_index_child` (`id` INT NOT NULL, `parent_id` INT NOT NULL, PRIMARY KEY (`id`),'
            . ' KEY `mm_drop_index_key` (`parent_id`),'
            . ' CONSTRAINT `fk_mm_drop_index` FOREIGN KEY (`parent_id`) REFERENCES `mm_drop_index_parent` (`id`))'
        );

        // A change of the index drops it first, but the foreign key needs it
        $message = $this->morphTableError('mm_drop_index_child', [
            'columns' => [$this->intColumn('id'), $this->intColumn('parent_id')],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('mm_drop_index_key', ['parent_id', 'id']),
            ],
        ]);

        $this->assertSame(
            "Failed to drop index 'mm_drop_index_key' in 'mm_drop_index_child'. In '" . MigrationFake::class
            . "' migration. DB error: SQLSTATE[HY000]: General error: 1553 Cannot drop index 'mm_drop_index_key':"
            . ' needed in a foreign key constraint',
            $message
        );
        $this->assertSame(
            ['parent_id'],
            $this->describeIndexes('mm_drop_index_child')['mm_drop_index_key']->getColumns()
        );
    }

    public function testMorphTableThrowsWhenDropPrimaryKeyFails(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE `mm_drop_pk` (`id` INT NOT NULL AUTO_INCREMENT, `b` INT NOT NULL, PRIMARY KEY (`id`))'
        );

        // An auto increment column must be in a key
        $message = $this->morphTableError('mm_drop_pk', [
            'columns' => [$this->intColumn('id', ['autoIncrement' => true]), $this->intColumn('b')],
            'indexes' => [new Index('PRIMARY', ['id', 'b'], Index::TYPE_PRIMARY)],
        ]);

        $this->assertSame(
            "Failed to drop primary key in 'mm_drop_pk'. In '" . MigrationFake::class . "' migration."
            . ' DB error: SQLSTATE[42000]: Syntax error or access violation: 1075 Incorrect table definition;'
            . ' there can be only one auto column and it must be defined as a key',
            $message
        );
        $this->assertSame(['id'], $this->describeIndexes('mm_drop_pk')['PRIMARY']->getColumns());
    }

    public function testMorphTableThrowsWhenIndexIsNotAnObject(): void
    {
        try {
            (new MigrationFake())->morphTable('mm_bad_index', [
                'columns' => [$this->intColumn('id')],
                'indexes' => ['not-an-index'],
            ]);
            $this->fail('No exception for an index that is not an Index object');
        } catch (IndexNotValid $exception) {
            $this->assertSame(
                "The item '0' of the indexes of the table 'mm_bad_index' is not an Index object.",
                $exception->getMessage()
            );
        }

        $this->assertFalse($this->getPhalconDb()->tableExists('mm_bad_index'));
    }

    public function testMorphTableThrowsWhenModifyColumnFails(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `mm_modify` (`id` INT NOT NULL, `name` VARCHAR(10) NULL, PRIMARY KEY (`id`))');
        $db->execute('INSERT INTO `mm_modify` VALUES (1, NULL)');

        // A row has no name: the column cannot be NOT NULL
        $message = $this->morphTableError('mm_modify', [
            'columns' => [
                $this->intColumn('id'),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true]),
            ],
        ]);

        $this->assertSame(
            "Failed to modify column 'name' in table 'mm_modify'. In '" . MigrationFake::class . "' migration."
            . ' DB error: SQLSTATE[22004]: Null value not allowed: 1138 Invalid use of NULL value',
            $message
        );
        $this->assertFalse($this->describeColumns('mm_modify')[1]->isNotNull());
    }

    public function testMorphTableThrowsWhenNoColumns(): void
    {
        $fake = new MigrationFake();

        $this->expectException(TableHasNoColumns::class);
        $this->expectExceptionMessage("The definition of the table 'mm_no_cols' has no columns.");

        $fake->morphTable('mm_no_cols', [
            'columns' => [],
        ]);
    }

    public function testMorphTableThrowsWhenReferenceIsNotAnObject(): void
    {
        try {
            (new MigrationFake())->morphTable('mm_bad_reference', [
                'columns'    => [$this->intColumn('id')],
                'references' => ['not-a-reference'],
            ]);
            $this->fail('No exception for a reference that is not a Reference object');
        } catch (ReferenceNotValid $exception) {
            $this->assertSame(
                "The item '0' of the references of the table 'mm_bad_reference' is not a Reference object.",
                $exception->getMessage()
            );
        }

        $this->assertFalse($this->getPhalconDb()->tableExists('mm_bad_reference'));
    }

    /**
     * A second morph of the same file sends no DDL: the numeric defaults of the
     * file (texts) are the same as the defaults of the table
     *
     * @see https://github.com/phalcon/migrations/issues/320
     */
    public function testMorphTableTwiceChangesNothingTheSecondTime(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE `mm_defaults` (`id` INT NOT NULL, `n` INT NOT NULL DEFAULT 0,'
            . ' `price` DECIMAL(5,2) NOT NULL DEFAULT 1.50, `status` INT NOT NULL DEFAULT 1)'
        );
        $definition = [
            'columns' => [
                $this->intColumn('id'),
                $this->intColumn('n', ['default' => '0']),
                new Column('price', [
                    'type'    => Column::TYPE_DECIMAL,
                    'size'    => 5,
                    'scale'   => 2,
                    'notNull' => true,
                    'default' => '1.5',
                ]),
                $this->intColumn('status'),
            ],
        ];
        (new MigrationFake())->morphTable('mm_defaults', $definition);

        $logged = [];
        Migration::getAdapter()->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            (new MigrationFake())->morphTable('mm_defaults', $definition);
        } finally {
            Migration::getAdapter()->getConnection()->setLogger(null);
        }

        $alter = array_filter($logged, fn (string $sql): bool => str_starts_with($sql, 'ALTER'));
        $this->assertSame([], array_values($alter));
        $this->assertFalse($this->describeColumns('mm_defaults')[3]->hasDefault());
    }

    public function testNewFormatMigrationRunsBothVersions(): void
    {
        $this->silentRun('backcompat/new');

        $columns     = $this->describeColumns('bc_new_users');
        $columnNames = array_map(fn($c) => $c->getName(), $columns);

        $this->assertContains('created_at', $columnNames);
    }

    public function testNewFormatMigrationRunsViaIntegration(): void
    {
        $this->silentRun('backcompat/new');

        $this->assertTrue($this->getPhalconDb()->tableExists('bc_new_users'));

        $columns     = $this->describeColumns('bc_new_users');
        $columnNames = array_map(fn($c) => $c->getName(), $columns);

        $this->assertContains('id', $columnNames);
        $this->assertContains('username', $columnNames);
        $this->assertContains('email', $columnNames);
    }

    public function testOldAndNewFormatProduceSameTableStructure(): void
    {
        $this->silentRun('backcompat/old');

        $oldColumns  = $this->describeColumns('bc_old_users');

        if ($this->getPhalconDb()->tableExists(Migrations::MIGRATION_LOG_TABLE)) {
            $this->getPhalconDb()->dropTable(Migrations::MIGRATION_LOG_TABLE);
        }
        Migrations::resetStorage();

        $this->silentRun('backcompat/new');

        $newColumns  = $this->describeColumns('bc_new_users');

        $oldNames = array_map(fn($c) => $c->getName(), $oldColumns);
        $newNames = array_map(fn($c) => $c->getName(), $newColumns);
        sort($oldNames);
        sort($newNames);

        $this->assertSame($oldNames, $newNames);
    }

    public function testOldFormatMigrationRunsBothVersions(): void
    {
        $this->silentRun('backcompat/old');

        $columns     = $this->describeColumns('bc_old_users');
        $columnNames = array_map(fn($c) => $c->getName(), $columns);

        $this->assertContains('created_at', $columnNames);
    }

    // -------------------------------------------------------------------------
    // Backwards-compatibility integration: full Migrations::run() stack
    // -------------------------------------------------------------------------

    public function testOldFormatMigrationRunsViaIntegration(): void
    {
        $this->silentRun('backcompat/old');

        $this->assertTrue($this->getPhalconDb()->tableExists('bc_old_users'));

        $columns     = $this->describeColumns('bc_old_users');
        $columnNames = array_map(fn($c) => $c->getName(), $columns);

        $this->assertContains('id', $columnNames);
        $this->assertContains('username', $columnNames);
        $this->assertContains('email', $columnNames);
    }

    public function testResolveDbSchemaReturnsDbnameForMysql(): void
    {
        $config = Config::fromArray([
            'database' => ['adapter' => 'mysql', 'dbname' => 'app_db'],
        ]);

        $this->assertSame('app_db', Migration::resolveDbSchema($config));
    }

    // -------------------------------------------------------------------------
    // resolveDbSchema — pure logic, no query needed
    // -------------------------------------------------------------------------

    public function testResolveDbSchemaReturnsExplicitSchema(): void
    {
        $config = Config::fromArray([
            'database' => ['adapter' => 'mysql', 'dbname' => 'mydb', 'schema' => 'custom'],
        ]);

        $this->assertSame('custom', Migration::resolveDbSchema($config));
    }

    /**
     * The schema of the config needs no dialect, so the adapter name is not read
     */
    public function testResolveDbSchemaReturnsExplicitSchemaOfAnUnknownAdapter(): void
    {
        $config = Config::fromArray([
            'database' => ['adapter' => 'oracle', 'dbname' => 'mydb', 'schema' => 'custom'],
        ]);

        $this->assertSame('custom', Migration::resolveDbSchema($config));
    }

    public function testResolveDbSchemaReturnsNullForSqlite(): void
    {
        $config = Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => 'mydb'],
        ]);

        $this->assertNull(Migration::resolveDbSchema($config));
    }

    public function testResolveDbSchemaReturnsPublicForPostgresql(): void
    {
        $config = Config::fromArray([
            'database' => ['adapter' => 'postgresql', 'dbname' => 'mydb'],
        ]);

        $this->assertSame('public', Migration::resolveDbSchema($config));
    }

    /**
     * Same rollback scenario using the new-format migrations to confirm
     * createPrevClassWithMorphMethod works identically for both formats.
     */
    public function testRollbackNewFormatRestoresTableStructure(): void
    {
        $this->silentRun('backcompat/new');

        $afterForward = $this->describeColumns('bc_new_users');
        $this->assertCount(4, $afterForward);

        ob_start();
        try {
            Migrations::run([
                'migrationsDir'  => $this->getDataDir('backcompat/new'),
                'config'         => static::getMigrationsConfig(),
                'migrationsInDb' => true,
                'version'        => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }

        $afterRollback = $this->describeColumns('bc_new_users');
        $columnNames   = array_map(fn($c) => $c->getName(), $afterRollback);

        $this->assertCount(3, $columnNames);
        $this->assertContains('id', $columnNames);
        $this->assertContains('username', $columnNames);
        $this->assertContains('email', $columnNames);
        $this->assertNotContains('created_at', $columnNames);
    }

    // -------------------------------------------------------------------------
    // Rollback: exercises createPrevClassWithMorphMethod (DIRECTION_BACK)
    // -------------------------------------------------------------------------

    /**
     * Runs old-format migrations forward to v1.0.1 (4 columns), then rolls
     * back to v1.0.0.  createPrevClassWithMorphMethod scans backwards,
     * finds the v1.0.0 morph() and removes the created_at column.
     */
    public function testRollbackOldFormatRestoresTableStructure(): void
    {
        $this->silentRun('backcompat/old');

        $afterForward = $this->describeColumns('bc_old_users');
        $this->assertCount(4, $afterForward);

        ob_start();
        try {
            Migrations::run([
                'migrationsDir'  => $this->getDataDir('backcompat/old'),
                'config'         => static::getMigrationsConfig(),
                'migrationsInDb' => true,
                'version'        => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }

        $afterRollback = $this->describeColumns('bc_old_users');
        $columnNames   = array_map(fn($c) => $c->getName(), $afterRollback);

        $this->assertCount(3, $columnNames);
        $this->assertContains('id', $columnNames);
        $this->assertContains('username', $columnNames);
        $this->assertContains('email', $columnNames);
        $this->assertNotContains('created_at', $columnNames);
    }

    public function testScanForVersionsDetectsIncrementalVersions(): void
    {
        $dir = $this->getOutputDir('scan-versions');
        mkdir($dir . '/1.0.0', 0755);
        mkdir($dir . '/1.0.1', 0755);
        mkdir($dir . '/not-a-version', 0755);

        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
        $versions = Migration::scanForVersions($dir);

        $this->assertCount(2, $versions);
        $versionStrings = array_map(fn($v) => $v->getVersion(), $versions);
        $this->assertContains('1.0.0', $versionStrings);
        $this->assertContains('1.0.1', $versionStrings);
        $this->assertNotContains('not-a-version', $versionStrings);
    }

    public function testScanForVersionsIgnoresFiles(): void
    {
        $dir = $this->getOutputDir('scan-versions-files');
        mkdir($dir . '/1.0.0', 0755);
        touch($dir . '/1.0.1');

        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
        $versions = Migration::scanForVersions($dir);

        $this->assertCount(1, $versions);
        $this->assertSame('1.0.0', $versions[0]->getVersion());
    }

    // -------------------------------------------------------------------------
    // scanForVersions()
    // -------------------------------------------------------------------------

    public function testScanForVersionsReturnsEmptyForEmptyDir(): void
    {
        $dir = $this->getOutputDir('scan-versions-empty');

        $versions = Migration::scanForVersions($dir);

        $this->assertSame([], $versions);
    }

    public function testSetMigrationPath(): void
    {
        Migration::setMigrationPath('/some/path/');

        $this->assertTrue(true);
    }

    // -------------------------------------------------------------------------
    // Static setters / getters
    // -------------------------------------------------------------------------

    public function testSetSkipAutoIncrement(): void
    {
        Migration::setSkipAutoIncrement(false);
        Migration::setSkipAutoIncrement(true);

        $this->assertTrue(true);
    }

    // -------------------------------------------------------------------------
    // setup()
    // -------------------------------------------------------------------------

    public function testSetupThrowsWhenAdapterIsNull(): void
    {
        $config = Config::fromArray([
            'database' => ['dbname' => 'test'],
        ]);

        $this->expectException(DatabaseAdapterNotSet::class);
        $this->expectExceptionMessage((new DatabaseAdapterNotSet())->getMessage());

        Migration::setup($config);
    }

    private function assertNoOpenTransaction(): void
    {
        $adapter = Migration::getAdapter();

        // PDO throws in begin() when a transaction is still open
        try {
            $adapter->begin();
        } catch (PDOException) {
            // Close the open transaction, so that tearDown() can drop the tables
            $adapter->rollback();
            $this->fail('The transaction of the batch method is still open');
        }

        $adapter->rollback();
        $this->addToAssertionCount(1);
    }

    private function columnNames(string $table): array
    {
        return array_map(fn($c) => $c->getName(), $this->describeColumns($table));
    }

    private function createExpressionIndexTable(): void
    {
        Migration::getAdapter()->execute(
            'CREATE TABLE `mm_expr_index` (`id` INT NOT NULL, `email` VARCHAR(100) NOT NULL, PRIMARY KEY (`id`),'
            . ' KEY `mm_expr_index_plain` (`email`), KEY `mm_expr_index_lower` ((lower(`email`))),'
            . ' KEY `mm_expr_index_mixed` (`id`, (lower(`email`))))'
        );
    }

    private function createParentAndChild(string $parent, string $child, bool $withForeignKey = true): void
    {
        $db = $this->getPhalconDb();
        $db->execute("CREATE TABLE `{$parent}` (`id` INT NOT NULL, PRIMARY KEY (`id`))");
        $foreignKey = ", CONSTRAINT `fk_{$child}` FOREIGN KEY (`parent_id`) REFERENCES `{$parent}` (`id`)";
        $db->execute(
            "CREATE TABLE `{$child}` (`id` INT NOT NULL, `parent_id` INT NOT NULL, PRIMARY KEY (`id`)"
            . ($withForeignKey ? $foreignKey : '')
            . ')'
        );
    }

    private function expressionDropLine(string $index): string
    {
        return 'The index ' . $index . ' of the table mm_expr_index has a part on an expression'
            . ' and is not in the migration file: the morph drops it';
    }

    /**
     * The definition of the table mm_expr_index, with the text of its index mm_expr_index_lower
     */
    private function expressionIndexDefinition(string $lower): array
    {
        return [
            'columns' => [
                $this->intColumn('id'),
                new Column('email', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('mm_expr_index_plain', ['email']),
                new Index('mm_expr_index_lower', [new IndexExpression($lower)]),
                new Index('mm_expr_index_mixed', ['id', new IndexExpression('lower(`email`)')]),
            ],
        ];
    }

    private function expressionTextLine(string $server, string $file): string
    {
        return "The index mm_expr_index_lower of the table mm_expr_index: the database gives the expression '"
            . $server . "' for '" . $file . "'. Write the text of the database in the migration file,"
            . ' else each run makes the index again.';
    }

    private function intColumn(string $name, array $options = []): Column
    {
        return new Column($name, $options + ['type' => Column::TYPE_INTEGER, 'notNull' => true]);
    }

    private function migrationWithData(string $name, string $table, string $data): MigrationFake
    {
        $dir = $this->getOutputDir($name);
        mkdir($dir . '/1.0.0', 0755);
        file_put_contents($dir . '/1.0.0/' . $table . '.dat', $data);

        Migration::setMigrationPath($dir . '/');
        $migration = new MigrationFake();
        $migration->setVersion('1.0.0');

        return $migration;
    }

    private function morphOutput(string $table, array $definition): string
    {
        ob_start();
        try {
            $this->morphWrites($table, $definition);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * The message of the RuntimeException of the morph, or null
     */
    private function morphTableError(string $table, array $definition): ?string
    {
        try {
            (new MigrationFake())->morphTable($table, $definition);
        } catch (RuntimeException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * The DDL statements of a morph
     *
     * @return list<string>
     */
    private function morphWrites(string $table, array $definition): array
    {
        $logged = [];
        Migration::getAdapter()->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            (new MigrationFake())->morphTable($table, $definition);
        } finally {
            Migration::getAdapter()->getConnection()->setLogger(null);
        }

        return array_values(array_filter(
            $logged,
            fn (string $sql): bool => preg_match('/^\s*(ALTER|CREATE|DROP)\b/i', $sql) === 1
        ));
    }

    private function reference(string $name, string $table, array $columns, array $referencedColumns): Reference
    {
        return new Reference($name, [
            'referencedSchema'  => $_ENV['MYSQL_TEST_DB_DATABASE'],
            'referencedTable'   => $table,
            'columns'           => $columns,
            'referencedColumns' => $referencedColumns,
        ]);
    }
}
