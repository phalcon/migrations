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

use function array_keys;
use function ob_end_clean;
use function ob_start;

/**
 * A column with a new name at the place of a column with the same
 * definition: the morph renames it.
 *
 * @see https://github.com/phalcon/migrations/issues/285
 */
final class Issue285Test extends AbstractTestCase
{
    private AdapterInterface $db;
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);

        $this->dir = $this->getOutputDir('issue-285');
        $this->db  = AdapterFactory::create(Connection::fromConfig($this->config()));
    }

    protected function tearDown(): void
    {
        Migrations::resetStorage();
        parent::tearDown();
    }

    public function testRunRenamesTheColumn(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'issue_285', ['id', 'b'], false);
        $this->writeMigrationFile($migrations, '1.0.1', 'issue_285', ['id', 'c'], false);

        $this->runMigrations('1.0.0', $migrations);
        $this->db->execute('INSERT INTO issue_285 (id, b) VALUES (1, 5)');
        $this->runMigrations(null, $migrations);

        $this->assertSame(['id', 'c'], array_keys($this->db->listColumns('', 'issue_285')));
        $this->assertSame(5, (int) ($this->db->fetchOne('SELECT c FROM issue_285')['c'] ?? 0));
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

    private function runMigrations(?string $version, string $migrations): void
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => $this->config(),
                'migrationsDir'  => [$migrations],
                'migrationsInDb' => true,
                'version'        => $version,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
