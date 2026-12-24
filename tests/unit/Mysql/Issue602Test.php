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
use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Exception\JsonColumnAsLongtext;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Version\IncrementalItem;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

use function str_contains;
use function str_replace;

/**
 * The read of a MariaDB JSON column. MariaDB makes a JSON column as a LONGTEXT column with the
 * column check json_valid() of the column, and information_schema shows the type longtext: the
 * read gave TYPE_LONGTEXT. A file of an earlier version has TYPE_LONGTEXT for such a column: its
 * run stops, because the change to LONGTEXT removes the check. The test server is MySQL: the
 * adapter of the tests is MariaDB, and it gives the column checks of MariaDB.
 *
 * @see https://github.com/phalcon/migrations/issues/602
 */
final class Issue602Test extends AbstractMysqlTestCase
{
    /**
     * The table of the tests in place of information_schema.CHECK_CONSTRAINTS of MariaDB
     */
    private const CHECKS = 'issue_602_checks';

    private const TABLE = 'issue_602';

    /**
     * @return array<string, array{string}>
     */
    public static function jsonFileProvider(): array
    {
        return [
            'json'  => [Column::TYPE_JSON],
            'jsonb' => [Column::TYPE_JSONB],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function longtextFileProvider(): array
    {
        return [
            'constant'   => [Column::TYPE_LONGTEXT],
            'upper case' => ['LONGTEXT'],
        ];
    }

    /**
     * MariaDB or not, the column LEVEL in CHECK_CONSTRAINTS (null: the real read of the server)
     * and the column of the table
     *
     * @return array<string, array{bool, bool|null, string}>
     */
    public static function noCheckProvider(): array
    {
        return [
            'mysql'       => [false, true, 'j LONGTEXT NULL'],
            'no level'    => [true, null, 'j LONGTEXT NULL'],
            'no longtext' => [true, true, 'j MEDIUMTEXT NULL'],
        ];
    }

    public function testGenerateWritesTheJsonType(): void
    {
        $this->createTable('j LONGTEXT NULL');
        $adapter = $this->adapter(true, true, ['json_valid(`j`)']);

        $code = $this->withAdapter(
            $adapter,
            static fn (): string => Migration::generate(new IncrementalItem('1.0.0'), self::TABLE)
        );

        $this->assertStringContainsString("'type' => Column::TYPE_JSON", $code);
        $this->assertStringNotContainsString('TYPE_LONGTEXT', $code);
    }

    /**
     * The file has the JSON type of the live column: the run sends no change. On the MySQL test
     * server, a change would make the LONGTEXT column a JSON column.
     */
    #[DataProvider('jsonFileProvider')]
    public function testMorphOfAJsonFileChangesNothing(string $type): void
    {
        $this->createTable('j LONGTEXT NULL');
        $adapter = $this->adapter(true, true, ['json_valid(`j`)']);

        $this->morph($adapter, [new Column('j', ['type' => $type, 'notNull' => false])]);

        $this->assertSame(Column::TYPE_LONGTEXT, $this->liveType('j'));
    }

    /**
     * MySQL keeps no check of a JSON column: the change to LONGTEXT is a real change
     */
    public function testMorphOfALongtextFileOnMysqlChangesTheColumn(): void
    {
        $this->createTable('j JSON NULL');

        $this->morph(null, [new Column('j', ['type' => Column::TYPE_LONGTEXT, 'notNull' => false])]);

        $this->assertSame(Column::TYPE_LONGTEXT, $this->liveType('j'));
    }

    /**
     * The file changes the column x first, but the run stops before any change of the table. The
     * SQL has the type name in upper case, so a type name in upper case is also LONGTEXT.
     */
    #[DataProvider('longtextFileProvider')]
    public function testMorphOfALongtextFileStops(string $type): void
    {
        $this->createTable('x INT NULL, j LONGTEXT NULL');
        $adapter = $this->adapter(true, true, ['json_valid(`j`)']);

        try {
            $this->morph($adapter, [
                new Column('x', ['type' => Column::TYPE_BIGINTEGER, 'notNull' => false]),
                new Column('j', ['type' => $type, 'notNull' => false]),
            ]);
            $this->fail('The run did not stop');
        } catch (JsonColumnAsLongtext $exception) {
            $this->assertSame(
                (new JsonColumnAsLongtext('j', self::TABLE))->getMessage(),
                $exception->getMessage()
            );
        }

        $this->assertSame(Column::TYPE_INTEGER, $this->liveType('x'));
    }

    #[DataProvider('noCheckProvider')]
    public function testReadAsksForNoCheck(bool $mariadb, ?bool $level, string $column): void
    {
        $this->createTable($column);
        $adapter = $this->adapter($mariadb, $level, ['json_valid(`j`)']);

        $read = $adapter->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE)['j'];

        $this->assertNotSame(Column::TYPE_JSON, $read->getType());
        $this->assertSame([], $adapter->checkQueries);
    }

    /**
     * The MySQL test server has no column LEVEL in CHECK_CONSTRAINTS: the adapter asks one time
     */
    public function testReadAsksForTheLevelOneTime(): void
    {
        $this->createTable('j LONGTEXT NULL');
        $adapter = $this->adapter(true, null, []);

        $adapter->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);
        $adapter->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $this->assertSame(1, $adapter->levelQueries);
        $this->assertSame([], $adapter->checkQueries);
    }

