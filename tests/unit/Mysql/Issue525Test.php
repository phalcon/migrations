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

use Phalcon\Migrations\Db\Adapter\Mysql;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Exception\FailedToModifyColumn;
use Phalcon\Migrations\Exception\GeneratedColumnChangeNotSupported;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_keys;
use function array_slice;
use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_replace;
use function sprintf;

/**
 * A generated column: its expression and its kind (VIRTUAL or STORED)
 *
 * @see https://github.com/phalcon/migrations/issues/525
 */
final class Issue525Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_525';

    /**
     * The column of the table (SQL) and the options of the file column: a change to or from a
     * VIRTUAL column
     *
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function virtualChangeProvider(): array
    {
        return [
            'plain to virtual'  => ['b INT', ['generated' => '(`a` * 2)']],
            'virtual to plain'  => ['b INT AS (a * 2) VIRTUAL', []],
            'virtual to stored' => ['b INT AS (a * 2) VIRTUAL', ['generated' => '(`a` * 2)', 'stored' => true]],
            'stored to virtual' => ['b INT AS (a * 2) STORED', ['generated' => '(`a` * 2)']],
        ];
    }

    public function testAddColumnAddsAGeneratedColumn(): void
    {
        $this->createTable();

        $this->getPhalconDb()->addColumn(self::TABLE, '', new Column('v', [
            'type'      => Column::TYPE_INTEGER,
            'notNull'   => false,
            'generated' => '(`a` * 4)',
            'after'     => 'a',
        ]));

        $columns = $this->describeTable();
        $this->assertSame(['id', 'a', 'v', 's'], array_slice(array_keys($columns), 0, 4));
        $this->assertSame('(`a` * 4)', $columns['v']['expression']);
        $this->assertSame('VIRTUAL', $columns['v']['kind']);
    }

    /**
     * MariaDB gives the plain text of the expression: no decode
     */
    public function testBuildColumnKeepsTheTextOfMariadb(): void
    {
        $connection = Connection::fromConfig(static::getMigrationsConfig());
        $adapter    = new class ($connection) extends Mysql {
            /**
             * @param array<string, mixed> $row
             */
            public function column(array $row): Column
            {
                return $this->buildColumn($row, true, null);
            }

            protected function isMariadb(): bool
            {
                return true;
            }
        };
        $text = <<<'SQL'
            concat(`s`,'it\'s','\\')
            SQL;

        $column = $adapter->column([
            'name'                  => 'q',
            'type'                  => 'varchar',
            'extended'              => 'varchar(40)',
            'size'                  => 40,
            'generation_expression' => $text,
            'is_stored'             => 0,
        ]);

        $this->assertSame($text, $column->getGenerated());
        $this->assertFalse($column->isStored());
    }

    /**
     * A row with no kind, for example from an override of getListColumnSql(), is VIRTUAL
     */
    public function testBuildColumnOfARowWithNoKindIsVirtual(): void
    {
        $connection = Connection::fromConfig(static::getMigrationsConfig());
        $adapter    = new class ($connection) extends Mysql {
            /**
             * @param array<string, mixed> $row
             */
            public function column(array $row): Column
            {
                return $this->buildColumn($row, true, null);
            }
        };

        $column = $adapter->column(['name' => 'b', 'type' => 'int', 'generation_expression' => '(`a` * 2)']);

        $this->assertSame('(`a` * 2)', $column->getGenerated());
        $this->assertFalse($column->isStored());
    }

    public function testCreateTableMakesTheGeneratedColumns(): void
    {
        $db = $this->getPhalconDb();
        $db->createTable(self::TABLE, '', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'primary' => true]),
                new Column('a', ['type' => Column::TYPE_INTEGER, 'notNull' => false]),
                new Column('b', ['type' => Column::TYPE_INTEGER, 'notNull' => false, 'generated' => '(`a` * 2)']),
                new Column('c', [
                    'type'      => Column::TYPE_INTEGER,
                    'unsigned'  => true,
                    'generated' => '(`a` + 1)',
                    'stored'    => true,
                    'comment'   => 'kept',
                ]),
            ],
        ]);

        $columns = $this->describeTable();
        $this->assertSame(
            ['expression' => '(`a` * 2)', 'kind' => 'VIRTUAL', 'nullable' => 'YES', 'comment' => ''],
            $columns['b']
        );
        $this->assertSame(
            ['expression' => '(`a` + 1)', 'kind' => 'STORED', 'nullable' => 'NO', 'comment' => 'kept'],
            $columns['c']
        );

        $db->execute('INSERT INTO ' . self::TABLE . ' (id, a) VALUES (1, 5)');
        $row = $db->fetchOne('SELECT b, c FROM ' . self::TABLE);
        $this->assertEquals(['b' => 10, 'c' => 6], $row);
    }

    /**
     * The version of the server tells MariaDB; the adapter reads it one time
     */
    public function testIsMariadbReadsTheVersionOneTime(): void
    {
        $connection = Connection::fromConfig(static::getMigrationsConfig());
        $versions   = ['11.4.14-MariaDB-ubu2404' => true, '8.4.5' => false, '' => false];

        foreach ($versions as $version => $expected) {
            $adapter = new class ($connection, $version === '' ? null : (string) $version) extends Mysql {
                public int $reads = 0;

                public function __construct(Connection $connection, private readonly ?string $version)
                {
                    parent::__construct($connection);
                }

                public function fetchOne(string $sql, array $values = []): array
                {
                    $this->reads++;

                    return $this->version === null ? [] : ['version' => $this->version];
                }

                public function mariadb(): bool
                {
                    return $this->isMariadb();
                }
            };

            $this->assertSame($expected, $adapter->mariadb());
            $this->assertSame($expected, $adapter->mariadb());
            $this->assertSame(1, $adapter->reads);
        }
    }

    public function testListColumnsReadsTheGeneratedColumns(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $this->assertSame('(`a` * 2)', $columns['b']->getGenerated());
        $this->assertFalse($columns['b']->isStored());

        $this->assertSame('(`a` + 1)', $columns['c']->getGenerated());
        $this->assertTrue($columns['c']->isStored());
        $this->assertTrue($columns['c']->isNotNull());
        $this->assertTrue($columns['c']->isUnsigned());
        $this->assertSame('kept', $columns['c']->getComment());

        // MySQL shows a backslash before each quote and each backslash, and each byte of a
        // character that is not ASCII as a character of ISO-8859-1
        $this->assertSame(
            <<<'SQL'
            concat(`s`,_utf8mb4'it\'s',_utf8mb4'\\',_utf8mb4'é')
            SQL,
            $columns['q']->getGenerated()
        );
        $this->assertFalse($columns['q']->isStored());

        $this->assertSame('(`a` * 3)', $columns['h']->getGenerated());
        $this->assertFalse($columns['h']->isStored());

        foreach (['a', 'd'] as $name) {
            $this->assertNull($columns[$name]->getGenerated());
            $this->assertFalse($columns[$name]->isStored());
        }

        // An expression default is not a generated column
        $this->assertSame('(`a` + 1)', $columns['d']->getDefault());
        $this->assertTrue($columns['d']->isDefaultExpression());
    }

    /**
     * MySQL changes a STORED column to a plain column and back: no stop, and the server computes
     * the values
     */
    public function testModifyColumnChangesAStoredColumnAndAPlainColumn(): void
    {
        $db     = $this->getPhalconDb();
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $db->execute('CREATE TABLE issue_525_kind (id INT PRIMARY KEY, a INT, b INT AS (a * 2) STORED)');
        $db->execute('INSERT INTO issue_525_kind (id, a) VALUES (1, 5)');

        $db->modifyColumn(
            'issue_525_kind',
            '',
            new Column('b', ['type' => Column::TYPE_INTEGER]),
            $db->listColumns($schema, 'issue_525_kind')['b']
        );
        $this->assertSame('', $this->describeTable('issue_525_kind')['b']['kind']);

        $db->modifyColumn(
            'issue_525_kind',
            '',
            new Column('b', ['type' => Column::TYPE_INTEGER, 'generated' => '(`a` * 3)', 'stored' => true]),
            $db->listColumns($schema, 'issue_525_kind')['b']
        );
        $this->assertSame('STORED', $this->describeTable('issue_525_kind')['b']['kind']);
        $this->assertEquals(['b' => 15], $db->fetchOne('SELECT b FROM issue_525_kind'));
    }

    public function testModifyColumnChangesTheExpression(): void
    {
        $this->createTable();
        $db      = $this->getPhalconDb();
        $current = $db->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE)['b'];

        $db->modifyColumn(self::TABLE, '', new Column('b', [
            'type'      => Column::TYPE_INTEGER,
            'notNull'   => false,
            'generated' => '(`a` * 5)',
        ]), $current);

        $columns = $this->describeTable();
        $this->assertSame('(`a` * 5)', $columns['b']['expression']);
        $this->assertSame('VIRTUAL', $columns['b']['kind']);
    }

    /**
     * MariaDB refuses the same changes (error 1907): the message names MariaDB. The adapter stops
     * before the statement, so the test needs no table.
     */
    public function testModifyColumnOfMariadbNamesMariadb(): void
    {
        $adapter = new class (Connection::fromConfig(static::getMigrationsConfig())) extends Mysql {
            protected function isMariadb(): bool
            {
                return true;
            }
        };

        $this->expectException(GeneratedColumnChangeNotSupported::class);
        $this->expectExceptionMessage(
            "MariaDB cannot change the column 'b' of the table 'issue_525_kind' to or from a VIRTUAL "
            . 'column, with ALTER TABLE'
        );

        $adapter->modifyColumn(
            'issue_525_kind',
            '',
            new Column('b', ['type' => Column::TYPE_INTEGER, 'generated' => '(`a` * 2)']),
            new Column('b', ['type' => Column::TYPE_INTEGER])
        );
    }

    /**
     * MySQL has no ALTER TABLE for a change to or from a VIRTUAL column (error 3106): the adapter
     * stops before the statement, and the column keeps its kind
     *
     * @param array<string, mixed> $file
     */
    #[DataProvider('virtualChangeProvider')]
    public function testModifyColumnStopsOnAChangeToOrFromAVirtualColumn(string $table, array $file): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_525_kind (id INT PRIMARY KEY, a INT, ' . $table . ')');
        $before  = $this->describeTable('issue_525_kind');
        $current = $db->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], 'issue_525_kind')['b'];

        try {
            $db->modifyColumn(
                'issue_525_kind',
                '',
                new Column('b', ['type' => Column::TYPE_INTEGER] + $file),
                $current
            );
            $this->fail('The change must stop');
        } catch (GeneratedColumnChangeNotSupported $exception) {
            $this->assertSame(
                "MySQL cannot change the column 'b' of the table 'issue_525_kind' to or from a VIRTUAL "
                . 'column, with ALTER TABLE. Drop the column and add it again.',
                $exception->getMessage()
            );
        }
        $this->assertSame($before, $this->describeTable('issue_525_kind'));
    }

    /**
     * The file does not keep INVISIBLE (UPGRADE.md, step 33): the column h stays generated
     */
    public function testRunCreatesTableWithTheSameGeneratedColumns(): void
    {
        $this->createTable();
        $before = $this->describeTable();
        $this->generate(__FUNCTION__);

        $db = $this->getPhalconDb();
        $db->execute('DROP TABLE ' . self::TABLE);
        $this->runMigration(__FUNCTION__);

        $this->assertSame($before, $this->describeTable());

        $db->execute('INSERT INTO ' . self::TABLE . " (id, a, s) VALUES (1, 5, 'x')");
        $this->assertEquals(
            ['b' => 10, 'c' => 6, 'q' => "xit's\\é", 'h' => 15],
            $db->fetchOne('SELECT b, c, q, h FROM ' . self::TABLE)
        );
    }

    /**
     * The file has no generated column and no column that it uses: the morph drops the generated
     * columns first (MySQL error 3108 for the other order)
     */
    public function testRunDropsAGeneratedColumnBeforeTheColumnsThatItUses(): void
    {
        $table = 'issue_525_drop';
        $db    = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . $table . ' (id INT PRIMARY KEY, z INT)');
        $this->generate(__FUNCTION__, $table);
        $db->execute('DROP TABLE ' . $table);
        $db->execute(
            'CREATE TABLE ' . $table . ' (id INT PRIMARY KEY, a INT, b INT AS (a * 2) VIRTUAL,'
            . ' c INT AS (b + 1) VIRTUAL, z INT)'
        );

        $this->runMigration(__FUNCTION__);

        $this->assertSame(['id', 'z'], array_keys($this->describeTable($table)));
    }

    /**
     * A file of an earlier version has a plain column: MySQL changes a STORED column to a plain
     * column, and the column keeps its values
     */
    public function testRunOfAnOlderFileChangesAStoredColumnToAPlainColumn(): void
    {
        $table = 'issue_525_stored';
        $db    = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . $table . ' (id INT PRIMARY KEY, a INT, c INT AS (a + 1) STORED)');
        $db->execute('INSERT INTO ' . $table . ' (id, a) VALUES (1, 5)');
        $this->generate(__FUNCTION__, $table);
        $this->writeOlderFile(__FUNCTION__, $table);

        $this->runMigration(__FUNCTION__);

        $this->assertSame('', $this->describeTable($table)['c']['kind']);
        $this->assertEquals(['c' => 6], $db->fetchOne('SELECT c FROM ' . $table));
    }

    /**
     * A file of an earlier version has a plain column: MySQL does not change a VIRTUAL column to a
     * plain column, and the run stops before the statement
     */
    public function testRunOfAnOlderFileStopsOnAVirtualColumn(): void
    {
        $table = 'issue_525_virtual';
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . $table . ' (id INT PRIMARY KEY, a INT, b INT AS (a * 2) VIRTUAL)'
        );
        $this->generate(__FUNCTION__, $table);
        $this->writeOlderFile(__FUNCTION__, $table);

        try {
            $this->runMigration(__FUNCTION__);
            $this->fail('The run must stop');
        } catch (FailedToModifyColumn $exception) {
            $this->assertInstanceOf(GeneratedColumnChangeNotSupported::class, $exception->getPrevious());
            $this->assertStringContainsString(
                "MySQL cannot change the column 'b' of the table 'issue_525_virtual'",
                $exception->getMessage()
            );
        }
        $this->assertSame('VIRTUAL', $this->describeTable($table)['b']['kind']);
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
    }

    /**
     * The file renames the plain column b to b2 and makes it VIRTUAL: the run stops before the
     * statement, and the message names b, the column of the table
     */
    public function testRunStopsOnARenameToAVirtualColumn(): void
    {
        $table = 'issue_525_rename';
        $db    = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . $table . ' (id INT PRIMARY KEY, a INT, b2 INT AS (a * 2) VIRTUAL)');
        $this->generate(__FUNCTION__, $table);
        $db->execute('DROP TABLE ' . $table);
        $db->execute('CREATE TABLE ' . $table . ' (id INT PRIMARY KEY, a INT, b INT)');
        $before = $this->describeTable($table);

        try {
            $this->runMigration(__FUNCTION__);
            $this->fail('The run must stop');
        } catch (FailedToModifyColumn $exception) {
            $this->assertInstanceOf(GeneratedColumnChangeNotSupported::class, $exception->getPrevious());
            $this->assertStringContainsString(
                "MySQL cannot change the column 'b' of the table 'issue_525_rename'",
                $exception->getMessage()
            );
        }
        $this->assertSame($before, $this->describeTable($table));
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            sprintf(
                <<<'SQL'
                CREATE TABLE %s (
                    id INT PRIMARY KEY,
                    a  INT,
                    s  VARCHAR(20),
                    b  INT AS (a * 2) VIRTUAL,
                    c  INT UNSIGNED AS (a + 1) STORED NOT NULL COMMENT 'kept',
                    q  VARCHAR(60) AS (concat(s, 'it''s', '\\', 'é')) VIRTUAL,
                    h  INT AS (a * 3) VIRTUAL INVISIBLE,
                    d  INT DEFAULT (a + 1)
                )
                SQL,
                self::TABLE
            )
        );
    }

    /**
     * Each column of the server, in its order: the expression as information_schema shows it,
     * the kind, the nullability and the comment
     *
     * @return array<string, array{expression: string, kind: string, nullable: string, comment: string}>
     */
    private function describeTable(string $table = self::TABLE): array
    {
        $rows = $this->getPhalconDb()->fetchAll(
            "SELECT column_name AS name,
                    generation_expression AS expression,
                    CASE
                        WHEN LOCATE('STORED GENERATED', extra) > 0 THEN 'STORED'
                        WHEN LOCATE('VIRTUAL GENERATED', extra) > 0 THEN 'VIRTUAL'
                        ELSE ''
                    END AS kind,
                    is_nullable AS nullable,
                    column_comment AS comment
             FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = '" . $table . "'
             ORDER BY ordinal_position"
        );

        $columns = [];
        foreach ($rows as $row) {
            $columns[$row['name']] = [
                'expression' => $row['expression'],
                'kind'       => $row['kind'],
                'nullable'   => $row['nullable'],
                'comment'    => $row['comment'],
            ];
        }

        return $columns;
    }

    private function generate(string $name, string $table = self::TABLE): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($name),
                'tableName'     => $table,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The output of the run, with the SQL that it sends
     */
    private function runMigration(string $name): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath($name),
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * The file in the form of an earlier version: no generated and no stored option
     */
    private function writeOlderFile(string $name, string $table): void
    {
        $file = $this->getOutputPath($name) . '/1.0.0/' . $table . '.php';
        $code = (string) file_get_contents($file);
        $this->assertStringContainsString("'generated' => ", $code);

        file_put_contents($file, (string) preg_replace("/^\s*'(?:generated|stored)' => .*\n/m", '', $code));
    }
}
