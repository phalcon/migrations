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
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection;

use function array_column;
use function ob_end_clean;
use function ob_start;
use function usort;

/**
 * A primary key of more than one column keeps the order of the key.
 *
 * @see https://github.com/phalcon/migrations/issues/286
 */
final class Issue286Test extends AbstractTestCase
{
    private AdapterInterface $db;
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);

        $this->dir = $this->getOutputDir('issue-286');
        $this->db  = AdapterFactory::create(Connection::fromConfig($this->config()));
        $this->db->execute(
            'CREATE TABLE issue_286 (a INTEGER NOT NULL, b INTEGER NOT NULL, name TEXT, PRIMARY KEY (b, a))'
        );
    }

    protected function tearDown(): void
    {
        Migrations::resetStorage();
        parent::tearDown();
    }

    public function testListIndexesGivesNoIndexForAPrimaryKeyOfOneColumn(): void
    {
        $this->db->execute('CREATE TABLE issue_286_one (id INTEGER PRIMARY KEY, name TEXT)');

        $this->assertSame([], $this->db->listIndexes('', 'issue_286_one'));
    }

    public function testListIndexesGivesThePrimaryKeyInTheOrderOfTheKey(): void
    {
        $indexes = $this->db->listIndexes('', 'issue_286');

        $this->assertArrayHasKey('PRIMARY', $indexes);
        $this->assertSame(['b', 'a'], $indexes['PRIMARY']->getColumns());
        $this->assertSame(Index::TYPE_PRIMARY, $indexes['PRIMARY']->getType());
    }

    public function testRunCreatesThePrimaryKeyInTheOrderOfTheKey(): void
    {
        $migrations = $this->dir . '/migrations';
        ob_start();
        try {
            Migrations::generate([
                'config'        => $this->config(),
                'migrationsDir' => [$migrations],
                'tableName'     => 'issue_286',
                'version'       => '1.0.0',
            ]);
            $this->db->dropTable('issue_286', '');
            Migrations::run([
                'config'         => $this->config(),
                'migrationsDir'  => [$migrations],
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }

        $this->assertSame(['b', 'a'], $this->primaryKey());
    }

    private function config(): Config
    {
        return Config::fromArray([
            'database' => [
                'adapter' => 'sqlite',
                'dbname'  => $this->dir . '/db.sqlite',
            ],
        ]);
    }

    /**
     * The columns of the primary key, in the order of the key
     */
    private function primaryKey(): array
    {
        $rows = [];
        foreach ($this->db->fetchAll('PRAGMA table_info(issue_286)') as $row) {
            if ((int) $row['pk'] > 0) {
                $rows[] = $row;
            }
        }

        usort($rows, static fn (array $first, array $second): int => (int) $first['pk'] <=> (int) $second['pk']);

        return array_column($rows, 'name');
    }
}
