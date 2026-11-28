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
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection;

use function ob_end_clean;
use function ob_start;

/**
 * The SQLite internal tables (sqlite_sequence) are not tables of the user.
 *
 * @see https://github.com/phalcon/migrations/issues/279
 */
final class Issue279Test extends AbstractTestCase
{
    private AdapterInterface $db;
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);

        $this->dir = $this->getOutputDir('issue-279');
        $this->db  = AdapterFactory::create(Connection::fromConfig($this->config('first')));
        // An AUTOINCREMENT table: SQLite makes the internal table sqlite_sequence
        $this->db->execute('CREATE TABLE issue_279_auto (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
        $this->db->execute("INSERT INTO issue_279_auto (name) VALUES ('a')");
    }

    protected function tearDown(): void
    {
        Migrations::resetStorage();
        parent::tearDown();
    }

    public function testCleanDropsTheTables(): void
    {
        ob_start();
        try {
            Migrations::clean([
                'config'         => $this->config('first'),
                'directory'      => $this->dir,
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }

        $this->assertFalse($this->db->tableExists('issue_279_auto'));
    }

    public function testGenerateLeavesOutTheInternalTables(): void
    {
        $migrations = $this->dir . '/migrations';
        ob_start();
        try {
            Migrations::generate([
                'config'        => $this->config('first'),
                'migrationsDir' => [$migrations],
                'tableName'     => '@',
                'version'       => '1.0.0',
            ]);

            // The migrations run on a new database
            Migrations::run([
                'config'         => $this->config('second'),
                'migrationsDir'  => [$migrations],
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }

        $this->assertFileExists($migrations . '/1.0.0/issue_279_auto.php');
        $this->assertFileDoesNotExist($migrations . '/1.0.0/sqlite_sequence.php');
        $second = AdapterFactory::create(Connection::fromConfig($this->config('second')));
        $this->assertTrue($second->tableExists('issue_279_auto'));
    }

    public function testListTablesLeavesOutTheInternalTables(): void
    {
        $this->assertSame(['issue_279_auto'], $this->db->listTables(''));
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
}
