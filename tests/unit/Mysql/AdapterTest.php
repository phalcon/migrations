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

use ArrayObject;
use PDOException;
use Phalcon\Migrations\Db\Adapter\Mysql;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

use function array_column;
use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function preg_match;
use function str_contains;
use function str_starts_with;

final class AdapterTest extends AbstractMysqlTestCase
{
    private Mysql $adapter;
    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = Connection::fromConfig(static::getMigrationsConfig());
        $this->connection->connect();
        $this->adapter    = new Mysql($this->connection);
    }

    /**
     * A statement that changes the session before the read of the binary defaults (#626)
     *
     * @return array<string, array{string}>
     */
    public static function sessionProvider(): array
    {
        return [
            'latin1'                   => ['SET NAMES latin1'],
            'gbk'                      => ['SET NAMES gbk'],
            'ANSI_QUOTES'              => ["SET SESSION sql_mode = CONCAT(@@sql_mode, ',ANSI_QUOTES')"],
            'no sql_quote_show_create' => ['SET SESSION sql_quote_show_create = 0'],
        ];
    }

    public function testAddAndDropColumn(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $table  = 'adapter_col_ops_test';

        $this->adapter->createTable($table, $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true, 'first' => true]),
            ],
        ]);

        $this->adapter->addColumn($table, $schema, new Column('extra', ['type' => Column::TYPE_VARCHAR, 'size' => 50]));
        $cols = $this->adapter->listColumns($schema, $table);
        $this->assertArrayHasKey('extra', $cols);

        $this->adapter->dropColumn($table, $schema, 'extra');
        $cols = $this->adapter->listColumns($schema, $table);
        $this->assertArrayNotHasKey('extra', $cols);
    }

    public function testAddAndDropForeignKey(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->createTable('adapter_fk_parent', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true, 'first' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);

        $this->adapter->createTable('adapter_fk_child', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true, 'first' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true]),
            ],
        ]);

        $ref = new Reference('fk_test_add', [
            'referencedSchema'  => $schema,
            'referencedTable'   => 'adapter_fk_parent',
            'columns'           => ['parent_id'],
            'referencedColumns' => ['id'],
            'onUpdate'          => 'NO ACTION',
            'onDelete'          => 'NO ACTION',
        ]);

        $this->adapter->addForeignKey('adapter_fk_child', $schema, $ref);
        $refs = $this->adapter->listReferences($schema, 'adapter_fk_child');
        $this->assertArrayHasKey('fk_test_add', $refs);

        $this->adapter->dropForeignKey('adapter_fk_child', $schema, 'fk_test_add');
        $refs = $this->adapter->listReferences($schema, 'adapter_fk_child');
        $this->assertArrayNotHasKey('fk_test_add', $refs);
    }

    public function testAddColumnFirst(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $table  = 'adapter_first_col_test';

        $this->adapter->createTable($table, $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 50, 'notNull' => false]),
            ],
        ]);

        $this->adapter->addColumn($table, $schema, new Column('code', [
            'type'    => Column::TYPE_VARCHAR,
            'size'    => 10,
            'notNull' => false,
            'first'   => true,
        ]));

        $columns = $this->adapter->listColumns($schema, $table);
        $this->assertSame(['code', 'id', 'name'], array_keys($columns));
        $this->assertTrue($columns['code']->isFirst());
    }

    /**
     * MySQL adds a column at its place: FIRST (also when the column has an AFTER), else AFTER
     */
    public function testAddColumnSqlOfThePlace(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $table  = 'adapter_add_col_place';
        $this->adapter->createTable($table, $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 10]),
            ],
        ]);

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        $this->adapter->addColumn($table, $schema, new Column('a', [
            'type'    => Column::TYPE_VARCHAR,
            'size'    => 10,
            'notNull' => false,
            'first'   => true,
            'after'   => 'name',
        ]));
        $this->adapter->addColumn($table, $schema, new Column('b', [
            'type'    => Column::TYPE_VARCHAR,
            'size'    => 10,
            'notNull' => false,
            'after'   => 'id',
        ]));
        $this->adapter->addColumn($table, $schema, new Column('c', [
            'type'    => Column::TYPE_VARCHAR,
            'size'    => 10,
            'notNull' => false,
        ]));
        $this->connection->setLogger(null);

        $this->assertSame(
            [
                "ALTER TABLE `{$schema}`.`{$table}` ADD COLUMN `a` VARCHAR(10) NULL FIRST",
                "ALTER TABLE `{$schema}`.`{$table}` ADD COLUMN `b` VARCHAR(10) NULL AFTER `id`",
                "ALTER TABLE `{$schema}`.`{$table}` ADD COLUMN `c` VARCHAR(10) NULL",
            ],
            $logged
        );
    }

    public function testAddIndexSqlOfAPlainIndex(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->createTable('adapter_add_plain_index', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('name', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
        ]);

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        $this->adapter->addIndex('adapter_add_plain_index', $schema, new Index('ix_name', ['name']));
        $this->connection->setLogger(null);

        $this->assertSame(
            ["ALTER TABLE `{$schema}`.`adapter_add_plain_index` ADD INDEX `ix_name` (`name`)"],
            $logged
        );
    }

    /**
     * The case of the letters of the type of an index does not count
     */
    public function testAddIndexSqlOfAUniqueTypeInLowerCase(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->createTable('adapter_add_unique_lower', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('name', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
        ]);

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        $this->adapter->addIndex('adapter_add_unique_lower', $schema, new Index('ux_name', ['name'], 'unique'));
        $this->connection->setLogger(null);

        $this->assertSame(
            ["ALTER TABLE `{$schema}`.`adapter_add_unique_lower` ADD UNIQUE INDEX `ux_name` (`name`)"],
            $logged
        );
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testAddIndexWithAnExpressionPart(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->createTable('adapter_add_expr', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('email', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
            ],
        ]);

        $this->adapter->addIndex(
            'adapter_add_expr',
            $schema,
            new Index('adapter_add_expr_mixed', ['id', new IndexExpression('lower(`email`)')], Index::TYPE_UNIQUE)
        );

        $index = $this->adapter->listIndexes($schema, 'adapter_add_expr')['adapter_add_expr_mixed'];
        $this->assertEquals(['id', new IndexExpression('lower(`email`)')], $index->getColumns());
        $this->assertSame(Index::TYPE_UNIQUE, $index->getType());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/624
     */
    public function testAddIndexWithPrefixLength(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->execute('CREATE TABLE `adapter_add_prefix` (`id` INT NOT NULL, `v` VARCHAR(100) NOT NULL)');

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        $this->adapter->addIndex('adapter_add_prefix', $schema, new Index('kv', ['v'], '', ['v' => 4]));
        $this->connection->setLogger(null);

        $this->assertSame(["ALTER TABLE `{$schema}`.`adapter_add_prefix` ADD INDEX `kv` (`v`(4))"], $logged);
        $this->assertSame(
            ['v' => 4],
            $this->adapter->listIndexes($schema, 'adapter_add_prefix')['kv']->getPrefixLengths()
        );
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/624
     */
    public function testAddPrimaryKeyWithPrefixLength(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->execute('CREATE TABLE `adapter_add_pk_prefix` (`v` VARCHAR(100) NOT NULL)');

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        $this->adapter->addPrimaryKey(
            'adapter_add_pk_prefix',
            $schema,
            new Index('PRIMARY', ['v'], Index::TYPE_PRIMARY, ['v' => 8])
        );
        $this->connection->setLogger(null);

        $this->assertSame(["ALTER TABLE `{$schema}`.`adapter_add_pk_prefix` ADD PRIMARY KEY (`v`(8))"], $logged);
        $this->assertSame(
            ['v' => 8],
            $this->adapter->listIndexes($schema, 'adapter_add_pk_prefix')['PRIMARY']->getPrefixLengths()
        );
    }

    public function testBeginCommitRollback(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->createTable('adapter_tx_test', $schema, [
            'columns' => [new Column('v', ['type' => Column::TYPE_INTEGER])],
        ]);

        $this->adapter->begin();
        $this->adapter->execute('INSERT INTO `adapter_tx_test` VALUES (1)');
        $this->adapter->commit();

        $row = $this->adapter->fetchOne('SELECT v FROM `adapter_tx_test`');
        $this->assertSame('1', (string) $row['v']);

        $this->adapter->begin();
        $this->adapter->execute('INSERT INTO `adapter_tx_test` VALUES (2)');
        $this->adapter->rollback();

        $rows = $this->adapter->fetchAll('SELECT v FROM `adapter_tx_test`');
        $this->assertCount(1, $rows);
    }

    /**
     * The read keeps an ON UPDATE of a CURRENT_TIMESTAMP form only
     */
    public function testBuildColumnKeepsOnlyACurrentTimestampOnUpdate(): void
    {
        $method = new ReflectionMethod($this->adapter, 'buildColumn');
        $row    = ['name' => 'updated', 'type' => 'timestamp', 'extended' => 'timestamp'];

        /** @var Column $kept */
        $kept = $method->invoke($this->adapter, [...$row, 'on_update' => 'CURRENT_TIMESTAMP(3)'], true, null);
        /** @var Column $other */
        $other = $method->invoke($this->adapter, [...$row, 'on_update' => 'UNIX_TIMESTAMP()'], true, null);

        $this->assertSame('CURRENT_TIMESTAMP(3)', $kept->getOnUpdate());
        $this->assertNull($other->getOnUpdate());
    }

    /**
     * PHP 8.4 and later give a deprecation for str_getcsv() with no escape argument. The values are
     * the same: only failOnDeprecation="true" of resources/phpunit.xml.dist makes the run fail.
     */
    public function testBuildColumnParsesEnumOptionsWithoutDeprecation(): void
    {
        $method = new ReflectionMethod($this->adapter, 'buildColumn');

        /** @var Column $column */
        $column = $method->invoke(
            $this->adapter,
            [
                'name'     => 'status',
                'type'     => 'enum',
                'extended' => "enum('draft','published','archived')",
            ],
            true,
            null
        );

        $this->assertSame(['draft', 'published', 'archived'], $column->getOptions());
    }

    /**
     * MariaDB and MySQL before 8.0.19 give the display width in column_type
     * (int(11)). MySQL 8.0.19+ does not (int). information_schema gives the
     * numeric precision as the size, which is not the display width.
     *
     * @see https://github.com/phalcon/migrations/issues/139
     */
    public function testBuildColumnUsesDisplayWidthOfInteger(): void
    {
        $adapter = new class ($this->connection) extends Mysql {
            public function column(string $type, string $extended, ?int $size, ?int $scale): Column
            {
                return $this->buildColumn(
                    [
                        'name'          => 'col',
                        'type'          => $type,
                        'size'          => $size,
                        'numeric_scale' => $scale,
                        'extended'      => $extended,
                    ],
                    true,
                    null
                );
            }
        };

        $this->assertSame(11, $adapter->column('int', 'int(11)', 10, 0)->getSize());
        $this->assertSame(20, $adapter->column('bigint', 'bigint(20) unsigned', 20, 0)->getSize());
        $this->assertNull($adapter->column('int', 'int', 10, 0)->getSize());
        $this->assertNull($adapter->column('bigint', 'bigint unsigned', 20, 0)->getSize());

        $boolean = $adapter->column('tinyint', 'tinyint(1)', 3, 0);
        $this->assertSame(Column::TYPE_BOOLEAN, $boolean->getType());
        $this->assertNull($boolean->getSize());

        $decimal = $adapter->column('decimal', 'decimal(10,2)', 10, 2);
        $this->assertSame(10, $decimal->getSize());
        $this->assertSame(2, $decimal->getScale());

        $this->assertSame(20, $adapter->column('varchar', 'varchar(20)', 20, null)->getSize());
    }

    /**
     * Two columns and no action, no name, one action only, and a referenced schema that is
     * empty or another schema
     */
    public function testCreateTableSqlOfForeignKeyClauses(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $sql    = $this->adapter->getCreateTableSql('adapter_fk_sql', $schema, [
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
                "ALTER TABLE `{$schema}`.`adapter_fk_sql` ADD CONSTRAINT `fk_pair` FOREIGN KEY (`a`, `b`)"
                . ' REFERENCES `parent` (`x`, `y`)',
                "ALTER TABLE `{$schema}`.`adapter_fk_sql` ADD FOREIGN KEY (`c`) REFERENCES `parent` (`x`)"
                . ' ON DELETE SET NULL',
                "ALTER TABLE `{$schema}`.`adapter_fk_sql` ADD CONSTRAINT `fk_other` FOREIGN KEY (`a`)"
                . ' REFERENCES `other`.`parent` (`x`) ON UPDATE CASCADE',
            ],
            $sql['references']
        );
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/218
     */
    public function testCreateTableSqlOfKeysReferencesAndOptions(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->createTable('adapter_sql_parent', $schema, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true])],
        ]);

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        $this->adapter->createTable('adapter_sql_child', $schema, [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'autoIncrement' => true]),
                new Column('code', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'notNull' => false]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                // A type with no DDL name, and a lower case CURRENT_TIMESTAMP
                new Column('place', ['type' => 'point', 'notNull' => false]),
                new Column('changed', [
                    'type'     => Column::TYPE_TIMESTAMP,
                    'default'  => 'current_timestamp',
                    'onUpdate' => 'current_timestamp',
                ]),
            ],
            'indexes'    => [
                // The name PRIMARY makes the primary key, also with no type
                new Index('PRIMARY', ['id'], ''),
                new Index('code_unique', ['code'], Index::TYPE_UNIQUE),
                new Index('name_index', ['name'], ''),
            ],
            'references' => [
                new Reference('fk_sql_parent', [
                    'referencedSchema'  => $schema,
                    'referencedTable'   => 'adapter_sql_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                    'onDelete'          => 'CASCADE',
                    'onUpdate'          => 'RESTRICT',
                ]),
            ],
            // Keys in lower case; TABLE_TYPE is not a table option
            'options'    => [
                'engine'          => 'InnoDB',
                'table_collation' => 'utf8mb4_general_ci',
                'table_type'      => 'BASE TABLE',
            ],
        ]);
        $this->connection->setLogger(null);

        $this->assertSame(
            [
                "CREATE TABLE `{$schema}`.`adapter_sql_child` (\n"
                . "    `id` INT NOT NULL AUTO_INCREMENT,\n"
                . "    `code` VARCHAR(10) NOT NULL,\n"
                . "    `name` VARCHAR(20) NULL,\n"
                . "    `parent_id` INT NOT NULL,\n"
                . "    `place` POINT NULL,\n"
                . "    `changed` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n"
                . "    PRIMARY KEY (`id`),\n"
                . "    UNIQUE KEY `code_unique` (`code`),\n"
                . "    KEY `name_index` (`name`)\n"
                . ") ENGINE=InnoDB COLLATE=utf8mb4_general_ci",
                // The foreign keys come after the table (#344)
                "ALTER TABLE `{$schema}`.`adapter_sql_child` ADD CONSTRAINT `fk_sql_parent` FOREIGN KEY (`parent_id`)"
                . " REFERENCES `{$schema}`.`adapter_sql_parent` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT",
            ],
            $logged
        );
    }

    /**
     * The flags of the columns give the primary key only when the definition has no primary
     * index. A primary index gives it at its place among the keys.
     */
    public function testCreateTableSqlOfPrimaryKeyFromTheColumnFlags(): void
    {
        $schema  = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            new Column('name', ['type' => Column::TYPE_INTEGER]),
        ];
        $unique  = new Index('name_unique', ['name'], 'unique');

        $flags = $this->adapter->getCreateTableSql('adapter_flag_pk', $schema, [
            'columns' => $columns,
            'indexes' => [$unique],
        ]);
        $index = $this->adapter->getCreateTableSql('adapter_flag_pk', $schema, [
            'columns' => $columns,
            'indexes' => [$unique, new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY)],
        ]);

        $this->assertSame(
            "CREATE TABLE `{$schema}`.`adapter_flag_pk` (\n"
            . "    `id` INT NOT NULL,\n"
            . "    `name` INT NOT NULL,\n"
            . "    PRIMARY KEY (`id`),\n"
            . "    UNIQUE KEY `name_unique` (`name`)\n"
            . ')',
            $flags['tables'][0]
        );
        $this->assertSame(
            "CREATE TABLE `{$schema}`.`adapter_flag_pk` (\n"
            . "    `id` INT NOT NULL,\n"
            . "    `name` INT NOT NULL,\n"
            . "    UNIQUE KEY `name_unique` (`name`),\n"
            . "    PRIMARY KEY (`id`)\n"
            . ')',
            $index['tables'][0]
        );
    }

    /**
     * The size and the scale; the values of an ENUM or a SET with options and no size; a size in
     * text; no size for a type with no size
     */
    public function testCreateTableSqlOfSizeAndScale(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $sql    = $this->adapter->getCreateTableSql('adapter_size_sql', $schema, [
            'columns' => [
                new Column('price', ['type' => Column::TYPE_DECIMAL, 'size' => 10, 'scale' => 2, 'notNull' => true]),
                new Column('code', ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'notNull' => true]),
                new Column('kind', [
                    'type'    => Column::TYPE_ENUM,
                    'options' => ['a', 'b'],
                    'size'    => 5,
                    'notNull' => true,
                ]),
                new Column('state', ['type' => Column::TYPE_ENUM, 'size' => "'x','y'", 'notNull' => true]),
                new Column('tags', [
                    'type'    => Column::TYPE_SET,
                    'options' => ['x', 'y'],
                    'size'    => 5,
                    'notNull' => true,
                ]),
                new Column('body', ['type' => Column::TYPE_TEXT, 'size' => 10, 'notNull' => true]),
            ],
        ]);

        $this->assertSame(
            [
                "CREATE TABLE `{$schema}`.`adapter_size_sql` (\n"
                . "    `price` DECIMAL(10,2) NOT NULL,\n"
                . "    `code` VARCHAR(20) NOT NULL,\n"
                . "    `kind` ENUM('a', 'b') NOT NULL,\n"
                . "    `state` ENUM('x','y') NOT NULL,\n"
                . "    `tags` SET('x', 'y') NOT NULL,\n"
                . "    `body` TEXT NOT NULL\n"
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
        $schema  = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            new Column('name', ['type' => Column::TYPE_INTEGER]),
        ];

        $sql = $this->adapter->getCreateTableSql('adapter_traversable', $schema, ['columns' => $columns]);

        $this->assertSame($sql, $this->adapter->getCreateTableSql('adapter_traversable', $schema, [
            'columns' => new ArrayObject($columns),
        ]));
        $this->assertStringContainsString('PRIMARY KEY (`id`)', $sql['tables'][0]);
    }

    /**
     * A definition can give the indexes in a Traversable, as an ArrayObject: the SQL is the same as
     * with an array
     */
    public function testCreateTableSqlTakesTraversableIndexes(): void
    {
        $schema  = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $columns = [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true])];
        $indexes = [new Index('id_unique', ['id'], 'unique')];

        $sql = $this->adapter->getCreateTableSql('adapter_traversable', $schema, [
            'columns' => $columns,
            'indexes' => $indexes,
        ]);

        $this->assertSame($sql, $this->adapter->getCreateTableSql('adapter_traversable', $schema, [
            'columns' => $columns,
            'indexes' => new ArrayObject($indexes),
        ]));
        $this->assertStringContainsString('UNIQUE KEY `id_unique` (`id`)', $sql['tables'][0]);
    }

    /**
     * MySQL writes the index in the CREATE TABLE
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testCreateTableWithAnIndexOnAnExpression(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->createTable('adapter_create_expr', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('email', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('adapter_create_expr_lower', [new IndexExpression('lower(`email`)')]),
            ],
        ]);

        $this->assertEquals(
            [new IndexExpression('lower(`email`)')],
            $this->adapter->listIndexes($schema, 'adapter_create_expr')['adapter_create_expr_lower']->getColumns()
        );
    }

    public function testCreateTableWithBooleanSize(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->createTable('adapter_bool_test', $schema, [
            'columns' => [
                new Column('active', ['type' => Column::TYPE_BOOLEAN, 'size' => 3, 'notNull' => true]),
            ],
        ]);

        $column = $this->adapter->listColumns($schema, 'adapter_bool_test')['active'];
        $row    = $this->adapter->fetchOne(
            "SELECT column_type AS t FROM information_schema.columns
             WHERE table_schema = :schema AND table_name = 'adapter_bool_test' AND column_name = 'active'",
            ['schema' => $schema]
        );

        $this->assertSame(Column::TYPE_BOOLEAN, $column->getType());
        $this->assertSame('tinyint(1)', $row['t']);
    }

    public function testCreateTableWithCurrentTimestampDefault(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->createTable('adapter_ts_default_test', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true, 'first' => true]),
                new Column('created_at', [
                    'type'    => Column::TYPE_TIMESTAMP,
                    'notNull' => true,
                    'default' => 'current_timestamp()',
                ]),
            ],
        ]);

        $this->adapter->execute('INSERT INTO `adapter_ts_default_test` (id) VALUES (1)');
        $row = $this->adapter->fetchOne('SELECT created_at FROM `adapter_ts_default_test`');

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/',
            (string) $row['created_at']
        );
    }

    /**
     * CURRENT_TIMESTAMP with a precision is a function; a text with
     * CURRENT_TIMESTAMP in it stays a text
     *
     * @see https://github.com/phalcon/migrations/issues/339
     */
    public function testCreateTableWithCurrentTimestampDefaultForms(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $text   = static fn (string $name, string $default): Column => new Column($name, [
            'type'    => Column::TYPE_VARCHAR,
            'size'    => 40,
            'notNull' => true,
            'default' => $default,
        ]);

        $this->adapter->createTable('adapter_ts_forms_test', $schema, [
            'columns' => [
                new Column('changed', [
                    'type'    => Column::TYPE_TIMESTAMP,
                    'size'    => 3,
                    'notNull' => true,
                    'default' => 'CURRENT_TIMESTAMP(3)',
                ]),
                $text('suffix', 'Not CURRENT_TIMESTAMP'),
                $text('prefix', 'CURRENT_TIMESTAMP is a text'),
            ],
        ]);

        $columns = $this->adapter->listColumns($schema, 'adapter_ts_forms_test');
        $this->adapter->execute('INSERT INTO `adapter_ts_forms_test` () VALUES ()');
        $row = $this->adapter->fetchOne('SELECT `suffix`, `prefix` FROM `adapter_ts_forms_test`');

        $this->assertSame(3, $columns['changed']->getSize());
        $this->assertSame('CURRENT_TIMESTAMP(3)', $columns['changed']->getDefault());
        // The DDL writes the two texts as texts
        $this->assertSame('Not CURRENT_TIMESTAMP', $row['suffix']);
        $this->assertSame('CURRENT_TIMESTAMP is a text', $row['prefix']);
    }

    public function testCreateTableWithIndexesAndReferences(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->createTable('adapter_full_test', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true, 'first' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('idx_name', ['name'], ''),
            ],
            'options' => ['ENGINE' => 'InnoDB'],
        ]);

        $tables = $this->adapter->listTables($schema);
        $this->assertContains('adapter_full_test', $tables);
    }

    /**
     * The primary key, a unique key and a key, each with a prefix length
     *
     * @see https://github.com/phalcon/migrations/issues/624
     */
    public function testCreateTableWithPrefixLengths(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->createTable('adapter_create_prefix', $schema, [
            'columns' => [
                new Column('v', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]),
                new Column('u', ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'notNull' => false]),
                new Column('w', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => false]),
                new Column('t', ['type' => Column::TYPE_TEXT, 'notNull' => false]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['v'], Index::TYPE_PRIMARY, ['v' => 8]),
                new Index('ku', ['u', 'w'], Index::TYPE_UNIQUE, ['u' => 5]),
                new Index('kt', ['t'], '', ['t' => 10]),
            ],
        ]);

        $indexes = $this->adapter->listIndexes($schema, 'adapter_create_prefix');
        $this->assertSame(['v' => 8], $indexes['PRIMARY']->getPrefixLengths());
        $this->assertSame(['u' => 5], $indexes['ku']->getPrefixLengths());
        $this->assertSame(['t' => 10], $indexes['kt']->getPrefixLengths());
    }

    public function testCreateTableWithUnnamedReference(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->createTable('adapter_unnamed_parent', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);
        $this->adapter->createTable('adapter_unnamed_child', $schema, [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'references' => [
                new Reference('', [
                    'referencedSchema'  => $schema,
                    'referencedTable'   => 'adapter_unnamed_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                ]),
            ],
        ]);

        // InnoDB gives the name <table>_ibfk_<n> to the foreign key
        $references = $this->adapter->listReferences($schema, 'adapter_unnamed_child');
        $this->assertSame(['adapter_unnamed_child_ibfk_1'], array_keys($references));
        $this->assertSame('adapter_unnamed_parent', $references['adapter_unnamed_child_ibfk_1']->getReferencedTable());
        $this->assertSame(['parent_id'], $references['adapter_unnamed_child_ibfk_1']->getColumns());
    }

    /**
     * The case of the letters of the type of an index does not count, as in addIndex()
     *
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testCreateTableWritesUniqueKeyForTypeInLowerCase(): void
    {
        $sql = $this->adapter->getCreateTableSql('adapter_unique_lower', $_ENV['MYSQL_TEST_DB_DATABASE'], [
            'columns' => [new Column('a', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
            'indexes' => [new Index('ux', ['a'], 'unique')],
        ]);

        $this->assertStringContainsString('UNIQUE KEY `ux` (`a`)', $sql['tables'][0]);
    }

    public function testDropForeignKeySql(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->createTable('adapter_drop_fk_parent', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);
        $this->adapter->createTable('adapter_drop_fk_child', $schema, [
            'columns'    => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'references' => [
                new Reference('fk_adapter_drop', [
                    'referencedSchema'  => $schema,
                    'referencedTable'   => 'adapter_drop_fk_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                ]),
            ],
        ]);

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        $this->adapter->dropForeignKey('adapter_drop_fk_child', $schema, 'fk_adapter_drop');
        $this->connection->setLogger(null);

        $this->assertSame(
            ["ALTER TABLE `{$schema}`.`adapter_drop_fk_child` DROP FOREIGN KEY `fk_adapter_drop`"],
            $logged
        );
        $this->assertSame([], $this->adapter->listReferences($schema, 'adapter_drop_fk_child'));
    }

    public function testDropIndex(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $table  = 'adapter_drop_idx_test';

        $this->adapter->createTable($table, $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true, 'first' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => false]),
            ],
        ]);

        $this->adapter->addIndex($table, $schema, new Index('idx_name', ['name'], ''));
        $this->adapter->dropIndex($table, $schema, 'idx_name');

        $indexes = $this->adapter->listIndexes($schema, $table);
        $this->assertArrayNotHasKey('idx_name', $indexes);
    }

    public function testDropPrimaryKey(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $table  = 'adapter_drop_pk_test';

        $this->adapter->createTable($table, $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true, 'first' => true]),
            ],
        ]);

        $this->adapter->addPrimaryKey($table, $schema, new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY));
        $this->adapter->dropPrimaryKey($table, $schema);

        $indexes = $this->adapter->listIndexes($schema, $table);
        $this->assertArrayNotHasKey('PRIMARY', $indexes);
    }

    public function testDropTablesWithForeignKeyChecksOff(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->createParentAndChild($schema);

        foreach ([1, 0] as $checks) {
            $this->adapter->execute('SET FOREIGN_KEY_CHECKS=' . $checks);
            // The child refers to the parent: with the checks on, MySQL does not drop the parent
            $this->adapter->dropTables(['adapter_fk_parent'], $schema);

            $this->assertFalse($this->adapter->tableExists('adapter_fk_parent', $schema));
            $this->assertSame($checks, $this->foreignKeyChecks());
            $this->createParentAndChild($schema);
        }
    }

    public function testEmptyTablesPutsBackForeignKeyChecksAfterError(): void
    {
        $this->adapter->execute('SET FOREIGN_KEY_CHECKS=1');

        try {
            $this->adapter->emptyTables(['adapter_missing'], $_ENV['MYSQL_TEST_DB_DATABASE']);
            $this->fail('No error for a missing table');
        } catch (PDOException) {
            $this->assertSame(1, $this->foreignKeyChecks());
        }
    }

    public function testGetConnection(): void
    {
        $this->assertSame($this->connection, $this->adapter->getConnection());
    }

    public function testGetCurrentSchema(): void
    {
        $schema = $this->adapter->getCurrentSchema();

        $this->assertSame($_ENV['MYSQL_TEST_DB_DATABASE'], $schema);
    }

    public function testGetTableOptions(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->createTable('adapter_opts_test', $schema, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
        ]);

        $options = $this->adapter->getTableOptions($schema, 'adapter_opts_test');

        $this->assertIsArray($options);
    }

    public function testGetTableOptionsTurnsStatisticsCacheOffOneTime(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->createTable('adapter_stats_test', $schema, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
        ]);

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        $this->adapter->getTableOptions($schema, 'adapter_stats_test');
        $this->adapter->getTableOptions($schema, 'adapter_stats_test');
        $this->connection->setLogger(null);

        $this->assertCount(
            1,
            array_filter($logged, fn(string $sql): bool => str_starts_with($sql, 'SHOW VARIABLES'))
        );
    }

    public function testListColumns(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->createTable('adapter_cols_test', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true, 'first' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => false]),
                new Column('code', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'default' => 'abc']),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);

        $columns = $this->adapter->listColumns($schema, 'adapter_cols_test');

        $this->assertSame(['id', 'name', 'code'], array_keys($columns));
        $this->assertTrue($columns['id']->isFirst());
        $this->assertFalse($columns['name']->isFirst());
        $this->assertSame('abc', $columns['code']->getDefault());
        // On MySQL, a default is a value, not an expression
        $this->assertFalse($columns['code']->isDefaultExpression());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/139
     */
    public function testListColumnsIntegerSizes(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->execute(
            'CREATE TABLE `adapter_int_sizes_test` (
                `c_big` BIGINT UNSIGNED NOT NULL,
                `c_int` INT NOT NULL,
                `c_bool` TINYINT(1) NOT NULL,
                `c_dec` DECIMAL(10,2) NOT NULL,
                `c_name` VARCHAR(20) NOT NULL
            )'
        );

        $columns = $this->adapter->listColumns($schema, 'adapter_int_sizes_test');
        $types   = array_column(
            $this->adapter->fetchAll(
                "SELECT column_name AS n, column_type AS t FROM information_schema.columns
                 WHERE table_schema = :schema AND table_name = 'adapter_int_sizes_test'",
                ['schema' => $schema]
            ),
            't',
            'n'
        );
        // The display width in column_type, if the server gives one
        $width = static fn(string $name): ?int => preg_match('/^[a-z]+\((\d+)\)/', $types[$name], $m) === 1
            ? (int) $m[1]
            : null;

        $this->assertSame($width('c_big'), $columns['c_big']->getSize());
        $this->assertSame($width('c_int'), $columns['c_int']->getSize());
        $this->assertSame(Column::TYPE_BOOLEAN, $columns['c_bool']->getType());
        $this->assertNull($columns['c_bool']->getSize());
        $this->assertSame(10, $columns['c_dec']->getSize());
        $this->assertSame(2, $columns['c_dec']->getScale());
        $this->assertSame(20, $columns['c_name']->getSize());
    }

    /**
     * MySQL keeps an expression default with CURRENT_TIMESTAMP in it as now():
     * the read of #402 does not change it
     *
     * @see https://github.com/phalcon/migrations/issues/402
     */
    public function testListColumnsKeepsTheRuleOfAnExpressionDefault(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->execute(
            'CREATE TABLE `adapter_expr_default_test` (`d` DATETIME NULL DEFAULT (CURRENT_TIMESTAMP + INTERVAL 1 DAY))'
        );

        $column = $this->adapter->listColumns($schema, 'adapter_expr_default_test')['d'];

        $this->assertTrue($column->hasDefault());
        $this->assertSame('(now() + interval 1 day)', $column->getDefault());
    }

    public function testListColumnsNumericDefaults(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->execute(
            'CREATE TABLE `adapter_num_defaults_test` (
                `c_big` BIGINT NOT NULL DEFAULT 5,
                `c_int` INT NOT NULL DEFAULT 6,
                `c_dec` DECIMAL(5,2) NOT NULL DEFAULT 1.50,
                `c_dbl` DOUBLE NOT NULL DEFAULT 2.5
            )'
        );

        $columns = $this->adapter->listColumns($schema, 'adapter_num_defaults_test');

        $this->assertSame(5, $columns['c_big']->getDefault());
        $this->assertSame(6, $columns['c_int']->getDefault());
        // A DECIMAL, FLOAT or DOUBLE default is the text of the database: a PHP float does not keep
        // each digit (#528, #529)
        $this->assertSame('1.50', $columns['c_dec']->getDefault());
        $this->assertSame('2.5', $columns['c_dbl']->getDefault());
    }

    /**
     * A table in another schema, with a table of the same name in the current schema (#626)
     */
    public function testListColumnsReadsABinaryDefaultInAnotherSchema(): void
    {
        $table = 'adapter_binary_schema_test';
        $this->adapter->execute('DROP DATABASE IF EXISTS `adapter_626_other`');
        $this->adapter->execute('CREATE DATABASE `adapter_626_other`');
        try {
            $this->adapter->execute("CREATE TABLE `{$table}` (`a` VARBINARY(4) DEFAULT 0x00AA)");
            $this->adapter->execute("CREATE TABLE `adapter_626_other`.`{$table}` (`a` VARBINARY(4) DEFAULT 0x00BB)");

            $columns = $this->adapter->listColumns('adapter_626_other', $table);

            $this->assertSame('0x00BB', $columns['a']->getDefault());
        } finally {
            $this->adapter->execute('DROP DATABASE IF EXISTS `adapter_626_other`');
        }
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/402
     */
    public function testListColumnsReadsATextDefaultWithCurrentTimestamp(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->execute(
            "CREATE TABLE `adapter_text_ct_test` (`note` VARCHAR(40) NOT NULL DEFAULT 'Not CURRENT_TIMESTAMP')"
        );

        $column = $this->adapter->listColumns($schema, 'adapter_text_ct_test')['note'];

        $this->assertTrue($column->hasDefault());
        $this->assertSame('Not CURRENT_TIMESTAMP', $column->getDefault());
    }

    /**
     * information_schema shows a BINARY or VARBINARY default only up to its first byte 0x00:
     * SHOW CREATE TABLE has each byte, as a hex literal or as a text in quotes with \0, \n, \r,
     * \\ and ''. A BINARY default has no pad bytes 0x00 at its end. No bytes is an empty default.
     *
     * @see https://github.com/phalcon/migrations/issues/626
     */
    public function testListColumnsReadsEachByteOfABinaryDefault(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->execute(
            'CREATE TABLE `adapter_binary_default_test` (`a` VARBINARY(4) DEFAULT 0x00FF,'
            . " `b` BINARY(3) DEFAULT 0x6100FF, `c` VARBINARY(4) DEFAULT 'xy', `d` BINARY(4) DEFAULT 'ab',"
            . " `e` BINARY(3) DEFAULT '', `f` VARBINARY(4) DEFAULT '', `g` VARBINARY(4) DEFAULT 0x6100,"
            . ' `h` VARBINARY(4) DEFAULT NULL, `i` VARBINARY(4) DEFAULT (0x0102),'
            . " `j k``DEFAULT` VARBINARY(4) DEFAULT 0x0041 COMMENT 'x DEFAULT 0x99',"
            . " `k` BINARY(4) NOT NULL DEFAULT 'ab', `l` VARBINARY(4) NOT NULL DEFAULT 0x00FF,"
            . ' `m` VARBINARY(8) DEFAULT 0x270A0D5C091A0041,'
            . " `n DEFAULT 'z'` VARBINARY(4) DEFAULT 0x00FF, `o``` VARBINARY(4) DEFAULT 0x01,"
            . " `o` VARBINARY(4) DEFAULT 0x00FF, `p\nq` VARBINARY(4) DEFAULT 0x00FF,"
            . ' `r` INT AS (`s` IS NULL), `s` VARBINARY(4) DEFAULT 0x00FF)'
        );

        $columns = $this->adapter->listColumns($schema, 'adapter_binary_default_test');

        $defaults = [];
        foreach ($columns as $name => $column) {
            $defaults[$name] = $column->getDefault();
        }
        $this->assertSame(
            [
                'a'             => '0x00FF',
                'b'             => '0x6100FF',
                'c'             => '0x7879',
                'd'             => '0x6162',
                'e'             => '',
                'f'             => '',
                'g'             => '0x6100',
                'h'             => null,
                'i'             => '0x0102',
                'j k`DEFAULT'   => '0x0041',
                'k'             => '0x6162',
                'l'             => '0x00FF',
                'm'             => '0x270A0D5C091A0041',
                "n DEFAULT 'z'" => '0x00FF',
                'o`'            => '0x01',
                'o'             => '0x00FF',
                "p\nq"          => '0x00FF',
                'r'             => null,
                's'             => '0x00FF',
            ],
            $defaults
        );
        $this->assertTrue($columns['i']->isDefaultExpression());
        $this->assertFalse($columns['a']->isDefaultExpression());
    }

    /**
     * The read does not depend on the charset, the sql_mode or the quotes of the session, and the
     * session keeps its values (#626)
     */
    #[DataProvider('sessionProvider')]
    public function testListColumnsReadsEachByteOfABinaryDefaultInEachSession(string $session): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->execute(
            'CREATE TABLE `adapter_binary_session_test` (`a` VARBINARY(4) DEFAULT 0xC3A9,'
            . ' `b` VARBINARY(4) DEFAULT 0x6100C3A9, `c` VARBINARY(4) DEFAULT 0x00FF)'
        );
        $this->adapter->execute($session);
        $before = $this->sessionValues();

        $columns = $this->adapter->listColumns($schema, 'adapter_binary_session_test');

        $this->assertSame('0xC3A9', $columns['a']->getDefault());
        $this->assertSame('0x6100C3A9', $columns['b']->getDefault());
        $this->assertSame('0x00FF', $columns['c']->getDefault());
        $this->assertSame($before, $this->sessionValues());
    }

    /**
     * A table with no literal BINARY or VARBINARY default: no SHOW CREATE TABLE
     *
     * @see https://github.com/phalcon/migrations/issues/626
     */
    public function testListColumnsWithNoBinaryDefaultSendsNoCreateTableRead(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->execute(
            "CREATE TABLE `adapter_no_binary_default_test` (`v` VARCHAR(4) DEFAULT 'xy',"
            . ' `b` VARBINARY(4) DEFAULT NULL, `n` VARBINARY(4) NOT NULL, `x` VARBINARY(4) DEFAULT (0x01))'
        );

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            $columns = $this->adapter->listColumns($schema, 'adapter_no_binary_default_test');
        } finally {
            $this->connection->setLogger(null);
        }

        $this->assertSame(['v', 'b', 'n', 'x'], array_keys($columns));
        $this->assertSame(
            [],
            array_values(array_filter($logged, fn (string $sql): bool => str_contains($sql, 'SHOW CREATE TABLE')))
        );
    }

    public function testListIndexes(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->createTable('adapter_idx_test', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true, 'first' => true]),
                new Column('code', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true]),
                new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('code_unique', ['code'], Index::TYPE_UNIQUE),
                new Index('name_index', ['name'], ''),
            ],
        ]);

        $indexes = $this->adapter->listIndexes($schema, 'adapter_idx_test');

        $this->assertSame(Index::TYPE_PRIMARY, $indexes['PRIMARY']->getType());
        $this->assertSame(Index::TYPE_UNIQUE, $indexes['code_unique']->getType());
        $this->assertSame('', $indexes['name_index']->getType());
    }

    /**
     * The text of an expression is the text of the server, without the
     * backslashes that information_schema adds before a quote and a backslash
     *
     * @see https://github.com/phalcon/migrations/issues/391
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testListIndexesGivesAnExpressionPart(): void
    {
        $this->adapter->execute(
            'CREATE TABLE `adapter_idx_expr` (`id` INT NOT NULL, `email` VARCHAR(100) NOT NULL,'
            . ' KEY `adapter_idx_expr_lower` ((lower(`email`))),'
            . ' KEY `adapter_idx_expr_mixed` (`id`, (lower(`email`))),'
            . " KEY `adapter_idx_expr_quoted` ((concat(`email`, 'a\\\\b', 'it''s'))))"
        );

        $indexes = $this->adapter->listIndexes($_ENV['MYSQL_TEST_DB_DATABASE'], 'adapter_idx_expr');

        $this->assertEquals([new IndexExpression('lower(`email`)')], $indexes['adapter_idx_expr_lower']->getColumns());
        $this->assertEquals(
            ['id', new IndexExpression('lower(`email`)')],
            $indexes['adapter_idx_expr_mixed']->getColumns()
        );
        $this->assertEquals(
            [new IndexExpression("concat(`email`,_utf8mb4'a\\\\b',_utf8mb4'it\\'s')")],
            $indexes['adapter_idx_expr_quoted']->getColumns()
        );
    }

    /**
     * The prefix length of each column part, also of the primary key. A binary column gives the
     * length in bytes.
     *
     * @see https://github.com/phalcon/migrations/issues/624
     */
    public function testListIndexesGivesThePrefixLengths(): void
    {
        $this->adapter->execute(
            'CREATE TABLE `adapter_idx_prefix` (`v` VARCHAR(100) NOT NULL, `u` VARCHAR(20), `w` VARCHAR(10),'
            . ' `b` VARBINARY(50), PRIMARY KEY (`v`(8)), UNIQUE KEY `ku` (`u`(5), `w`), KEY `kb` (`b`(6)))'
        );

        $indexes = $this->adapter->listIndexes($_ENV['MYSQL_TEST_DB_DATABASE'], 'adapter_idx_prefix');

        $this->assertSame(['v' => 8], $indexes['PRIMARY']->getPrefixLengths());
        $this->assertSame(['u', 'w'], $indexes['ku']->getColumns());
        $this->assertSame(['u' => 5], $indexes['ku']->getPrefixLengths());
        $this->assertSame(['b' => 6], $indexes['kb']->getPrefixLengths());
    }

    /**
     * The type of each index and the order of its columns, also for two columns
     */
    public function testListIndexesGivesTheTypeAndTheOrderOfEachIndex(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $this->adapter->createTable('adapter_idx_order', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('a', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('b', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('c', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
                new Index('ux_ba', ['b', 'a'], Index::TYPE_UNIQUE),
                new Index('ix_ca', ['c', 'a'], ''),
            ],
        ]);

        $indexes = $this->adapter->listIndexes($schema, 'adapter_idx_order');

        $this->assertSame(
            [
                'ix_ca'   => [['c', 'a'], ''],
                'PRIMARY' => [['id'], Index::TYPE_PRIMARY],
                'ux_ba'   => [['b', 'a'], Index::TYPE_UNIQUE],
            ],
            array_map(fn (Index $index): array => [$index->getColumns(), $index->getType()], $indexes)
        );
    }

    /**
     * The read of the indexes asks one time for each adapter if
     * information_schema.STATISTICS has the column EXPRESSION (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testListIndexesReadsTheExpressionColumnOneTime(): void
    {
        $this->adapter->execute('CREATE TABLE `adapter_idx_probe` (`id` INT NOT NULL, PRIMARY KEY (`id`))');

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            $this->adapter->listIndexes($_ENV['MYSQL_TEST_DB_DATABASE'], 'adapter_idx_probe');
            $this->adapter->listIndexes($_ENV['MYSQL_TEST_DB_DATABASE'], 'adapter_idx_probe');
        } finally {
            $this->connection->setLogger(null);
        }

        $this->assertCount(1, array_filter($logged, fn(string $sql): bool => str_contains($sql, "LIKE 'EXPRESSION'")));
    }

    /**
     * MySQL before 8.0.13 and MariaDB have no EXPRESSION column in
     * information_schema.STATISTICS: the read does not ask for it
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testListIndexesWithNoExpressionColumnReadsTheColumns(): void
    {
        $adapter = new class ($this->connection) extends Mysql {
            protected function statisticsHaveExpression(): bool
            {
                return false;
            }
        };
        $this->adapter->execute(
            'CREATE TABLE `adapter_idx_old` (`id` INT NOT NULL, `code` INT NOT NULL, PRIMARY KEY (`id`),'
            . ' KEY `adapter_idx_old_code` (`code`))'
        );

        $logged = [];
        $this->connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            $indexes = $adapter->listIndexes($_ENV['MYSQL_TEST_DB_DATABASE'], 'adapter_idx_old');
        } finally {
            $this->connection->setLogger(null);
        }

        $this->assertSame(['code'], $indexes['adapter_idx_old_code']->getColumns());
        $this->assertSame([], array_filter($logged, fn(string $sql): bool => str_contains($sql, 'EXPRESSION')));
    }

    /**
     * The package reads no partitions of MySQL
     *
     * @see https://github.com/phalcon/migrations/issues/443
     */
    public function testListPartitionsIsEmpty(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->createTable('adapter_partitions_test', $schema, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
        ]);

        $this->assertSame([], $this->adapter->listPartitions($schema));
    }

    public function testListReferences(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->createTable('adapter_ref_parent', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true, 'first' => true]),
            ],
            'indexes' => [
                new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);

        $this->adapter->createTable('adapter_ref_child', $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true, 'first' => true]),
                new Column('parent_id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true]),
                new Column('other_id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true]),
            ],
            'references' => [
                new Reference('fk_adapter_ref', [
                    'referencedSchema'  => $schema,
                    'referencedTable'   => 'adapter_ref_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                    'onUpdate'          => 'NO ACTION',
                    'onDelete'          => 'NO ACTION',
                ]),
                new Reference('fk_adapter_ref_other', [
                    'referencedSchema'  => $schema,
                    'referencedTable'   => 'adapter_ref_parent',
                    'columns'           => ['other_id'],
                    'referencedColumns' => ['id'],
                ]),
            ],
        ]);

        $refs = $this->adapter->listReferences($schema, 'adapter_ref_child');

        $this->assertSame(['fk_adapter_ref', 'fk_adapter_ref_other'], array_keys($refs));
    }

    /**
     * Each part of two foreign keys; one has two columns in another order than the table
     */
    public function testListReferencesGivesEachPartOfTwoForeignKeys(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $parent = 'adapter_refs_parent';
        $this->adapter->execute(
            "CREATE TABLE `{$parent}` (`id` INT NOT NULL PRIMARY KEY, `a` INT NOT NULL, `b` INT NOT NULL,"
            . ' UNIQUE KEY `ux_ba` (`b`, `a`))'
        );
        $this->adapter->execute(
            'CREATE TABLE `adapter_refs_child` (`id` INT NOT NULL, `pa` INT NOT NULL, `pb` INT NOT NULL,'
            . ' `pid` INT NOT NULL,'
            . " CONSTRAINT `fk_adapter_refs_pair` FOREIGN KEY (`pb`, `pa`) REFERENCES `{$parent}` (`b`, `a`)"
            . ' ON DELETE CASCADE ON UPDATE RESTRICT,'
            . " CONSTRAINT `fk_adapter_refs_one` FOREIGN KEY (`pid`) REFERENCES `{$parent}` (`id`))"
        );

        $references = $this->adapter->listReferences($schema, 'adapter_refs_child');

        $this->assertSame(
            [
                'fk_adapter_refs_one'  => [$schema, $parent, ['pid'], ['id'], 'NO ACTION', 'NO ACTION'],
                'fk_adapter_refs_pair' => [$schema, $parent, ['pb', 'pa'], ['b', 'a'], 'RESTRICT', 'CASCADE'],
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

    public function testListTables(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->createTable('adapter_list_test', $schema, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
        ]);

        $tables = $this->adapter->listTables($schema);

        $this->assertContains('adapter_list_test', $tables);
    }

    public function testModifyColumn(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $table  = 'adapter_modify_test';

        $this->adapter->createTable($table, $schema, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true, 'first' => true]),
            ],
        ]);

        $old = new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true, 'first' => true]);
        $new = new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 20, 'notNull' => true, 'first' => true]);

        $this->adapter->modifyColumn($table, $schema, $new, $old);

        $columns = $this->adapter->listColumns($schema, $table);
        $this->assertArrayHasKey('id', $columns);
    }

    /**
     * A changed column goes to its place: AFTER the column that the file names, or FIRST
     */
    public function testModifyColumnMovesTheColumn(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $table  = 'adapter_modify_place';
        $this->connection->execute("CREATE TABLE {$table} (a INT, b INT, c INT)");

        $old = $this->adapter->listColumns($schema, $table)['a'];
        $new = ['type' => Column::TYPE_INTEGER, 'notNull' => false];

        $this->adapter->modifyColumn($table, $schema, new Column('a', $new + ['after' => 'b']), $old);
        $this->assertSame(['b', 'a', 'c'], array_keys($this->adapter->listColumns($schema, $table)));

        $this->adapter->modifyColumn($table, $schema, new Column('a', $new + ['first' => true]), $old);
        $this->assertSame(['a', 'b', 'c'], array_keys($this->adapter->listColumns($schema, $table)));
    }

    public function testQuote(): void
    {
        $result = $this->adapter->quote('hello');

        $this->assertStringContainsString('hello', $result);
    }

    public function testTableExistsReturnsTrueForExistingTable(): void
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];

        $this->adapter->createTable('adapter_exists_test', $schema, [
            'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
        ]);

        $this->assertTrue($this->adapter->tableExists('adapter_exists_test', $schema));
        $this->assertFalse($this->adapter->tableExists('adapter_missing_table', $schema));
    }

    private function createParentAndChild(string $schema): void
    {
        $this->adapter->execute(
            'CREATE TABLE IF NOT EXISTS `adapter_fk_parent` (`id` INT NOT NULL PRIMARY KEY)'
        );
        $this->adapter->execute(
            'CREATE TABLE IF NOT EXISTS `adapter_fk_child` (`id` INT NOT NULL PRIMARY KEY, `parent_id` INT NOT NULL,'
            . ' CONSTRAINT `fk_adapter_fk` FOREIGN KEY (`parent_id`) REFERENCES `adapter_fk_parent` (`id`))'
        );
    }

    /**
     * The value of FOREIGN_KEY_CHECKS of the session
     */
    private function foreignKeyChecks(): int
    {
        return (int) $this->adapter->fetchOne('SELECT @@FOREIGN_KEY_CHECKS AS checks')['checks'];
    }

    /**
     * The values of the session that change the text of SHOW CREATE TABLE
     *
     * @return array<string, mixed>
     */
    private function sessionValues(): array
    {
        return $this->adapter->fetchOne(
            'SELECT @@character_set_results AS results, @@sql_mode AS mode, @@sql_quote_show_create AS quote'
        );
    }
}
