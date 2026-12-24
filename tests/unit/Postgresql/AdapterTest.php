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

use ArrayObject;
use PDOException;
use Phalcon\Migrations\Db\Adapter\Postgresql;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\IndexPrefixNotSupported;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use ReflectionProperty;

use function array_filter;
use function array_keys;
use function array_map;

final class AdapterTest extends AbstractPostgresqlTestCase
{
    private Postgresql $adapter;
    private Connection $connection;
    private string $schema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = Connection::fromConfig(static::getMigrationsConfig());
        $this->connection->connect();
        $this->adapter    = new Postgresql($this->connection);
        $this->schema     = static::$defaultSchema;
    }

    public function testAddAndDropColumn(): void
    {
        $this->adapter->createTable('pg_colops_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
            ],
        ]);

        $this->adapter->addColumn(
            'pg_colops_test',
            $this->schema,
            new Column('extra', ['type' => Column::TYPE_VARCHAR, 'size' => 50])
        );
        $cols = $this->adapter->listColumns($this->schema, 'pg_colops_test');
        $this->assertArrayHasKey('extra', $cols);

        $this->adapter->dropColumn('pg_colops_test', $this->schema, 'extra');
        $cols = $this->adapter->listColumns($this->schema, 'pg_colops_test');
        $this->assertArrayNotHasKey('extra', $cols);
    }

    public function testAddAndDropForeignKey(): void
    {
        $this->adapter->createTable('pg_fk_parent', $this->schema, [
            'columns' => [
                new Column('id', [
                    'type'    => Column::TYPE_INTEGER,
                    'notNull' => true,
                    'primary' => true,
                    'first'   => true,
                ]),
            ],
            'indexes' => [
                new Index('pg_fk_parent_pkey', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);

        $this->adapter->createTable('pg_fk_child', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
        ]);

        $ref = new Reference('fk_pg_add', [
            'referencedSchema'  => $this->schema,
            'referencedTable'   => 'pg_fk_parent',
            'columns'           => ['parent_id'],
            'referencedColumns' => ['id'],
            'onUpdate'          => 'NO ACTION',
            'onDelete'          => 'NO ACTION',
        ]);

        $this->adapter->addForeignKey('pg_fk_child', $this->schema, $ref);
        $refs = $this->adapter->listReferences($this->schema, 'pg_fk_child');
        $this->assertArrayHasKey('fk_pg_add', $refs);

        $this->adapter->dropForeignKey('pg_fk_child', $this->schema, 'fk_pg_add');
        $refs = $this->adapter->listReferences($this->schema, 'pg_fk_child');
        $this->assertArrayNotHasKey('fk_pg_add', $refs);
    }

    /**
     * PostgreSQL adds a column at the end of the table: it has no FIRST or AFTER
     */
    public function testAddColumnSqlHasNoPlace(): void
    {
        $this->adapter->createTable('pg_add_col_place', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
        ]);

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        $this->adapter->addColumn('pg_add_col_place', $this->schema, new Column('a', [
            'type'    => Column::TYPE_VARCHAR,
            'size'    => 10,
            'notNull' => false,
            'first'   => true,
        ]));
        $this->adapter->addColumn('pg_add_col_place', $this->schema, new Column('b', [
            'type'    => Column::TYPE_VARCHAR,
            'size'    => 10,
            'notNull' => false,
            'after'   => 'id',
        ]));
        $this->connection->setLogger(null);

        $this->assertSame(
            [
                "ALTER TABLE \"{$this->schema}\".\"pg_add_col_place\" ADD COLUMN \"a\" CHARACTER VARYING(10)",
                "ALTER TABLE \"{$this->schema}\".\"pg_add_col_place\" ADD COLUMN \"b\" CHARACTER VARYING(10)",
            ],
            $logged
        );
    }

    public function testAddIndexSql(): void
    {
        $this->adapter->createTable('pg_add_index_sql', $this->schema, [
            'columns' => [
                new Column('name', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('code', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
        ]);

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        $this->adapter->addIndex('pg_add_index_sql', $this->schema, new Index('pg_ix_name', ['name']));
        $this->adapter->addIndex(
            'pg_add_index_sql',
            $this->schema,
            new Index('pg_ux_code', ['code'], Index::TYPE_UNIQUE)
        );
        $this->connection->setLogger(null);

        $this->assertSame(
            [
                "CREATE INDEX \"pg_ix_name\" ON \"{$this->schema}\".\"pg_add_index_sql\" (\"name\")",
                "CREATE UNIQUE INDEX \"pg_ux_code\" ON \"{$this->schema}\".\"pg_add_index_sql\" (\"code\")",
            ],
            $logged
        );
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testAddIndexWithAnExpressionPart(): void
    {
        $this->adapter->createTable('pg_add_expr', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('email', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
            ],
        ]);

        $this->adapter->addIndex(
            'pg_add_expr',
            $this->schema,
            new Index('pg_add_expr_mixed', ['id', new IndexExpression('lower(email::text)')], Index::TYPE_UNIQUE)
        );

        $index = $this->adapter->listIndexes($this->schema, 'pg_add_expr')['pg_add_expr_mixed'];
        $this->assertEquals(['id', new IndexExpression('lower(email::text)')], $index->getColumns());
        $this->assertSame(Index::TYPE_UNIQUE, $index->getType());
    }

    /**
     * PostgreSQL has no prefix length: the adapter stops before the SQL. PostgreSQL reads
     * "scale"(4) as a call of the function scale(), and makes a wrong index with no error.
     *
     * @see https://github.com/phalcon/migrations/issues/624
     */
    public function testAddIndexWithPrefixLengthStops(): void
    {
        $this->adapter->createTable('pg_add_prefix', $this->schema, [
            'columns' => [new Column('scale', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
        ]);

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        $index = new Index('pg_ix_scale', ['scale'], '', ['scale' => 4]);
        $key   = new Index('PRIMARY', ['scale'], Index::TYPE_PRIMARY, ['scale' => 4]);
        try {
            $this->assertPrefixLengthStops(
                'pg_ix_scale',
                fn () => $this->adapter->addIndex('pg_add_prefix', $this->schema, $index)
            );
            $this->assertPrefixLengthStops(
                'PRIMARY',
                fn () => $this->adapter->addPrimaryKey('pg_add_prefix', $this->schema, $key)
            );
        } finally {
            $this->connection->setLogger(null);
        }

        $this->assertSame([], $logged);
        $this->assertSame([], $this->adapter->listIndexes($this->schema, 'pg_add_prefix'));
    }

    /**
     * A plain table becomes a partition of a partitioned table
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testAttachPartitionAttachesAPlainTable(): void
    {
        $schema = '"' . $this->schema . '"';
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_orders (id INT NOT NULL) PARTITION BY RANGE (id)"
        );
        $this->connection->execute("CREATE TABLE {$schema}.pg_pt_orders_p1 (id INT NOT NULL)");

        $this->adapter->attachPartition(
            'pg_pt_orders_p1',
            $this->schema,
            'pg_pt_orders',
            'FOR VALUES FROM (0) TO (100)'
        );

        $this->assertSame(['pg_pt_orders_p1' => 'pg_pt_orders'], $this->adapter->listPartitions($this->schema));
    }

    public function testBeginCommitRollback(): void
    {
        $this->adapter->createTable('pg_tx_test', $this->schema, [
            'columns' => [new Column('v', ['type' => Column::TYPE_INTEGER])],
        ]);

        $this->adapter->begin();
        $this->adapter->execute('INSERT INTO pg_tx_test VALUES (1)');
        $this->adapter->commit();

        $row = $this->adapter->fetchOne('SELECT v FROM pg_tx_test');
        $this->assertSame('1', (string) $row['v']);

        $this->adapter->begin();
        $this->adapter->execute('INSERT INTO pg_tx_test VALUES (2)');
        $this->adapter->rollback();

        $rows = $this->adapter->fetchAll('SELECT v FROM pg_tx_test');
        $this->assertCount(1, $rows);
    }

    /**
     * The option PARTITION_BY makes a partitioned table
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testCreateTableMakesAPartitionedTable(): void
    {
        $this->adapter->createTable('pg_pt_orders', $this->schema, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
            'options' => ['PARTITION_BY' => 'RANGE (id)'],
        ]);

        $this->assertSame(
            ['PARTITION_BY' => 'RANGE (id)'],
            $this->adapter->getTableOptions($this->schema, 'pg_pt_orders')
        );
    }

    /**
     * A partition: no attach, the model attaches it at the end of the version
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testCreateTableSqlOfAPartitionHasNoAttach(): void
    {
        $logged = $this->logged(fn () => $this->adapter->createTable('pg_pt_orders_p2', $this->schema, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
            'options' => [
                'PARTITION_OF'    => 'pg_pt_orders',
                'PARTITION_BOUND' => 'FOR VALUES FROM (0) TO (100)',
            ],
        ]));

        $this->assertSame(
            ["CREATE TABLE \"{$this->schema}\".\"pg_pt_orders_p2\" (\n    \"id\" INTEGER NOT NULL\n)"],
            $logged
        );
    }

    public function testCreateTableSqlOfColumnsAndReferences(): void
    {
        $this->adapter->execute('CREATE TABLE "pg_sql_parent" ("id" INTEGER NOT NULL PRIMARY KEY)');

        $logged = $this->logged(fn () => $this->adapter->createTable('pg_sql_child', $this->schema, [
            'columns'    => [
                new Column('id', [
                    'type'          => Column::TYPE_INTEGER,
                    'notNull'       => true,
                    'primary'       => true,
                    'autoIncrement' => true,
                ]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                // A type with no DDL name, and the defaults of a function
                new Column('place', ['type' => 'point', 'notNull' => false]),
                new Column('created', ['type' => Column::TYPE_TIMESTAMP, 'notNull' => false, 'default' => 'now()']),
                new Column('changed', [
                    'type'    => Column::TYPE_TIMESTAMP,
                    'notNull' => false,
                    'default' => 'CURRENT_TIMESTAMP',
                ]),
            ],
            'references' => [
                new Reference('fk_pg_sql', [
                    'referencedSchema'  => $this->schema,
                    'referencedTable'   => 'pg_sql_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                    'onDelete'          => 'CASCADE',
                ]),
            ],
        ]));

        $this->assertSame(
            [
                "CREATE TABLE \"{$this->schema}\".\"pg_sql_child\" (\n"
                . "    \"id\" SERIAL,\n"
                . "    \"parent_id\" INTEGER NOT NULL,\n"
                . "    \"place\" POINT,\n"
                . "    \"created\" TIMESTAMP DEFAULT NOW(),\n"
                . "    \"changed\" TIMESTAMP DEFAULT CURRENT_TIMESTAMP,\n"
                . "    PRIMARY KEY (\"id\")\n"
                . ')',
                // The foreign keys come after the table (#344)
                "ALTER TABLE \"{$this->schema}\".\"pg_sql_child\" ADD CONSTRAINT \"fk_pg_sql\""
                . " FOREIGN KEY (\"parent_id\") REFERENCES \"{$this->schema}\".\"pg_sql_parent\" (\"id\")"
                . ' ON DELETE CASCADE',
            ],
            $logged
        );
    }

    /**
     * Two columns and no action, no name, one action only, and a referenced schema that is
     * empty or another schema
     */
    public function testCreateTableSqlOfForeignKeyClauses(): void
    {
        $sql = $this->adapter->getCreateTableSql('pg_fk_sql', $this->schema, [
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
                "ALTER TABLE \"{$this->schema}\".\"pg_fk_sql\" ADD CONSTRAINT \"fk_pair\" FOREIGN KEY (\"a\", \"b\")"
                . ' REFERENCES "parent" ("x", "y")',
                "ALTER TABLE \"{$this->schema}\".\"pg_fk_sql\" ADD FOREIGN KEY (\"c\") REFERENCES \"parent\" (\"x\")"
                . ' ON DELETE SET NULL',
                "ALTER TABLE \"{$this->schema}\".\"pg_fk_sql\" ADD CONSTRAINT \"fk_other\" FOREIGN KEY (\"a\")"
                . ' REFERENCES "other"."parent" ("x") ON UPDATE CASCADE',
            ],
            $sql['references']
        );
    }

    /**
     * The other indexes, then the comments, then the foreign keys: a foreign key can refer to a
     * unique index of the same table. A column with no comment gives no statement.
     *
     * @see https://github.com/phalcon/migrations/issues/344
     */
    public function testCreateTableSqlOfIndexesCommentsAndReferences(): void
    {
        $t      = "\"{$this->schema}\".\"pg_create_order\"";
        $logged = $this->logged(fn () => $this->adapter->createTable('pg_create_order', $this->schema, [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('code', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'comment' => 'The code']),
                new Column('name', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('parent_code', [
                    'type'    => Column::TYPE_INTEGER,
                    'notNull' => true,
                    'comment' => 'The parent',
                ]),
            ],
            'indexes'    => [
                new Index('pg_create_order_pkey', ['id'], Index::TYPE_PRIMARY_ALT),
                new Index('pg_create_order_code', ['code'], 'UNIQUE'),
            ],
            'references' => [
                new Reference('fk_pg_create_order', [
                    'referencedSchema'  => $this->schema,
                    'referencedTable'   => 'pg_create_order',
                    'columns'           => ['parent_code'],
                    'referencedColumns' => ['code'],
                ]),
            ],
        ]));

        $this->assertSame(
            [
                "CREATE TABLE {$t} (\n"
                . "    \"id\" INTEGER NOT NULL,\n"
                . "    \"code\" INTEGER NOT NULL,\n"
                . "    \"name\" INTEGER NOT NULL,\n"
                . "    \"parent_code\" INTEGER NOT NULL,\n"
                . "    PRIMARY KEY (\"id\")\n"
                . ')',
                "CREATE UNIQUE INDEX \"pg_create_order_code\" ON {$t} (\"code\")",
                "COMMENT ON COLUMN {$t}.\"code\" IS 'The code'",
                "COMMENT ON COLUMN {$t}.\"parent_code\" IS 'The parent'",
                "ALTER TABLE {$t} ADD CONSTRAINT \"fk_pg_create_order\" FOREIGN KEY (\"parent_code\")"
                . " REFERENCES {$t} (\"code\")",
            ],
            $logged
        );
    }

    /**
     * The primary key from the index, not from the flags of the columns; the other indexes come
     * after the table, a type in lower case too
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
                new Index('pg_sql_keys_pkey', ['code', 'id'], Index::TYPE_PRIMARY_ALT),
                new Index('pg_sql_keys_code', ['code'], 'unique'),
                new Index('pg_sql_keys_name', ['name'], ''),
            ],
        ];
        $table      = "CREATE TABLE \"{$this->schema}\".\"pg_sql_keys\" (\n"
            . "    \"id\" INTEGER NOT NULL,\n"
            . "    \"code\" INTEGER NOT NULL,\n"
            . "    \"name\" INTEGER NOT NULL,\n"
            . "    PRIMARY KEY (\"code\", \"id\")\n"
            . ')';
        $indexes    = [
            "CREATE UNIQUE INDEX \"pg_sql_keys_code\" ON \"{$this->schema}\".\"pg_sql_keys\" (\"code\")",
            "CREATE INDEX \"pg_sql_keys_name\" ON \"{$this->schema}\".\"pg_sql_keys\" (\"name\")",
        ];

        $sql = $this->adapter->getCreateTableSql('pg_sql_keys', $this->schema, $definition);

        $this->assertSame([$table], $sql['tables']);
        $this->assertSame($indexes, $sql['indexes']);
        $this->assertSame(
            [$table, ...$indexes],
            $this->logged(fn () => $this->adapter->createTable('pg_sql_keys', $this->schema, $definition))
        );
    }

    /**
     * The size and the scale; no size for a type with no size
     */
    public function testCreateTableSqlOfSizeAndScale(): void
    {
        $sql = $this->adapter->getCreateTableSql('pg_size_sql', $this->schema, [
            'columns' => [
                new Column('price', ['type' => Column::TYPE_DECIMAL, 'size' => 10, 'scale' => 2, 'notNull' => true]),
                new Column('code', ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'notNull' => true]),
                new Column('body', ['type' => Column::TYPE_TEXT, 'size' => 10, 'notNull' => true]),
            ],
        ]);

        $this->assertSame(
            [
                "CREATE TABLE \"{$this->schema}\".\"pg_size_sql\" (\n"
                . "    \"price\" NUMERIC(10,2) NOT NULL,\n"
                . "    \"code\" CHARACTER VARYING(20) NOT NULL,\n"
                . "    \"body\" TEXT NOT NULL\n"
                . ')',
            ],
            $sql['tables']
        );
    }

    /**
     * An expression (also one that is not a string), a current timestamp, a text with a quote and
     * null
     */
    public function testCreateTableSqlOfTheDefaults(): void
    {
        $varchar = ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => false];
        $sql     = $this->adapter->getCreateTableSql('pg_default_sql', $this->schema, [
            'columns' => [
                new Column('n', [
                    'type'              => Column::TYPE_INTEGER,
                    'notNull'           => false,
                    'default'           => '(1 + 1)',
                    'defaultExpression' => true,
                ]),
                new Column('m', [
                    'type'              => Column::TYPE_INTEGER,
                    'notNull'           => false,
                    'default'           => 2,
                    'defaultExpression' => true,
                ]),
                new Column('t', [
                    'type'    => Column::TYPE_TIMESTAMP,
                    'notNull' => false,
                    'default' => 'CURRENT_TIMESTAMP',
                ]),
                new Column('s', [...$varchar, 'default' => "it's"]),
                new Column('z', [...$varchar, 'default' => null]),
            ],
        ]);

        $this->assertSame(
            [
                "CREATE TABLE \"{$this->schema}\".\"pg_default_sql\" (\n"
                . "    \"n\" INTEGER DEFAULT (1 + 1),\n"
                . "    \"m\" INTEGER DEFAULT 2,\n"
                . "    \"t\" TIMESTAMP DEFAULT CURRENT_TIMESTAMP,\n"
                . "    \"s\" CHARACTER VARYING(10) DEFAULT 'it''s',\n"
                . "    \"z\" CHARACTER VARYING(10) DEFAULT NULL\n"
                . ')',
            ],
            $sql['tables']
        );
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

        $sql = $this->adapter->getCreateTableSql('pg_traversable', $this->schema, ['columns' => $columns]);

        $this->assertSame($sql, $this->adapter->getCreateTableSql('pg_traversable', $this->schema, [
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
        $indexes = [new Index('pg_traversable_id', ['id'], 'unique')];

        $sql = $this->adapter->getCreateTableSql('pg_traversable', $this->schema, [
            'columns' => $columns,
            'indexes' => $indexes,
        ]);

        $this->assertSame($sql, $this->adapter->getCreateTableSql('pg_traversable', $this->schema, [
            'columns' => $columns,
            'indexes' => new ArrayObject($indexes),
        ]));
        $this->assertStringContainsString('PRIMARY KEY ("id")', $sql['tables'][0]);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testCreateTableWithAnIndexOnAnExpression(): void
    {
        $this->adapter->createTable('pg_create_expr', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('email', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('pg_create_expr_lower', [new IndexExpression('lower(email::text)')]),
            ],
        ]);

        $this->assertEquals(
            [new IndexExpression('lower(email::text)')],
            $this->adapter->listIndexes($this->schema, 'pg_create_expr')['pg_create_expr_lower']->getColumns()
        );
    }

    public function testCreateTableWithCurrentTimestampDefault(): void
    {
        $this->adapter->createTable('pg_ts_default_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('created_at', [
                    'type'    => Column::TYPE_TIMESTAMP,
                    'notNull' => true,
                    'default' => 'current_timestamp()',
                ]),
            ],
        ]);

        $this->adapter->execute('INSERT INTO pg_ts_default_test (id) VALUES (1)');
        $row = $this->adapter->fetchOne('SELECT created_at FROM pg_ts_default_test');

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/',
            (string) $row['created_at']
        );
    }

    public function testCreateTableWithDecimalScale(): void
    {
        $this->adapter->createTable('pg_scale_test', $this->schema, [
            'columns' => [
                new Column('price', [
                    'type'    => Column::TYPE_DECIMAL,
                    'size'    => 10,
                    'scale'   => 2,
                    'notNull' => true,
                    'first'   => true,
                ]),
            ],
        ]);

        $column = $this->adapter->listColumns($this->schema, 'pg_scale_test')['price'];
        $this->assertSame(Column::TYPE_DECIMAL, $column->getType());
        $this->assertSame(10, $column->getSize());
        $this->assertSame(2, $column->getScale());

        $this->adapter->execute('INSERT INTO pg_scale_test (price) VALUES (12.345)');
        $this->assertSame('12.35', (string) $this->adapter->fetchOne('SELECT price FROM pg_scale_test')['price']);
    }

    public function testCreateTableWithNullDefault(): void
    {
        $definition = [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('note', [
                    'type'    => Column::TYPE_VARCHAR,
                    'size'    => 20,
                    'notNull' => false,
                    'default' => null,
                ]),
            ],
        ];

        $sql = $this->adapter->getCreateTableSql('pg_null_default_test', $this->schema, $definition);
        $this->assertStringContainsString('"note" CHARACTER VARYING(20) DEFAULT NULL', $sql['tables'][0]);

        $this->adapter->createTable('pg_null_default_test', $this->schema, $definition);
        $this->adapter->execute('INSERT INTO pg_null_default_test (id) VALUES (1)');

        $this->assertNull($this->adapter->fetchOne('SELECT note FROM pg_null_default_test')['note']);
        // #305: the read gives no default
        $this->assertFalse($this->adapter->listColumns($this->schema, 'pg_null_default_test')['note']->hasDefault());
    }

    /**
     * A primary key and another index with a prefix length: the adapter stops before the SQL,
     * and there is no table
     *
     * @see https://github.com/phalcon/migrations/issues/624
     */
    public function testCreateTableWithPrefixLengthStops(): void
    {
        $columns = [new Column('scale', ['type' => Column::TYPE_INTEGER, 'notNull' => true])];
        foreach (
            [
                new Index('PRIMARY', ['scale'], Index::TYPE_PRIMARY, ['scale' => 4]),
                new Index('pg_ix_scale', ['scale'], '', ['scale' => 4]),
            ] as $index
        ) {
            $this->assertPrefixLengthStops(
                $index->getName(),
                fn () => $this->adapter->createTable('pg_create_prefix', $this->schema, [
                    'columns' => $columns,
                    'indexes' => [$index],
                ])
            );
            $this->assertFalse($this->adapter->tableExists('pg_create_prefix', $this->schema));
        }
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/221
     */
    public function testCreateTableWithSecondaryIndexes(): void
    {
        $this->adapter->createTable('pg_sec_idx_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('email', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('pg_sec_idx_test_pkey', ['id'], 'PRIMARY KEY'),
                new Index('pg_sec_email_unique', ['email'], 'UNIQUE'),
                new Index('pg_sec_name_idx', ['name'], ''),
            ],
        ]);

        $indexes = $this->adapter->listIndexes($this->schema, 'pg_sec_idx_test');

        $this->assertArrayHasKey('pg_sec_idx_test_pkey', $indexes);
        $this->assertArrayHasKey('pg_sec_email_unique', $indexes);
        $this->assertArrayHasKey('pg_sec_name_idx', $indexes);

        $this->adapter->execute("INSERT INTO pg_sec_idx_test VALUES (1, 'a@example.com', 'a')");
        $this->expectException(PDOException::class);
        $this->adapter->execute("INSERT INTO pg_sec_idx_test VALUES (2, 'a@example.com', 'b')");
    }

    public function testCreateTableWithUnnamedReference(): void
    {
        $this->adapter->createTable('pg_unnamed_parent', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            ],
        ]);
        $this->adapter->createTable('pg_unnamed_child', $this->schema, [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'references' => [
                new Reference('', [
                    'referencedSchema'  => $this->schema,
                    'referencedTable'   => 'pg_unnamed_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                ]),
            ],
        ]);

        // PostgreSQL gives the name <table>_<column>_fkey to the foreign key
        $references = $this->adapter->listReferences($this->schema, 'pg_unnamed_child');
        $this->assertSame(['pg_unnamed_child_parent_id_fkey'], array_keys($references));
        $this->assertSame('pg_unnamed_parent', $references['pg_unnamed_child_parent_id_fkey']->getReferencedTable());
        $this->assertSame(['parent_id'], $references['pg_unnamed_child_parent_id_fkey']->getColumns());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/105
     */
    public function testCreateTableWithUuidColumn(): void
    {
        $this->adapter->createTable('pg_uuid_create_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_UUID, 'notNull' => true, 'first' => true]),
            ],
        ]);

        $uuid = '0a3f1c2e-5b4d-4e6f-8a9b-0c1d2e3f4a5b';
        $this->adapter->execute('INSERT INTO pg_uuid_create_test (id) VALUES (:id)', ['id' => $uuid]);

        $row = $this->adapter->fetchOne(
            "SELECT data_type FROM information_schema.columns
             WHERE table_schema = :schema AND table_name = 'pg_uuid_create_test' AND column_name = 'id'",
            ['schema' => $this->schema]
        );

        $this->assertSame('uuid', $row['data_type']);
        $this->assertSame($uuid, $this->adapter->fetchOne('SELECT id FROM pg_uuid_create_test')['id']);
    }

    /**
     * The drop of a foreign key that is not there gives no error
     */
    public function testDropForeignKeySql(): void
    {
        $this->adapter->createTable('pg_drop_fk_parent', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            ],
        ]);
        $this->adapter->createTable('pg_drop_fk_child', $this->schema, [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'references' => [
                new Reference('fk_pg_drop', [
                    'referencedSchema'  => $this->schema,
                    'referencedTable'   => 'pg_drop_fk_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                ]),
            ],
        ]);

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        $this->adapter->dropForeignKey('pg_drop_fk_child', $this->schema, 'fk_pg_drop');
        $this->adapter->dropForeignKey('pg_drop_fk_child', $this->schema, 'fk_pg_drop');
        $this->connection->setLogger(null);

        $drop = "ALTER TABLE \"{$this->schema}\".\"pg_drop_fk_child\" DROP CONSTRAINT IF EXISTS \"fk_pg_drop\"";
        $this->assertSame([$drop, $drop], $logged);
        $this->assertSame([], $this->adapter->listReferences($this->schema, 'pg_drop_fk_child'));
    }

    public function testDropIndex(): void
    {
        $this->adapter->createTable('pg_dropidx_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100]),
            ],
        ]);

        $this->adapter->addIndex('pg_dropidx_test', '', new Index('pg_dropidx_idx', ['name'], ''));

        $this->adapter->dropIndex('pg_dropidx_test', '', 'pg_dropidx_idx');

        $indexes = $this->adapter->listIndexes($this->schema, 'pg_dropidx_test');
        $this->assertArrayNotHasKey('pg_dropidx_idx', $indexes);
    }

    public function testDropPrimaryKey(): void
    {
        $this->adapter->createTable('pg_droppk_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
            ],
            'indexes' => [
                new Index('pg_droppk_test_pkey', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);

        $this->adapter->dropPrimaryKey('pg_droppk_test', $this->schema);

        $indexes = $this->adapter->listIndexes($this->schema, 'pg_droppk_test');
        $pkeys   = array_filter($indexes, fn($i) => $i->getType() === Index::TYPE_PRIMARY);
        $this->assertCount(0, $pkeys);
    }

    /**
     * The primary key of a renamed table keeps its first name
     *
     * @see https://github.com/phalcon/migrations/issues/324
     */
    public function testDropPrimaryKeyOfRenamedTable(): void
    {
        $this->adapter->execute('CREATE TABLE "pg_pk_a" ("id" INTEGER PRIMARY KEY, "code" INTEGER NOT NULL)');
        $this->adapter->execute('ALTER TABLE "pg_pk_a" RENAME TO "pg_pk_b"');

        $this->adapter->dropPrimaryKey('pg_pk_b', $this->schema);
        // No primary key: nothing to drop, and no error
        $this->adapter->dropPrimaryKey('pg_pk_b', $this->schema);

        $this->assertSame([], $this->adapter->listIndexes($this->schema, 'pg_pk_b'));
    }

    public function testDropTablesOfOtherSchema(): void
    {
        // The tests set search_path to the test schema. A table of another schema needs its schema.
        $this->adapter->execute('DROP SCHEMA IF EXISTS "mig_other_schema" CASCADE');
        $this->adapter->execute('CREATE SCHEMA "mig_other_schema"');
        try {
            $this->adapter->execute('CREATE TABLE "mig_other_schema"."pg_other_table" ("id" INTEGER)');

            $this->adapter->dropTables(['pg_other_table'], 'mig_other_schema');

            $this->assertFalse($this->adapter->tableExists('pg_other_table', 'mig_other_schema'));
        } finally {
            $this->adapter->execute('DROP SCHEMA IF EXISTS "mig_other_schema" CASCADE');
        }
    }

    /**
     * A partition: the SQL has the attach to its partitioned table
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testGetCreateTableSqlOfAPartition(): void
    {
        $sql = $this->adapter->getCreateTableSql('pg_pt_orders_p1', $this->schema, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
            'options' => [
                'PARTITION_OF'    => 'pg_pt_orders',
                'PARTITION_BOUND' => 'FOR VALUES FROM (0) TO (100)',
            ],
        ]);

        $this->assertSame(
            [
                'ALTER TABLE "' . $this->schema . '"."pg_pt_orders" ATTACH PARTITION "' . $this->schema
                . '"."pg_pt_orders_p1" FOR VALUES FROM (0) TO (100)',
            ],
            $sql['partitions']
        );
        $this->assertStringEndsWith('"id" INTEGER NOT NULL' . "\n)", $sql['tables'][0]);
    }

    /**
     * A partitioned table: the CREATE TABLE has PARTITION BY, and there is no attach
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testGetCreateTableSqlOfAPartitionedTable(): void
    {
        $sql = $this->adapter->getCreateTableSql('pg_pt_orders', $this->schema, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
            'options' => ['PARTITION_BY' => 'RANGE (id)'],
        ]);

        $this->assertStringEndsWith(') PARTITION BY RANGE (id)', $sql['tables'][0]);
        $this->assertSame([], $sql['partitions'] ?? []);
    }

    public function testGetCurrentSchema(): void
    {
        $schema = $this->adapter->getCurrentSchema();

        $this->assertSame($this->schema, $schema);
    }

    /**
     * The bound of a LIST partition keeps the quotes of its values
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testGetTableOptionsKeepsTheQuotesOfABound(): void
    {
        $schema = '"' . $this->schema . '"';
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_events (id INT, kind TEXT) PARTITION BY LIST (kind)"
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_events_a PARTITION OF {$schema}.pg_pt_events"
            . " FOR VALUES IN ('a', 'it''s')"
        );

        $this->assertSame(
            "FOR VALUES IN ('a', 'it''s')",
            $this->adapter->getTableOptions($this->schema, 'pg_pt_events_a')['PARTITION_BOUND']
        );
    }

    /**
     * The bound of a DEFAULT partition
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testGetTableOptionsOfADefaultPartition(): void
    {
        $schema = '"' . $this->schema . '"';
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_orders (id INT NOT NULL) PARTITION BY RANGE (id)"
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_orders_def PARTITION OF {$schema}.pg_pt_orders DEFAULT"
        );

        $this->assertSame(
            ['PARTITION_OF' => 'pg_pt_orders', 'PARTITION_BOUND' => 'DEFAULT'],
            $this->adapter->getTableOptions($this->schema, 'pg_pt_orders_def')
        );
    }

    /**
     * A partition: its partitioned table and its bound
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testGetTableOptionsOfAPartition(): void
    {
        $schema = '"' . $this->schema . '"';
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_orders (id INT NOT NULL) PARTITION BY RANGE (id)"
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_orders_p1 PARTITION OF {$schema}.pg_pt_orders"
            . ' FOR VALUES FROM (0) TO (100)'
        );

        $this->assertSame(
            ['PARTITION_OF' => 'pg_pt_orders', 'PARTITION_BOUND' => 'FOR VALUES FROM (0) TO (100)'],
            $this->adapter->getTableOptions($this->schema, 'pg_pt_orders_p1')
        );
    }

    /**
     * A partition that is partitioned too has the three options
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testGetTableOptionsOfASubPartition(): void
    {
        $schema = '"' . $this->schema . '"';
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_orders (id INT NOT NULL) PARTITION BY RANGE (id)"
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_orders_p2 PARTITION OF {$schema}.pg_pt_orders"
            . ' FOR VALUES FROM (100) TO (200) PARTITION BY HASH (id)'
        );

        $this->assertSame(
            [
                'PARTITION_BY'    => 'HASH (id)',
                'PARTITION_OF'    => 'pg_pt_orders',
                'PARTITION_BOUND' => 'FOR VALUES FROM (100) TO (200)',
            ],
            $this->adapter->getTableOptions($this->schema, 'pg_pt_orders_p2')
        );
    }

    public function testGetTableOptionsReturnsEmptyArray(): void
    {
        $this->adapter->createTable('pg_opts_test', $this->schema, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
        ]);

        $options = $this->adapter->getTableOptions($this->schema, 'pg_opts_test');

        $this->assertSame([], $options);
    }

    public function testListColumns(): void
    {
        $this->adapter->createTable('pg_cols_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => false]),
            ],
        ]);

        $columns = $this->adapter->listColumns($this->schema, 'pg_cols_test');

        $this->assertArrayHasKey('id', $columns);
        $this->assertArrayHasKey('name', $columns);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/155
     */
    public function testListColumnsCurrentTimestampDefault(): void
    {
        $this->adapter->execute(
            'CREATE TABLE pg_ts_default_list_test (
                created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                changed TIMESTAMP(3) NULL DEFAULT CURRENT_TIMESTAMP(3)
            )'
        );

        $columns = $this->adapter->listColumns($this->schema, 'pg_ts_default_list_test');

        $this->assertTrue($columns['created']->hasDefault());
        $this->assertSame('CURRENT_TIMESTAMP', $columns['created']->getDefault());
        $this->assertSame(6, $columns['created']->getSize());
        // The precision of the column is read, and so is a default with a precision (#339)
        $this->assertSame(3, $columns['changed']->getSize());
        $this->assertSame('CURRENT_TIMESTAMP(3)', $columns['changed']->getDefault());
    }

    /**
     * An expression default with CURRENT_TIMESTAMP in it is read, with its flag. Before, it stayed
     * out of the read (#402).
     *
     * @see https://github.com/phalcon/migrations/issues/583
     */
    public function testListColumnsGivesAnExpressionDefaultWithCurrentTimestamp(): void
    {
        $this->adapter->execute(
            "CREATE TABLE pg_expr_default_test (d TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP + interval '1 day')"
        );

        $column = $this->adapter->listColumns($this->schema, 'pg_expr_default_test')['d'];

        $this->assertSame("(CURRENT_TIMESTAMP + '1 day'::interval)", $column->getDefault());
        $this->assertTrue($column->isDefaultExpression());
    }

    /**
     * #305: PostgreSQL stores DEFAULT NULL of a text as NULL::character varying
     */
    public function testListColumnsNullDefault(): void
    {
        $this->adapter->execute(
            "CREATE TABLE pg_null_default_test (
                id INTEGER NOT NULL PRIMARY KEY,
                note VARCHAR(20) DEFAULT NULL,
                word VARCHAR(20) DEFAULT 'NULL'
            )"
        );

        $columns = $this->adapter->listColumns($this->schema, 'pg_null_default_test');

        $this->assertFalse($columns['note']->hasDefault());
        $this->assertNull($columns['note']->getDefault());
        // The text "NULL" stays a text
        $this->assertTrue($columns['word']->hasDefault());
        $this->assertSame('NULL', $columns['word']->getDefault());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/402
     */
    public function testListColumnsReadsATextDefaultWithCurrentTimestamp(): void
    {
        $this->adapter->execute(
            "CREATE TABLE pg_text_ct_test (note VARCHAR(40) NOT NULL DEFAULT 'Not CURRENT_TIMESTAMP')"
        );

        $column = $this->adapter->listColumns($this->schema, 'pg_text_ct_test')['note'];

        $this->assertTrue($column->hasDefault());
        $this->assertSame('Not CURRENT_TIMESTAMP', $column->getDefault());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/485
     */
    public function testListColumnsReadsTheCommentOfANumericColumnName(): void
    {
        $this->adapter->execute('CREATE TABLE "pg_comment_digits" ("123" INTEGER, "name" INTEGER)');
        $this->adapter->execute('COMMENT ON COLUMN "pg_comment_digits"."123" IS \'The number\'');

        $columns = $this->adapter->listColumns($this->schema, 'pg_comment_digits');

        $this->assertSame('123', $columns['123']->getName());
        $this->assertSame('The number', $columns['123']->getComment());
    }

    public function testListColumnsReadsTheCommentOfATableNameWithAQuote(): void
    {
        $this->adapter->execute('CREATE TABLE "Pg ""Comment""" ("id" INTEGER)');
        $this->adapter->execute('COMMENT ON COLUMN "Pg ""Comment"""."id" IS \'A "quoted" table\'');

        $columns = $this->adapter->listColumns($this->schema, 'Pg "Comment"');

        $this->assertSame('A "quoted" table', $columns['id']->getComment());
    }

    /**
     * A partitioned table and its partition each have their own comments
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testListColumnsReadsTheCommentsOfAPartitionedTable(): void
    {
        $this->adapter->execute(
            'CREATE TABLE "pg_pt_comment" ("id" INT NOT NULL, "code" INT) PARTITION BY RANGE ("id")'
        );
        $this->adapter->execute(
            'CREATE TABLE "pg_pt_comment_p1" PARTITION OF "pg_pt_comment" FOR VALUES FROM (0) TO (100)'
        );
        $this->adapter->execute('COMMENT ON COLUMN "pg_pt_comment"."code" IS \'The parent code\'');
        $this->adapter->execute('COMMENT ON COLUMN "pg_pt_comment_p1"."code" IS \'The part code\'');

        $parent = $this->adapter->listColumns($this->schema, 'pg_pt_comment');
        $part   = $this->adapter->listColumns($this->schema, 'pg_pt_comment_p1');

        $this->assertSame('', $parent['id']->getComment());
        $this->assertSame('The parent code', $parent['code']->getComment());
        $this->assertSame('The part code', $part['code']->getComment());
    }

    public function testListColumnsReadsTheCommentsOfItsSchemaOnly(): void
    {
        $this->adapter->execute('DROP SCHEMA IF EXISTS "mig_other_schema" CASCADE');
        $this->adapter->execute('CREATE SCHEMA "mig_other_schema"');
        try {
            $this->adapter->execute('CREATE TABLE "pg_comment_schema" ("id" INTEGER)');
            $this->adapter->execute('COMMENT ON COLUMN "pg_comment_schema"."id" IS \'Mine\'');
            $this->adapter->execute('CREATE TABLE "mig_other_schema"."pg_comment_schema" ("id" INTEGER)');
            $this->adapter->execute('COMMENT ON COLUMN "mig_other_schema"."pg_comment_schema"."id" IS \'Other\'');

            $mine  = $this->adapter->listColumns($this->schema, 'pg_comment_schema');
            $other = $this->adapter->listColumns('mig_other_schema', 'pg_comment_schema');

            $this->assertSame('Mine', $mine['id']->getComment());
            $this->assertSame('Other', $other['id']->getComment());
        } finally {
            $this->adapter->execute('DROP SCHEMA IF EXISTS "mig_other_schema" CASCADE');
        }
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/105
     */
    public function testListColumnsUuid(): void
    {
        $this->adapter->execute('CREATE TABLE pg_uuid_list_test (id UUID NOT NULL, ref UUID NULL)');

        $columns = $this->adapter->listColumns($this->schema, 'pg_uuid_list_test');

        $this->assertSame(Column::TYPE_UUID, $columns['id']->getType());
        $this->assertNull($columns['id']->getSize());
        $this->assertTrue($columns['id']->isNotNull());
        $this->assertSame(Column::TYPE_UUID, $columns['ref']->getType());
        $this->assertNull($columns['ref']->getSize());
    }

    /**
     * A comment changes only the comment of the column; a dropped column before it does not move
     * the comment to another column
     */
    public function testListColumnsWithACommentChangesOnlyTheComment(): void
    {
        $this->adapter->execute(
            'CREATE TABLE pg_comment_only (id SERIAL PRIMARY KEY, gone INTEGER, amount NUMERIC(10,2) NULL,'
            . ' token UUID NOT NULL DEFAULT gen_random_uuid(), label VARCHAR(20) NOT NULL DEFAULT \'it\'\'s\','
            . ' changed TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP(6), plain INTEGER)'
        );
        $this->adapter->execute('ALTER TABLE pg_comment_only DROP COLUMN gone');
        $expected = $this->adapter->listColumns($this->schema, 'pg_comment_only');

        $comments = [
            'id'      => 'The id',
            'amount'  => 'The amount',
            'token'   => 'The token',
            'label'   => "It's\nthe label",
            'changed' => 'The change',
        ];
        $property = new ReflectionProperty(Column::class, 'comment');
        foreach ($comments as $name => $comment) {
            $this->adapter->execute(
                "COMMENT ON COLUMN pg_comment_only.{$name} IS " . $this->connection->quote($comment)
            );
            $property->setValue($expected[$name], $comment);
        }

        $columns = $this->adapter->listColumns($this->schema, 'pg_comment_only');

        $this->assertEquals($expected, $columns);
        $this->assertSame('', $columns['plain']->getComment());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/398
     */
    public function testListColumnsWithCommentKeepsTheDefaultExpression(): void
    {
        $this->adapter->execute(
            'CREATE TABLE "pg_comment_expr" ("id" INTEGER NOT NULL PRIMARY KEY,'
            . ' "token" UUID NOT NULL DEFAULT gen_random_uuid())'
        );
        $this->adapter->execute('COMMENT ON COLUMN "pg_comment_expr"."token" IS \'The token\'');

        $token = $this->adapter->listColumns($this->schema, 'pg_comment_expr')['token'];

        $this->assertSame('The token', $token->getComment());
        $this->assertSame('gen_random_uuid()', $token->getDefault());
        $this->assertTrue($token->isDefaultExpression());
    }

    public function testListColumnsWithComments(): void
    {
        $this->adapter->execute(
            'CREATE TABLE "pg_comment_cols" ("id" SERIAL PRIMARY KEY, "amount" NUMERIC(10,2) NULL)'
        );
        $this->adapter->execute('COMMENT ON COLUMN "pg_comment_cols"."id" IS \'The id\'');
        $this->adapter->execute('COMMENT ON COLUMN "pg_comment_cols"."amount" IS \'The amount\'');

        $columns = $this->adapter->listColumns($this->schema, 'pg_comment_cols');

        // A column with a comment keeps all the values of the column
        $this->assertSame('The id', $columns['id']->getComment());
        $this->assertTrue($columns['id']->isAutoIncrement());
        $this->assertTrue($columns['id']->isPrimary());
        $this->assertTrue($columns['id']->isFirst());
        $this->assertSame('The amount', $columns['amount']->getComment());
        $this->assertSame(10, $columns['amount']->getSize());
        $this->assertSame(2, $columns['amount']->getScale());
        $this->assertFalse($columns['amount']->isNotNull());
        $this->assertSame('id', $columns['amount']->getAfterPosition());
    }

    public function testListIndexes(): void
    {
        $this->adapter->createTable('pg_idx_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
            ],
            'indexes' => [
                new Index('pg_idx_test_pkey', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);

        $indexes = $this->adapter->listIndexes($this->schema, 'pg_idx_test');

        $this->assertNotEmpty($indexes);
        // The rule of the model for a key that an adapter read needs this type
        $this->assertSame(Index::TYPE_PRIMARY, $indexes['pg_idx_test_pkey']->getType());
    }

    /**
     * The text of an expression is the text of pg_get_indexdef()
     *
     * @see https://github.com/phalcon/migrations/issues/391
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testListIndexesGivesAnExpressionPart(): void
    {
        $this->adapter->execute('CREATE TABLE "pg_idx_expr" ("id" INTEGER NOT NULL, "email" VARCHAR(100) NOT NULL)');
        $this->adapter->execute('CREATE INDEX "pg_idx_expr_lower" ON "pg_idx_expr" (lower("email"))');
        $this->adapter->execute('CREATE INDEX "pg_idx_expr_mixed" ON "pg_idx_expr" ("id", lower("email"))');
        $this->adapter->execute('CREATE INDEX "pg_idx_expr_quoted" ON "pg_idx_expr" (("email" || \'-x\'))');

        $indexes = $this->adapter->listIndexes($this->schema, 'pg_idx_expr');

        $this->assertEquals([new IndexExpression('lower(email::text)')], $indexes['pg_idx_expr_lower']->getColumns());
        $this->assertEquals(
            ['id', new IndexExpression('lower(email::text)')],
            $indexes['pg_idx_expr_mixed']->getColumns()
        );
        $this->assertEquals(
            [new IndexExpression("(email::text || '-x'::text)")],
            $indexes['pg_idx_expr_quoted']->getColumns()
        );
    }

    /**
     * The type of each index and the order of its columns, also for two columns
     */
    public function testListIndexesGivesTheTypeAndTheOrderOfEachIndex(): void
    {
        $this->adapter->execute(
            'CREATE TABLE "pg_idx_order" ("id" INTEGER NOT NULL PRIMARY KEY, "a" INTEGER NOT NULL,'
            . ' "b" INTEGER NOT NULL, "c" INTEGER NOT NULL)'
        );
        $this->adapter->execute('CREATE UNIQUE INDEX "pg_idx_order_ba" ON "pg_idx_order" ("b", "a")');
        $this->adapter->execute('CREATE INDEX "pg_idx_order_ca" ON "pg_idx_order" ("c", "a")');

        $indexes = $this->adapter->listIndexes($this->schema, 'pg_idx_order');

        $this->assertSame(
            [
                'pg_idx_order_ba'   => [['b', 'a'], Index::TYPE_UNIQUE],
                'pg_idx_order_ca'   => [['c', 'a'], ''],
                'pg_idx_order_pkey' => [['id'], Index::TYPE_PRIMARY],
            ],
            array_map(fn (Index $index): array => [$index->getColumns(), $index->getType()], $indexes)
        );
    }

    /**
     * #308: the columns come in the order of the index, not of the table
     */
    public function testListIndexesKeepsTheColumnOrderOfTheIndex(): void
    {
        $this->adapter->createTable('pg_idx_order', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('code', ['type' => Column::TYPE_INTEGER]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 20]),
            ],
            'indexes' => [
                new Index('pg_idx_order_pkey', ['id'], Index::TYPE_PRIMARY),
                new Index('pg_idx_order_name_code_id', ['name', 'code', 'id'], ''),
            ],
        ]);

        $indexes = $this->adapter->listIndexes($this->schema, 'pg_idx_order');

        $this->assertSame(['name', 'code', 'id'], $indexes['pg_idx_order_name_code_id']->getColumns());
    }

    /**
     * A partitioned table has its primary key and its indexes
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testListIndexesOfAPartitionedTable(): void
    {
        $schema = '"' . $this->schema . '"';
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_orders (id INT, customer_id INT, PRIMARY KEY (id))"
            . ' PARTITION BY RANGE (id)'
        );
        $this->connection->execute(
            "CREATE INDEX pg_pt_orders_customer_idx ON {$schema}.pg_pt_orders (customer_id)"
        );

        $indexes = $this->adapter->listIndexes($this->schema, 'pg_pt_orders');

        $this->assertSame(['pg_pt_orders_customer_idx', 'pg_pt_orders_pkey'], array_keys($indexes));
        $this->assertSame(Index::TYPE_PRIMARY, $indexes['pg_pt_orders_pkey']->getType());
    }

    /**
     * Each partition with its partitioned table, also on more levels. A plain table is not in the list.
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testListPartitionsListsEachPartitionWithItsPartitionedTable(): void
    {
        $schema = '"' . $this->schema . '"';
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_orders (id INT NOT NULL) PARTITION BY RANGE (id)"
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_orders_p1 PARTITION OF {$schema}.pg_pt_orders"
            . ' FOR VALUES FROM (0) TO (100)'
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_orders_p2 PARTITION OF {$schema}.pg_pt_orders"
            . ' FOR VALUES FROM (100) TO (200) PARTITION BY HASH (id)'
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_pt_orders_p2a PARTITION OF {$schema}.pg_pt_orders_p2"
            . ' FOR VALUES WITH (MODULUS 1, REMAINDER 0)'
        );
        $this->connection->execute("CREATE TABLE {$schema}.pg_pt_plain (id INT)");

        $this->assertSame(
            [
                'pg_pt_orders_p1'  => 'pg_pt_orders',
                'pg_pt_orders_p2'  => 'pg_pt_orders',
                'pg_pt_orders_p2a' => 'pg_pt_orders_p2',
            ],
            $this->adapter->listPartitions($this->schema)
        );
    }

    public function testListReferences(): void
    {
        $this->adapter->createTable('pg_ref_parent', $this->schema, [
            'columns' => [
                new Column('id', [
                    'type'    => Column::TYPE_INTEGER,
                    'notNull' => true,
                    'primary' => true,
                    'first'   => true,
                ]),
            ],
            'indexes' => [
                new Index('pg_ref_parent_pkey', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);

        $this->adapter->createTable('pg_ref_child', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'references' => [
                new Reference('fk_pg_ref', [
                    'referencedSchema'  => $this->schema,
                    'referencedTable'   => 'pg_ref_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                    'onUpdate'          => 'NO ACTION',
                    'onDelete'          => 'NO ACTION',
                ]),
            ],
        ]);

        $this->adapter->addForeignKey('pg_ref_child', $this->schema, new Reference('fk_pg_ref_other', [
            'referencedSchema'  => $this->schema,
            'referencedTable'   => 'pg_ref_parent',
            'columns'           => ['id'],
            'referencedColumns' => ['id'],
        ]));

        $refs = $this->adapter->listReferences($this->schema, 'pg_ref_child');

        $this->assertSame(['fk_pg_ref', 'fk_pg_ref_other'], array_keys($refs));
    }

    /**
     * The column names are correct when the table and the referenced table have a dropped column
     *
     * @see https://github.com/phalcon/migrations/issues/435
     */
    public function testListReferencesAfterADroppedColumn(): void
    {
        $this->adapter->createTable('pg_drop_parent', $this->schema, [
            'columns' => [
                new Column('old', ['type' => Column::TYPE_INTEGER]),
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            ],
            'indexes' => [
                new Index('pg_drop_parent_pkey', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);
        $this->adapter->createTable('pg_drop_child', $this->schema, [
            'columns' => [
                new Column('old', ['type' => Column::TYPE_INTEGER]),
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER]),
            ],
        ]);
        $this->adapter->dropColumn('pg_drop_parent', $this->schema, 'old');
        $this->adapter->dropColumn('pg_drop_child', $this->schema, 'old');
        $this->adapter->addForeignKey('pg_drop_child', $this->schema, new Reference('fk_pg_drop', [
            'referencedSchema'  => $this->schema,
            'referencedTable'   => 'pg_drop_parent',
            'columns'           => ['parent_id'],
            'referencedColumns' => ['id'],
        ]));

        $refs = $this->adapter->listReferences($this->schema, 'pg_drop_child');

        $this->assertSame(['parent_id'], $refs['fk_pg_drop']->getColumns());
        $this->assertSame(['id'], $refs['fk_pg_drop']->getReferencedColumns());
    }

    /**
     * Each part of two foreign keys; one has two columns in another order than the table
     */
    public function testListReferencesGivesEachPartOfTwoForeignKeys(): void
    {
        $parent = 'pg_refs_parent';
        $this->adapter->execute(
            "CREATE TABLE \"{$parent}\" (\"id\" INTEGER NOT NULL PRIMARY KEY, \"a\" INTEGER NOT NULL,"
            . ' "b" INTEGER NOT NULL, UNIQUE ("b", "a"))'
        );
        $this->adapter->execute(
            'CREATE TABLE "pg_refs_child" ("id" INTEGER NOT NULL, "pa" INTEGER NOT NULL, "pb" INTEGER NOT NULL,'
            . ' "pid" INTEGER NOT NULL,'
            . " CONSTRAINT \"fk_pg_refs_pair\" FOREIGN KEY (\"pb\", \"pa\") REFERENCES \"{$parent}\" (\"b\", \"a\")"
            . ' ON DELETE CASCADE ON UPDATE RESTRICT,'
            . " CONSTRAINT \"fk_pg_refs_one\" FOREIGN KEY (\"pid\") REFERENCES \"{$parent}\" (\"id\"))"
        );

        $references = $this->adapter->listReferences($this->schema, 'pg_refs_child');

        $this->assertSame(
            [
                'fk_pg_refs_one'  => [$this->schema, $parent, ['pid'], ['id'], 'NO ACTION', 'NO ACTION'],
                'fk_pg_refs_pair' => [$this->schema, $parent, ['pb', 'pa'], ['b', 'a'], 'RESTRICT', 'CASCADE'],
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

    /**
     * The rules of a foreign key have the same texts as the rules of the migration files
     *
     * @see https://github.com/phalcon/migrations/issues/435
     */
    public function testListReferencesKeepsTheRuleTexts(): void
    {
        $this->adapter->createTable('pg_rule_parent', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            ],
            'indexes' => [
                new Index('pg_rule_parent_pkey', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);
        $this->adapter->createTable('pg_rule_child', $this->schema, [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('parent_a', ['type' => Column::TYPE_INTEGER]),
                new Column('parent_b', ['type' => Column::TYPE_INTEGER]),
                new Column('parent_c', ['type' => Column::TYPE_INTEGER]),
                new Column('parent_d', ['type' => Column::TYPE_INTEGER]),
                new Column('parent_e', ['type' => Column::TYPE_INTEGER]),
            ],
            'references' => [
                new Reference('fk_pg_rule_a', [
                    'referencedSchema'  => $this->schema,
                    'referencedTable'   => 'pg_rule_parent',
                    'columns'           => ['parent_a'],
                    'referencedColumns' => ['id'],
                    'onUpdate'          => 'RESTRICT',
                    'onDelete'          => 'SET DEFAULT',
                ]),
                new Reference('fk_pg_rule_b', [
                    'referencedSchema'  => $this->schema,
                    'referencedTable'   => 'pg_rule_parent',
                    'columns'           => ['parent_b'],
                    'referencedColumns' => ['id'],
                    'onUpdate'          => 'CASCADE',
                    'onDelete'          => 'SET NULL',
                ]),
                new Reference('fk_pg_rule_c', [
                    'referencedSchema'  => $this->schema,
                    'referencedTable'   => 'pg_rule_parent',
                    'columns'           => ['parent_c'],
                    'referencedColumns' => ['id'],
                ]),
                new Reference('fk_pg_rule_d', [
                    'referencedSchema'  => $this->schema,
                    'referencedTable'   => 'pg_rule_parent',
                    'columns'           => ['parent_d'],
                    'referencedColumns' => ['id'],
                    'onUpdate'          => 'SET NULL',
                    'onDelete'          => 'RESTRICT',
                ]),
                new Reference('fk_pg_rule_e', [
                    'referencedSchema'  => $this->schema,
                    'referencedTable'   => 'pg_rule_parent',
                    'columns'           => ['parent_e'],
                    'referencedColumns' => ['id'],
                    'onUpdate'          => 'SET DEFAULT',
                    'onDelete'          => 'CASCADE',
                ]),
            ],
        ]);

        $refs = $this->adapter->listReferences($this->schema, 'pg_rule_child');

        $this->assertSame(
            ['RESTRICT', 'SET DEFAULT'],
            [$refs['fk_pg_rule_a']->getOnUpdate(), $refs['fk_pg_rule_a']->getOnDelete()]
        );
        $this->assertSame(
            ['CASCADE', 'SET NULL'],
            [$refs['fk_pg_rule_b']->getOnUpdate(), $refs['fk_pg_rule_b']->getOnDelete()]
        );
        $this->assertSame(
            ['NO ACTION', 'NO ACTION'],
            [$refs['fk_pg_rule_c']->getOnUpdate(), $refs['fk_pg_rule_c']->getOnDelete()]
        );
        $this->assertSame(
            ['SET NULL', 'RESTRICT'],
            [$refs['fk_pg_rule_d']->getOnUpdate(), $refs['fk_pg_rule_d']->getOnDelete()]
        );
        $this->assertSame(
            ['SET DEFAULT', 'CASCADE'],
            [$refs['fk_pg_rule_e']->getOnUpdate(), $refs['fk_pg_rule_e']->getOnDelete()]
        );
    }

    /**
     * A unique index is not a constraint: the foreign keys to it are in the list, with the column
     * pairs in the order of the foreign key
     *
     * @see https://github.com/phalcon/migrations/issues/435
     */
    public function testListReferencesListsAForeignKeyToAUniqueIndex(): void
    {
        $this->adapter->createTable('pg_uref_parent', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                new Column('code', ['type' => Column::TYPE_INTEGER]),
                new Column('a', ['type' => Column::TYPE_INTEGER]),
                new Column('b', ['type' => Column::TYPE_INTEGER]),
            ],
            'indexes' => [
                new Index('pg_uref_parent_pkey', ['id'], Index::TYPE_PRIMARY),
                new Index('pg_uref_parent_code', ['code'], Index::TYPE_UNIQUE),
                new Index('pg_uref_parent_ab', ['a', 'b'], Index::TYPE_UNIQUE),
            ],
        ]);
        $this->adapter->createTable('pg_uref_child', $this->schema, [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('user_code', ['type' => Column::TYPE_INTEGER]),
                new Column('ua', ['type' => Column::TYPE_INTEGER]),
                new Column('ub', ['type' => Column::TYPE_INTEGER]),
            ],
            'references' => [
                new Reference('fk_pg_uref_code', [
                    'referencedSchema'  => $this->schema,
                    'referencedTable'   => 'pg_uref_parent',
                    'columns'           => ['user_code'],
                    'referencedColumns' => ['code'],
                ]),
                new Reference('fk_pg_uref_pair', [
                    'referencedSchema'  => $this->schema,
                    'referencedTable'   => 'pg_uref_parent',
                    'columns'           => ['ub', 'ua'],
                    'referencedColumns' => ['b', 'a'],
                ]),
            ],
        ]);

        $refs = $this->adapter->listReferences($this->schema, 'pg_uref_child');

        $this->assertSame(['fk_pg_uref_code', 'fk_pg_uref_pair'], array_keys($refs));
        $this->assertSame(['user_code'], $refs['fk_pg_uref_code']->getColumns());
        $this->assertSame(['code'], $refs['fk_pg_uref_code']->getReferencedColumns());
        $this->assertSame(['ub', 'ua'], $refs['fk_pg_uref_pair']->getColumns());
        $this->assertSame(['b', 'a'], $refs['fk_pg_uref_pair']->getReferencedColumns());
        $this->assertSame('pg_uref_parent', $refs['fk_pg_uref_pair']->getReferencedTable());
        $this->assertSame($this->schema, $refs['fk_pg_uref_pair']->getReferencedSchema());
    }

    /**
     * A partition gets a copy of each foreign key of its partitioned table. PostgreSQL owns the
     * copy: the list has only the foreign keys of the partition itself
     *
     * @see https://github.com/phalcon/migrations/issues/437
     */
    public function testListReferencesListsNoForeignKeyOfAPartition(): void
    {
        $schema = '"' . $this->schema . '"';
        $this->connection->execute("CREATE TABLE {$schema}.pg_part_ref (id INT PRIMARY KEY)");
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_part_orders (id INT, ref_id INT, other_id INT,"
            . " CONSTRAINT fk_pg_part_orders FOREIGN KEY (ref_id) REFERENCES {$schema}.pg_part_ref (id))"
            . ' PARTITION BY RANGE (id)'
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_part_orders_p1 PARTITION OF {$schema}.pg_part_orders"
            . ' FOR VALUES FROM (0) TO (100)'
        );
        $this->connection->execute(
            "ALTER TABLE {$schema}.pg_part_orders_p1 ADD CONSTRAINT fk_pg_part_orders_p1_other"
            . " FOREIGN KEY (other_id) REFERENCES {$schema}.pg_part_ref (id)"
        );

        $this->assertSame(
            ['fk_pg_part_orders'],
            array_keys($this->adapter->listReferences($this->schema, 'pg_part_orders'))
        );
        $this->assertSame(
            ['fk_pg_part_orders_p1_other'],
            array_keys($this->adapter->listReferences($this->schema, 'pg_part_orders_p1'))
        );
    }

    /**
     * A new partition and a sub-partition after the foreign key get internal foreign keys also.
     * The list does not change
     *
     * @see https://github.com/phalcon/migrations/issues/437
     */
    public function testListReferencesListsOneForeignKeyAfterANewPartition(): void
    {
        $schema = '"' . $this->schema . '"';
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_late_parent (id INT, PRIMARY KEY (id)) PARTITION BY RANGE (id)"
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_late_parent_p1 PARTITION OF {$schema}.pg_late_parent"
            . ' FOR VALUES FROM (0) TO (100)'
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_late_child (id INT PRIMARY KEY, parent_id INT,"
            . " CONSTRAINT fk_pg_late_child FOREIGN KEY (parent_id) REFERENCES {$schema}.pg_late_parent (id))"
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_late_parent_p2 PARTITION OF {$schema}.pg_late_parent"
            . ' FOR VALUES FROM (100) TO (200) PARTITION BY RANGE (id)'
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_late_parent_p2a PARTITION OF {$schema}.pg_late_parent_p2"
            . ' FOR VALUES FROM (100) TO (150)'
        );

        $this->assertSame(
            ['fk_pg_late_child'],
            array_keys($this->adapter->listReferences($this->schema, 'pg_late_child'))
        );
    }

    /**
     * A foreign key to a partitioned table gets one internal foreign key for each partition.
     * PostgreSQL owns them: the list has only the foreign key of the user
     *
     * @see https://github.com/phalcon/migrations/issues/437
     */
    public function testListReferencesListsOneForeignKeyToAPartitionedTable(): void
    {
        $schema = '"' . $this->schema . '"';
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_part_parent (id INT, PRIMARY KEY (id)) PARTITION BY RANGE (id)"
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_part_parent_p1 PARTITION OF {$schema}.pg_part_parent"
            . ' FOR VALUES FROM (0) TO (100)'
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_part_parent_p2 PARTITION OF {$schema}.pg_part_parent"
            . ' FOR VALUES FROM (100) TO (200)'
        );
        $this->adapter->createTable('pg_part_child', $this->schema, [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER]),
            ],
            'references' => [
                new Reference('fk_pg_part_child', [
                    'referencedSchema'  => $this->schema,
                    'referencedTable'   => 'pg_part_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                    'onDelete'          => 'CASCADE',
                ]),
            ],
        ]);

        $refs = $this->adapter->listReferences($this->schema, 'pg_part_child');

        $this->assertSame(['fk_pg_part_child'], array_keys($refs));
        $this->assertSame('pg_part_parent', $refs['fk_pg_part_child']->getReferencedTable());
        $this->assertSame(['parent_id'], $refs['fk_pg_part_child']->getColumns());
        $this->assertSame(['id'], $refs['fk_pg_part_child']->getReferencedColumns());
        $this->assertSame('CASCADE', $refs['fk_pg_part_child']->getOnDelete());
    }

    /**
     * After DETACH PARTITION, the copy of the foreign key belongs to the table: the user can drop
     * it, and the list has it
     *
     * @see https://github.com/phalcon/migrations/issues/437
     */
    public function testListReferencesListsTheForeignKeyOfADetachedPartition(): void
    {
        $schema = '"' . $this->schema . '"';
        $this->connection->execute("CREATE TABLE {$schema}.pg_det_ref (id INT PRIMARY KEY)");
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_det_orders (id INT, ref_id INT,"
            . " CONSTRAINT fk_pg_det_orders FOREIGN KEY (ref_id) REFERENCES {$schema}.pg_det_ref (id))"
            . ' PARTITION BY RANGE (id)'
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_det_orders_p1 PARTITION OF {$schema}.pg_det_orders"
            . ' FOR VALUES FROM (0) TO (100)'
        );

        $this->assertSame([], $this->adapter->listReferences($this->schema, 'pg_det_orders_p1'));

        $this->connection->execute(
            "ALTER TABLE {$schema}.pg_det_orders DETACH PARTITION {$schema}.pg_det_orders_p1"
        );

        $this->assertSame(
            ['fk_pg_det_orders'],
            array_keys($this->adapter->listReferences($this->schema, 'pg_det_orders_p1'))
        );
    }

    /**
     * A partitioned table with a foreign key to another partitioned table: the partitioned table
     * has its foreign key, and its partitions and sub-partitions have only internal foreign keys
     *
     * @see https://github.com/phalcon/migrations/issues/437
     */
    public function testListReferencesOfTwoPartitionedTables(): void
    {
        $schema = '"' . $this->schema . '"';
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_two_parent (id INT, PRIMARY KEY (id)) PARTITION BY RANGE (id)"
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_two_parent_p1 PARTITION OF {$schema}.pg_two_parent"
            . ' FOR VALUES FROM (0) TO (100)'
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_two_child (id INT, parent_id INT,"
            . " CONSTRAINT fk_pg_two_child FOREIGN KEY (parent_id) REFERENCES {$schema}.pg_two_parent (id))"
            . ' PARTITION BY RANGE (id)'
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_two_child_p1 PARTITION OF {$schema}.pg_two_child"
            . ' FOR VALUES FROM (0) TO (100) PARTITION BY RANGE (id)'
        );
        $this->connection->execute(
            "CREATE TABLE {$schema}.pg_two_child_p1a PARTITION OF {$schema}.pg_two_child_p1"
            . ' FOR VALUES FROM (0) TO (50)'
        );

        $this->assertSame(
            ['fk_pg_two_child'],
            array_keys($this->adapter->listReferences($this->schema, 'pg_two_child'))
        );
        $this->assertSame([], $this->adapter->listReferences($this->schema, 'pg_two_child_p1'));
        $this->assertSame([], $this->adapter->listReferences($this->schema, 'pg_two_child_p1a'));
    }

    public function testListTables(): void
    {
        $this->adapter->createTable('pg_list_test', $this->schema, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
        ]);

        $tables = $this->adapter->listTables($this->schema);

        $this->assertContains('pg_list_test', $tables);
    }

    public function testModifyColumn(): void
    {
        $this->adapter->createTable('pg_modify_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
            ],
        ]);

        $old = new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]);
        $new = new Column('id', ['type' => Column::TYPE_BIGINTEGER, 'notNull' => true, 'first' => true]);

        $this->adapter->modifyColumn('pg_modify_test', $this->schema, $new, $old);

        $columns = $this->adapter->listColumns($this->schema, 'pg_modify_test');
        $this->assertArrayHasKey('id', $columns);
        $this->assertSame(Column::TYPE_BIGINTEGER, $columns['id']->getType());
    }

    public function testModifyColumnNotNullChange(): void
    {
        $this->adapter->createTable('pg_modnn_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => false]),
            ],
        ]);

        $old = new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => false]);
        $new = new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]);

        $this->adapter->modifyColumn('pg_modnn_test', $this->schema, $new, $old);

        $cols = $this->adapter->listColumns($this->schema, 'pg_modnn_test');
        $this->assertArrayHasKey('name', $cols);
        $this->assertTrue($cols['name']->isNotNull());
    }

    public function testModifyColumnNullDefault(): void
    {
        $this->adapter->createTable('pg_modnull_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'default' => 'old']),
            ],
        ]);

        $old = new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'default' => 'old']);
        $new = new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'default' => null]);

        $this->adapter->modifyColumn('pg_modnull_test', $this->schema, $new, $old);

        $cols = $this->adapter->listColumns($this->schema, 'pg_modnull_test');
        $this->assertFalse($cols['name']->hasDefault());
    }

    /**
     * The file is the truth: no default in the file removes the default
     *
     * @see https://github.com/phalcon/migrations/issues/320
     */
    public function testModifyColumnRemovesDefaultThatTheFileHasNot(): void
    {
        $this->adapter->createTable('pg_moddrop_test', $this->schema, [
            'columns' => [
                new Column('status', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'default' => 1]),
            ],
        ]);

        $this->adapter->modifyColumn(
            'pg_moddrop_test',
            $this->schema,
            new Column('status', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column('status', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'default' => 1])
        );

        $this->assertFalse($this->adapter->listColumns($this->schema, 'pg_moddrop_test')['status']->hasDefault());
    }

    public function testModifyColumnRename(): void
    {
        $this->adapter->createTable('pg_rename_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('old_name', ['type' => Column::TYPE_VARCHAR, 'size' => 100]),
            ],
        ]);

        $old = new Column('old_name', ['type' => Column::TYPE_VARCHAR, 'size' => 100]);
        $new = new Column('new_name', ['type' => Column::TYPE_VARCHAR, 'size' => 100]);

        $this->adapter->modifyColumn('pg_rename_test', $this->schema, $new, $old);

        $cols = $this->adapter->listColumns($this->schema, 'pg_rename_test');
        $this->assertArrayHasKey('new_name', $cols);
        $this->assertArrayNotHasKey('old_name', $cols);
    }

    /**
     * A new base type gets USING with a cast that has no size, and the live default goes in the
     * same statement. A change of only the size and a generated column get no USING (#622)
     *
     * @see https://github.com/phalcon/migrations/issues/622
     */
    public function testModifyColumnSqlOfANewBaseType(): void
    {
        $this->adapter->createTable('pg_modbase_test', $this->schema, [
            'columns' => [
                new Column('c', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'default' => '5']),
                new Column('x', ['type' => Column::TYPE_INTEGER]),
                new Column('b', ['type' => Column::TYPE_VARCHAR, 'size' => 10]),
                new Column('f', ['type' => Column::TYPE_INTEGER]),
                new Column('k', ['type' => Column::TYPE_INTEGER]),
                new Column('n', ['type' => Column::TYPE_VARCHAR, 'size' => 20]),
                new Column('r', ['type' => Column::TYPE_VARCHAR, 'size' => 10]),
                new Column('g', ['type' => Column::TYPE_INTEGER, 'generated' => '1', 'stored' => true]),
            ],
        ]);

        $logged = $this->logged(function (): void {
            $this->adapter->modifyColumn(
                'pg_modbase_test',
                $this->schema,
                new Column('c', ['type' => Column::TYPE_INTEGER]),
                new Column('c', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'default' => '5'])
            );
            $this->adapter->modifyColumn(
                'pg_modbase_test',
                $this->schema,
                new Column('x', ['type' => Column::TYPE_CHAR, 'size' => 5]),
                new Column('x', ['type' => Column::TYPE_INTEGER])
            );
            $this->adapter->modifyColumn(
                'pg_modbase_test',
                $this->schema,
                new Column('b', ['type' => Column::TYPE_BIT, 'size' => 4]),
                new Column('b', ['type' => Column::TYPE_VARCHAR, 'size' => 10])
            );
            // FLOAT with the size 24 is REAL: FLOAT alone is DOUBLE PRECISION
            $this->adapter->modifyColumn(
                'pg_modbase_test',
                $this->schema,
                new Column('f', ['type' => Column::TYPE_FLOAT, 'size' => 24]),
                new Column('f', ['type' => Column::TYPE_INTEGER])
            );
            $this->adapter->modifyColumn(
                'pg_modbase_test',
                $this->schema,
                new Column('k', ['type' => Column::TYPE_BIGINTEGER]),
                new Column('k', ['type' => Column::TYPE_INTEGER])
            );
            $this->adapter->modifyColumn(
                'pg_modbase_test',
                $this->schema,
                new Column('n', ['type' => Column::TYPE_VARCHAR, 'size' => 10]),
                new Column('n', ['type' => Column::TYPE_VARCHAR, 'size' => 20])
            );
            // The type changes before the rename: USING has the old name
            $this->adapter->modifyColumn(
                'pg_modbase_test',
                $this->schema,
                new Column('r2', ['type' => Column::TYPE_INTEGER]),
                new Column('r', ['type' => Column::TYPE_VARCHAR, 'size' => 10])
            );
        });
        $generated = $this->logged(function (): void {
            $this->adapter->modifyColumn(
                'pg_modbase_test',
                $this->schema,
                new Column('g', ['type' => Column::TYPE_BIGINTEGER, 'generated' => '1', 'stored' => true]),
                new Column('g', ['type' => Column::TYPE_INTEGER, 'generated' => '1', 'stored' => true])
            );
        });

        $t = "ALTER TABLE \"{$this->schema}\".\"pg_modbase_test\"";
        $this->assertSame(
            [
                "{$t} ALTER COLUMN \"c\" DROP DEFAULT, ALTER COLUMN \"c\" TYPE INTEGER USING \"c\"::INTEGER",
                "{$t} ALTER COLUMN \"c\" DROP DEFAULT",
                "{$t} ALTER COLUMN \"x\" TYPE CHARACTER(5) USING \"x\"::BPCHAR",
                "{$t} ALTER COLUMN \"b\" TYPE BIT(4) USING \"b\"::BIT VARYING",
                "{$t} ALTER COLUMN \"f\" TYPE REAL USING \"f\"::REAL",
                "{$t} ALTER COLUMN \"k\" TYPE BIGINT USING \"k\"::BIGINT",
                "{$t} ALTER COLUMN \"n\" TYPE CHARACTER VARYING(10)",
                "{$t} ALTER COLUMN \"r\" TYPE INTEGER USING \"r\"::INTEGER",
                "{$t} RENAME COLUMN \"r\" TO \"r2\"",
            ],
            $logged
        );
        // PostgreSQL refuses USING on a generated column
        $this->assertSame("{$t} ALTER COLUMN \"g\" TYPE BIGINT", $generated[0]);
    }

    public function testModifyColumnSqlOfSizeAndScale(): void
    {
        $this->adapter->createTable('pg_modsize_test', $this->schema, [
            'columns' => [
                new Column('price', ['type' => Column::TYPE_DECIMAL, 'size' => 10, 'scale' => 2, 'notNull' => true]),
                new Column('code', ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'notNull' => true]),
            ],
        ]);

        $logged = $this->logged(function (): void {
            $this->adapter->modifyColumn(
                'pg_modsize_test',
                $this->schema,
                new Column('price', ['type' => Column::TYPE_DECIMAL, 'size' => 12, 'scale' => 4, 'notNull' => true]),
                new Column('price', ['type' => Column::TYPE_DECIMAL, 'size' => 10, 'scale' => 2, 'notNull' => true])
            );
            $this->adapter->modifyColumn(
                'pg_modsize_test',
                $this->schema,
                new Column('code', ['type' => Column::TYPE_VARCHAR, 'size' => 40, 'notNull' => true]),
                new Column('code', ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'notNull' => true])
            );
        });

        $this->assertSame(
            [
                "ALTER TABLE \"{$this->schema}\".\"pg_modsize_test\" ALTER COLUMN \"price\" TYPE NUMERIC(12,4)",
                "ALTER TABLE \"{$this->schema}\".\"pg_modsize_test\" ALTER COLUMN \"code\" TYPE CHARACTER VARYING(40)",
            ],
            $logged
        );
    }

    /**
     * An expression, a current timestamp with a precision, a text with a quote, null, and no
     * default in the file
     */
    public function testModifyColumnSqlOfTheDefaults(): void
    {
        $this->adapter->createTable('pg_moddef_test', $this->schema, [
            'columns' => [
                new Column('n', ['type' => Column::TYPE_INTEGER, 'notNull' => false, 'default' => 1]),
                new Column('t', ['type' => Column::TYPE_TIMESTAMP, 'notNull' => false]),
                new Column('s', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => false, 'default' => 'old']),
            ],
        ]);
        $integer   = ['type' => Column::TYPE_INTEGER, 'notNull' => false];
        $timestamp = ['type' => Column::TYPE_TIMESTAMP, 'notNull' => false];
        $varchar   = ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => false];

        $logged = $this->logged(function () use ($integer, $timestamp, $varchar): void {
            $this->adapter->modifyColumn(
                'pg_moddef_test',
                $this->schema,
                new Column('n', [...$integer, 'default' => '(1 + 1)', 'defaultExpression' => true]),
                new Column('n', [...$integer, 'default' => 1])
            );
            $this->adapter->modifyColumn(
                'pg_moddef_test',
                $this->schema,
                new Column('t', [...$timestamp, 'default' => 'current_timestamp(3)']),
                new Column('t', $timestamp)
            );
            $this->adapter->modifyColumn(
                'pg_moddef_test',
                $this->schema,
                new Column('s', [...$varchar, 'default' => "it's"]),
                new Column('s', [...$varchar, 'default' => 'old'])
            );
            $this->adapter->modifyColumn(
                'pg_moddef_test',
                $this->schema,
                new Column('s', [...$varchar, 'default' => null]),
                new Column('s', [...$varchar, 'default' => "it's"])
            );
            $this->adapter->modifyColumn(
                'pg_moddef_test',
                $this->schema,
                new Column('n', $integer),
                new Column('n', [...$integer, 'default' => '(1 + 1)', 'defaultExpression' => true])
            );
        });

        $t = "ALTER TABLE \"{$this->schema}\".\"pg_moddef_test\" ALTER COLUMN";
        $this->assertSame(
            [
                "{$t} \"n\" SET DEFAULT (1 + 1)",
                "{$t} \"t\" SET DEFAULT CURRENT_TIMESTAMP(3)",
                "{$t} \"s\" SET DEFAULT 'it''s'",
                "{$t} \"s\" DROP DEFAULT",
                "{$t} \"n\" DROP DEFAULT",
            ],
            $logged
        );
    }

    public function testModifyColumnSqlOfTypeWithNoSize(): void
    {
        $this->adapter->createTable('pg_modsql_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('note', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true]),
            ],
        ]);

        $logged = $this->logged(function (): void {
            // A type with no DDL name
            $this->adapter->modifyColumn(
                'pg_modsql_test',
                $this->schema,
                new Column('id', ['type' => 'int8', 'notNull' => true]),
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])
            );
            // TEXT has no size, also when the file gives one
            $this->adapter->modifyColumn(
                'pg_modsql_test',
                $this->schema,
                new Column('note', ['type' => Column::TYPE_TEXT, 'size' => 10, 'notNull' => true]),
                new Column('note', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true])
            );
        });

        $t = "ALTER TABLE \"{$this->schema}\".\"pg_modsql_test\" ALTER COLUMN";
        $this->assertSame(
            [
                // A type name of the file that is not a type of the package gets no USING (#622)
                "{$t} \"id\" TYPE INT8",
                "{$t} \"note\" TYPE TEXT USING \"note\"::TEXT",
            ],
            $logged
        );
    }

    public function testModifyColumnWithDefaultChange(): void
    {
        $this->adapter->createTable('pg_moddef_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100]),
            ],
        ]);

        $old = new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100]);
        $new = new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'default' => 'test']);

        $this->adapter->modifyColumn('pg_moddef_test', $this->schema, $new, $old);

        $cols = $this->adapter->listColumns($this->schema, 'pg_moddef_test');
        $this->assertSame('test', $cols['name']->getDefault());
    }

    public function testModifyColumnWithFunctionDefault(): void
    {
        $this->adapter->createTable('pg_modfn_test', $this->schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('created_at', ['type' => Column::TYPE_TIMESTAMP]),
            ],
        ]);

        $old = new Column('created_at', ['type' => Column::TYPE_TIMESTAMP]);
        $new = new Column('created_at', ['type' => Column::TYPE_TIMESTAMP, 'default' => 'current_timestamp()']);

        $this->adapter->modifyColumn('pg_modfn_test', $this->schema, $new, $old);

        $this->adapter->execute('INSERT INTO pg_modfn_test (id) VALUES (1)');
        $row = $this->adapter->fetchOne('SELECT created_at FROM pg_modfn_test');

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/',
            (string) $row['created_at']
        );
    }

    public function testModifyColumnWithScale(): void
    {
        $old = new Column('price', [
            'type'    => Column::TYPE_DECIMAL,
            'size'    => 10,
            'scale'   => 2,
            'notNull' => true,
            'first'   => true,
        ]);
        $this->adapter->createTable('pg_modscale_test', $this->schema, ['columns' => [$old]]);
        $this->adapter->execute('INSERT INTO pg_modscale_test (price) VALUES (1.5)');

        $new = new Column('price', [
            'type'    => Column::TYPE_DECIMAL,
            'size'    => 12,
            'scale'   => 4,
            'notNull' => true,
            'first'   => true,
        ]);
        $this->adapter->modifyColumn('pg_modscale_test', $this->schema, $new, $old);

        $column = $this->adapter->listColumns($this->schema, 'pg_modscale_test')['price'];
        $this->assertSame(12, $column->getSize());
        $this->assertSame(4, $column->getScale());
        $this->assertSame('1.5000', (string) $this->adapter->fetchOne('SELECT price FROM pg_modscale_test')['price']);
    }

    public function testTableExists(): void
    {
        $this->adapter->createTable('pg_exists_test', $this->schema, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
        ]);

        $this->assertTrue($this->adapter->tableExists('pg_exists_test', $this->schema));
        $this->assertFalse($this->adapter->tableExists('pg_missing', $this->schema));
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

    /**
     * The SQL that the connection runs in the call
     */
    private function logged(callable $call): array
    {
        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            $call();
        } finally {
            $this->connection->setLogger(null);
        }

        return $logged;
    }
}
