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
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function array_keys;
use function array_merge;
use function array_unique;
use function array_values;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_replace_callback;
use function sort;
use function substr_count;

/**
 * The versions are ordered part by part: 1.0.9, 1.0.11, 1.1.0. Equal versions,
 * and old class names that are the same, stop run and export before any change.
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
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
        parent::tearDown();
    }

    /**
     * The files (folder, version, table; no table: an empty version folder),
     * the timestamp option and the message. {x} is the folder x.
     */
    public static function stopProvider(): array
    {
        $same    = "') are the same version. Use one config for each set of migrations, "
            . 'each with its own log (--log-table or --log-path).';
        $folder  = 'Remove or rename one of the two version folders.';
        $collide = "') have the same old order number, so before this release only one of the two ran. "
            . 'Remove one of the two versions, or generate one of them again.';

        return [
            'same version in two folders' => [
                [['a', '1.0.0', 'issue_269_eq_a'], ['b', '1.0.0', 'issue_269_eq_b']],
                false,
                "The versions '1.0.0' (in '{a}') and '1.0.0' (in '{b}" . $same,
            ],
            'a version with a fourth part 0' => [
                [['d', '1.0.0', 'issue_269_zero'], ['d', '1.0.0.0', 'issue_269_zero']],
                false,
                "The versions '1.0.0' and '1.0.0.0' (in '{d}') are the same version. " . $folder,
            ],
            'two timestamps with the same number' => [
                [['d', '1795874588275612_one', ''], ['d', '1795874588275612_two', '']],
                true,
                "The versions '1795874588275612_one' and '1795874588275612_two' (in '{d}') are the same version. "
                . $folder,
            ],
            'old class names that are the same' => [
                [['d', '1.0.10', 'issue_269_stamp'], ['d', '1.1.0', 'issue_269_stamp']],
                false,
                "The versions '1.0.10' (in '{d}') and '1.1.0' (in '{d}" . $collide,
            ],
        ];
    }

    #[DataProvider('stopProvider')]
    public function testExportStops(array $files, bool $tsBased, string $expected): void
    {
        $base = $this->getOutputDir('issue-269-stop-export');
        $dirs = $this->writeFiles($base, $files, '_export');

        $message = null;
        ob_start();
        try {
            Migrations::export([
                'config'        => $this->config(),
                'migrationsDir' => $dirs,
                'tableName'     => '@',
                'tsBased'       => $tsBased,
            ]);
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
        } finally {
            ob_end_clean();
        }

        $this->assertSame($this->resolve($expected, $base), $message);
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

    public function testExportWithFolderTwiceInList(): void
    {
        $dir = $this->getOutputDir('issue-269-twice-export');
        $this->writeMigrationFile($dir, '1.0.0', 'issue_269_twice_export', ['id']);

        ob_start();
        try {
            Migrations::export([
                'config'        => $this->config(),
                'migrationsDir' => [$dir, $dir . '/.'],
                'tableName'     => '@',
            ]);
        } finally {
            $sql = (string) ob_get_clean();
        }

        $this->assertSame(1, substr_count($sql, 'CREATE TABLE "issue_269_twice_export"'));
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

    public function testRunStopsAndNamesVersionInLog(): void
    {
        $dir = $this->getOutputDir('issue-269-logged');
        $this->writeMigrationFile($dir, '1.0.9', 'issue_269_logged', ['id']);
        $this->writeMigrationFile($dir, '1.1.0', 'issue_269_logged', ['id', 'c']);
        $this->runMigrations([$dir]);
        $this->writeMigrationFile($dir, '1.0.10', 'issue_269_logged', ['id', 'b']);

        $message = null;
        try {
            $this->runMigrations([$dir]);
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
        }

        $this->assertSame(
            "The versions '1.0.10' (in '" . $dir . "') and '1.1.0' (in '" . $dir . "') have the same old order "
            . 'number, so before this release only one of the two ran. '
            . "The version '1.0.10' is not in the log: it did not run on this database. "
            . 'Remove it, or generate it again.',
            $message
        );
        $this->assertSame(['id', 'c'], $this->columns('issue_269_logged'));
    }

    #[DataProvider('stopProvider')]
    public function testRunStopsBeforeAnyChange(array $files, bool $tsBased, string $expected): void
    {
        $base = $this->getOutputDir('issue-269-stop-run');
        $dirs = $this->writeFiles($base, $files, '_run');

        $message = null;
        try {
            $this->runMigrations($dirs, ['tsBased' => $tsBased]);
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
        }

        $this->assertSame($this->resolve($expected, $base), $message);
        $this->assertSame(['phalcon_migrations'], $this->db->listTables(''));
        $this->assertSame([], $this->logged());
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
     * A folder that is two times in the list runs one time, as before
     */
    public function testRunWithFolderTwiceInList(): void
    {
        $dir = $this->getOutputDir('issue-269-twice');
        $this->writeMigrationFile($dir, '1.0.0', 'issue_269_twice', ['id']);

        $this->runMigrations([$dir, $dir, $dir . '/.']);

        $this->assertSame(['id'], $this->columns('issue_269_twice'));
        $this->assertSame(['1.0.0'], $this->logged());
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

    /**
     * Replaces each {x} with the folder x
     */
    private function resolve(string $message, string $base): string
    {
        return (string) preg_replace_callback(
            '/\{(\w+)\}/',
            static fn (array $match): string => $base . '/' . $match[1],
            $message
        );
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
     * Writes the files of a case and returns the folders. The suffix keeps the
     * class names of each test apart.
     */
    private function writeFiles(string $base, array $files, string $suffix): array
    {
        $dirs = [];
        foreach ($files as [$folder, $version, $table]) {
            $dir    = $base . '/' . $folder;
            $dirs[] = $dir;
            if ($table === '') {
                mkdir($dir . '/' . $version, 0755, true);
                continue;
            }

            $this->writeMigrationFile($dir, $version, $table . $suffix, ['id']);
        }

        return array_values(array_unique($dirs));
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
