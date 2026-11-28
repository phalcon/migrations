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

use function array_column;
use function array_keys;
use function array_merge;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sort;

/**
 * The versions are ordered part by part: 1.0.9, 1.0.11, 1.1.0.
 *
 * @see https://github.com/phalcon/migrations/issues/269
 */
final class Issue269Test extends AbstractTestCase
{
    private AdapterInterface $db;
    private string $dbname = '';

    protected function setUp(): void
    {
        parent::setUp();
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);

        $this->dbname = $this->getOutputDir('issue-269') . '/order.sqlite';
        $this->db     = AdapterFactory::create(Connection::fromConfig($this->config()));
    }

    protected function tearDown(): void
    {
        Migrations::resetStorage();
        parent::tearDown();
    }

    public function testExportUsesOrderOfParts(): void
    {
        $dir = $this->getOutputDir('issue-269-export');
        $this->writeVersions($dir, 'issue_269_export');
        $this->writeMigrationFile($dir, '1.1.0', 'issue_269_export_new', ['id']);

        ob_start();
        try {
            Migrations::export([
                'config'        => $this->config(),
                'migrationsDir' => [$dir],
                'tableName'     => '@',
                'version'       => '1.0.11',
            ]);
        } finally {
            $sql = (string) ob_get_clean();
        }

        $this->assertStringContainsString($this->db->getConnection()->quoteIdentifier('b'), $sql);
        $this->assertStringNotContainsString($this->db->getConnection()->quoteIdentifier('c'), $sql);
        $this->assertStringNotContainsString('issue_269_export_new', $sql);
    }

    public function testRunBackUsesOrderOfParts(): void
    {
        $dir = $this->getOutputDir('issue-269-back');
        $this->writeVersions($dir, 'issue_269_back');

        $this->runMigrations([$dir]);
        $this->runMigrations([$dir], ['version' => '1.0.11']);

        $this->assertSame(['id', 'b'], $this->columns('issue_269_back'));
        $this->assertSame(['1.0.11', '1.0.9'], $this->logged());
    }

    public function testRunUsesOrderOfParts(): void
    {
        $dir = $this->getOutputDir('issue-269-order');
        $this->writeVersions($dir, 'issue_269_order');

        $this->runMigrations([$dir]);

        $this->assertSame(['id', 'b', 'c'], $this->columns('issue_269_order'));
        $this->assertSame(['1.0.11', '1.0.9', '1.1.0'], $this->logged());
    }

    /**
     * The column names of the table
     */
    private function columns(string $table): array
    {
        return array_keys($this->db->listColumns('', $table));
    }

    private function config(): Config
    {
        return Config::fromArray([
            'database' => [
                'adapter' => 'sqlite',
                'dbname'  => $this->dbname,
            ],
        ]);
    }

    /**
     * The versions in the log, sorted as strings
     */
    private function logged(): array
    {
        $versions = array_column($this->db->fetchAll('SELECT version FROM phalcon_migrations'), 'version');
        sort($versions);

        return $versions;
    }

    private function runMigrations(array $dirs, array $options = []): void
    {
        ob_start();
        try {
            Migrations::run(array_merge([
                'config'         => $this->config(),
                'migrationsDir'  => $dirs,
                'migrationsInDb' => true,
            ], $options));
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The versions 1.0.9 (id), 1.0.11 (id, b) and 1.1.0 (id, b, c) of the
     * table. The old stamps put 1.1.0 (110) before 1.0.11 (111).
     */
    private function writeVersions(string $dir, string $table): void
    {
        $this->writeMigrationFile($dir, '1.0.9', $table, ['id']);
        $this->writeMigrationFile($dir, '1.0.11', $table, ['id', 'b']);
        $this->writeMigrationFile($dir, '1.1.0', $table, ['id', 'b', 'c']);
    }
}
