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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Version\IncrementalItem;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function file_put_contents;
use function mkdir;
use function ob_get_clean;
use function ob_start;
use function preg_match;
use function str_starts_with;
use function substr_count;

/**
 * The morph on PostgreSQL: the changes of a foreign key and of the primary key.
 * The morph stops with the name of the foreign key when the database does not
 * drop the foreign key: another session reads the table in an open
 * transaction, and the DDL of the morph stops at the lock timeout.
 */
final class MigrationModelTest extends AbstractPostgresqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());

        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE "pg_mm_parent" ("id" INTEGER NOT NULL PRIMARY KEY, "code" INTEGER NOT NULL UNIQUE)'
        );
        $db->execute(
            'CREATE TABLE "pg_mm_child" ("id" INTEGER NOT NULL PRIMARY KEY, "parent_id" INTEGER NOT NULL,'
            . ' CONSTRAINT "fk_pg_mm" FOREIGN KEY ("parent_id") REFERENCES "pg_mm_parent" ("id"))'
        );
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testGenerateWritesAnIndexOnAnExpression(): void
    {
        $this->createExpressionIndexTable();

        ob_start();
        try {
            $code = Migration::generate(new IncrementalItem('1.0.0'), 'pg_mm_expr_index');
        } finally {
            $output = (string) ob_get_clean();
        }

        $this->assertStringContainsString(
            "use Phalcon\\Migrations\\Db\\Index;\nuse Phalcon\\Migrations\\Db\\IndexExpression;\n",
            $code
        );
        $this->assertStringContainsString(
            "new Index('pg_mm_expr_index_lower', [new IndexExpression('lower(email::text)')], '')",
            $code
        );
        $this->assertStringContainsString(
            "new Index('pg_mm_expr_index_mixed', ['id', new IndexExpression('lower(email::text)')], '')",
            $code
        );
        $this->assertStringNotContainsString('has a part on an expression', $output);
    }

    /**
     * With skip-foreign-checks, session_replication_role gets back the value of
     * before the migration, also after an error
     *
     * @see https://github.com/phalcon/migrations/issues/323
     */
    public function testMigrateWithSkipForeignChecksPutsBackTheRole(): void
    {
        $dir = $this->getOutputDir('pg-migrate-skip-role');
        $this->writeMigrationFile($dir, '1.0.0', 'pg_skip_role', ['id'], false);
        mkdir($dir . '/1.0.1');
        file_put_contents(
            $dir . '/1.0.1/pg_skip_role.php',
            "<?php\n\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\nreturn new class extends Migration {\n"
            . "    public function morph(): void\n    {\n"
            . "        throw new \\RuntimeException('Morph failed');\n    }\n};\n"
        );
        Migration::setMigrationPath($dir);
        $adapter = Migration::getAdapter();
        $role    = fn (): string => (string) $adapter->fetchOne(
            "SELECT current_setting('session_replication_role') AS role"
        )['role'];

        try {
            $adapter->execute("SET session_replication_role = 'local'");
            Migration::migrate('pg_skip_role', new IncrementalItem('0.0.0'), new IncrementalItem('1.0.0'), true);
            $this->assertSame('local', $role());

            $adapter->execute("SET session_replication_role = 'origin'");
            try {
                Migration::migrate('pg_skip_role', new IncrementalItem('1.0.0'), new IncrementalItem('1.0.1'), true);
                $this->fail('No exception for the morph');
            } catch (\RuntimeException $exception) {
                $this->assertSame('Morph failed', $exception->getMessage());
            }
            $this->assertSame('origin', $role());
        } finally {
            $adapter->execute("SET session_replication_role = 'origin'");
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
        $definition = $this->expressionIndexDefinition('lower(email::text)');

        $this->assertStringNotContainsString(
            'the database gives',
            $this->morphOutput('pg_mm_expr_index', $definition)
        );
        $this->assertSame([], $this->morphWrites('pg_mm_expr_index', $definition));
    }

    /**
     * The morph drops the indexes on an expression before the column changes
     * (#410)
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
            $this->morphWrites('pg_mm_expr_index', $definition);
        } finally {
            $output = ob_get_clean();
        }

        $adapter = Migration::getAdapter();
        $this->assertSame(['id'], array_keys($adapter->listColumns($this->getDefaultSchema(), 'pg_mm_expr_index')));
        $indexes = $adapter->listIndexes($this->getDefaultSchema(), 'pg_mm_expr_index');
        $this->assertArrayNotHasKey('pg_mm_expr_index_plain', $indexes);
        $this->assertArrayNotHasKey('pg_mm_expr_index_lower', $indexes);
        $this->assertArrayNotHasKey('pg_mm_expr_index_mixed', $indexes);
        $this->assertStringContainsString($this->expressionDropLine('pg_mm_expr_index_lower'), $output);
        $this->assertStringContainsString($this->expressionDropLine('pg_mm_expr_index_mixed'), $output);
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
                new Index('pg_mm_expr_index_plain', ['email']),
            ],
        ];

        ob_start();
        try {
            $this->morphWrites('pg_mm_expr_index', $definition);
        } finally {
            $output = ob_get_clean();
        }

        $indexes = Migration::getAdapter()->listIndexes($this->getDefaultSchema(), 'pg_mm_expr_index');
        $this->assertArrayHasKey('pg_mm_expr_index_plain', $indexes);
        $this->assertArrayNotHasKey('pg_mm_expr_index_lower', $indexes);
        $this->assertArrayNotHasKey('pg_mm_expr_index_mixed', $indexes);
        $this->assertStringContainsString($this->expressionDropLine('pg_mm_expr_index_lower'), $output);
        $this->assertStringContainsString($this->expressionDropLine('pg_mm_expr_index_mixed'), $output);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphKeepsAnIndexOnAnExpressionWithTheSameText(): void
    {
        $this->createExpressionIndexTable();
        $definition = $this->expressionIndexDefinition('lower(email::text)');

        $this->assertSame([], $this->morphWrites('pg_mm_expr_index', $definition));
    }

    /**
     * PostgreSQL makes the expression (email) a part on the column email: a
     * column name is not an expression with the same text, and the line
     * tells to write the column name (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphPrintsTheTextOfTheDatabaseForAColumnPart(): void
    {
        $output = $this->morphOutput('pg_mm_expr_index', $this->expressionIndexDefinition('email'));

        $this->assertSame(
            1,
            substr_count(
                $output,
                'The index pg_mm_expr_index_lower of the table pg_mm_expr_index: the database makes the expression'
                . " 'email' a part on the column 'email'. Write the column name in the migration file, else each"
                . ' run makes the index again.'
            )
        );
        $this->assertStringNotContainsString($this->expressionTextLine('email', 'email'), $output);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphPrintsTheTextOfTheDatabaseForANewTable(): void
    {
        $output = $this->morphOutput('pg_mm_expr_index', $this->expressionIndexDefinition('lower(email)'));

        $this->assertSame(1, substr_count($output, $this->expressionTextLine('lower(email::text)', 'lower(email)')));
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
        $line       = $this->expressionTextLine('lower(email::text)', 'lower(email)');

        $this->assertStringContainsString($line, $this->morphOutput('pg_mm_expr_index', $definition));
        $this->assertStringContainsString($line, $this->morphOutput('pg_mm_expr_index', $definition));
    }

    /**
     * The file of generate before #410 has the index on a column and an
     * expression as an index on the column only. The morph makes the index of
     * the file, with no line for the index (#410).
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testMorphReplacesAMixedIndexOfAnOldFile(): void
    {
        $this->createExpressionIndexTable();
        $definition = [
            'columns' => [
                $this->intColumn('id'),
                new Column('email', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('pg_mm_expr_index_mixed', ['id']),
                new Index('pg_mm_expr_index_plain', ['email']),
                new Index('pg_mm_expr_index_lower', [new IndexExpression('lower(email::text)')]),
            ],
        ];

        ob_start();
        try {
            $this->morphWrites('pg_mm_expr_index', $definition);
        } finally {
            $output = ob_get_clean();
        }

        $indexes = Migration::getAdapter()->listIndexes($this->getDefaultSchema(), 'pg_mm_expr_index');
        $this->assertSame(['id'], $indexes['pg_mm_expr_index_mixed']->getColumns());
        $this->assertStringNotContainsString('has a part on an expression', $output);
    }

    public function testMorphTableChangesColumnsOfForeignKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE "pg_mm_fkc_parent" ("id" INTEGER NOT NULL PRIMARY KEY, "x" INTEGER NOT NULL,'
            . ' UNIQUE ("id", "x"))'
        );
        $db->execute(
            'CREATE TABLE "pg_mm_fkc_child" ("id" INTEGER NOT NULL PRIMARY KEY, "a_id" INTEGER NOT NULL,'
            . ' "b_id" INTEGER NOT NULL, "x" INTEGER NOT NULL,'
            . ' CONSTRAINT "fk_pg_mm_fkc" FOREIGN KEY ("a_id") REFERENCES "pg_mm_fkc_parent" ("id"))'
        );
        $columns = [$this->intColumn('id'), $this->intColumn('a_id'), $this->intColumn('b_id'), $this->intColumn('x')];

        // Only the name of the column changes
        $this->morphChild($columns, ['b_id'], ['id']);
        $this->assertSame(['b_id'], $this->references('pg_mm_fkc_child')['fk_pg_mm_fkc']->getColumns());

        // The number of the columns changes
        $this->morphChild($columns, ['a_id', 'x'], ['id', 'x']);
        $this->assertSame(['a_id', 'x'], $this->references('pg_mm_fkc_child')['fk_pg_mm_fkc']->getColumns());
    }

    public function testMorphTableChangesPrimaryKeyOfOtherName(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE "pg_mm_pk" ("id" INTEGER NOT NULL, "code" INTEGER NOT NULL,'
            . ' CONSTRAINT "pg_mm_pk_pkey" PRIMARY KEY ("id"))'
        );

        // The name is not PRIMARY: the type makes it the primary key
        (new MigrationFake())->morphTable('pg_mm_pk', [
            'columns' => [$this->intColumn('id'), $this->intColumn('code')],
            'indexes' => [new Index('pg_mm_pk_pkey', ['id', 'code'], Index::TYPE_PRIMARY)],
        ]);

        $indexes = $this->getPhalconDb()->listIndexes($this->getDefaultSchema(), 'pg_mm_pk');
        $this->assertSame(['id', 'code'], $indexes['pg_mm_pk_pkey']->getColumns());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testMorphTableChangesTheActionsOfAForeignKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('ALTER TABLE "pg_mm_child" DROP CONSTRAINT "fk_pg_mm"');
        $db->execute(
            'ALTER TABLE "pg_mm_child" ADD CONSTRAINT "fk_pg_mm" FOREIGN KEY ("parent_id")'
            . ' REFERENCES "pg_mm_parent" ("id") ON DELETE RESTRICT'
        );
        $definition = [
            'columns'    => [$this->intColumn('id'), $this->intColumn('parent_id')],
            'references' => [
                new Reference('fk_pg_mm', [
                    'referencedSchema'  => $this->getDefaultSchema(),
                    'referencedTable'   => 'pg_mm_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                    'onDelete'          => 'CASCADE',
                ]),
            ],
        ];

        (new MigrationFake())->morphTable('pg_mm_child', $definition);

        $this->assertSame('CASCADE', $this->references()['fk_pg_mm']->getOnDelete());
        $this->assertSame([], $this->morphWrites('pg_mm_child', $definition));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testMorphTableChangesTheColumnOrderOfAnIndex(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE "pg_mm_index_order" ("id" INTEGER NOT NULL PRIMARY KEY, "a" INTEGER NOT NULL,'
            . ' "b" INTEGER NOT NULL)'
        );
        $db->execute('CREATE INDEX "pg_mm_index_order_key" ON "pg_mm_index_order" ("a", "b")');
        $definition = [
            'columns' => [$this->intColumn('id'), $this->intColumn('a'), $this->intColumn('b')],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('pg_mm_index_order_key', ['b', 'a']),
            ],
        ];

        (new MigrationFake())->morphTable('pg_mm_index_order', $definition);

        $indexes = $this->getPhalconDb()->listIndexes($this->getDefaultSchema(), 'pg_mm_index_order');
        $this->assertSame(['b', 'a'], $indexes['pg_mm_index_order_key']->getColumns());
        $this->assertSame([], $this->morphWrites('pg_mm_index_order', $definition));
    }

    /**
     * The parent of the new foreign key is in another schema
     *
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testMorphTableChangesTheReferencedSchemaOfAForeignKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('DROP SCHEMA IF EXISTS "mm_other" CASCADE');
        $db->execute('CREATE SCHEMA "mm_other"');
        try {
            $db->execute('CREATE TABLE "mm_other"."pg_mm_parent" ("id" INTEGER NOT NULL PRIMARY KEY)');
            $definition = [
                'columns'    => [$this->intColumn('id'), $this->intColumn('parent_id')],
                'references' => [
                    new Reference('fk_pg_mm', [
                        'referencedSchema'  => 'mm_other',
                        'referencedTable'   => 'pg_mm_parent',
                        'columns'           => ['parent_id'],
                        'referencedColumns' => ['id'],
                    ]),
                ],
            ];

            (new MigrationFake())->morphTable('pg_mm_child', $definition);

            $this->assertSame('mm_other', $this->references()['fk_pg_mm']->getReferencedSchema());
            $this->assertSame([], $this->morphWrites('pg_mm_child', $definition));
        } finally {
            $db->execute('DROP SCHEMA IF EXISTS "mm_other" CASCADE');
        }
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testMorphTableChangesTheTypeOfAnIndex(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE "pg_mm_index_type" ("id" INTEGER NOT NULL PRIMARY KEY, "a" INTEGER NOT NULL)');
        $db->execute('CREATE INDEX "pg_mm_index_type_key" ON "pg_mm_index_type" ("a")');
        $definition = [
            'columns' => [$this->intColumn('id'), $this->intColumn('a')],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('pg_mm_index_type_key', ['a'], Index::TYPE_UNIQUE),
            ],
        ];

        (new MigrationFake())->morphTable('pg_mm_index_type', $definition);

        $indexes = $this->getPhalconDb()->listIndexes($this->getDefaultSchema(), 'pg_mm_index_type');
        $index   = $indexes['pg_mm_index_type_key'];
        $this->assertSame(Index::TYPE_UNIQUE, $index->getType());
        $this->assertSame([], $this->morphWrites('pg_mm_index_type', $definition));
    }

    /**
     * The file of the issue: the primary key of the table is <table>_pkey,
     * and the file names it PRIMARY. The second morph changes nothing.
     *
     * @see https://github.com/phalcon/migrations/issues/386
     */
    public function testMorphTableKeepsThePrimaryKeyNamedPrimary(): void
    {
        $definition = [
            'columns' => [
                new Column('id', [
                    'type'          => Column::TYPE_INTEGER,
                    'autoIncrement' => true,
                    'primary'       => true,
                ]),
                new Column('title', [
                    'type' => Column::TYPE_VARCHAR,
                    'size' => 64,
                ]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], 'PRIMARY KEY'),
            ],
        ];
        (new MigrationFake())->morphTable('pg_mm_pk_probe', $definition);

        $this->assertSame([], $this->morphWrites('pg_mm_pk_probe', $definition));
    }

    public function testMorphTableThrowsWhenDropOfForeignKeyNotInFileFails(): void
    {
        $message = $this->morphTableWhileChildIsRead([
            'columns'    => [$this->intColumn('id'), $this->intColumn('parent_id')],
            'references' => [],
        ]);

        $this->assertSame($this->dropError(), $message);
        $this->assertSame(['fk_pg_mm'], array_keys($this->references()));
    }

    public function testMorphTableThrowsWhenDropOfForeignKeyOfDroppedColumnFails(): void
    {
        $message = $this->morphTableWhileChildIsRead(['columns' => [$this->intColumn('id')]]);

        $this->assertSame($this->dropError(), $message);
        $this->assertSame(
            ['id', 'parent_id'],
            array_map(fn($c) => $c->getName(), $this->describeColumns('pg_mm_child'))
        );
        $this->assertSame(['fk_pg_mm'], array_keys($this->references()));
    }

    public function testMorphTableThrowsWhenDropOfForeignKeyToChangeFails(): void
    {
        // The change of the referenced column drops the foreign key first
        $message = $this->morphTableWhileChildIsRead([
            'columns'    => [$this->intColumn('id'), $this->intColumn('parent_id')],
            'references' => [
                new Reference('fk_pg_mm', [
                    'referencedSchema'  => $this->getDefaultSchema(),
                    'referencedTable'   => 'pg_mm_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['code'],
                ]),
            ],
        ]);

        $this->assertSame($this->dropError(), $message);
        $this->assertSame(['id'], $this->references()['fk_pg_mm']->getReferencedColumns());
    }

    /**
     * A second morph of the same file sends no DDL: a numeric default of the
     * file (a text) is the same as the default of the table, and a default
     * that the file has not is removed
     *
     * @see https://github.com/phalcon/migrations/issues/320
     */
    public function testMorphTableTwiceChangesNothingTheSecondTime(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE "pg_mm_defaults" ("id" INTEGER NOT NULL, "n" INTEGER NOT NULL DEFAULT 0,'
            . ' "status" INTEGER NOT NULL DEFAULT 1)'
        );
        $definition = [
            'columns' => [
                $this->intColumn('id'),
                new Column('n', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'default' => '0']),
                $this->intColumn('status'),
            ],
        ];
        (new MigrationFake())->morphTable('pg_mm_defaults', $definition);

        $logged = [];
        Migration::getAdapter()->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            (new MigrationFake())->morphTable('pg_mm_defaults', $definition);
        } finally {
            Migration::getAdapter()->getConnection()->setLogger(null);
        }

        $alter = array_filter($logged, fn (string $sql): bool => str_starts_with($sql, 'ALTER'));
        $this->assertSame([], array_values($alter));
        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), 'pg_mm_defaults');
        $this->assertFalse($columns['status']->hasDefault());
    }

    /**
     * A file that generate wrote before #342 has TYPE_FLOAT for a DOUBLE
     * PRECISION column: its morph sends no change
     *
     * @see https://github.com/phalcon/migrations/issues/389
     */
    public function testOldGeneratedTypesCompareEqual(): void
    {
        $double = new Column('rate', ['type' => Column::TYPE_DOUBLE, 'notNull' => true]);
        (new MigrationFake())->morphTable('pg_mm_old_float', ['columns' => [$this->intColumn('id'), $double]]);

        $old    = new Column('rate', ['type' => Column::TYPE_FLOAT, 'notNull' => true]);
        $logged = [];
        Migration::getAdapter()->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            (new MigrationFake())->morphTable('pg_mm_old_float', ['columns' => [$this->intColumn('id'), $old]]);
        } finally {
            Migration::getAdapter()->getConnection()->setLogger(null);
        }

        $alter = array_filter($logged, fn (string $sql): bool => str_starts_with($sql, 'ALTER'));
        $this->assertSame([], array_values($alter));
    }

    private function createExpressionIndexTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE "pg_mm_expr_index" ("id" INTEGER NOT NULL PRIMARY KEY, "email" VARCHAR(100) NOT NULL)'
        );
        $db->execute('CREATE INDEX "pg_mm_expr_index_plain" ON "pg_mm_expr_index" ("email")');
        $db->execute('CREATE INDEX "pg_mm_expr_index_lower" ON "pg_mm_expr_index" (lower("email"))');
        $db->execute('CREATE INDEX "pg_mm_expr_index_mixed" ON "pg_mm_expr_index" ("id", lower("email"))');
    }

    private function dropError(): string
    {
        return "Failed to drop foreign key 'fk_pg_mm' in 'pg_mm_child'. In '" . MigrationFake::class . "' migration."
            . ' DB error: SQLSTATE[55P03]: Lock not available: 7 ERROR:  canceling statement due to lock timeout';
    }

    private function expressionDropLine(string $index): string
    {
        return 'The index ' . $index . ' of the table pg_mm_expr_index has a part on an expression'
            . ' and is not in the migration file: the morph drops it';
    }

    /**
     * The definition of the table pg_mm_expr_index, with the text of its index pg_mm_expr_index_lower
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
                new Index('pg_mm_expr_index_plain', ['email']),
                new Index('pg_mm_expr_index_lower', [new IndexExpression($lower)]),
                new Index('pg_mm_expr_index_mixed', ['id', new IndexExpression('lower(email::text)')]),
            ],
        ];
    }

    private function expressionTextLine(string $server, string $file): string
    {
        return "The index pg_mm_expr_index_lower of the table pg_mm_expr_index: the database gives the expression '"
            . $server . "' for '" . $file . "'. Write the text of the database in the migration file,"
            . ' else each run makes the index again.';
    }

    private function intColumn(string $name): Column
    {
        return new Column($name, ['type' => Column::TYPE_INTEGER, 'notNull' => true]);
    }

    private function morphChild(array $columns, array $referenceColumns, array $referencedColumns): void
    {
        (new MigrationFake())->morphTable('pg_mm_fkc_child', [
            'columns'    => $columns,
            'references' => [
                new Reference('fk_pg_mm_fkc', [
                    'referencedSchema'  => $this->getDefaultSchema(),
                    'referencedTable'   => 'pg_mm_fkc_parent',
                    'columns'           => $referenceColumns,
                    'referencedColumns' => $referencedColumns,
                ]),
            ],
        ]);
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
    private function morphTableWhileChildIsRead(array $definition): ?string
    {
        $adapter = Migration::getAdapter();
        $adapter->execute("SET lock_timeout = '100ms'");

        $db = $this->getPhalconDb();
        $db->begin();
        $db->execute('SELECT * FROM "pg_mm_child"');
        try {
            (new MigrationFake())->morphTable('pg_mm_child', $definition);
        } catch (RuntimeException $exception) {
            return $exception->getMessage();
        } finally {
            $db->rollback();
            $adapter->execute('RESET lock_timeout');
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

    private function references(string $table = 'pg_mm_child'): array
    {
        return $this->getPhalconDb()->listReferences($this->getDefaultSchema(), $table);
    }
}