    public function testReadOfAMariadbJsonColumn(): void
    {
        $this->createTable(
            'j LONGTEXT NULL, jb LONGTEXT NOT NULL, `a``b` LONGTEXT NULL, t LONGTEXT NULL, m MEDIUMTEXT NULL,'
            . ' q LONGTEXT NULL, n LONGTEXT NULL, `d"q` LONGTEXT NULL'
        );
        // The name in double quotes (sql_mode ANSI_QUOTES), and with no quotes (sql_quote_show_create 0)
        $adapter = $this->adapter(
            true,
            true,
            [
                'json_valid(`j`)',
                'json_valid(`jb`)',
                'json_valid(`a``b`)',
                'json_valid(`m`)',
                "`t` <> ''",
                'json_valid("q")',
                'json_valid(n)',
                'json_valid("d""q")',
            ]
        );

        $columns = $adapter->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        foreach (['j', 'jb', 'a`b', 'q', 'n', 'd"q'] as $name) {
            $this->assertSame(Column::TYPE_JSON, $columns[$name]->getType(), $name);
            $this->assertNull($columns[$name]->getSize(), $name);
        }
        $this->assertFalse($columns['j']->isNotNull());
        $this->assertTrue($columns['jb']->isNotNull());
        $this->assertSame(Column::TYPE_LONGTEXT, $columns['t']->getType());
        $this->assertSame(Column::TYPE_MEDIUMTEXT, $columns['m']->getType());
        $this->assertSame(
            [['schema' => $_ENV['MYSQL_TEST_DB_DATABASE'], 'table' => self::TABLE]],
            $adapter->checkQueries
        );
    }

    /**
     * An adapter that is MariaDB or not. The query of the column checks reads the table CHECKS in
     * place of information_schema.CHECK_CONSTRAINTS: it has the column checks of the list, and a
     * check json_valid() of the column t of another table, of another schema and of the table
     * level. The adapter keeps the values of each such query, and the count of the queries of
     * the column LEVEL.
     *
     * @param string[] $clauses
     */
    private function adapter(bool $mariadb, ?bool $level, array $clauses): Mysql
    {
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $db     = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE ' . self::CHECKS . ' (constraint_schema VARCHAR(64), table_name VARCHAR(64),'
            . ' level VARCHAR(6), check_clause LONGTEXT)'
        );
        $rows = [
            [$schema, 'other', 'Column', 'json_valid(`t`)'],
            ['other', self::TABLE, 'Column', 'json_valid(`t`)'],
            [$schema, self::TABLE, 'Table', 'json_valid(`t`)'],
        ];
        foreach ($clauses as $clause) {
            $rows[] = [$schema, self::TABLE, 'Column', $clause];
        }
        foreach ($rows as [$checkSchema, $table, $checkLevel, $clause]) {
            $db->execute(
                'INSERT INTO ' . self::CHECKS . ' VALUES (:schema, :table, :level, :clause)',
                ['schema' => $checkSchema, 'table' => $table, 'level' => $checkLevel, 'clause' => $clause]
            );
        }

        $connection = Connection::fromConfig(static::getMigrationsConfig());

        return new class ($connection, self::CHECKS, $mariadb, $level) extends Mysql {
            /**
             * @var array<int, array<string, mixed>>
             */
            public array $checkQueries = [];

            public int $levelQueries = 0;

            public function __construct(
                Connection $connection,
                private readonly string $checks,
                private readonly bool $mariadb,
                private readonly ?bool $level
            ) {
                parent::__construct($connection);
            }

            public function fetchAll(string $sql, array $values = []): array
            {
                if (str_contains($sql, 'information_schema.check_constraints')) {
                    $this->checkQueries[] = $values;
                    $sql                  = str_replace('information_schema.check_constraints', $this->checks, $sql);
                }

                return parent::fetchAll($sql, $values);
            }

            public function fetchOne(string $sql, array $values = []): array
            {
                if (str_contains($sql, 'CHECK_CONSTRAINTS')) {
                    $this->levelQueries++;
                }

                return parent::fetchOne($sql, $values);
            }

            public function isMariadb(): bool
            {
                return $this->mariadb;
            }

            protected function checkConstraintsHaveLevel(): bool
            {
                return $this->level ?? parent::checkConstraintsHaveLevel();
            }
        };
    }

    /**
     * The test table: the column id, the key and the other columns
     */
    private function createTable(string $columns): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, ' . $columns . ')'
        );
    }

    /**
     * The type of the live column, as the MySQL test server has it
     */
    private function liveType(string $column): string
    {
        return $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE)[$column]->getType();
    }

    /**
     * The morph of the test table with the column id, the key and the columns
     *
     * @param Column[] $columns
     */
    private function morph(?Mysql $adapter, array $columns): void
    {
        $id = new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]);
        $this->withAdapter(
            $adapter,
            static fn () => (new MigrationFake())->morphTable(self::TABLE, [
                'columns' => [$id, ...$columns],
                'indexes' => [new Index('PRIMARY', ['id'], 'PRIMARY')],
            ])
        );
    }

    /**
     * The work with the adapter in the database of Migration (null: the adapter of the config).
     * After the work, Migration has the adapter of the config.
     */
    private function withAdapter(?Mysql $adapter, callable $work): mixed
    {
        $config = static::getMigrationsConfig();
        Migration::setup($config);
        if ($adapter !== null) {
            (new ReflectionProperty(Migration::class, 'database'))->setValue(null, new Database($adapter, $config));
        }

        try {
            return $work();
        } finally {
            Migration::setup($config);
        }
    }
}
