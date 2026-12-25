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

use Phalcon\Migrations\Db\Adapter\Sqlite;
use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The database of an action: the adapter, the config, the schema and the dialect (#478)
 */
final class DatabaseTest extends AbstractTestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = $this->getOutputDir('sqlite-database');
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->dir);
        parent::tearDown();
    }

    /**
     * The database block of the config and its schema. The schema of the config needs no dialect, so
     * the name of the adapter is not read.
     *
     * @return array<string, array{array<string, string>, ?string}>
     */
    public static function schemaProvider(): array
    {
        return [
            'mysql'                              => [['adapter' => 'mysql', 'dbname' => 'app_db'], 'app_db'],
            'postgresql'                         => [['adapter' => 'postgresql', 'dbname' => 'mydb'], 'public'],
            'sqlite'                             => [['adapter' => 'sqlite', 'dbname' => 'mydb'], null],
            'the schema of the config'           => [
                ['adapter' => 'mysql', 'dbname' => 'mydb', 'schema' => 'custom'],
                'custom',
            ],
            'the schema with an unknown adapter' => [
                ['adapter' => 'oracle', 'dbname' => 'mydb', 'schema' => 'custom'],
                'custom',
            ],
        ];
    }

    public function testFromConfigGivesTheAdapterTheConfigAndTheDialectOfTheConnection(): void
    {
        $config   = $this->config([]);
        $database = Database::fromConfig($config);

        $this->assertInstanceOf(Sqlite::class, $database->adapter);
        $this->assertSame($config, $database->config);
        $this->assertSame($database->adapter->getConnection()->getDialect(), $database->dialect);
    }

    public function testIsSameTableIgnoresTheCaseOnSqlite(): void
    {
        $database = Database::fromConfig($this->config([]));

        $this->assertTrue($database->isSameTable('Users', 'users'));
        $this->assertTrue($database->isSameTable('users', 'users'));
        $this->assertFalse($database->isSameTable('users', 'roles'));
    }

    public function testSchemaIsTheDefaultOfTheDialect(): void
    {
        $this->assertNull(Database::fromConfig($this->config([]))->schema);
    }

    public function testSchemaIsTheSchemaOfTheConfig(): void
    {
        $this->assertSame('main', Database::fromConfig($this->config(['schema' => 'main']))->schema);
    }

    /**
     * @param array<string, string> $database
     */
    #[DataProvider('schemaProvider')]
    public function testSchemaOfAConfig(array $database, ?string $schema): void
    {
        $this->assertSame($schema, Database::schemaOf(Config::fromArray(['database' => $database])));
    }

    public function testTableNamesCompareAsTheDatabase(): void
    {
        $names = Database::fromConfig($this->config([]))->tableNames(['Users']);

        $this->assertTrue($names->contains('users'));
        $this->assertFalse($names->contains('roles'));
    }

    /**
     * The config of a SQLite database in the output folder, with other values for the keys of the
     * database block
     */
    private function config(array $database): Config
    {
        return Config::fromArray([
            'database' => $database + ['adapter' => 'sqlite', 'dbname' => $this->dir . '/db.sqlite'],
        ]);
    }
}
