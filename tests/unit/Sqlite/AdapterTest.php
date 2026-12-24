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

use ArrayObject;
use PDOException;
use Phalcon\Migrations\Db\Adapter\Sqlite;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\IndexPrefixNotSupported;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;

use function array_keys;
use function array_map;
use function array_values;

final class AdapterTest extends AbstractTestCase
{
    private Sqlite $adapter;
    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = Connection::fromConfig(
            Config::fromArray([
                'database' => [
                    'adapter' => 'sqlite',
                    'dbname'  => ':memory:',
                ],
            ])
        );
        $this->connection->connect();
        $this->adapter = new Sqlite($this->connection);
    }

    /**
     * SQLite adds a column at the end of the table: it has no FIRST or AFTER
     */
    public function testAddColumnSqlHasNoPlace(): void
    {
        $this->adapter->createTable('lite_add_col_place', '', [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
        ]);

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        $this->adapter->addColumn('lite_add_col_place', '', new Column('a', [
            'type'    => Column::TYPE_VARCHAR,
            'size'    => 10,
            'notNull' => false,
            'first'   => true,
        ]));
        $this->adapter->addColumn('lite_add_col_place', '', new Column('b', [
            'type'    => Column::TYPE_VARCHAR,
            'size'    => 10,
            'notNull' => false,
            'after'   => 'id',
        ]));
        $this->connection->setLogger(null);

        $this->assertSame(
            [
                'ALTER TABLE "lite_add_col_place" ADD COLUMN "a" TEXT',
                'ALTER TABLE "lite_add_col_place" ADD COLUMN "b" TEXT',
            ],
            $logged
        );
    }

    public function testAddForeignKeyIsNoOp(): void
    {
        $this->adapter->createTable('lite_addfk_parent', '', [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
            'indexes' => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY)],
        ]);
        $this->adapter->createTable('lite_addfk_child', '', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
        ]);

        $this->adapter->addForeignKey('lite_addfk_child', '', new Reference('fk_lite_addfk', [
            'referencedTable'   => 'lite_addfk_parent',
            'columns'           => ['parent_id'],
            'referencedColumns' => ['id'],
        ]));

        $this->assertSame([], $this->adapter->listReferences('', 'lite_addfk_child'));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testAddIndexWithAnExpressionPart(): void
    {
        $this->adapter->createTable('lite_add_expr', '', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('email', ['type' => Column::TYPE_TEXT, 'notNull' => true]),
            ],
        ]);

        $this->adapter->addIndex(
            'lite_add_expr',
            '',
            new Index('lite_add_expr_mixed', ['id', new IndexExpression('lower("email")')], Index::TYPE_UNIQUE)
        );

        $index = $this->adapter->listIndexes('', 'lite_add_expr')['lite_add_expr_mixed'];
        $this->assertEquals(['id', new IndexExpression('lower("email")')], $index->getColumns());
        $this->assertSame(Index::TYPE_UNIQUE, $index->getType());
    }

    /**
     * SQLite has no prefix length: the adapter stops before the SQL. SQLite reads "quote"(4) as a
     * call of the function quote(), and makes a wrong index with no error.
     *
     * @see https://github.com/phalcon/migrations/issues/624
     */
    public function testAddIndexWithPrefixLengthStops(): void
    {
        $this->adapter->createTable('lite_add_prefix', '', [
            'columns' => [new Column('quote', ['type' => Column::TYPE_TEXT, 'notNull' => true])],
        ]);

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            $this->assertPrefixLengthStops(
                'lite_ix_quote',
                fn () => $this->adapter->addIndex(
                    'lite_add_prefix',
                    '',
                    new Index('lite_ix_quote', ['quote'], '', ['quote' => 4])
                )
            );
        } finally {
            $this->connection->setLogger(null);
        }

        $this->assertSame([], $logged);
        $this->assertSame([], $this->adapter->listIndexes('', 'lite_add_prefix'));
    }

    public function testAddPrimaryKeyIsNoOp(): void
    {
        $this->adapter->createTable('lite_addpk_test', '', [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
        ]);

        $this->adapter->addPrimaryKey('lite_addpk_test', '', new Index('PRIMARY', ['id'], 'PRIMARY'));

        $this->assertTrue($this->adapter->tableExists('lite_addpk_test'));
    }

    public function testCreateTableSqlOfColumnsAndReferences(): void
    {
        $sql = $this->adapter->getCreateTableSql('lite_sql_child', '', [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                // A type with no DDL name
                new Column('place', ['type' => 'point', 'notNull' => false]),
            ],
            'indexes'    => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY)],
            'references' => [
                // A quote in the name of the referenced table
                new Reference('fk_lite_sql', [
                    'referencedTable'   => 'lite"parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                    'onDelete'          => 'CASCADE',
                    'onUpdate'          => 'RESTRICT',
                ]),
                new Reference('', [
                    'referencedTable'   => 'lite"parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                ]),
            ],
        ]);

        $this->assertSame(
            [
                "CREATE TABLE \"lite_sql_child\" (\n"
                . "    \"id\" INTEGER NOT NULL,\n"
                . "    \"parent_id\" INTEGER NOT NULL,\n"
                . "    \"place\" POINT,\n"
                . "    PRIMARY KEY (\"id\"),\n"
                . "    CONSTRAINT \"fk_lite_sql\" FOREIGN KEY (\"parent_id\") REFERENCES \"lite\"\"parent\" (\"id\")"
                . " ON DELETE CASCADE ON UPDATE RESTRICT,\n"
                . "    FOREIGN KEY (\"parent_id\") REFERENCES \"lite\"\"parent\" (\"id\")\n"
                . ')',
            ],
            $sql['tables']
        );
    }

    /**
     * Two columns and no action, no name, one action only; no schema in the REFERENCES part, also
     * with a referenced schema
     */
    public function testCreateTableSqlOfForeignKeyClauses(): void
    {
        $sql = $this->adapter->getCreateTableSql('lite_fk_sql', '', [
            'columns'    => [
                new Column('a', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('b', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('c', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'references' => [
                new Reference('fk_pair', [
                    'referencedTable'   => 'parent',
                    'columns'           => ['a', 'b'],
                    'referencedColumns' => ['x', 'y'],
                ]),
                new Reference('', [
                    'referencedTable'   => 'parent',
                    'columns'           => ['c'],
                    'referencedColumns' => ['x'],
                    'onDelete'          => 'SET NULL',
                ]),
                new Reference('fk_other', [
                    'referencedSchema'  => 'other',
                    'referencedTable'   => 'parent',
                    'columns'           => ['a'],
                    'referencedColumns' => ['x'],
                    'onUpdate'          => 'CASCADE',
                ]),
            ],
        ]);

        $this->assertSame(
            [
                "CREATE TABLE \"lite_fk_sql\" (\n"
                . "    \"a\" INTEGER NOT NULL,\n"
                . "    \"b\" INTEGER NOT NULL,\n"
                . "    \"c\" INTEGER NOT NULL,\n"
                . "    CONSTRAINT \"fk_pair\" FOREIGN KEY (\"a\", \"b\") REFERENCES \"parent\" (\"x\", \"y\"),\n"
                . "    FOREIGN KEY (\"c\") REFERENCES \"parent\" (\"x\") ON DELETE SET NULL,\n"
                . "    CONSTRAINT \"fk_other\" FOREIGN KEY (\"a\") REFERENCES \"parent\" (\"x\") ON UPDATE CASCADE\n"
                . ')',
            ],
            $sql['tables']
        );
        $this->assertSame([], $sql['references']);
    }

    /**
     * The foreign keys are in the CREATE TABLE and give no other statement; the other indexes come
     * after the table
     */
    public function testCreateTableSqlOfIndexesAndReferences(): void
    {
        $logged = [];
        $this->connection->setLogger(function (string $statement) use (&$logged): void {
            $logged[] = $statement;
        });
        $this->adapter->createTable('lite_create_child', '', [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'indexes'    => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('lite_create_child_parent', ['parent_id'], ''),
            ],
            'references' => [
                new Reference('fk_lite_create', [
                    'referencedTable'   => 'lite_create_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                ]),
            ],
        ]);
        $this->connection->setLogger(null);

        $this->assertSame(
            [
                "CREATE TABLE \"lite_create_child\" (\n"
                . "    \"id\" INTEGER NOT NULL,\n"
                . "    \"parent_id\" INTEGER NOT NULL,\n"
                . "    PRIMARY KEY (\"id\"),\n"
                . "    CONSTRAINT \"fk_lite_create\" FOREIGN KEY (\"parent_id\")"
                . " REFERENCES \"lite_create_parent\" (\"id\")\n"
                . ')',
                'CREATE INDEX IF NOT EXISTS "lite_create_child_parent" ON "lite_create_child" ("parent_id")',
            ],
            $logged
        );
    }

    /**
     * The primary key from the primary index, not from the flags of the columns; the other indexes
     * come after the table, a type in lower case too
     */
    public function testCreateTableSqlOfPrimaryAndOtherIndexes(): void
    {
        $definition = [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                new Column('code', ['type' => Column::TYPE_INTEGER]),
                new Column('name', ['type' => Column::TYPE_INTEGER]),
            ],
            'indexes' => [
                new Index('lite_sql_keys_pkey', ['code', 'id'], Index::TYPE_PRIMARY_ALT),
                new Index('lite_sql_keys_code', ['code'], 'unique'),
                new Index('lite_sql_keys_name', ['name'], ''),
            ],
        ];
        $table      = "CREATE TABLE \"lite_sql_keys\" (\n"
            . "    \"id\" INTEGER NOT NULL,\n"
            . "    \"code\" INTEGER NOT NULL,\n"
            . "    \"name\" INTEGER NOT NULL,\n"
            . "    PRIMARY KEY (\"code\", \"id\")\n"
            . ')';
        $indexes    = [
            'CREATE UNIQUE INDEX IF NOT EXISTS "lite_sql_keys_code" ON "lite_sql_keys" ("code")',
            'CREATE INDEX IF NOT EXISTS "lite_sql_keys_name" ON "lite_sql_keys" ("name")',
        ];

        $sql = $this->adapter->getCreateTableSql('lite_sql_keys', '', $definition);

        $this->assertSame([$table], $sql['tables']);
        $this->assertSame($indexes, $sql['indexes']);

        $logged = [];
        $this->connection->setLogger(function (string $statement) use (&$logged): void {
            $logged[] = $statement;
        });
        $this->adapter->createTable('lite_sql_keys', '', $definition);
        $this->connection->setLogger(null);

        $this->assertSame([$table, ...$indexes], $logged);
    }

    /**
     * A definition can give the columns in a Traversable, as an ArrayObject: the SQL is the same as
     * with an array, also for the primary key of the column flags
     */
    public function testCreateTableSqlTakesTraversableColumns(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            new Column('name', ['type' => Column::TYPE_INTEGER]),
        ];

        $sql = $this->adapter->getCreateTableSql('lite_traversable', '', ['columns' => $columns]);

        $this->assertSame($sql, $this->adapter->getCreateTableSql('lite_traversable', '', [
            'columns' => new ArrayObject($columns),
        ]));
        $this->assertStringContainsString('PRIMARY KEY ("id")', $sql['tables'][0]);
    }

    /**
     * A definition can give the indexes in a Traversable, as an ArrayObject: the SQL is the same as
     * with an array
     */
    public function testCreateTableSqlTakesTraversableIndexes(): void
    {
        $columns = [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true])];
        $indexes = [new Index('lite_traversable_id', ['id'], 'unique')];

        $sql = $this->adapter->getCreateTableSql('lite_traversable', '', [
            'columns' => $columns,
            'indexes' => $indexes,
        ]);

        $this->assertSame($sql, $this->adapter->getCreateTableSql('lite_traversable', '', [
            'columns' => $columns,
            'indexes' => new ArrayObject($indexes),
        ]));
        $this->assertStringContainsString('PRIMARY KEY ("id")', $sql['tables'][0]);
        $this->assertCount(1, $sql['indexes']);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testCreateTableWithAnIndexOnAnExpression(): void
    {
        $this->adapter->createTable('lite_create_expr', '', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('email', ['type' => Column::TYPE_TEXT, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('lite_create_expr_lower', [new IndexExpression('lower("email")')]),
            ],
        ]);

        $this->assertEquals(
            [new IndexExpression('lower("email")')],
            $this->adapter->listIndexes('', 'lite_create_expr')['lite_create_expr_lower']->getColumns()
        );
    }

    public function testCreateTableWithAutoIncrementPrimaryColumn(): void
    {
        $this->adapter->createTable('lite_autopk_test', '', [
            'columns' => [
                new Column('id', [
                    'type'          => Column::TYPE_INTEGER,
                    'notNull'       => true,
                    'primary'       => true,
                    'autoIncrement' => true,
                ]),
            ],
            'indexes' => [new Index('PRIMARY', ['id'], 'PRIMARY')],
        ]);

        $sql = $this->getTableSql('lite_autopk_test');

        $this->assertStringContainsString('PRIMARY KEY AUTOINCREMENT', $sql);
    }

    public function testCreateTableWithCurrentTimestampDefault(): void
    {
        $this->adapter->createTable('lite_ts_test', '', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('created_at', [
                    'type'    => Column::TYPE_TIMESTAMP,
                    'notNull' => true,
                    'default' => 'current_timestamp()',
                ]),
            ],
        ]);

        $this->connection->execute('INSERT INTO lite_ts_test (id) VALUES (1)');
        $value = (string) $this->connection->fetchValue('SELECT created_at FROM lite_ts_test');

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/249
     */
    public function testCreateTableWithForeignKeys(): void
    {
        $this->adapter->createTable('parent', '', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);
        $this->adapter->createTable('child', '', [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'indexes'    => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
            ],
            'references' => [
                new Reference('fk_child_parent', [
                    'referencedTable'   => 'parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                    'onDelete'          => 'CASCADE',
                ]),
            ],
        ]);

        $references = array_values($this->adapter->listReferences('', 'child'));

        $this->assertCount(1, $references);
        $this->assertSame('parent', $references[0]->getReferencedTable());
        $this->assertSame(['parent_id'], $references[0]->getColumns());
        $this->assertSame(['id'], $references[0]->getReferencedColumns());
        $this->assertSame('CASCADE', $references[0]->getOnDelete());
    }

    public function testCreateTableWithNullAndValueDefaults(): void
    {
        $this->adapter->createTable('lite_defaults_test', '', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('code', [
                    'type'    => Column::TYPE_VARCHAR,
                    'size'    => 10,
                    'notNull' => true,
                    'default' => 'none',
                ]),
                new Column('note', [
                    'type'    => Column::TYPE_VARCHAR,
                    'size'    => 10,
                    'notNull' => false,
                    'default' => null,
                ]),
            ],
        ]);

        $sql = $this->getTableSql('lite_defaults_test');
        $this->assertStringContainsString('"code" TEXT NOT NULL DEFAULT \'none\'', $sql);
        $this->assertStringContainsString('"note" TEXT DEFAULT NULL', $sql);

        $this->adapter->execute('INSERT INTO lite_defaults_test (id) VALUES (1)');
        $this->assertSame(
            ['code' => 'none', 'note' => null],
            $this->adapter->fetchOne('SELECT code, note FROM lite_defaults_test')
        );

        $columns = $this->adapter->listColumns('', 'lite_defaults_test');
        $this->assertSame('none', $columns['code']->getDefault());
        $this->assertFalse($columns['note']->hasDefault());
    }

    /**
     * A primary key and another index with a prefix length: the adapter stops before the SQL,
     * and there is no table
     *
     * @see https://github.com/phalcon/migrations/issues/624
     */
    public function testCreateTableWithPrefixLengthStops(): void
    {
        $columns = [new Column('quote', ['type' => Column::TYPE_TEXT, 'notNull' => true])];
        foreach (
            [
                new Index('PRIMARY', ['quote'], Index::TYPE_PRIMARY, ['quote' => 4]),
                new Index('lite_ix_quote', ['quote'], '', ['quote' => 4]),
            ] as $index
        ) {
            $this->assertPrefixLengthStops(
                $index->getName(),
                fn () => $this->adapter->createTable('lite_create_prefix', '', [
                    'columns' => $columns,
                    'indexes' => [$index],
                ])
            );
            $this->assertFalse($this->adapter->tableExists('lite_create_prefix'));
        }
    }

    public function testCreateTableWithPrimaryIndex(): void
    {
        $this->adapter->createTable('lite_pk_test', '', [
            'columns' => [
                new Column('id', [
                    'type'          => Column::TYPE_INTEGER,
                    'notNull'       => true,
                    'autoIncrement' => true,
                ]),
            ],
            'indexes' => [new Index('PRIMARY', ['id'], 'PRIMARY')],
        ]);

        $this->assertStringContainsString('PRIMARY KEY', $this->getTableSql('lite_pk_test'));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/221
     */
    public function testCreateTableWithSecondaryIndexes(): void
    {
        $this->adapter->createTable('lite_sec_idx_test', '', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('email', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], 'PRIMARY'),
                new Index('lite_sec_email_unique', ['email'], 'UNIQUE'),
                new Index('lite_sec_name_idx', ['name'], ''),
            ],
        ]);

        $indexes = $this->adapter->listIndexes('', 'lite_sec_idx_test');

        $this->assertArrayHasKey('lite_sec_email_unique', $indexes);
        $this->assertArrayHasKey('lite_sec_name_idx', $indexes);

        $this->adapter->execute("INSERT INTO lite_sec_idx_test VALUES (1, 'a@example.com', 'a')");
        $this->expectException(PDOException::class);
        $this->adapter->execute("INSERT INTO lite_sec_idx_test VALUES (2, 'a@example.com', 'b')");
    }

    /**
     * The drop of a column drops the indexes that have the column first, but not the primary key
     */
    public function testDropColumnDoesNotDropThePrimaryKeyOfTwoColumns(): void
    {
        $this->adapter->execute(
            'CREATE TABLE "lite_drop_pk" ("a" INTEGER NOT NULL, "b" INTEGER NOT NULL, PRIMARY KEY ("a", "b"))'
        );
        $this->adapter->execute('CREATE INDEX "lite_drop_pk_b" ON "lite_drop_pk" ("b")');

        $logged = [];
        $this->connection->setLogger(function (string $statement) use (&$logged): void {
            $logged[] = $statement;
        });
        try {
            $this->adapter->dropColumn('lite_drop_pk', '', 'b');
            $this->fail('SQLite cannot drop a column of the primary key');
        } catch (PDOException) {
            // The drop of the column fails after the drop of the index
        } finally {
            $this->connection->setLogger(null);
        }

        $this->assertContains('DROP INDEX IF EXISTS "lite_drop_pk_b"', $logged);
        $this->assertNotContains('DROP INDEX IF EXISTS "PRIMARY"', $logged);
    }

    public function testDropForeignKeyIsNoOp(): void
    {
        $this->adapter->createTable('lite_dropfk_parent', '', [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
            'indexes' => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY)],
        ]);
        $this->adapter->createTable('lite_dropfk_child', '', [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'references' => [
                new Reference('fk_lite_dropfk', [
                    'referencedTable'   => 'lite_dropfk_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                ]),
            ],
        ]);

        $this->adapter->dropForeignKey('lite_dropfk_child', '', 'fk_lite_dropfk_child_0');

        $this->assertArrayHasKey('fk_lite_dropfk_child_0', $this->adapter->listReferences('', 'lite_dropfk_child'));
    }

    public function testDropIndex(): void
    {
        $this->adapter->createTable('lite_dropidx_test', '', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
            ],
            'indexes' => [new Index('lite_dropidx_name', ['name'], '')],
        ]);
        $this->assertArrayHasKey('lite_dropidx_name', $this->adapter->listIndexes('', 'lite_dropidx_test'));

        $this->adapter->dropIndex('lite_dropidx_test', '', 'lite_dropidx_name');
        $this->assertSame([], $this->adapter->listIndexes('', 'lite_dropidx_test'));

        // IF EXISTS: an index that is not there gives no error
        $this->adapter->dropIndex('lite_dropidx_test', '', 'lite_dropidx_name');
        $this->assertSame([], $this->adapter->listIndexes('', 'lite_dropidx_test'));
    }

    public function testDropPrimaryKeyIsNoOp(): void
    {
        $this->adapter->createTable('lite_droppk_test', '', [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
            'indexes' => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY)],
        ]);

        $this->adapter->dropPrimaryKey('lite_droppk_test', '');

        $this->assertTrue($this->adapter->listColumns('', 'lite_droppk_test')['id']->isPrimary());
    }

    public function testDropTablesWithForeignKeyChecksOff(): void
    {
        foreach ([1, 0] as $checks) {
            $this->createParentAndChildWithRow();
            $this->adapter->execute('PRAGMA foreign_keys = ' . ($checks === 1 ? 'ON' : 'OFF'));

            // A row of the child refers to the parent: with the checks on, SQLite does not drop the parent
            $this->adapter->dropTables(['lite_fk_parent']);

            $this->assertFalse($this->adapter->tableExists('lite_fk_parent'));
            $this->assertSame($checks, $this->foreignKeyChecks());
            $this->adapter->execute('DROP TABLE "lite_fk_child"');
        }
    }

    public function testEmptyTablesPutsBackForeignKeyChecksAfterError(): void
    {
        $this->adapter->execute('PRAGMA foreign_keys = ON');

        try {
            $this->adapter->emptyTables(['lite_missing']);
            $this->fail('No error for a missing table');
        } catch (PDOException) {
            $this->assertSame(1, $this->foreignKeyChecks());
        }
    }

    public function testGetCurrentSchema(): void
    {
        $this->assertSame('main', $this->adapter->getCurrentSchema());
    }

    /**
     * #306: SQLite stores the default it's as 'it''s'
     */
    public function testListColumnsOfDeclaredTypes(): void
    {
        $this->adapter->execute(
            'CREATE TABLE "lite_types" ('
            . '"id" INTEGER PRIMARY KEY autoincrement, "price" DECIMAL(10, 2), "name" VARCHAR(20) NOT NULL,'
            . ' "data" BLOB DEFAULT X\'00\')'
        );

        $columns = $this->adapter->listColumns('', 'lite_types');

        // The keyword in lower case, and one primary key column of four
        $this->assertTrue($columns['id']->isAutoIncrement());
        $this->assertTrue($columns['id']->isFirst());
        $this->assertSame(Column::TYPE_DECIMAL, $columns['price']->getType());
        $this->assertSame(10, $columns['price']->getSize());
        $this->assertSame(2, $columns['price']->getScale());
        $this->assertFalse($columns['name']->isFirst());
        $this->assertSame(20, $columns['name']->getSize());
        // A blob literal ends with a quote, but it is not a text in quotes
        $this->assertSame("X'00'", $columns['data']->getDefault());
    }

    public function testListColumnsTextDefaultWithQuotes(): void
    {
        $this->adapter->createTable('lite_quote_default', '', [
            'columns' => [
                new Column('word', ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'default' => "it's"]),
                new Column('quoted', ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'default' => "'x'"]),
                new Column('empty', ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'default' => '']),
            ],
        ]);

        $columns = $this->adapter->listColumns('', 'lite_quote_default');

        $this->assertSame("it's", $columns['word']->getDefault());
        $this->assertSame("'x'", $columns['quoted']->getDefault());
        $this->assertSame('', $columns['empty']->getDefault());
    }

    public function testListIndexesExcludesInternalIndexes(): void
    {
        $this->adapter->createTable('lite_idx_test', '', [
            'columns' => [
                new Column('code', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true]),
            ],
            'indexes' => [new Index('PRIMARY', ['code'], 'PRIMARY')],
        ]);
        $this->adapter->addIndex('lite_idx_test', '', new Index('lite_idx_code', ['code'], ''));

        $indexes = $this->adapter->listIndexes('', 'lite_idx_test');

        $this->assertArrayHasKey('lite_idx_code', $indexes);
        $this->assertCount(1, $indexes);
    }

    /**
     * The text of an expression comes from the SQL of the index, as written
     *
     * @see https://github.com/phalcon/migrations/issues/391
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testListIndexesGivesAnExpressionPart(): void
    {
        $this->adapter->execute('CREATE TABLE "lite_idx_expr" ("id" INTEGER NOT NULL, "email" TEXT NOT NULL)');
        $this->adapter->execute('CREATE INDEX "lite_idx_expr_lower" ON "lite_idx_expr" (lower("email"))');
        $this->adapter->execute('CREATE INDEX "lite_idx_expr_mixed" ON "lite_idx_expr" ("id", lower("email"))');

        $indexes = $this->adapter->listIndexes('', 'lite_idx_expr');

        $this->assertEquals([new IndexExpression('lower("email")')], $indexes['lite_idx_expr_lower']->getColumns());
        $this->assertEquals(
            ['id', new IndexExpression('lower("email")')],
            $indexes['lite_idx_expr_mixed']->getColumns()
        );
    }

    /**
     * The rule of the model for a key that an adapter read needs the type PRIMARY KEY
     */
    public function testListIndexesGivesThePrimaryKeyOfTwoColumns(): void
    {
        $this->adapter->execute(
            'CREATE TABLE "lite_pk_two" ("a" INTEGER NOT NULL, "b" INTEGER NOT NULL, PRIMARY KEY ("a", "b"))'
        );

        $primary = $this->adapter->listIndexes('', 'lite_pk_two')['PRIMARY'];

        $this->assertSame(Index::TYPE_PRIMARY, $primary->getType());
        $this->assertSame(['a', 'b'], $primary->getColumns());
    }

    /**
     * SQLite keeps the comments of a CREATE INDEX. A quote, a comma or a
     * parenthesis in a comment does not split a part, and a comment in a part
     * is a space (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testListIndexesSkipsTheCommentsOfAnIndex(): void
    {
        $this->adapter->execute('CREATE TABLE "lite_idx_comment" ("id" INTEGER NOT NULL, "email" TEXT NOT NULL)');
        $this->adapter->execute(
            "CREATE INDEX \"lite_idx_comment_all\" ON \"lite_idx_comment\" /* it's (\n */ (\"id\" -- a, b (\n"
            . ', lower(/* ) */"email"), upper("email") /* , */)'
        );

        $this->assertEquals(
            ['id', new IndexExpression('lower( "email")'), new IndexExpression('upper("email")')],
            $this->adapter->listIndexes('', 'lite_idx_comment')['lite_idx_comment_all']->getColumns()
        );
    }

    /**
     * A comma or a parenthesis in a function call, a text or a quoted name
     * does not split a part. Only one pair of parentheses that encloses the
     * whole part goes: the package writes an expression as (text).
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testListIndexesSplitsTheExpressionsOfAnIndex(): void
    {
        $this->adapter->execute('CREATE TABLE "lite_idx_split" ("id" INTEGER NOT NULL, "a,b" TEXT NOT NULL)');
        $this->adapter->execute(
            'CREATE INDEX "lite_idx_split_all" ON "lite_idx_split" (substr("a,b", 1, 2), "id", ("id") + ("id"),'
            . " 'x,(y' || \"a,b\", ((lower(\"a,b\"))), [a,b], upper(\"id\"))"
        );

        $this->assertEquals(
            [
                new IndexExpression('substr("a,b", 1, 2)'),
                'id',
                new IndexExpression('("id") + ("id")'),
                new IndexExpression("'x,(y' || \"a,b\""),
                new IndexExpression('(lower("a,b"))'),
                'a,b',
                new IndexExpression('upper("id")'),
            ],
            $this->adapter->listIndexes('', 'lite_idx_split')['lite_idx_split_all']->getColumns()
        );
    }

    public function testListIndexesTypes(): void
    {
        $this->adapter->execute(
            'CREATE TABLE "lite_idx_types" ("id" INTEGER NOT NULL, "code" TEXT UNIQUE, "name" TEXT, "mail" TEXT)'
        );
        $this->adapter->execute('CREATE INDEX "lite_idx_name" ON "lite_idx_types" ("name")');
        $this->adapter->execute('CREATE UNIQUE INDEX "lite_idx_mail" ON "lite_idx_types" ("mail")');

        $indexes = $this->adapter->listIndexes('', 'lite_idx_types');

        $this->assertSame(['lite_idx_mail', 'lite_idx_name'], array_keys($indexes));
        $this->assertSame(Index::TYPE_UNIQUE, $indexes['lite_idx_mail']->getType());
        $this->assertSame('', $indexes['lite_idx_name']->getType());
    }

    /**
     * The package reads no partitions of SQLite
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testListPartitionsIsEmpty(): void
    {
        $this->adapter->execute('CREATE TABLE "lite_partitions_test" ("id" INTEGER NOT NULL)');

        $this->assertSame([], $this->adapter->listPartitions(''));
    }

    /**
     * Each part of two foreign keys; one has two columns in another order than the table
     */
    public function testListReferencesGivesEachPartOfTwoForeignKeys(): void
    {
        $parent = 'lite_refs_parent';
        $this->adapter->execute(
            "CREATE TABLE \"{$parent}\" (\"id\" INTEGER NOT NULL PRIMARY KEY, \"a\" INTEGER NOT NULL,"
            . ' "b" INTEGER NOT NULL, UNIQUE ("b", "a"))'
        );
        $this->adapter->execute(
            'CREATE TABLE "lite_refs_child" ("id" INTEGER NOT NULL, "pa" INTEGER NOT NULL, "pb" INTEGER NOT NULL,'
            . ' "pid" INTEGER NOT NULL,'
            . " CONSTRAINT \"fk_pair\" FOREIGN KEY (\"pb\", \"pa\") REFERENCES \"{$parent}\" (\"b\", \"a\")"
            . ' ON DELETE CASCADE ON UPDATE RESTRICT,'
            . " CONSTRAINT \"fk_one\" FOREIGN KEY (\"pid\") REFERENCES \"{$parent}\" (\"id\"))"
        );

        $references = $this->adapter->listReferences('', 'lite_refs_child');

        // SQLite gives no name: the read names each foreign key from its number
        $this->assertSame(
            [
                'fk_lite_refs_child_0' => ['', $parent, ['pid'], ['id'], 'NO ACTION', 'NO ACTION'],
                'fk_lite_refs_child_1' => ['', $parent, ['pb', 'pa'], ['b', 'a'], 'RESTRICT', 'CASCADE'],
            ],
            array_map(
                fn (Reference $reference): array => [
                    $reference->getReferencedSchema(),
                    $reference->getReferencedTable(),
                    $reference->getColumns(),
                    $reference->getReferencedColumns(),
                    $reference->getOnUpdate(),
                    $reference->getOnDelete(),
                ],
                $references
            )
        );
    }

    public function testListReferencesOfTwoForeignKeys(): void
    {
        $this->adapter->execute('CREATE TABLE "lite_ref_parent" ("id" INTEGER NOT NULL PRIMARY KEY)');
        $this->adapter->execute(
            'CREATE TABLE "lite_ref_child" ("id" INTEGER NOT NULL, "a_id" INTEGER, "b_id" INTEGER,'
            . ' FOREIGN KEY ("a_id") REFERENCES "lite_ref_parent" ("id"),'
            . ' FOREIGN KEY ("b_id") REFERENCES "lite_ref_parent" ("id"))'
        );

        $references = $this->adapter->listReferences('', 'lite_ref_child');

        $this->assertCount(2, $references);
        foreach ($references as $reference) {
            $this->assertSame('', $reference->getReferencedSchema());
        }
    }

    /**
     * A name with a quote in it: the schema, the table, the index (also the SQL of an index on an
     * expression), the constraint and the referenced table
     */
    public function testReadsOfNamesWithAQuote(): void
    {
        $this->adapter->execute('ATTACH DATABASE \':memory:\' AS "o""ther"');
        $this->adapter->execute(
            'CREATE TABLE "o""ther"."p""q" ("id" INTEGER NOT NULL PRIMARY KEY, "c" INTEGER NOT NULL UNIQUE)'
        );
        $this->adapter->execute(
            'CREATE TABLE "o""ther"."c""q" ("id" INTEGER NOT NULL, "pid" INTEGER NOT NULL,'
            . ' CONSTRAINT "fk""q" FOREIGN KEY ("pid") REFERENCES "p""q" ("id"))'
        );
        $this->adapter->execute('CREATE INDEX "o""ther"."ix""q" ON "c""q" ("pid", abs("pid"))');

        $indexes    = $this->adapter->listIndexes('o"ther', 'c"q');
        $references = array_values($this->adapter->listReferences('o"ther', 'c"q'));
        $create     = $this->adapter->getCreateTableSql('c"q', '', [
            'columns'    => [new Column('pid', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
            'references' => [
                new Reference('fk"q', [
                    'referencedTable'   => 'p"q',
                    'columns'           => ['pid'],
                    'referencedColumns' => ['id'],
                ]),
            ],
        ]);

        $this->assertTrue($this->adapter->tableExists('c"q', 'o"ther'));
        $this->assertSame(['c"q', 'p"q'], $this->adapter->listTables('o"ther'));
        $this->assertSame(['id', 'pid'], array_keys($this->adapter->listColumns('o"ther', 'c"q')));
        $this->assertSame(['ix"q'], array_keys($indexes));
        $this->assertEquals(['pid', new IndexExpression('abs("pid")')], $indexes['ix"q']->getColumns());
        $this->assertCount(1, $references);
        $this->assertSame('p"q', $references[0]->getReferencedTable());
        $this->assertSame(['pid'], $references[0]->getColumns());
        $this->assertSame(['id'], $references[0]->getReferencedColumns());
        // The second id: the foreign key of c"q refers to it
        $this->assertSame(['id', 'c', 'id'], $this->adapter->listKeyColumns('o"ther', 'p"q'));
        $this->assertStringContainsString(
            'CONSTRAINT "fk""q" FOREIGN KEY ("pid") REFERENCES "p""q" ("id")',
            $create['tables'][0]
        );
    }

    public function testTableExists(): void
    {
        $this->adapter->createTable('lite_exists_test', '', [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
        ]);

        $this->assertTrue($this->adapter->tableExists('lite_exists_test'));
        $this->assertTrue($this->adapter->tableExists('lite_exists_test', 'main'));
        $this->assertFalse($this->adapter->tableExists('lite_missing'));
    }

    /**
     * The call stops with IndexPrefixNotSupported for the index (#624)
     */
    private function assertPrefixLengthStops(string $index, callable $call): void
    {
        try {
            $call();
            $this->fail('no stop');
        } catch (IndexPrefixNotSupported $exception) {
            $this->assertSame(
                "The index '{$index}' has a prefix length. Only MySQL has prefix lengths: remove them from the "
                . 'migration file.',
                $exception->getMessage()
            );
        }
    }

    private function createParentAndChildWithRow(): void
    {
        $this->adapter->execute('CREATE TABLE "lite_fk_parent" ("id" INTEGER NOT NULL PRIMARY KEY)');
        $this->adapter->execute(
            'CREATE TABLE "lite_fk_child" ("id" INTEGER NOT NULL PRIMARY KEY, "parent_id" INTEGER NOT NULL'
            . ' REFERENCES "lite_fk_parent" ("id"))'
        );
        $this->adapter->execute('INSERT INTO "lite_fk_parent" VALUES (1)');
        $this->adapter->execute('INSERT INTO "lite_fk_child" VALUES (1, 1)');
    }

    /**
     * The value of PRAGMA foreign_keys of the connection
     */
    private function foreignKeyChecks(): int
    {
        return (int) $this->adapter->fetchOne('PRAGMA foreign_keys')['foreign_keys'];
    }

    private function getTableSql(string $table): string
    {
        return (string) $this->connection->fetchValue(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = :table",
            ['table' => $table]
        );
    }
}
