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

use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection;

use function array_keys;
use function ob_end_clean;
use function ob_start;

/**
 * SQLite adds a column at the end of the table: it has no FIRST or AFTER.
 *
 * @see https://github.com/phalcon/migrations/issues/284
 */
final class Issue284Test extends AbstractTestCase
{
    private AdapterInterface $db;
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);

        $this->dir = $this->getOutputDir('issue-284');
        $this->db  = AdapterFactory::create(Connection::fromConfig($this->config('first')));
    }

    protected function tearDown(): void
    {
        Migrations::resetStorage();
        parent::tearDown();
    }

    public function testAddColumnWithPosition(): void
    {
        $this->db->execute('CREATE TABLE issue_284_add (id INTEGER NOT NULL PRIMARY KEY)');

        $this->db->addColumn('issue_284_add', '', new Column('b', [
            'type'  => Column::TYPE_VARCHAR,
            'size'  => 10,
            'after' => 'id',
        ]));
        $this->db->addColumn('issue_284_add', '', new Column('c', [
            'type'  => Column::TYPE_INTEGER,
            'first' => true,
        ]));

        $this->assertSame(['id', 'b', 'c'], array_keys($this->db->listColumns('', 'issue_284_add')));
    }

    public function testRunAddsAColumnOfAGeneratedFile(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->db->execute('CREATE TABLE issue_284_run (id INTEGER NOT NULL PRIMARY KEY)');
        $this->generate($migrations, '1.0.0');
        $this->db->execute('ALTER TABLE issue_284_run ADD COLUMN name VARCHAR(10)');
        $this->generate($migrations, '1.0.1');

        // A new database: 1.0.0 creates the table, 1.0.1 adds the column
        ob_start();
        try {
            Migrations::run([
                'config'         => $this->config('second'),
                'migrationsDir'  => [$migrations],
                'migrationsInDb' => true,
                'version'        => '1.0.0',
            ]);
            Migrations::run([
                'config'         => $this->config('second'),
                'migrationsDir'  => [$migrations],
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }

        $second = AdapterFactory::create(Connection::fromConfig($this->config('second')));
        $this->assertSame(['id', 'name'], array_keys($second->listColumns('', 'issue_284_run')));
        // With no size, SQLite takes the words after the type as the type name: TEXT AFTER "id"
        $sql = (string) ($second->fetchOne("SELECT sql FROM sqlite_master WHERE name = 'issue_284_run'")['sql'] ?? '');
        $this->assertStringNotContainsString('AFTER', $sql);
    }

    private function config(string $name): Config
    {
        return Config::fromArray([
            'database' => [
                'adapter' => 'sqlite',
                'dbname'  => $this->dir . '/' . $name . '.sqlite',
            ],
        ]);
    }

    private function generate(string $migrations, string $version): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => $this->config('first'),
                'migrationsDir' => [$migrations],
                'tableName'     => 'issue_284_run',
                'version'       => $version,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
