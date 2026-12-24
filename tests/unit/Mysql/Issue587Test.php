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
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Exception\SystemVersionedTable;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Version\IncrementalItem;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

use function mkdir;
use function str_contains;
use function str_replace;

/**
 * A MariaDB system-versioned table. The package does not support such a table: the file of
 * generate stopped a run on a new database, or made the table with no system versioning. Now
 * generate stops. The test server is MySQL: the adapter of the tests is MariaDB, and it reads
 * the table types of a table of the tests.
 *
 * @see https://github.com/phalcon/migrations/issues/587
 */
final class Issue587Test extends AbstractMysqlTestCase
{
    private const MESSAGE = "The table 'issue_587' is a MariaDB system-versioned table (WITH SYSTEM VERSIONING)."
        . ' The package does not support such a table: a migration file cannot make it again. Give generate a'
        . ' list of the other tables, and write the migration of this table with SQL.';

    private const TABLE = 'issue_587';

    /**
     * The table of the tests in place of information_schema.tables
     */
    private const TABLES = 'issue_587_tables';

    /**
     * The row of the table types (schema, table, type; null: the schema of the tests) and the
     * result
     *
     * @return array<string, array{string|null, string, string, bool}>
     */
    public static function tableTypeProvider(): array
    {
        return [
            'versioned'      => [null, self::TABLE, 'SYSTEM VERSIONED', true],
            'base table'     => [null, self::TABLE, 'BASE TABLE', false],
            'another schema' => ['other', self::TABLE, 'SYSTEM VERSIONED', false],
            'another table'  => [null, 'other', 'SYSTEM VERSIONED', false],
        ];
    }

    public function testGenerateAllStopsOnASystemVersionedTable(): void
    {
        $adapter = $this->adapter(true, 'SYSTEM VERSIONED');

        $this->expectException(SystemVersionedTable::class);
        $this->expectExceptionMessage(self::MESSAGE);

        $this->withAdapter($adapter, static fn (): array => Migration::generateAll(new IncrementalItem('1.0.0')));
    }

    public function testGenerateOfABaseTableOnMariadb(): void
    {
        $adapter = $this->adapter(true, 'BASE TABLE');

        $code = $this->withAdapter(
            $adapter,
            static fn (): string => Migration::generate(new IncrementalItem('1.0.0'), self::TABLE)
        );

        $this->assertStringContainsString("public const TABLE_NAME = '" . self::TABLE . "'", $code);
        $this->assertSame(1, $adapter->typeQueries);
    }

    public function testGenerateStopsOnASystemVersionedTable(): void
    {
        $adapter = $this->adapter(true, 'SYSTEM VERSIONED');
        $dir     = $this->getOutputDir('issue-587');
        mkdir($dir . '/1.0.0');
        Migration::setMigrationPath($dir . '/');

        try {
            $this->withAdapter(
                $adapter,
                static fn (): string => Migration::generate(new IncrementalItem('1.0.0'), self::TABLE, 'always')
            );
            $this->fail('generate did not stop');
        } catch (SystemVersionedTable $exception) {
            $this->assertSame(self::MESSAGE, $exception->getMessage());
        }

        $this->assertFileDoesNotExist($dir . '/1.0.0/' . self::TABLE . '.dat');
    }

    #[DataProvider('tableTypeProvider')]
    public function testIsSystemVersioned(?string $schema, string $table, string $type, bool $expected): void
    {
        $adapter = $this->adapter(true, $type, $schema, $table);

        $this->assertSame($expected, $adapter->isSystemVersioned($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE));
    }

    public function testMysqlAsksNoTableType(): void
    {
        $adapter = $this->adapter(false, 'SYSTEM VERSIONED');

        $code = $this->withAdapter(
            $adapter,
            static fn (): string => Migration::generate(new IncrementalItem('1.0.0'), self::TABLE)
        );

        $this->assertStringContainsString("public const TABLE_NAME = '" . self::TABLE . "'", $code);
        $this->assertSame(0, $adapter->typeQueries);
    }

    /**
     * The test table, the table of the table types with one row, and the adapter: MariaDB or not.
     * It reads the table types of the table of the tests, and counts the queries of the type.
     */
    private function adapter(bool $mariadb, string $type, ?string $schema = null, string $table = self::TABLE): Mysql
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, x INT NULL)');
        $db->execute(
            'CREATE TABLE ' . self::TABLES
            . ' (table_schema VARCHAR(64), table_name VARCHAR(64), table_type VARCHAR(64))'
        );
        $db->execute(
            'INSERT INTO ' . self::TABLES . ' VALUES (:schema, :table, :type)',
            ['schema' => $schema ?? $_ENV['MYSQL_TEST_DB_DATABASE'], 'table' => $table, 'type' => $type]
        );

        $connection = Connection::fromConfig(static::getMigrationsConfig());

        return new class ($connection, self::TABLES, $mariadb) extends Mysql {
            public int $typeQueries = 0;

            public function __construct(
                Connection $connection,
                private readonly string $tables,
                private readonly bool $mariadb
            ) {
                parent::__construct($connection);
            }

            public function fetchOne(string $sql, array $values = []): array
            {
                if (str_contains($sql, 'table_type')) {
                    $this->typeQueries++;
                    $sql = str_replace('information_schema.tables', $this->tables, $sql);
                }

                return parent::fetchOne($sql, $values);
            }

            public function isMariadb(): bool
            {
                return $this->mariadb;
            }
        };
    }

    /**
     * The work with the adapter in the database of Migration. After the work, Migration has the
     * adapter of the config.
     */
    private function withAdapter(Mysql $adapter, callable $work): mixed
    {
        $config = static::getMigrationsConfig();
        Migration::setup($config);
        (new ReflectionProperty(Migration::class, 'database'))->setValue(null, new Database($adapter, $config));

        try {
            return $work();
        } finally {
            Migration::setup($config);
        }
    }
}
