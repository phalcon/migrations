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

namespace Phalcon\Migrations\Tests\Unit\Version;

use Phalcon\Migrations\Contracts\Exceptions\MigrationsThrowable;
use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Exception\DatabaseAdapterNotSet;
use Phalcon\Migrations\Exception\DatabaseTableNotFound;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function array_values;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function restore_error_handler;
use function set_error_handler;
use function sort;

use const E_USER_DEPRECATED;

/**
 * 6.0 uses the database log when no setting chose the log (#415), and the
 * import-log action moves the file log into the log table.
 *
 * @see https://github.com/phalcon/migrations/issues/59
 * @see https://github.com/phalcon/migrations/issues/415
 */
final class Issue59Test extends AbstractTestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);

        $this->dir = $this->getOutputDir('issue-59');
    }

    protected function tearDown(): void
    {
        Migrations::resetStorage();
        parent::tearDown();
    }

    public static function emptyFileProvider(): array
    {
        return [
            'no file'          => [null],
            'an empty file'    => [''],
            'only blank lines' => ["\n \r\n\n"],
        ];
    }

    public static function logMethodsProvider(): array
    {
        return [
            'addCurrentVersion'    => [static fn () => Migrations::addCurrentVersion([], '1.0.0')],
            'getCompletedVersions' => [static fn () => Migrations::getCompletedVersions([])],
            'getCurrentVersion'    => [static fn () => Migrations::getCurrentVersion([])],
            'removeCurrentVersion' => [static fn () => Migrations::removeCurrentVersion([], '1.0.0')],
        ];
    }

    public static function noFileLogProvider(): array
    {
        return [
            'no file'       => [null],
            'an empty file' => [''],
        ];
    }

    public function testCleanDataOnlyKeepsLogTableOfOtherCase(): void
    {
        $migrations = $this->writeVersions('issue_59_case');
        $this->quiet(fn () => Migrations::run($this->dbOptions($migrations)));

        // SQLite (and MySQL with lower_case_table_names) does not see the case of a table name
        $this->quiet(fn () => Migrations::clean($this->options($migrations, [
            'data-only'      => true,
            'log-table'      => 'PHALCON_MIGRATIONS',
            'migrationsInDb' => true,
        ])));

        $this->assertSame(['1.0.0', '1.0.1', '1.0.2'], $this->logged());
    }

    public function testCleanThenRunWithFileLog(): void
    {
        $migrations = $this->writeVersions('issue_59_clean');
        $this->quiet(fn () => Migrations::run($this->dbOptions($migrations)));
        $this->writeFileLog("1.0.0\n");

        $this->quiet(fn () => Migrations::clean($this->dbOptions($migrations)));
        $this->quiet(fn () => Migrations::run($this->dbOptions($migrations)));

        $this->assertSame(['id', 'b', 'c'], $this->columns('issue_59_clean'));
        $this->assertSame(['1.0.0', '1.0.1', '1.0.2'], $this->logged());
    }

    /**
     * SQLite does not see the case of a table name: --table with the name of the log table in
     * another case does not drop the log table
     */
    public function testCleanWithTheLogTableOfOtherCaseKeepsTheLogTable(): void
    {
        $migrations = $this->writeVersions('issue_59_case_list');
        $this->quiet(fn () => Migrations::run($this->dbOptions($migrations)));

        $error = null;
        try {
            $this->quiet(fn () => Migrations::clean($this->options($migrations, [
                'migrationsInDb' => true,
                'tableName'      => 'PHALCON_MIGRATIONS',
            ])));
        } catch (DatabaseTableNotFound $error) {
        }

        $this->assertInstanceOf(DatabaseTableNotFound::class, $error);
        $this->assertSame(['1.0.0', '1.0.1', '1.0.2'], $this->logged());
        $this->assertSame(['id', 'b', 'c'], $this->columns('issue_59_case_list'));
    }

    /**
     * SQLite does not see the case of a table name: a database with only the log table, in
     * another case, has no other table, so a dry run ignores the file log. A dry run makes no
     * log table, so it gets to this check.
     */
    public function testDryRunWithOnlyTheLogTableOfOtherCaseIgnoresFileLog(): void
    {
        $migrations = $this->writeVersions('issue_59_log_case');
        $upper      = $this->options($migrations, ['log-table' => 'PHALCON_MIGRATIONS', 'migrationsInDb' => true]);
        $this->quiet(fn () => Migrations::run($upper));
        $this->quiet(fn () => Migrations::clean($upper));
        $this->assertSame(['PHALCON_MIGRATIONS'], $this->db()->listTables(''));
        $this->writeFileLog("1.0.0\n");

        $output = $this->quiet(
            fn () => Migrations::run($this->options($migrations, ['dry' => true, 'migrationsInDb' => true]))
        );

        $this->assertStringContainsString('Version 1.0.2 will be migrated', $output);
        $this->assertStringContainsString('Dry run: no change to the database or the log', $output);
        $this->assertSame(['PHALCON_MIGRATIONS'], $this->db()->listTables(''));
    }

    public function testGenerateSkipsLogTableOfOtherCase(): void
    {
        $migrations = $this->writeVersions('issue_59_generate');
        $this->quiet(fn () => Migrations::run($this->dbOptions($migrations)));

        $generated = $this->dir . '/generated';
        $this->quiet(fn () => Migrations::generate([
            'config'        => $this->config(),
            'log-table'     => 'PHALCON_MIGRATIONS',
            'migrationsDir' => [$generated],
            'tableName'     => '@',
            'version'       => '1.0.0',
        ]));

        $this->assertFileExists($generated . '/1.0.0/issue_59_generate.php');
        $this->assertFileDoesNotExist($generated . '/1.0.0/phalcon_migrations.php');
    }

    public function testImportLogCleansLines(): void
    {
        $this->db()->execute('CREATE TABLE issue_59_live (id INTEGER NOT NULL PRIMARY KEY)');
        $file = $this->writeFileLog(" 1.0.0 \r\n\r\n1.0.1\r\n1.0.0\n");

        $this->quiet(fn () => Migrations::importLog($this->importOptions($file)));

        $this->assertSame(['1.0.0', '1.0.1'], $this->logged());
    }

    public function testImportLogCopiesVersions(): void
    {
        $this->db()->execute('CREATE TABLE issue_59_live (id INTEGER NOT NULL PRIMARY KEY)');
        $file = $this->writeFileLog("1.0.0\n1.0.1\n");

        $output = $this->quiet(fn () => Migrations::importLog($this->importOptions($file)));

        $this->assertSame(['1.0.0', '1.0.1'], $this->logged());
        $this->assertSame("1.0.0\n1.0.1\n", file_get_contents($file));
        $this->assertStringContainsString(
            "Imported 2 versions from '" . $file . "' into 'phalcon_migrations'. "
            . 'The file did not change: delete it when the database log works.',
            $output
        );
    }

    /**
     * Two databases in one process: the second import uses its own database
     */
    public function testImportLogIntoTwoDatabases(): void
    {
        $file   = $this->writeFileLog("1.0.0\n");
        $second = Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => $this->dir . '/two.sqlite'],
        ]);
        $this->db()->execute('CREATE TABLE issue_59_one (id INTEGER NOT NULL PRIMARY KEY)');
        AdapterFactory::create(Connection::fromConfig($second))
            ->execute('CREATE TABLE issue_59_two (id INTEGER NOT NULL PRIMARY KEY)');

        ob_start();
        try {
            // No resetStorage() between the two calls, as in a loop of a PHP caller
            Migrations::importLog($this->importOptions($file));
            Migrations::importLog(['config' => $second, 'log-path' => $file]);
        } finally {
            ob_end_clean();
        }

        $this->assertSame(['1.0.0'], $this->logged());
        $this->assertSame(
            ['1.0.0'],
            array_column(
                AdapterFactory::create(Connection::fromConfig($second))
                    ->fetchAll('SELECT version FROM phalcon_migrations'),
                'version'
            )
        );
    }

    public function testImportLogPrintsOneVersion(): void
    {
        $this->db()->execute('CREATE TABLE issue_59_one (id INTEGER NOT NULL PRIMARY KEY)');
        $file = $this->writeFileLog("1.0.0\n");

        $output = $this->quiet(fn () => Migrations::importLog($this->importOptions($file)));

        $this->assertStringContainsString("Imported 1 version from '" . $file . "'", $output);
    }

    public function testImportLogRefusesEmptyDatabase(): void
    {
        $file = $this->writeFileLog("1.0.0\n");

        $this->assertSame(
            "The database has no table other than the log table 'phalcon_migrations', so the file log "
            . 'is not its log. The file log was not imported.',
            $this->errorOf(fn () => Migrations::importLog($this->importOptions($file)))
        );
        $this->assertSame([], $this->logged());
    }

    #[DataProvider('emptyFileProvider')]
    public function testImportLogRefusesMissingOrEmptyFile(?string $text): void
    {
        $this->db()->execute('CREATE TABLE issue_59_live (id INTEGER NOT NULL PRIMARY KEY)');
        $file = $text === null ? $this->dir . '/migration-version' : $this->writeFileLog($text);

        $this->assertSame(
            "The file log '" . $file . "' does not exist or has no version. Nothing was imported.",
            $this->errorOf(fn () => Migrations::importLog($this->importOptions($file)))
        );
    }

    public function testImportLogRefusesTableWithLines(): void
    {
        $this->db()->execute('CREATE TABLE issue_59_live (id INTEGER NOT NULL PRIMARY KEY)');
        Migrations::addCurrentVersion(['config' => $this->config(), 'migrationsInDb' => true], '0.9.0');
        Migrations::resetStorage();
        $file = $this->writeFileLog("1.0.0\n");

        $this->assertSame(
            "The log table 'phalcon_migrations' is not empty. The file log was not imported.",
            $this->errorOf(fn () => Migrations::importLog($this->importOptions($file)))
        );
        $this->assertSame(['0.9.0'], $this->logged());
    }

    public function testImportLogUsesDefaultPath(): void
    {
        $this->db()->execute('CREATE TABLE issue_59_live (id INTEGER NOT NULL PRIMARY KEY)');
        mkdir($this->dir . '/.phalcon');
        file_put_contents($this->dir . '/.phalcon/migration-version', "1.0.0\n");

        $this->quiet(fn () => Migrations::importLog(['config' => $this->config(), 'directory' => $this->dir]));

        $this->assertSame(['1.0.0'], $this->logged());
    }

    public function testImportLogUsesLogTable(): void
    {
        $this->db()->execute('CREATE TABLE issue_59_live (id INTEGER NOT NULL PRIMARY KEY)');
        $file = $this->writeFileLog("1.0.0\n");

        $this->quiet(
            fn () => Migrations::importLog($this->importOptions($file) + ['log-table' => 'issue_59_log'])
        );

        $this->assertSame(['1.0.0'], $this->logged('issue_59_log'));
    }

    public function testImportLogWithNoConfigThrows(): void
    {
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        try {
            $error = $this->errorOf(fn () => Migrations::importLog(['log-path' => $this->writeFileLog("1.0.0\n")]));
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
        $this->assertStringStartsWith('The option config must be an object of', (string) $error);
    }

    public function testImportLogWithNoDatabaseAdapterThrows(): void
    {
        $this->expectException(DatabaseAdapterNotSet::class);

        $this->quiet(fn () => Migrations::importLog(['config' => Config::fromArray([])]));
    }

    public function testListAndCleanWithNoSettingUseTheDatabaseLog(): void
    {
        $migrations = $this->writeVersions('issue_59_list');
        $this->quiet(fn () => Migrations::run($this->dbOptions($migrations)));
        // A file log with another state: list and clean do not read it
        $file = $this->writeFileLog("1.0.0\n");

        $list = $this->quiet(fn () => Migrations::listAll($this->options($migrations, ['tsBased' => false])));
        $this->quiet(fn () => Migrations::clean($this->options($migrations)));

        $this->assertStringContainsString('│ 1.0.2                     │            Y │', $list);
        $this->assertTrue($this->db()->tableExists('phalcon_migrations'));
        $this->assertSame([], $this->logged());
        $this->assertSame(['1.0.0'], $this->fileVersions($file));
    }

    /**
     * An upgrade from 5.x with the file log and no setting: list stops as run does
     */
    public function testListWithNoSettingStopsForEmptyLogNextToFileLog(): void
    {
        $migrations = $this->writeVersions('issue_59_list_stop');
        $this->db()->execute('CREATE TABLE issue_59_list_stop (id INTEGER NOT NULL PRIMARY KEY)');
        $file = $this->writeFileLog("1.0.0\n");

        $this->assertSame(
            "The log table 'phalcon_migrations' is empty, but the file log '" . $file
            . "' has 1 version. "
            . 'If the file is the log of this database, run import-log, or set log-in-db to false '
            . '(migrationsInDb in PHP) to keep the file log. If not, delete or rename the file.',
            $this->errorOf(fn () => Migrations::listAll($this->options($migrations, ['tsBased' => false])))
        );
    }

    /**
     * A log method with no config and no migrationsInDb (the database log):
     * the config error, with no PHP warning
     */
    #[DataProvider('logMethodsProvider')]
    public function testLogMethodWithNoConfigThrows(callable $call): void
    {
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        try {
            $error = $this->errorOf($call);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
        $this->assertStringStartsWith('The option config must be an object of', (string) $error);
    }

    /**
     * 6.0 has no notice for the log
     */
    public function testNoSettingGivesNoNotice(): void
    {
        $migrations = $this->writeVersions('issue_59_notice');
        $table      = ['tableName' => 'issue_59_notice'];
        $calls      = [
            'run'            => fn () => Migrations::run($this->options($migrations)),
            'list'           => fn () => Migrations::listAll($this->options($migrations, ['tsBased' => false])),
            'clean data'     => fn () => Migrations::clean($this->options($migrations, ['data-only' => true])),
            'clean of table' => fn () => Migrations::clean($this->options($migrations, $table)),
            'clean'          => fn () => Migrations::clean($this->options($migrations)),
        ];

        foreach ($calls as $name => $call) {
            $this->assertSame([], $this->deprecations($call), $name);
            Migrations::resetStorage();
        }
    }

    public function testRunAfterImportLogRunsNewVersions(): void
    {
        $migrations = $this->writeVersions('issue_59_import');
        $this->db()->execute('CREATE TABLE issue_59_import (id INTEGER NOT NULL PRIMARY KEY)');
        $file = $this->writeFileLog("1.0.0\n");

        $this->quiet(fn () => Migrations::importLog($this->importOptions($file)));
        $this->quiet(fn () => Migrations::run($this->dbOptions($migrations)));

        $this->assertSame(['id', 'b', 'c'], $this->columns('issue_59_import'));
        $this->assertSame(['1.0.0', '1.0.1', '1.0.2'], $this->logged());
    }

    public function testRunStopsForEmptyLogNextToFileLog(): void
    {
        $migrations = $this->writeVersions('issue_59_stop');
        $this->db()->execute('CREATE TABLE issue_59_stop (id INTEGER NOT NULL PRIMARY KEY)');
        $file = $this->writeFileLog("1.0.0\n");

        $this->assertSame(
            "The log table 'phalcon_migrations' is empty, but the file log '" . $file
            . "' has 1 version. "
            . 'If the file is the log of this database, run import-log, or set log-in-db to false '
            . '(migrationsInDb in PHP) to keep the file log. If not, delete or rename the file.',
            $this->errorOf(fn () => Migrations::run($this->dbOptions($migrations)))
        );
        $this->assertSame([], $this->logged());
        $this->assertSame(['id'], $this->columns('issue_59_stop'));
    }

    public function testRunStopsWithDefaultPath(): void
    {
        $migrations = $this->writeVersions('issue_59_default');
        $this->db()->execute('CREATE TABLE issue_59_default (id INTEGER NOT NULL PRIMARY KEY)');
        mkdir($this->dir . '/.phalcon');
        file_put_contents($this->dir . '/.phalcon/migration-version', "1.0.0\n");
        $options = [
            'config'         => $this->config(),
            'directory'      => $this->dir,
            'migrationsDir'  => [$migrations],
            'migrationsInDb' => true,
        ];

        $this->assertSame(
            "The log table 'phalcon_migrations' is empty, but the file log '" . $this->dir
            . "/.phalcon/migration-version' has 1 version. "
            . 'If the file is the log of this database, run import-log, or set log-in-db to false '
            . '(migrationsInDb in PHP) to keep the file log. If not, delete or rename the file.',
            $this->errorOf(fn () => Migrations::run($options))
        );
    }

    public function testRunWithDatabaseLogThenFileLog(): void
    {
        $migrations = $this->writeVersions('issue_59_switch');

        // Two runs in one process: the second run has its own log
        ob_start();
        try {
            Migrations::run($this->dbOptions($migrations));
            Migrations::run($this->options($migrations, ['migrationsInDb' => false]));
        } finally {
            ob_end_clean();
        }

        $this->assertSame(['1.0.0', '1.0.1', '1.0.2'], $this->logged());
        $this->assertSame(
            ['1.0.0', '1.0.1', '1.0.2'],
            $this->fileVersions($this->dir . '/migration-version')
        );
    }

    public function testRunWithEmptyDatabaseIgnoresFileLog(): void
    {
        $migrations = $this->writeVersions('issue_59_empty');
        $this->writeFileLog("1.0.0\n");

        $this->quiet(fn () => Migrations::run($this->dbOptions($migrations)));

        $this->assertSame(['id', 'b', 'c'], $this->columns('issue_59_empty'));
        $this->assertSame(['1.0.0', '1.0.1', '1.0.2'], $this->logged());
    }

    #[DataProvider('noFileLogProvider')]
    public function testRunWithNoFileLogRunsAsToday(?string $text): void
    {
        $migrations = $this->writeVersions('issue_59_nofile');
        $this->db()->execute('CREATE TABLE issue_59_nofile (id INTEGER NOT NULL PRIMARY KEY)');
        if ($text !== null) {
            $this->writeFileLog($text);
        }

        $this->quiet(fn () => Migrations::run($this->dbOptions($migrations)));

        $this->assertSame(['id', 'b', 'c'], $this->columns('issue_59_nofile'));
    }

    /**
     * An upgrade from 5.x with the file log and no setting: run stops before a change
     */
    public function testRunWithNoSettingStopsForEmptyLogNextToFileLog(): void
    {
        $migrations = $this->writeVersions('issue_59_upgrade');
        $this->db()->execute('CREATE TABLE issue_59_upgrade (id INTEGER NOT NULL PRIMARY KEY)');
        $file = $this->writeFileLog("1.0.0\n");

        $this->assertSame(
            "The log table 'phalcon_migrations' is empty, but the file log '" . $file
            . "' has 1 version. "
            . 'If the file is the log of this database, run import-log, or set log-in-db to false '
            . '(migrationsInDb in PHP) to keep the file log. If not, delete or rename the file.',
            $this->errorOf(fn () => Migrations::run($this->options($migrations)))
        );
        $this->assertSame([], $this->logged());
        $this->assertSame(['id'], $this->columns('issue_59_upgrade'));
    }

    public function testRunWithNoSettingUsesTheDatabaseLog(): void
    {
        $migrations = $this->writeVersions('issue_59_default');

        $this->quiet(fn () => Migrations::run($this->options($migrations)));

        $this->assertSame(['1.0.0', '1.0.1', '1.0.2'], $this->logged());
        $this->assertFileDoesNotExist($this->dir . '/migration-version');
    }

    public function testRunWithSqliteSequenceOnlyIgnoresFileLog(): void
    {
        // A table with AUTOINCREMENT makes sqlite_sequence, and the table stays after the drop
        $db = $this->db();
        $db->execute('CREATE TABLE issue_59_auto (id INTEGER PRIMARY KEY AUTOINCREMENT)');
        $db->execute('DROP TABLE issue_59_auto');
        $this->assertSame(
            [['name' => 'sqlite_sequence']],
            $db->fetchAll("SELECT name FROM sqlite_master WHERE type = 'table'")
        );
        $migrations = $this->writeVersions('issue_59_sequence');
        $file       = $this->writeFileLog("1.0.0\n");

        $error = $this->errorOf(fn () => Migrations::importLog($this->importOptions($file)));
        $this->quiet(fn () => Migrations::run($this->dbOptions($migrations)));

        $this->assertStringStartsWith('The database has no table other than the log table', (string) $error);
        $this->assertSame(['id', 'b', 'c'], $this->columns('issue_59_sequence'));
    }

    /**
     * The column names of the table
     */
    private function columns(string $table): array
    {
        return array_keys($this->db()->listColumns('', $table));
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

    private function db(): AdapterInterface
    {
        return AdapterFactory::create(Connection::fromConfig($this->config()));
    }

    /**
     * The options of a run with the database log, and the file log in the
     * output folder
     */
    private function dbOptions(string $migrations): array
    {
        return $this->options($migrations, ['migrationsInDb' => true]);
    }

    /**
     * The E_USER_DEPRECATED messages of the call
     */
    private function deprecations(callable $run): array
    {
        $messages = [];
        set_error_handler(
            static function (int $level, string $message) use (&$messages): bool {
                if ($level !== E_USER_DEPRECATED) {
                    return false;
                }

                $messages[] = $message;

                return true;
            }
        );
        ob_start();
        try {
            $run();
        } finally {
            ob_end_clean();
            restore_error_handler();
        }

        return $messages;
    }

    /**
     * The message of the error of the package that the call throws, or null
     */
    private function errorOf(callable $run): ?string
    {
        try {
            $this->quiet($run);
        } catch (MigrationsThrowable $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * The versions of a file log, sorted
     */
    private function fileVersions(string $file): array
    {
        $versions = array_values(array_filter(array_map('trim', explode("\n", (string) file_get_contents($file)))));
        sort($versions);

        return $versions;
    }

    /**
     * The options of import-log, with the file log
     */
    private function importOptions(string $file): array
    {
        return ['config' => $this->config(), 'log-path' => $file];
    }

    /**
     * The versions in the log table, sorted as strings
     */
    private function logged(string $table = 'phalcon_migrations'): array
    {
        $db = $this->db();
        if (!$db->tableExists($table)) {
            return [];
        }

        $versions = array_column($db->fetchAll('SELECT version FROM ' . $table), 'version');
        sort($versions);

        return $versions;
    }

    /**
     * The options of a call, with the file log in the output folder
     */
    private function options(string $migrations, array $options = []): array
    {
        return array_merge([
            'config'        => $this->config(),
            'log-path'      => $this->dir . '/migration-version',
            'migrationsDir' => [$migrations],
        ], $options);
    }

    /**
     * The output of the call
     */
    private function quiet(callable $run): string
    {
        ob_start();
        try {
            $run();
        } finally {
            $output = (string) ob_get_clean();
            Migrations::resetStorage();
        }

        return $output;
    }

    /**
     * Writes the file log, and returns its path
     */
    private function writeFileLog(string $text): string
    {
        $file = $this->dir . '/migration-version';
        file_put_contents($file, $text);

        return $file;
    }

    /**
     * Three versions of the table, and the folder of the versions
     */
    private function writeVersions(string $table): string
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', $table, ['id']);
        $this->writeMigrationFile($migrations, '1.0.1', $table, ['id', 'b']);
        $this->writeMigrationFile($migrations, '1.0.2', $table, ['id', 'b', 'c']);

        return $migrations;
    }
}
