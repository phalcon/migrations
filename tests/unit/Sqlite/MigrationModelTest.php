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

use PDOException;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Exception\RuntimeException as MigrationsException;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\IncrementalItem;
use Phalcon\Migrations\Version\ItemCollection;
use RuntimeException;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function file_put_contents;
use function implode;
use function mkdir;
use function ob_get_clean;
use function ob_start;
use function preg_match;
use function range;
use function str_starts_with;
use function substr_count;

/**
 * Mvc\Model\Migration on SQLite: the profiler, the batches of the data, the
 * collect mode of the export, the namespace and the class loader.
 */
final class MigrationModelTest extends AbstractTestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);

        $this->dir = $this->getOutputDir('sqlite-model');
        Migration::setup($this->config());
        Migration::setMigrationPath($this->dir);
    }

    protected function tearDown(): void
    {
        Migration::getAdapter()->getConnection()->setLogger(null);
        Migration::setNamespace('');
        Migrations::resetStorage();
        $this->removeDir($this->dir);
        parent::tearDown();
    }

    public function testBatchInsertRunsOneInsertForEachBatch(): void
    {
        Migration::getAdapter()->execute('CREATE TABLE "mm_batch" ("id" INTEGER NOT NULL)');

        // Size 2 and five rows: 2, 2 and 1 rows. The default size is 1024.
        $this->assertSame([2, 2, 1], $this->insertSizes(5, 2));
        $this->assertSame([1024, 1], $this->insertSizes(1025));
    }

    public function testGenerateWithAdapterNameInUpperCase(): void
    {
        Migration::setup($this->config('SQLite'));
        Migration::getAdapter()->execute('CREATE TABLE "mm_gen_case" ("id" INTEGER NOT NULL PRIMARY KEY)');

        $code = Migration::generate(new IncrementalItem('1.0.0'), 'mm_gen_case');

        // SQLite keeps the primary key in the columns
        $this->assertStringContainsString("'primary' => true", $code);
    }

    public function testGenerateWithNamespaceInBackslashes(): void
    {
        Migration::getAdapter()->execute('CREATE TABLE "mm_gen_ns" ("id" INTEGER NOT NULL)');
        Migration::setNamespace('\\App\\Migrations\\');

        $code = Migration::generate(new IncrementalItem('1.0.0'), 'mm_gen_ns');

        $this->assertStringContainsString("\nnamespace App\\Migrations;\n", $code);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testGenerateWritesAnIndexOnAnExpression(): void
    {
        $this->createExpressionIndexTable();

        ob_start();
        try {
            $code = Migration::generate(new IncrementalItem('1.0.0'), 'mm_sqlite_expr_index');
        } finally {
            $output = (string) ob_get_clean();
        }

        $this->assertStringContainsString(
            "use Phalcon\\Migrations\\Db\\Index;\nuse Phalcon\\Migrations\\Db\\IndexExpression;\n",
            $code
        );
        $this->assertStringContainsString(
            "new Index('mm_sqlite_expr_index_lower', [new IndexExpression('lower(\"email\")')], '')",
            $code
        );
        $this->assertStringContainsString(
            "new Index('mm_sqlite_expr_index_mixed', ['id', new IndexExpression('lower(\"email\")')], '')",
            $code
        );
        $this->assertStringNotContainsString('has a part on an expression', $output);
    }

    /**
     * An action uses the adapter of setup() only for the same config object (decision D4.4)
     */
    public function testGetAdapterForGivesTheAdapterOfTheSameConfigOnly(): void
    {
        $config = $this->config();
        Migration::setup($config);

        $this->assertSame(Migration::getAdapter(), Migration::getAdapterFor($config));
        $this->assertNull(Migration::getAdapterFor($this->config()));
    }

    public function testGetDatabaseForGivesTheDatabaseOfTheSameConfigOnly(): void
    {
        $config = $this->config();
        Migration::setup($config);

        $this->assertSame(Migration::getDatabase(), Migration::getDatabaseFor($config));
        $this->assertSame($config, Migration::getDatabase()->config);
        $this->assertSame(Migration::getAdapter(), Migration::getDatabase()->adapter);
        $this->assertNull(Migration::getDatabaseFor($this->config()));
    }

    public function testGetTableDefinitionDoesNotChangeTheDatabase(): void
    {
        $this->writeMigrationFile($this->dir, '1.0.0', 'mm_collect', ['id'], false);

        $definition = Migration::getTableDefinition(new IncrementalItem('1.0.0'), 'mm_collect');

        $this->assertSame(['id'], array_map(fn ($column) => $column->getName(), $definition['columns']));
        $this->assertFalse(Migration::getAdapter()->tableExists('mm_collect'));
    }

    /**
     * The definition of the file comes back as it is: each key in its order, also a key that the
     * package does not read
     */
    public function testGetTableDefinitionGivesTheArrayOfTheFile(): void
    {
        $this->writeFile('1.0.0', 'mm_collect_keys', "return new class extends Migration {\n"
            . "    public function morph(): void\n    {\n"
            . "        \$this->morphTable('mm_collect_keys', [\n"
            . "            'options' => ['engine' => 'x'],\n"
            . "            'note'    => 'kept',\n"
            . "            'columns' => [new \\Phalcon\\Migrations\\Db\\Column('id', ['type' => 'integer'])],\n"
            . "        ]);\n    }\n};");

        $definition = Migration::getTableDefinition(new IncrementalItem('1.0.0'), 'mm_collect_keys');

        $this->assertSame(['options', 'note', 'columns'], array_keys((array) $definition));
        $this->assertSame('kept', $definition['note'] ?? null);
    }

    public function testGetTableDefinitionStopsCollectingAfterError(): void
    {
        $this->writeFile('1.0.0', 'mm_collect_error', "return new class extends Migration {\n"
            . "    public function morph(): void\n    {\n"
            . "        throw new \\RuntimeException('Morph failed');\n    }\n};");

        try {
            Migration::getTableDefinition(new IncrementalItem('1.0.0'), 'mm_collect_error');
            $this->fail('No exception for the morph');
        } catch (RuntimeException $exception) {
            $this->assertSame('Morph failed', $exception->getMessage());
        }

        // The collect mode is off: the morph creates the table
        (new MigrationFake())->morphTable('mm_after_error', [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
        ]);
        $this->assertTrue(Migration::getAdapter()->tableExists('mm_after_error'));
    }

    public function testIsSameTableOnPostgresqlKeepsTheCase(): void
    {
        foreach (['postgresql', 'PostgreSQL'] as $adapter) {
            $config = Config::fromArray(['database' => ['adapter' => $adapter]]);

            $this->assertFalse(Migration::isSameTable($config, 'Users', 'users'));
            $this->assertTrue(Migration::isSameTable($config, 'users', 'users'));
        }

        $mysql = Config::fromArray(['database' => ['adapter' => 'mysql']]);
        $this->assertTrue(Migration::isSameTable($mysql, 'Users', 'users'));
    }

    public function testMigrateToSameVersionDoesNothing(): void
    {
        $this->writeFile('1.0.0', 'mm_same', "return new class extends Migration {\n"
            . "    public function down(): void\n    {\n"
            . "        throw new \\RuntimeException('No down for the same version');\n    }\n};");

        Migration::migrate('mm_same', new IncrementalItem('1.0.0'), new IncrementalItem('1.0.0'));

        $this->assertFalse(Migration::getAdapter()->tableExists('mm_same'));
    }

    /**
     * The flag turns the foreign key checks off for the migration, and then
     * puts back the value of before
     *
     * @see https://github.com/phalcon/migrations/issues/323
     */
    public function testMigrateWithSkipForeignChecks(): void
    {
        $this->writeMigrationFile($this->dir, '1.0.0', 'mm_skip_sqlite', ['id'], false);
        $adapter = Migration::getAdapter();
        $checks  = (int) $adapter->fetchOne('PRAGMA foreign_keys')['foreign_keys'];

        Migration::migrate('mm_skip_sqlite', new IncrementalItem('0.0.0'), new IncrementalItem('1.0.0'), true);

        $this->assertTrue($adapter->tableExists('mm_skip_sqlite'));
        $this->assertSame($checks, (int) $adapter->fetchOne('PRAGMA foreign_keys')['foreign_keys']);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/343
     */
    public function testMigrateWithSkipForeignChecksTurnsOffTheChecks(): void
    {
        $adapter = Migration::getAdapter();
        $adapter->execute('CREATE TABLE mm_fk_parent (id INTEGER NOT NULL PRIMARY KEY)');
        $adapter->execute(
            'CREATE TABLE mm_fk_child (id INTEGER NOT NULL PRIMARY KEY, parent_id INTEGER NOT NULL,'
            . ' FOREIGN KEY (parent_id) REFERENCES mm_fk_parent (id))'
        );
        $adapter->execute('PRAGMA foreign_keys = ON');
        // Each version adds a row of the child with no parent
        foreach (['1.0.0' => 1, '1.0.1' => 2] as $version => $id) {
            $this->writeFile($version, 'mm_fk_child', "return new class extends Migration {\n"
                . "    public function up(): void\n    {\n"
                . "        \$this->getConnection()->execute('INSERT INTO mm_fk_child VALUES ({$id}, 99)');\n"
                . "    }\n};");
        }

        Migration::migrate('mm_fk_child', new IncrementalItem('0.0.0'), new IncrementalItem('1.0.0'), true);

        $this->assertSame(1, (int) $adapter->fetchOne('PRAGMA foreign_keys')['foreign_keys']);
        $this->expectException(PDOException::class);

        Migration::migrate('mm_fk_child', new IncrementalItem('1.0.0'), new IncrementalItem('1.0.1'));
    }

    /**
     * The file has the texts of the database: no line, and a second morph
     * changes nothing (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphCreatesAnIndexOnAnExpressionWithNoLine(): void
    {
        $definition = $this->expressionIndexDefinition('lower("email")');

        $this->assertStringNotContainsString(
            'the database gives',
            $this->morphOutput('mm_sqlite_expr_index', $definition)
        );
        $this->assertSame([], $this->morphWrites('mm_sqlite_expr_index', $definition));
    }

    /**
     * SQLite refuses to drop a column that an index on an expression uses: the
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
            $this->morphWrites('mm_sqlite_expr_index', $definition);
        } finally {
            $output = ob_get_clean();
        }

        $adapter = Migration::getAdapter();
        $this->assertSame(['id'], array_keys($adapter->listColumns('', 'mm_sqlite_expr_index')));
        $indexes = $adapter->listIndexes('', 'mm_sqlite_expr_index');
        $this->assertArrayNotHasKey('mm_sqlite_expr_index_plain', $indexes);
        $this->assertArrayNotHasKey('mm_sqlite_expr_index_lower', $indexes);
        $this->assertArrayNotHasKey('mm_sqlite_expr_index_mixed', $indexes);
        $this->assertStringContainsString($this->expressionDropLine('mm_sqlite_expr_index_lower'), $output);
        $this->assertStringContainsString($this->expressionDropLine('mm_sqlite_expr_index_mixed'), $output);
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
                new Column('email', ['type' => Column::TYPE_TEXT, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('mm_sqlite_expr_index_plain', ['email']),
            ],
        ];

        ob_start();
        try {
            $this->morphWrites('mm_sqlite_expr_index', $definition);
        } finally {
            $output = ob_get_clean();
        }

        $indexes = Migration::getAdapter()->listIndexes('', 'mm_sqlite_expr_index');
        $this->assertArrayHasKey('mm_sqlite_expr_index_plain', $indexes);
        $this->assertArrayNotHasKey('mm_sqlite_expr_index_lower', $indexes);
        $this->assertArrayNotHasKey('mm_sqlite_expr_index_mixed', $indexes);
        $this->assertStringContainsString($this->expressionDropLine('mm_sqlite_expr_index_lower'), $output);
        $this->assertStringContainsString($this->expressionDropLine('mm_sqlite_expr_index_mixed'), $output);
    }

    /**
     * A definition with no columns key: the morph also drops an index on an
     * expression that the file does not have, with the line (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphDropsAnIndexOnAnExpressionWithNoColumnsKey(): void
    {
        $this->createExpressionIndexTable();
        $definition = [
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('mm_sqlite_expr_index_plain', ['email']),
            ],
        ];

        $output = $this->morphOutput('mm_sqlite_expr_index', $definition);

        $indexes = Migration::getAdapter()->listIndexes('', 'mm_sqlite_expr_index');
        $this->assertArrayHasKey('mm_sqlite_expr_index_plain', $indexes);
        $this->assertArrayNotHasKey('mm_sqlite_expr_index_lower', $indexes);
        $this->assertArrayNotHasKey('mm_sqlite_expr_index_mixed', $indexes);
        $this->assertStringContainsString($this->expressionDropLine('mm_sqlite_expr_index_lower'), $output);
        $this->assertStringContainsString($this->expressionDropLine('mm_sqlite_expr_index_mixed'), $output);
    }

    /**
     * SQLite keeps the text of the file: another text than the text of the table makes the
     * index again one time, with no line (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphKeepsAHandWrittenText(): void
    {
        $this->createExpressionIndexTable();
        $definition = $this->expressionIndexDefinition('lower(email)');

        $this->assertStringNotContainsString(
            'the database gives',
            $this->morphOutput('mm_sqlite_expr_index', $definition)
        );
        $this->assertSame([], $this->morphWrites('mm_sqlite_expr_index', $definition));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphKeepsAnIndexOnAnExpressionWithTheSameText(): void
    {
        $this->createExpressionIndexTable();
        $definition = $this->expressionIndexDefinition('lower("email")');

        $this->assertSame([], $this->morphWrites('mm_sqlite_expr_index', $definition));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testMorphTableChangesTheColumnOrderOfAnIndex(): void
    {
        $adapter = Migration::getAdapter();
        $adapter->execute(
            'CREATE TABLE mm_sqlite_index_order (id INTEGER NOT NULL PRIMARY KEY, a INTEGER NOT NULL,'
            . ' b INTEGER NOT NULL)'
        );
        $adapter->execute('CREATE INDEX mm_sqlite_index_order_key ON mm_sqlite_index_order (a, b)');
        $definition = [
            'columns' => [$this->intColumn('id'), $this->intColumn('a'), $this->intColumn('b')],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('mm_sqlite_index_order_key', ['b', 'a']),
            ],
        ];

        (new MigrationFake())->morphTable('mm_sqlite_index_order', $definition);

        $indexes = Migration::getAdapter()->listIndexes('', 'mm_sqlite_index_order');
        $this->assertSame(['b', 'a'], $indexes['mm_sqlite_index_order_key']->getColumns());
        $this->assertSame([], $this->morphWrites('mm_sqlite_index_order', $definition));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testMorphTableChangesTheTypeOfAnIndex(): void
    {
        $adapter = Migration::getAdapter();
        $adapter->execute('CREATE TABLE mm_sqlite_index_type (id INTEGER NOT NULL PRIMARY KEY, a INTEGER NOT NULL)');
        $adapter->execute('CREATE INDEX mm_sqlite_index_type_key ON mm_sqlite_index_type (a)');
        $definition = [
            'columns' => [$this->intColumn('id'), $this->intColumn('a')],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('mm_sqlite_index_type_key', ['a'], Index::TYPE_UNIQUE),
            ],
        ];

        (new MigrationFake())->morphTable('mm_sqlite_index_type', $definition);

        $index = Migration::getAdapter()->listIndexes('', 'mm_sqlite_index_type')['mm_sqlite_index_type_key'];
        $this->assertSame(Index::TYPE_UNIQUE, $index->getType());
        $this->assertSame([], $this->morphWrites('mm_sqlite_index_type', $definition));
    }

    public function testNamedClassWithNamespaceTextInAComment(): void
    {
        // Only a namespace statement at the start of a line gives the namespace
        $this->writeFile('1.0.0', 'mm_named_ns', "// The namespace of the file: namespace Wrong;\n"
            . "class MmNamedNsMigration_100 extends Migration\n{\n"
            . "    public function morph(): void\n    {\n"
            . "        \$this->morphTable('mm_named_ns', ['columns' => [\n"
            . "            new \\Phalcon\\Migrations\\Db\\Column('id', ['type' => 'integer', 'notNull' => true]),\n"
            . "        ]]);\n    }\n}");

        Migration::migrate('mm_named_ns', new IncrementalItem('0.0.0'), new IncrementalItem('1.0.0'));

        $this->assertTrue(Migration::getAdapter()->tableExists('mm_named_ns'));
    }

    public function testPathInMessageHasOneSeparator(): void
    {
        Migration::setMigrationPath($this->dir . '/');
        $this->writeFile('1.0.0', 'mm_no_object', 'return 1;');

        try {
            Migration::migrate('mm_no_object', new IncrementalItem('0.0.0'), new IncrementalItem('1.0.0'));
            $this->fail('No exception for a file with no migration object');
        } catch (MigrationsException $exception) {
            $this->assertSame(
                "The migration file '" . $this->dir . "/1.0.0/mm_no_object.php' does not return a Migration object",
                $exception->getMessage()
            );
        }
    }

    public function testRollbackOverFirstVersionOfTableDropsIt(): void
    {
        $this->writeMigrationFile($this->dir, '1.0.0', 'mm_first', ['id'], false);
        Migration::migrate('mm_first', new IncrementalItem('0.0.0'), new IncrementalItem('1.0.0'));

        // No earlier version of the table has a morph: 1.0.0 created the table (#347)
        Migration::migrate('mm_first', new IncrementalItem('1.0.0'), new IncrementalItem('0.0.0'));

        $this->assertFalse(Migration::getAdapter()->tableExists('mm_first'));
    }

    public function testSetupWithVerboseAttachesTheProfiler(): void
    {
        Migration::setup($this->config(), true);

        ob_start();
        Migration::getAdapter()->fetchAll('SELECT 1');
        $output = (string) ob_get_clean();

        $this->assertStringContainsString(': SELECT 1  => ', $output);
    }

    private function config(string $adapter = 'sqlite'): Config
    {
        return Config::fromArray([
            'database' => [
                'adapter' => $adapter,
                'dbname'  => $this->dir . '/db.sqlite',
            ],
        ]);
    }

    private function createExpressionIndexTable(): void
    {
        $adapter = Migration::getAdapter();
        $adapter->execute(
            'CREATE TABLE "mm_sqlite_expr_index" ("id" INTEGER NOT NULL PRIMARY KEY, "email" TEXT NOT NULL)'
        );
        $adapter->execute('CREATE INDEX "mm_sqlite_expr_index_plain" ON "mm_sqlite_expr_index" ("email")');
        $adapter->execute('CREATE INDEX "mm_sqlite_expr_index_lower" ON "mm_sqlite_expr_index" (lower("email"))');
        $adapter->execute(
            'CREATE INDEX "mm_sqlite_expr_index_mixed" ON "mm_sqlite_expr_index" ("id", lower("email"))'
        );
    }

    private function expressionDropLine(string $index): string
    {
        return 'The index ' . $index . ' of the table mm_sqlite_expr_index has a part on an expression'
            . ' and is not in the migration file: the morph drops it';
    }

    /**
     * The definition of the table mm_sqlite_expr_index, with the text of its index
     * mm_sqlite_expr_index_lower
     */
    private function expressionIndexDefinition(string $lower): array
    {
        return [
            'columns' => [
                $this->intColumn('id'),
                new Column('email', ['type' => Column::TYPE_TEXT, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('mm_sqlite_expr_index_plain', ['email']),
                new Index('mm_sqlite_expr_index_lower', [new IndexExpression($lower)]),
                new Index('mm_sqlite_expr_index_mixed', ['id', new IndexExpression('lower("email")')]),
            ],
        ];
    }

    /**
     * The number of rows of each INSERT of batchInsert() for $rows rows
     */
    private function insertSizes(int $rows, ?int $size = null): array
    {
        Migration::getAdapter()->execute('DELETE FROM "mm_batch"');
        mkdir($this->dir . '/1.0.' . $rows, 0755, true);
        file_put_contents($this->dir . '/1.0.' . $rows . '/mm_batch.dat', implode("\n", range(1, $rows)) . "\n");

        $migration = new MigrationFake();
        $migration->setVersion('1.0.' . $rows);

        $sizes = [];
        Migration::getAdapter()->getConnection()->setLogger(function (string $sql) use (&$sizes): void {
            if (str_starts_with($sql, 'INSERT')) {
                $sizes[] = substr_count($sql, '),(') + 1;
            }
        });
        if ($size === null) {
            $migration->batchInsert('mm_batch', ['"id"']);
        } else {
            $migration->batchInsert('mm_batch', ['"id"'], $size);
        }
        Migration::getAdapter()->getConnection()->setLogger(null);

        return $sizes;
    }

    private function intColumn(string $name): Column
    {
        return new Column($name, ['type' => Column::TYPE_INTEGER, 'notNull' => true]);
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

    private function writeFile(string $version, string $table, string $code): void
    {
        mkdir($this->dir . '/' . $version, 0755, true);
        file_put_contents(
            $this->dir . '/' . $version . '/' . $table . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n" . $code . "\n"
        );
    }
}
