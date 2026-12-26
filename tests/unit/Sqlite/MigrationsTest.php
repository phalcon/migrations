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

use PDOException;
use Phalcon\Migrations\Console\Color;
use Phalcon\Migrations\Contracts\Exceptions\MigrationsThrowable;
use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Exception\DatabaseAdapterNotSet;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Tests\Fakes\Utils\FakeStdinWrapper;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Throwable;

use function array_column;
use function array_keys;
use function array_map;
use function file_get_contents;
use function file_put_contents;
use function fileperms;
use function glob;
use function is_dir;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function restore_error_handler;
use function set_error_handler;
use function sort;
use function sprintf;
use function str_pad;
use function str_repeat;
use function stream_wrapper_register;
use function stream_wrapper_restore;
use function stream_wrapper_unregister;
use function strlen;
use function substr_count;

/**
 * The actions of Migrations on SQLite: the checks of the options, the table
 * names and prefixes, and the cases of export, generate, list and run.
 */
use const DIRECTORY_SEPARATOR;

final class MigrationsTest extends AbstractTestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);

        $this->dir = $this->getOutputDir('sqlite-migrations');
    }

    protected function tearDown(): void
    {
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
        $this->removeDir($this->dir);
        parent::tearDown();
    }

    /**
     * The action and its other options
     */
    public static function actionProvider(): array
    {
        return [
            'clean'  => ['clean', []],
            'export' => ['export', []],
            'list'   => ['listAll', ['tsBased' => false]],
            'run'    => ['run', []],
        ];
    }

    /**
     * Each action, and its other options
     */
    public static function everyActionProvider(): array
    {
        return [
            'clean'      => ['clean', []],
            'export'     => ['export', []],
            'generate'   => ['generate', []],
            'import-log' => ['importLog', []],
            'list'       => ['listAll', ['tsBased' => false]],
            'run'        => ['run', []],
        ];
    }

    /**
     * The action, its other options, and the folder as a text (not in a list)
     */
    public static function missingFolderProvider(): array
    {
        return [
            'export'      => ['export', [], false],
            'list'        => ['listAll', ['tsBased' => false], false],
            'run'         => ['run', ['migrationsInDb' => true], false],
            'run, a text' => ['run', ['migrationsInDb' => true], true],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: mixed, 2: string}>
     */
    public static function notBoolProvider(): array
    {
        return [
            'dry, a text'         => ['dry', 'false', "'false'"],
            'verbose, a text'     => ['verbose', 'no', "'no'"],
            'verbose, an integer' => ['verbose', 1, '1'],
        ];
    }

    public static function shortVersionFolderProvider(): array
    {
        return [
            'export'   => ['export', []],
            'generate' => ['generate', ['tableName' => '@']],
            'list'     => ['listAll', ['migrationsInDb' => true, 'tsBased' => false]],
            'run'      => ['run', ['migrationsInDb' => true]],
        ];
    }

    /**
     * The folder name, the timestamped flag, and the start in the message
     */
    public static function startVersionProvider(): array
    {
        return [
            '0.0.0'       => ['0.0.0', false, '0.0.0'],
            '0.0.0.0'     => ['0.0.0.0', false, '0.0.0'],
            'timestamped' => ['0000000_add', true, '0000000_0'],
        ];
    }

    /**
     * The value of tsBased, and the version that list and run read
     *
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function tsBasedProvider(): array
    {
        return [
            'true'       => [true, '1795874588275612_one'],
            'integer 1'  => [1, '1795874588275612_one'],
            'text 1'     => ['1', '1795874588275612_one'],
            'false'      => [false, '1.0.0'],
            'integer 0'  => [0, '1.0.0'],
            'text 0'     => ['0', '1.0.0'],
            'empty text' => ['', '1.0.0'],
            'null'       => [null, '1.0.0'],
        ];
    }

    /**
     * The value of exportData, and the value in the message
     */
    public static function wrongExportDataProvider(): array
    {
        return [
            'text'     => ['alway', "'alway'"],
            'no value' => [true, 'true'],
        ];
    }

    /**
     * Many actions in one process: each action starts with the default state
     * of the model and of the log (decision D4.3). The config has no adapter,
     * so each action stops early.
     *
     * @see https://github.com/phalcon/migrations/issues/331
     */
    #[DataProvider('everyActionProvider')]
    public function testActionResetsTheStaticState(string $action, array $options): void
    {
        Migration::setMigrationPath($this->dir . '/old');
        Migration::setMigrationsDirs([$this->dir . '/old']);
        Migration::setNamespace('App\\Old');
        Migration::setSkipAutoIncrement(false);
        Migration::setTruncate(true);
        $this->setStatic(Migrations::class, 'storage', $this->dir . '/old.log');

        try {
            $this->quiet(fn () => [Migrations::class, $action]($options + [
                'config'        => Config::fromArray([]),
                'migrationsDir' => [$this->dir . '/migrations'],
                'tableName'     => '@',
            ]));
        } catch (Throwable) {
        }

        $this->assertSame(
            [
                'migrationPath'  => '',
                'migrationsDirs' => [],
                'namespace'      => '',
                'skipAI'         => true,
                'truncate'       => false,
                'storage'        => null,
            ],
            [
                'migrationPath'  => $this->getStatic(Migration::class, 'migrationPath'),
                'migrationsDirs' => $this->getStatic(Migration::class, 'migrationsDirs'),
                'namespace'      => $this->getStatic(Migration::class, 'namespace'),
                'skipAI'         => $this->getStatic(Migration::class, 'skipAI'),
                'truncate'       => $this->getStatic(Migration::class, 'truncate'),
                'storage'        => $this->getStatic(Migrations::class, 'storage'),
            ]
        );
    }

    #[DataProvider('missingFolderProvider')]
    public function testActionWithMissingFolderThrows(string $action, array $options, bool $asText): void
    {
        $missing = $this->dir . '/missing';
        $options += ['config' => $this->config(), 'migrationsDir' => $asText ? $missing : [$missing]];

        $this->assertSame(
            'Migrations directory was not found.',
            $this->errorOf(fn () => [Migrations::class, $action]($options))
        );
    }

    #[DataProvider('everyActionProvider')]
    public function testActionWithNoConfigThrows(string $action, array $options): void
    {
        $options += ['config' => null];

        $this->assertSame(
            'The option config must be an object of Phalcon\Migrations\Utils\Config (Config::fromArray())',
            $this->errorOf(fn () => [Migrations::class, $action]($options))
        );
    }

    #[DataProvider('actionProvider')]
    public function testActionWithNoDatabaseAdapterThrows(string $action, array $options): void
    {
        $options += ['config' => Config::fromArray([])];

        $this->expectException(DatabaseAdapterNotSet::class);

        $this->quiet(fn () => [Migrations::class, $action]($options));
    }

    /**
     * #314: the tool reads the folder "1.1" as the version 1.1.0, and the
     * folder "1.1.0" does not exist. The action stops before any change.
     */
    #[DataProvider('shortVersionFolderProvider')]
    public function testActionWithVersionFolderOfShortNameThrows(string $action, array $options): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'probe_a', ['id'], false);
        $this->writeMigrationFile($migrations, '1.1', 'probe_b', ['id'], false);
        $options += ['config' => $this->config(), 'migrationsDir' => [$migrations]];

        $this->assertSame(
            "The name of the version folder '1.1' (in '" . $migrations . "') is not a full version."
            . " Rename the folder to '1.1.0'.",
            $this->errorOf(fn () => [Migrations::class, $action]($options))
        );
        $this->assertNotContains('probe_a', $this->db()->listTables(''));
    }

    public function testCleanDataOnlyPrintsEachTable(): void
    {
        $this->db()->execute('CREATE TABLE "mig_rows" ("id" INTEGER)');

        $output = $this->quiet(fn () => Migrations::clean([
            'config'         => $this->config(),
            'migrationsInDb' => true,
            'data-only'      => true,
        ]));

        $this->assertSame(Color::success('The data of table mig_rows was deleted') . PHP_EOL, $output);
    }

    public function testCleanPrintsEachTableAndUsesTheLogOfThisCall(): void
    {
        $first      = $this->dir . '/first.log';
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_clean', ['id'], false);

        // No reset of the storage between the two calls: clean() uses the log of its options
        ob_start();
        Migrations::run([
            'config'         => $this->config(),
            'migrationsDir'  => [$migrations],
            'migrationsInDb' => false,
            'log-path'       => $first,
        ]);
        ob_end_clean();
        $second = $this->dir . '/second.log';
        file_put_contents($second, '1.0.0');
        $output = $this->quiet(fn () => Migrations::clean([
            'config'         => $this->config(),
            'migrationsInDb' => false,
            'log-path'       => $second,
        ]));
        $data = $this->quiet(fn () => Migrations::clean([
            'config'         => $this->config(),
            'migrationsInDb' => false,
            'log-path'       => $second,
            'data-only'      => true,
        ]));

        $this->assertSame(
            Color::success('Table mig_clean was dropped') . PHP_EOL
            . Color::info('The migrations log was reset') . PHP_EOL,
            $output
        );
        $this->assertSame('', $data);
        $this->assertSame('1.0.0', file_get_contents($first));
        $this->assertSame('', file_get_contents($second));
    }

    public function testCreateLogTableMakesTheColumnsOfTheLog(): void
    {
        // The database log of the config is the storage
        Migrations::getCompletedVersions(['config' => $this->config(), 'migrationsInDb' => true]);

        Migrations::createLogTable('mig_other_log');

        $columns = $this->db()->listColumns('', 'mig_other_log');
        $this->assertSame(['version', 'start_time', 'end_time'], array_keys($columns));
        $this->assertTrue($columns['start_time']->isNotNull());
        $this->assertTrue($columns['end_time']->isNotNull());
    }

    public function testExportLeavesOutFileWithNoMorph(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_users', ['id'], false);
        // A file that only adds rows has no definition of a table
        file_put_contents(
            $migrations . '/1.0.0/mig_seed.php',
            "<?php\n\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function up(): void\n    {\n    }\n};\n"
        );

        $sql = $this->export($migrations, []);

        $this->assertStringContainsString('CREATE TABLE "mig_users"', $sql);
        $this->assertStringNotContainsString('mig_seed', $sql);
    }

    public function testExportOfFolderWithNoVersionsPrintsNothing(): void
    {
        $migrations = $this->dir . '/migrations';
        mkdir($migrations);

        $this->assertSame('', $this->export($migrations, []));
    }

    public function testExportOfFolderWithSeparatorAtTheEnd(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_export_slash', ['id'], false);

        $output = $this->export($migrations . '/', []);

        $this->assertStringContainsString('CREATE TABLE "mig_export_slash"', $output);
    }

    /**
     * One CREATE TABLE for each table: the newest definition of all the folders
     *
     * @see https://github.com/phalcon/migrations/issues/330
     */
    public function testExportOfTwoFoldersGivesOneTableForEachTable(): void
    {
        $first  = $this->dir . '/a';
        $second = $this->dir . '/b';
        $this->writeMigrationFile($first, '1.0.0', 'mig_two_folders', ['id'], false);
        $this->writeMigrationFile($second, '1.0.1', 'mig_two_folders', ['id', 'name'], false);

        $output = $this->quiet(fn () => Migrations::export([
            'config'        => $this->config(),
            'migrationsDir' => [$first, $second],
        ]));

        $this->assertSame(1, substr_count($output, 'CREATE TABLE "mig_two_folders"'));
        $this->assertStringContainsString('"name"', $output);
    }

    public function testExportUsesTheAdapterOfItsConfig(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_export_adapter', ['id'], false);
        // The model has the adapter of another database (MySQL) from an earlier call
        Migration::setup(Config::fromArray([
            'database' => [
                'adapter'  => 'mysql',
                'host'     => $_ENV['MYSQL_TEST_DB_HOST'],
                'port'     => $_ENV['MYSQL_TEST_DB_PORT'],
                'username' => $_ENV['MYSQL_TEST_DB_USER'],
                'password' => $_ENV['MYSQL_TEST_DB_PASSWORD'],
                'dbname'   => $_ENV['MYSQL_TEST_DB_DATABASE'],
            ],
        ]));

        $output = $this->export($migrations, []);

        $this->assertStringContainsString('CREATE TABLE "mig_export_adapter"', $output);
    }

    public function testExportWithTableNamePrintsOnlyThatTable(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_a', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_b', ['id'], false);

        $sql = $this->export($migrations, ['tableName' => 'mig_b']);

        $this->assertStringContainsString('CREATE TABLE "mig_b"', $sql);
        $this->assertStringNotContainsString('mig_a', $sql);
    }

    /**
     * The newest file of a table is in the old format (a named class): the
     * first generate writes one new version in the new format, and the next
     * generate writes nothing
     *
     * @see https://github.com/phalcon/migrations/issues/337
     */
    public function testGenerateAfterOldFormatFileWritesOneNewVersion(): void
    {
        $this->db()->execute('CREATE TABLE "mig_old_format" ("id" INTEGER NOT NULL PRIMARY KEY)');
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_old_format', ['id']);
        $options = ['config' => $this->config(), 'migrationsDir' => [$migrations], 'tableName' => '@'];

        $this->quiet(fn () => Migrations::generate($options));
        $output = $this->quiet(fn () => Migrations::generate($options));

        $this->assertStringContainsString(
            'return new class extends Migration',
            (string) file_get_contents($migrations . '/1.0.1/mig_old_format.php')
        );
        $this->assertStringContainsString('Nothing to generate: no table changed since the last version', $output);
        $this->assertDirectoryDoesNotExist($migrations . '/1.0.2');
    }

    public function testGenerateComparesWithNewestVersionOfTable(): void
    {
        $this->db()->execute('CREATE TABLE "mig_newest" ("id" INTEGER NOT NULL)');
        $migrations = $this->dir . '/migrations';
        $options    = ['config' => $this->config(), 'migrationsDir' => [$migrations], 'tableName' => '@'];
        $this->quiet(fn () => Migrations::generate($options));
        $this->db()->execute('ALTER TABLE "mig_newest" ADD COLUMN "b" INTEGER');
        $this->quiet(fn () => Migrations::generate($options));

        // The table is the same as in 1.0.1, not as in 1.0.0
        $output = $this->quiet(fn () => Migrations::generate($options));

        $this->assertStringContainsString('Nothing to generate: no table changed since the last version', $output);
        $this->assertDirectoryDoesNotExist($migrations . '/1.0.2');
    }

    /**
     * A dry run with force does not write over the files of the version
     */
    public function testGenerateDryWithForceKeepsTheFilesOfTheVersion(): void
    {
        $this->db()->execute('CREATE TABLE "mig_dry_force" ("id" INTEGER NOT NULL)');
        $migrations = $this->dir . '/migrations';
        $options    = [
            'config'        => $this->config(),
            'migrationsDir' => [$migrations],
            'tableName'     => '@',
            'version'       => '1.0.0',
        ];
        $this->quiet(fn () => Migrations::generate($options));
        $before = file_get_contents($migrations . '/1.0.0/mig_dry_force.php');
        $this->db()->execute('ALTER TABLE "mig_dry_force" ADD COLUMN "name" TEXT');

        $output = $this->quiet(fn () => Migrations::generate($options + ['force' => true, 'dry' => true]));

        $this->assertSame($before, file_get_contents($migrations . '/1.0.0/mig_dry_force.php'));
        $this->assertStringNotContainsString('successfully generated', $output);
    }

    public function testGenerateOfEmptyDatabasePrintsNothingToGenerate(): void
    {
        $output = $this->quiet(fn () => Migrations::generate([
            'config'        => $this->config(),
            'migrationsDir' => [$this->dir . '/migrations'],
            'tableName'     => '@',
        ]));

        $this->assertSame(Color::info('Nothing to generate. You should create tables first.') . PHP_EOL, $output);
    }

    public function testGenerateOfPrefixOfEmptyDatabaseInDryRun(): void
    {
        $migrations = $this->dir . '/migrations';

        $output = $this->quiet(fn () => Migrations::generate([
            'config'        => $this->config(),
            'migrationsDir' => [$migrations],
            'tableName'     => 'shop_*',
            'dry'           => true,
        ]));

        // A dry run makes no folder. The dry run also prints the SQL.
        $this->assertStringEndsWith(
            Color::info('No one table is created. You should create tables first.') . PHP_EOL,
            $output
        );
        $this->assertDirectoryDoesNotExist($migrations . '/1.0.0');
    }

    public function testGeneratePrintsTheVersion(): void
    {
        $this->db()->execute('CREATE TABLE "mig_gen_a" ("id" INTEGER NOT NULL)');
        $this->db()->execute('CREATE TABLE "mig_gen_b" ("id" INTEGER NOT NULL)');
        $migrations = $this->dir . '/migrations';

        $output = $this->quiet(fn () => Migrations::generate([
            'config'        => $this->config(),
            'migrationsDir' => $migrations,
            'tableName'     => '@',
        ]));
        // The folder as a text: the compare finds the version of the first call. With a text,
        // the next version is 1.0.0 again (#364), so "force" writes over it.
        $again = $this->quiet(fn () => Migrations::generate([
            'config'        => $this->config(),
            'migrationsDir' => $migrations,
            'tableName'     => '@',
            'force'         => true,
        ]));

        $this->assertSame(Color::success('Version 1.0.0 was successfully generated') . PHP_EOL, $output);
        $this->assertSame(
            Color::info('Nothing to generate: no table changed since the last version') . PHP_EOL,
            $again
        );
    }

    /**
     * A change of a name with Migration_ in it is a change
     *
     * @see https://github.com/phalcon/migrations/issues/337
     */
    public function testGenerateSeesChangeOfNameWithMigrationInIt(): void
    {
        $this->db()->execute('CREATE TABLE "mig_names" ("id" INTEGER NOT NULL, "Migration_a" INTEGER)');
        $migrations = $this->dir . '/migrations';
        $options    = ['config' => $this->config(), 'migrationsDir' => [$migrations], 'tableName' => '@'];
        $this->quiet(fn () => Migrations::generate($options));
        $this->db()->execute('ALTER TABLE "mig_names" RENAME COLUMN "Migration_a" TO "Migration_b"');

        $this->quiet(fn () => Migrations::generate($options));

        $this->assertFileExists($migrations . '/1.0.1/mig_names.php');
        $this->assertStringContainsString(
            "'Migration_b'",
            (string) file_get_contents($migrations . '/1.0.1/mig_names.php')
        );
    }

    public function testGenerateSkipsMissingFirstFolderOfList(): void
    {
        $this->db()->execute('CREATE TABLE mig_gen_first (id INTEGER NOT NULL PRIMARY KEY)');
        $missing = $this->dir . '/missing';
        $folder  = $this->dir . '/folder';
        $this->quiet(fn () => Migrations::generate([
            'config'        => $this->config(),
            'migrationsDir' => [$folder],
            'tableName'     => '@',
            'tsBased'       => true,
        ]));

        // The answer 1 selects the folder that exists. Timestamped: an incremental version
        // stops on the missing folder (#364).
        FakeStdinWrapper::$input = "1\n";
        stream_wrapper_unregister('php');
        stream_wrapper_register('php', FakeStdinWrapper::class);
        try {
            $output = $this->quiet(fn () => Migrations::generate([
                'config'        => $this->config(),
                'migrationsDir' => [$missing, $folder],
                'tableName'     => '@',
                'tsBased'       => true,
            ]));
        } finally {
            stream_wrapper_restore('php');
        }

        $this->assertStringContainsString('Nothing to generate: no table changed since the last version', $output);
    }

    public function testGenerateSkipsMissingFolderOfList(): void
    {
        $this->db()->execute('CREATE TABLE mig_gen (id INTEGER NOT NULL PRIMARY KEY)');
        $first   = $this->dir . '/first';
        $second  = $this->dir . '/second';
        $options = ['config' => $this->config(), 'tableName' => '@', 'tsBased' => true];
        $this->quiet(fn () => Migrations::generate($options + ['migrationsDir' => [$first]]));

        // The second folder is not made yet. The answer 0 selects the first folder.
        FakeStdinWrapper::$input = "0\n";
        stream_wrapper_unregister('php');
        stream_wrapper_register('php', FakeStdinWrapper::class);
        try {
            $output = $this->quiet(fn () => Migrations::generate($options + ['migrationsDir' => [$first, $second]]));
        } finally {
            stream_wrapper_restore('php');
        }

        $this->assertStringContainsString('Nothing to generate: no table changed since the last version', $output);
        $this->assertCount(1, (array) glob($first . '/*'));
        $this->assertDirectoryDoesNotExist($second);
    }

    /**
     * A description is a part of a timestamped version only: with no ts-based,
     * generate stops and writes nothing (decision D5.1)
     *
     * @see https://github.com/phalcon/migrations/issues/333
     */
    public function testGenerateWithDescrAndNoTsBasedThrows(): void
    {
        $this->db()->execute('CREATE TABLE "mig_descr" ("id" INTEGER NOT NULL)');
        $migrations = $this->dir . '/migrations';

        $this->assertSame(
            "The option descr needs ts-based: a description is a part of a timestamped version only."
            . ' Set ts-based, or remove descr.',
            $this->errorOf(fn () => Migrations::generate([
                'config'        => $this->config(),
                'migrationsDir' => [$migrations],
                'tableName'     => '@',
                'descr'         => 'add_users',
            ]))
        );
        $this->assertDirectoryDoesNotExist($migrations);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/334
     */
    public function testGenerateWithDescrOfWrongFormThrows(): void
    {
        $migrations = $this->dir . '/migrations';

        $this->assertSame(
            "The description 'Add-Users' is not valid: use lower case letters and digits, in groups with _"
            . ' between them (for example add_users)',
            $this->errorOf(fn () => Migrations::generate([
                'config'        => $this->config(),
                'migrationsDir' => [$migrations],
                'tableName'     => '@',
                'tsBased'       => true,
                'descr'         => 'Add-Users',
            ]))
        );
        $this->assertDirectoryDoesNotExist($migrations);
    }

    /**
     * With dry and verbose, dry wins: no files, and the SQL
     */
    public function testGenerateWithDryAndVerboseWritesNoFiles(): void
    {
        $this->db()->execute('CREATE TABLE "mig_dry_verbose" ("id" INTEGER NOT NULL)');
        $migrations = $this->dir . '/migrations';

        $output = $this->quiet(fn () => Migrations::generate([
            'config'        => $this->config(),
            'migrationsDir' => [$migrations],
            'tableName'     => '@',
            'dry'           => true,
            'verbose'       => true,
        ]));

        $this->assertDirectoryDoesNotExist($migrations . '/1.0.0');
        $this->assertStringContainsString('PRAGMA "main".table_info("mig_dry_verbose")', $output);
    }

    /**
     * dry and verbose accept only true or false: a text such as 'no' is not false
     */
    #[DataProvider('notBoolProvider')]
    public function testGenerateWithDryOrVerboseNotBoolThrows(string $option, mixed $value, string $shown): void
    {
        $migrations = $this->dir . '/migrations';

        $this->assertSame(
            'The option ' . $option . ' accepts only true or false, not ' . $shown,
            $this->errorOf(fn () => Migrations::generate([
                'config'        => $this->config(),
                'migrationsDir' => [$migrations],
                'tableName'     => '@',
                $option         => $value,
            ]))
        );
        $this->assertDirectoryDoesNotExist($migrations);
    }

    /**
     * A wrong text, and --data with no value (true)
     *
     * @see https://github.com/phalcon/migrations/issues/334
     */
    #[DataProvider('wrongExportDataProvider')]
    public function testGenerateWithExportDataOfWrongValueThrows(bool|string $exportData, string $shown): void
    {
        $migrations = $this->dir . '/migrations';

        $this->assertSame(
            'The option data (exportData) accepts only always or oncreate, not ' . $shown,
            $this->errorOf(fn () => Migrations::generate([
                'config'        => $this->config(),
                'migrationsDir' => [$migrations],
                'tableName'     => '@',
                'exportData'    => $exportData,
            ]))
        );
        $this->assertDirectoryDoesNotExist($migrations);
    }

    public function testGenerateWithNoDatabaseAdapterThrows(): void
    {
        $migrations = $this->dir . '/migrations';

        try {
            $this->quiet(fn () => Migrations::generate([
                'config'        => Config::fromArray([]),
                'migrationsDir' => [$migrations],
                'tableName'     => '@',
            ]));
            $this->fail('No exception for a config with no database adapter');
        } catch (DatabaseAdapterNotSet $exception) {
            $this->assertSame(DatabaseAdapterNotSet::class, $exception::class);
        }

        $this->assertDirectoryDoesNotExist($migrations . '/1.0.0');
    }

    public function testGenerateWithPrefixGeneratesTablesOfPrefix(): void
    {
        $db = $this->db();
        foreach (['shop_items', 'shop_orders', 'users'] as $table) {
            $db->execute('CREATE TABLE ' . $table . ' (id INTEGER NOT NULL PRIMARY KEY)');
        }
        $migrations = $this->dir . '/migrations';

        $this->quiet(fn () => Migrations::generate([
            'config'        => $this->config(),
            'migrationsDir' => [$migrations],
            'tableName'     => 'shop_*',
            'version'       => '1.0.0',
        ]));

        $this->assertFileExists($migrations . '/1.0.0/shop_items.php');
        $this->assertFileExists($migrations . '/1.0.0/shop_orders.php');
        $this->assertFileDoesNotExist($migrations . '/1.0.0/users.php');
    }

    /**
     * verbose shows the SQL: it is not a dry run
     */
    public function testGenerateWithVerboseWritesTheFilesAndPrintsTheSql(): void
    {
        $this->db()->execute('CREATE TABLE "mig_verbose" ("id" INTEGER NOT NULL)');
        $migrations = $this->dir . '/migrations';

        $output = $this->quiet(fn () => Migrations::generate([
            'config'        => $this->config(),
            'migrationsDir' => [$migrations],
            'tableName'     => '@',
            'verbose'       => true,
        ]));

        $this->assertFileExists($migrations . '/1.0.0/mig_verbose.php');
        $this->assertStringContainsString('PRAGMA "main".table_info("mig_verbose")', $output);
        $this->assertStringEndsWith(
            Color::success('Version 1.0.0 was successfully generated') . PHP_EOL,
            $output
        );
    }

    public function testGetCompletedVersionsWithNoDatabaseAdapterThrows(): void
    {
        $this->expectException(DatabaseAdapterNotSet::class);

        $this->quiet(fn () => Migrations::getCompletedVersions([
            'config'         => Config::fromArray([]),
            'migrationsInDb' => true,
        ]));
    }

    public function testGetCurrentVersionOfDatabaseLogWithNumberVersion(): void
    {
        ItemCollection::setType(ItemCollection::TYPE_TIMESTAMPED);
        $options = ['config' => $this->config(), 'migrationsInDb' => true];
        $this->quiet(fn () => Migrations::addCurrentVersion($options, '1234567'));

        // The version has only digits: a number key of the log
        $this->assertSame('1234567', (string) Migrations::getCurrentVersion($options));
    }

    public function testGetCurrentVersionOfFileLogNotInOrder(): void
    {
        $file = $this->dir . '/unsorted.log';
        file_put_contents($file, "1.0.10\n1.0.9\n");

        $version = Migrations::getCurrentVersion([
            'config'         => $this->config(),
            'migrationsInDb' => false,
            'log-path'       => $file,
        ]);

        $this->assertSame('1.0.10', (string) $version);
    }

    /**
     * The database ends the transaction of the import by itself (a trigger with RAISE(ROLLBACK)):
     * the rollback cannot replace the first error
     *
     * @see https://github.com/phalcon/migrations/issues/350
     */
    public function testImportLogGivesTheFirstErrorWhenTheDatabaseEndsTheTransaction(): void
    {
        $file = $this->dir . '/import.log';
        file_put_contents($file, "1.0.0\n1.0.1\n");
        $this->db()->execute('CREATE TABLE "mig_import_other" ("id" INTEGER)');
        $this->db()->execute(
            'CREATE TABLE "mig_trigger_log" ("version" VARCHAR(191) NOT NULL PRIMARY KEY,'
            . ' "start_time" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' "end_time" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
        $this->db()->execute(
            'CREATE TRIGGER "mig_trigger_stop" BEFORE INSERT ON "mig_trigger_log" WHEN NEW."version" = \'1.0.1\''
            . ' BEGIN SELECT RAISE(ROLLBACK, \'the import stops\'); END'
        );

        try {
            Migrations::importLog(['config' => $this->config(), 'log-path' => $file, 'log-table' => 'mig_trigger_log']);
            $this->fail('No exception for the trigger');
        } catch (PDOException $exception) {
            $this->assertStringContainsString('the import stops', $exception->getMessage());
        }
    }

    public function testImportLogPrintsTheNumberOfVersions(): void
    {
        $file = $this->dir . '/import.log';
        file_put_contents($file, "1.0.0\n1.0.1\n");
        $this->db()->execute('CREATE TABLE "mig_import_other" ("id" INTEGER)');

        $output = $this->quiet(fn () => Migrations::importLog(['config' => $this->config(), 'log-path' => $file]));

        $this->assertSame(
            Color::success(
                "Imported 2 versions from '" . $file . "' into 'phalcon_migrations'. "
                . 'The file did not change: delete it when the database log works.'
            ) . PHP_EOL,
            $output
        );
    }

    public function testImportLogRollsBackAfterError(): void
    {
        $file = $this->dir . '/import.log';
        file_put_contents($file, "1.0.0\n1.0.1\n");
        $this->db()->execute('CREATE TABLE "mig_import_other" ("id" INTEGER)');
        // The second version breaks a check of the log table
        $this->db()->execute(
            'CREATE TABLE "mig_check_log" ("version" VARCHAR(191) NOT NULL PRIMARY KEY CHECK ("version" <> \'1.0.1\'),'
            . ' "start_time" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' "end_time" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
        $options = ['config' => $this->config(), 'log-path' => $file, 'log-table' => 'mig_check_log'];

        try {
            Migrations::importLog($options);
            $this->fail('No exception for the check');
        } catch (PDOException) {
            // The connection of the import does not see the first version
            $this->assertSame([], Migrations::getCompletedVersions($options + ['migrationsInDb' => true]));
        }
    }

    public function testListAllAfterTimestampedCall(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_list_type', ['id'], false);
        $options = ['config' => $this->config(), 'migrationsDir' => [$migrations], 'migrationsInDb' => true];

        $this->quiet(fn () => Migrations::listAll($options + ['tsBased' => true]));
        $output = $this->quiet(fn () => Migrations::listAll($options + ['tsBased' => false]));

        $this->assertStringContainsString('│ 1.0.0                     │            N │', $output);
    }

    /**
     * A folder with no versions gives its message, and the list continues
     *
     * @see https://github.com/phalcon/migrations/issues/335
     */
    public function testListAllContinuesAfterFolderWithNoVersions(): void
    {
        $empty      = $this->dir . '/empty';
        $migrations = $this->dir . '/migrations';
        mkdir($empty);
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_list_after', ['id'], false);

        $output = $this->quiet(fn () => Migrations::listAll([
            'config'         => $this->config(),
            'migrationsDir'  => [$empty, $migrations],
            'migrationsInDb' => true,
        ]));

        $this->assertStringContainsString(Color::info('Migrations were not found at ' . $empty), $output);
        $this->assertStringContainsString('│ 1.0.0                     │            N │', $output);
    }

    /**
     * A folder as a text, as in run
     *
     * @see https://github.com/phalcon/migrations/issues/334
     */
    public function testListAllOfFolderAsText(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_list_text', ['id'], false);

        $output = $this->quiet(fn () => Migrations::listAll([
            'config'         => $this->config(),
            'migrationsDir'  => $migrations,
            'migrationsInDb' => true,
        ]));

        $this->assertStringContainsString('│ 1.0.0                     │            N │', $output);
    }

    public function testListAllOfFolderWithNoVersions(): void
    {
        $migrations = $this->dir . '/migrations';
        mkdir($migrations);

        $output = $this->quiet(fn () => Migrations::listAll([
            'config'         => $this->config(),
            'migrationsDir'  => [$migrations . '/'],
            'migrationsInDb' => true,
            'tsBased'        => false,
        ]));

        $this->assertSame(Color::info('Migrations were not found at ' . $migrations), $output);
    }

    public function testListAllPrintsTheTableOfVersions(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_list', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.1', 'mig_list', ['id', 'b'], false);
        $this->runMigrations($migrations, ['version' => '1.0.0']);

        $output = $this->quiet(fn () => Migrations::listAll([
            'config'         => $this->config(),
            'migrationsDir'  => [$migrations],
            'migrationsInDb' => true,
            'tsBased'        => false,
        ]));

        $this->assertSame(
            '┌───────────────────────────┬──────────────┐' . PHP_EOL
            . '│ Version                   │  Was applied │' . PHP_EOL
            . '├───────────────────────────┼──────────────┤' . PHP_EOL
            . '│ 1.0.0                     │            Y │' . PHP_EOL
            . '│ 1.0.1                     │            N │' . PHP_EOL
            . '└───────────────────────────┴──────────────┘' . PHP_EOL . PHP_EOL,
            $output
        );
    }

    /**
     * list shows the versions that run applies, for each value of tsBased: a value that is not
     * empty means timestamped versions
     *
     * @see https://github.com/phalcon/migrations/issues/464
     */
    #[DataProvider('tsBasedProvider')]
    public function testListAllReadsTsBasedAsRun(mixed $tsBased, string $version): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_list_ts_inc', ['id'], false);
        $this->writeMigrationFile($migrations, '1795874588275612_one', 'mig_list_ts', ['id'], false);
        $options = [
            'config'         => $this->config(),
            'migrationsDir'  => [$migrations],
            'migrationsInDb' => true,
            'tsBased'        => $tsBased,
        ];

        $output = $this->quiet(fn () => Migrations::listAll($options));
        $this->quiet(fn () => Migrations::run($options));

        // One row: the version of the other type is not in the list
        $this->assertSame(
            '┌───────────────────────────┬──────────────┐' . PHP_EOL
            . '│ Version                   │  Was applied │' . PHP_EOL
            . '├───────────────────────────┼──────────────┤' . PHP_EOL
            . '│ ' . str_pad($version, 26) . '│            N │' . PHP_EOL
            . '└───────────────────────────┴──────────────┘' . PHP_EOL . PHP_EOL,
            $output
        );
        $this->assertSame([$version], array_keys(Migrations::getCompletedVersions($options)));
    }

    public function testListAllUsesTheLogOfThisCall(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_list_log', ['id'], false);
        // No reset of the storage between the two calls: listAll() uses the log of its options
        ob_start();
        Migrations::run(['config' => $this->config(), 'migrationsDir' => [$migrations], 'migrationsInDb' => true]);
        ob_end_clean();

        // Another database: its log is empty
        $output = $this->quiet(fn () => Migrations::listAll([
            'config'         => $this->config('other.sqlite'),
            'migrationsDir'  => [$migrations],
            'migrationsInDb' => true,
            'tsBased'        => false,
        ]));

        $this->assertStringContainsString('│ 1.0.0                     │            N │', $output);
    }

    public function testListAllWidensVersionColumnAtTheLimit(): void
    {
        // 26 characters: one more than the column of 27 characters holds
        $version    = '1795874588275612_abcdefghi';
        $migrations = $this->dir . '/migrations';
        mkdir($migrations . '/' . $version, 0755, true);

        $output = $this->quiet(fn () => Migrations::listAll([
            'config'         => $this->config(),
            'migrationsDir'  => [$migrations],
            'migrationsInDb' => true,
            'tsBased'        => true,
        ]));

        $this->assertStringContainsString('┌' . str_repeat('─', 28) . '┬', $output);
    }

    public function testListAllWidensVersionColumnForLongVersion(): void
    {
        $version    = '1795874588275612_add_the_long_description';
        $migrations = $this->dir . '/migrations';
        mkdir($migrations . '/' . $version, 0755, true);

        $output = $this->quiet(fn () => Migrations::listAll([
            'config'         => $this->config(),
            'migrationsDir'  => [$migrations],
            'migrationsInDb' => true,
            'tsBased'        => true,
        ]));

        $this->assertStringContainsString('┌' . str_repeat('─', strlen($version) + 2) . '┬', $output);
        $this->assertStringContainsString('│ ' . $version . ' │            N │', $output);
    }

    /**
     * No PHP warning for a missing key: only the error of the config
     *
     * @see https://github.com/phalcon/migrations/issues/334
     */
    public function testListAllWithNoOptionsGivesNoWarning(): void
    {
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        try {
            $error = $this->errorOf(fn () => Migrations::listAll([]));
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
        $this->assertSame(
            'The option config must be an object of Phalcon\Migrations\Utils\Config (Config::fromArray())',
            $error
        );
    }

    public function testRemoveCurrentVersionOfDatabaseLog(): void
    {
        $options = ['config' => $this->config(), 'migrationsInDb' => true];
        $this->quiet(fn () => Migrations::addCurrentVersion($options, '1.0.0'));

        // The storage of the call is set up by the call
        Migrations::removeCurrentVersion($options, '1.0.0');

        $this->assertSame([], $this->logged());
    }

    public function testRemoveCurrentVersionOfFileLogSortsTheLog(): void
    {
        $file = $this->dir . '/remove.log';
        file_put_contents($file, "1.0.2\n1.0.0\n1.0.1\n");

        Migrations::removeCurrentVersion(
            ['config' => $this->config(), 'migrationsInDb' => false, 'log-path' => $file],
            '1.0.1'
        );

        $this->assertSame("1.0.0\n1.0.2", file_get_contents($file));
    }

    public function testRunAppliesMissedLowestTimestampedVersion(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1795874588275612_b', 'mig_low_b', ['id'], false);
        $this->runMigrations($migrations, ['tsBased' => true]);
        $this->writeMigrationFile($migrations, '1795874588275611_a', 'mig_low_a', ['id'], false);

        $this->runMigrations($migrations, ['tsBased' => true]);

        $this->assertSame(['mig_low_a', 'mig_low_b', 'phalcon_migrations'], $this->db()->listTables(''));
        $this->assertSame(['1795874588275611_a', '1795874588275612_b'], $this->logged());
    }

    /**
     * A version that is not in the log and is lower than the logged versions
     * (for example a version of another branch) runs its morph
     *
     * @see https://github.com/phalcon/migrations/issues/383
     */
    public function testRunAppliesMissedLowestVersion(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.1', 'mig_low_b', ['id'], false);
        $this->runMigrations($migrations, []);
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_low_a', ['id'], false);

        $output = $this->runMigrations($migrations, []);
        $again  = $this->runMigrations($migrations, []);

        $this->assertSame(['mig_low_a', 'mig_low_b', 'phalcon_migrations'], $this->db()->listTables(''));
        $this->assertSame(['1.0.0', '1.0.1'], $this->logged());
        $this->assertSame(
            Color::success('Version 1.0.0 was successfully migrated')
            . Color::info('Version 1.0.1 was already applied'),
            $output
        );
        $this->assertSame(Color::info('Everything is up to date'), $again);
    }

    public function testRunAppliesMissedLowestVersionNextToLoggedVersionWithNoFolder(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.1', 'mig_low_b', ['id'], false);
        $this->runMigrations($migrations, []);
        $this->db()->execute("INSERT INTO phalcon_migrations (version) VALUES ('0.9.0')");
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_low_a', ['id'], false);

        $output = $this->runMigrations($migrations, []);

        $this->assertStringContainsString('Version 0.9.0 is in the log, but it has no folder', $output);
        $this->assertSame(['mig_low_a', 'mig_low_b', 'phalcon_migrations'], $this->db()->listTables(''));
    }

    public function testRunAppliesMissedLowestVersionOfSecondFolder(): void
    {
        $first  = $this->dir . '/a';
        $second = $this->dir . '/b';
        $this->writeMigrationFile($first, '1.0.1', 'mig_low_b', ['id'], false);
        mkdir($second);
        $run = fn () => Migrations::run([
            'config'         => $this->config(),
            'migrationsDir'  => [$first, $second],
            'migrationsInDb' => true,
        ]);
        $this->quiet($run);
        $this->writeMigrationFile($second, '1.0.0', 'mig_low_a', ['id'], false);

        $this->quiet($run);

        $this->assertSame(['mig_low_a', 'mig_low_b', 'phalcon_migrations'], $this->db()->listTables(''));
        $this->assertSame(['1.0.0', '1.0.1'], $this->logged());
    }

    public function testRunAppliesMissedLowestVersionToFileLog(): void
    {
        $migrations = $this->dir . '/migrations';
        $directory  = $this->dir . '/project';
        mkdir($directory);
        $run = fn () => Migrations::run([
            'config'         => $this->config(),
            'migrationsDir'  => [$migrations],
            'migrationsInDb' => false,
            'directory'      => $directory,
        ]);
        $this->writeMigrationFile($migrations, '1.0.1', 'mig_low_b', ['id'], false);
        $this->quiet($run);
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_low_a', ['id'], false);

        $this->quiet($run);
        $again = $this->quiet($run);

        $this->assertSame(['mig_low_a', 'mig_low_b'], $this->db()->listTables(''));
        $this->assertSame(Color::info('Everything is up to date'), $again);
    }

    public function testRunAppliesMissedLowestVersionUpToVersionOption(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.1', 'mig_low_b', ['id'], false);
        $this->runMigrations($migrations, []);
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_low_a', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.2', 'mig_low_c', ['id'], false);

        $this->runMigrations($migrations, ['version' => '1.0.2']);

        $this->assertSame(
            ['mig_low_a', 'mig_low_b', 'mig_low_c', 'phalcon_migrations'],
            $this->db()->listTables('')
        );
        $this->assertSame(['1.0.0', '1.0.1', '1.0.2'], $this->logged());
    }

    /**
     * A rollback scans the folders again: the notice of a backup folder is
     * one time in the action
     *
     * @see https://github.com/phalcon/migrations/issues/335
     */
    public function testRunBackPrintsNoticeOfBackupFolderOneTime(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_back_once', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.0-old', 'mig_back_once', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.1', 'mig_back_once', ['id', 'name'], false);
        $this->runMigrations($migrations, []);

        $output = $this->runMigrations($migrations, ['version' => '1.0.0']);

        $this->assertStringContainsString('Version 1.0.1 was successfully rolled back', $output);
        $this->assertSame(1, substr_count($output, 'The folder ' . $migrations . DIRECTORY_SEPARATOR . '1.0.0-old'));
    }

    public function testRunBackSkipsNewerVersionThatDidNotRun(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_back', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.1', 'mig_back', ['id', 'b'], false);
        $this->writeMigrationFile($migrations, '1.0.2', 'mig_back', ['id', 'b', 'c'], false);
        $this->runMigrations($migrations, ['version' => '1.0.1']);

        $output = $this->runMigrations($migrations, ['version' => '1.0.0']);

        $this->assertStringContainsString('Version 1.0.2 was already rolled back', $output);
        $this->assertStringNotContainsString('Version 1.0.2 was successfully rolled back', $output);
        $this->assertStringContainsString('Version 1.0.1 was successfully rolled back', $output);
        $this->assertSame(['id'], $this->columns('mig_back'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The rollback takes the earlier definition of the table from all the folders
     *
     * @see https://github.com/phalcon/migrations/issues/330
     */
    public function testRunBackTakesMorphOfEarlierVersionOfOtherFolder(): void
    {
        $first  = $this->dir . '/a';
        $second = $this->dir . '/b';
        $this->writeMigrationFile($first, '1.0.0', 'mig_back_folders', ['id'], false);
        $this->writeMigrationFile($second, '1.0.1', 'mig_back_folders', ['id', 'name'], false);
        $options = ['config' => $this->config(), 'migrationsDir' => [$first, $second], 'migrationsInDb' => true];
        $this->quiet(fn () => Migrations::run($options));
        $this->assertSame(['id', 'name'], $this->columns('mig_back_folders'));

        $this->quiet(fn () => Migrations::run($options + ['version' => '1.0.0']));

        $this->assertSame(['id'], $this->columns('mig_back_folders'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    public function testRunBackTakesMorphOfNewestEarlierFileOfTable(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_gap', ['id'], false);
        // The version 1.0.1 has no file of the table "mig_gap"
        $this->writeMigrationFile($migrations, '1.0.1', 'mig_other', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.2', 'mig_gap', ['id', 'b'], false);
        $this->runMigrations($migrations, []);

        $output = $this->runMigrations($migrations, ['version' => '1.0.1']);

        $this->assertStringContainsString('Version 1.0.2 was successfully rolled back', $output);
        $this->assertSame(['id'], $this->columns('mig_gap'));
        $this->assertSame(['1.0.0', '1.0.1'], $this->logged());
    }

    public function testRunCallsAfterCreateTableOnlyForNewTable(): void
    {
        $migrations = $this->dir . '/migrations';
        $code       = <<<'PHP'
            <?php

            use Phalcon\Migrations\Db\Column;
            use Phalcon\Migrations\Mvc\Model\Migration;

            return new class extends Migration {
                public function afterCreateTable(): void
                {
                    $this->getConnection()->execute('INSERT INTO mig_created (id) VALUES (%d)');
                }

                public function morph(): void
                {
                    $this->morphTable('mig_created', [
                        'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
                    ]);
                }
            };
            PHP;
        $this->writeFile($migrations, '1.0.0', 'mig_created', sprintf($code, 1));
        $this->writeFile($migrations, '1.0.1', 'mig_created', sprintf($code, 2));

        $this->runMigrations($migrations, []);

        // At 1.0.1 the table exists: afterCreateTable() of 1.0.1 does not run
        $rows = $this->db()->fetchAll('SELECT id FROM mig_created');
        $this->assertSame([1], array_map('intval', array_column($rows, 'id')));
        $this->assertSame(['1.0.0', '1.0.1'], $this->logged());
    }

    public function testRunCallsAfterUpAndAfterDown(): void
    {
        $this->db()->execute('CREATE TABLE hook_log (name TEXT NOT NULL)');
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_hooks', ['id'], false);
        $this->writeFile(
            $migrations,
            '1.0.1',
            'mig_hooks',
            <<<'PHP'
            <?php

            use Phalcon\Migrations\Mvc\Model\Migration;

            return new class extends Migration {
                public function afterDown(): void
                {
                    $this->log('afterDown');
                }

                public function afterUp(): void
                {
                    $this->log('afterUp');
                }

                public function down(): void
                {
                    $this->log('down');
                }

                public function up(): void
                {
                    $this->log('up');
                }

                private function log(string $name): void
                {
                    $this->getConnection()->execute('INSERT INTO hook_log (name) VALUES (?)', [$name]);
                }
            };
            PHP
        );

        $this->runMigrations($migrations, []);
        $this->assertSame(['up', 'afterUp'], $this->hookLog());

        $this->runMigrations($migrations, ['version' => '1.0.0']);
        $this->assertSame(['up', 'afterUp', 'down', 'afterDown'], $this->hookLog());
    }

    public function testRunDoesNotEmptyTheTableByDefault(): void
    {
        $this->db()->execute('CREATE TABLE "mig_trunc" ("id" INTEGER NOT NULL)');
        $this->db()->execute('INSERT INTO "mig_trunc" VALUES (99)');
        $migrations = $this->dir . '/migrations';
        $this->writeFile($migrations, '1.0.0', 'mig_trunc', <<<'PHP'
            <?php

            use Phalcon\Migrations\Mvc\Model\Migration;

            return new class extends Migration {
                public function up(): void
                {
                    $this->batchInsert('mig_trunc', ['id']);
                }
            };
            PHP);
        file_put_contents($migrations . '/1.0.0/mig_trunc.dat', "1\n2\n");

        $this->runMigrations($migrations, []);

        $ids = array_column($this->db()->fetchAll('SELECT id FROM "mig_trunc" ORDER BY id'), 'id');
        $this->assertSame([1, 2, 99], array_map('intval', $ids));
    }

    public function testRunIncrementalAfterTimestamped(): void
    {
        $timestamped = $this->dir . '/timestamped';
        $this->writeMigrationFile($timestamped, '1795874588275612_add', 'mig_ts', ['id'], false);
        $this->quiet(fn () => Migrations::run([
            'config'         => $this->config(),
            'migrationsDir'  => [$timestamped],
            'migrationsInDb' => true,
            'tsBased'        => true,
        ]));
        $this->assertSame(['1795874588275612_add'], $this->logged());

        $incremental = $this->dir . '/incremental';
        $this->writeMigrationFile($incremental, '1.0.0', 'mig_inc', ['id'], false);
        $this->quiet(fn () => Migrations::run([
            'config'         => $this->config(),
            'migrationsDir'  => [$incremental],
            'migrationsInDb' => true,
            'log-table'      => 'mig_inc_log',
        ]));

        $this->assertContains('mig_inc', $this->db()->listTables(''));
    }

    /**
     * One connection for each action: on SQLite :memory:, the tables and the
     * log are in the one database of the connection
     *
     * @see https://github.com/phalcon/migrations/issues/332
     */
    public function testRunInMemoryDatabaseKeepsTablesAndLogTogether(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_memory', ['id'], false);
        $config = Config::fromArray(['database' => ['adapter' => 'sqlite', 'dbname' => ':memory:']]);

        $this->quiet(fn () => Migrations::run([
            'config'         => $config,
            'migrationsDir'  => [$migrations],
            'migrationsInDb' => true,
        ]));

        $adapter = Migration::getAdapter();
        $this->assertSame(['mig_memory', 'phalcon_migrations'], $adapter->listTables(''));
        $logged  = $adapter->fetchAll('SELECT version FROM phalcon_migrations');
        $this->assertSame(['1.0.0'], array_column($logged, 'version'));
    }

    /**
     * The same number of logged versions and folders is not up to date when
     * the two sets are not the same (decision D6.1)
     *
     * @see https://github.com/phalcon/migrations/issues/335
     */
    public function testRunIsNotUpToDateForOtherSetOfSameSize(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_set_a', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.2', 'mig_set_c', ['id'], false);
        $this->runMigrations($migrations, []);
        $this->db()->execute("INSERT INTO phalcon_migrations (version) VALUES ('0.9.0')");
        $this->writeMigrationFile($migrations, '1.0.1', 'mig_set_b', ['id'], false);

        $output = $this->runMigrations($migrations, []);

        $this->assertStringNotContainsString('Everything is up to date', $output);
        $this->assertSame(
            ['mig_set_a', 'mig_set_b', 'mig_set_c', 'phalcon_migrations'],
            $this->db()->listTables('')
        );
    }

    public function testRunMakesTheFolderOfTheFileLog(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_log_dir', ['id'], false);
        $directory = $this->dir . '/project';
        mkdir($directory);

        $this->quiet(fn () => Migrations::run([
            'config'         => $this->config(),
            'migrationsDir'  => [$migrations],
            'migrationsInDb' => false,
            'directory'      => $directory,
        ]));

        $this->assertSame(0775, fileperms($directory . '/.phalcon') & 0777);
        $this->assertSame('1.0.0', file_get_contents($directory . '/.phalcon/migration-version'));
    }

    public function testRunMigratesTablesOfVersionInOrderOfNames(): void
    {
        $this->db()->execute('CREATE TABLE hook_log (name TEXT NOT NULL)');
        $migrations = $this->dir . '/migrations';
        foreach (['mig_order_c', 'mig_order_a', 'mig_order_d', 'mig_order_b'] as $table) {
            $this->writeFile($migrations, '1.0.0', $table, "<?php\n\n"
                . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
                . "return new class extends Migration {\n"
                . "    public function up(): void\n    {\n"
                . "        \$this->getConnection()->execute(\n"
                . "            'INSERT INTO hook_log (name) VALUES (?)', ['" . $table . "']\n"
                . "        );\n"
                . "    }\n};");
        }

        $this->runMigrations($migrations, []);

        $this->assertSame(['mig_order_a', 'mig_order_b', 'mig_order_c', 'mig_order_d'], $this->hookLog());
    }

    public function testRunPrintsEachVersion(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_print', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.1', 'mig_print', ['id', 'b'], false);
        $this->runMigrations($migrations, ['version' => '1.0.0']);

        $output = $this->runMigrations($migrations, []);
        $again  = $this->runMigrations($migrations, []);

        // No SQL: verbose is off by default
        $this->assertSame(
            Color::info('Version 1.0.0 was already applied')
            . Color::success('Version 1.0.1 was successfully migrated'),
            $output
        );
        $this->assertSame(Color::info('Everything is up to date'), $again);
    }

    /**
     * A backup folder is not a version: run skips it with a notice (decision D6.2)
     *
     * @see https://github.com/phalcon/migrations/issues/335
     */
    public function testRunSkipsBackupFolderWithNotice(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_backup', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.0-old', 'mig_backup_old', ['id'], false);

        $output = $this->runMigrations($migrations, []);

        $this->assertSame(
            1,
            substr_count(
                $output,
                Color::info(
                    'The folder ' . $migrations . DIRECTORY_SEPARATOR . '1.0.0-old is skipped:'
                    . ' the name of a version folder is only its version (for example 1.0.0)'
                )
            )
        );
        $this->assertSame(['mig_backup', 'phalcon_migrations'], $this->db()->listTables(''));
        $logged = $this->db()->fetchAll('SELECT version FROM phalcon_migrations');
        $this->assertSame(['1.0.0'], array_column($logged, 'version'));
    }

    public function testRunStopsForClassNamesOfOneGroup(): void
    {
        // The three versions have one old order number. The first and the third are old files.
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.20', 'mig_group', ['id']);
        $this->writeMigrationFile($migrations, '1.1.10', 'mig_group', ['id'], false);
        $this->writeMigrationFile($migrations, '1.2.0', 'mig_group', ['id']);

        $this->assertSame(
            "The versions '1.0.20' (in '" . $migrations . "') and '1.2.0' (in '" . $migrations . "') have the same old"
            . ' order number, so before this release only one of the two ran.'
            . ' Remove one of the two versions, or generate one of them again.',
            $this->errorOf(fn () => $this->runMigrations($migrations, []))
        );
    }

    /**
     * A project that ran a 0.0.0 folder before this release has it in the log,
     * but its morph did not run: run stops also then
     *
     * @see https://github.com/phalcon/migrations/issues/383
     */
    public function testRunStopsForLoggedVersionOfTheStart(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_start_next', ['id'], false);
        $this->runMigrations($migrations, []);
        $this->db()->execute("INSERT INTO phalcon_migrations (version) VALUES ('0.0.0')");
        $this->writeMigrationFile($migrations, '0.0.0', 'mig_start', ['id'], false);

        $message = $this->errorOf(fn () => $this->runMigrations($migrations, []));

        $this->assertSame(
            "The version '0.0.0' (in '" . $migrations . "') is the same version as the start of a run (0.0.0), so run"
            . ' cannot apply it. Rename the version folder to a higher version.',
            $message
        );
        $this->assertNotContains('mig_start', $this->db()->listTables(''));
    }

    public function testRunStopsForOldFileHiddenByLoggedVersion(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.10', 'mig_hidden', ['id'], false);
        $this->writeMigrationFile($migrations, '1.1.0', 'mig_hidden', ['id', 'b']);
        $this->runMigrations($migrations, ['version' => '1.0.10']);

        $this->assertSame(
            "The versions '1.0.10' (in '" . $migrations . "') and '1.1.0' (in '" . $migrations . "') have the same old"
            . ' order number, so before this release only one of the two ran.'
            . " The version '1.1.0' is not in the log: it did not run on this database."
            . ' Remove it, or generate it again.',
            $this->errorOf(fn () => $this->runMigrations($migrations, []))
        );
    }

    public function testRunStopsForSameVersionInTwoFoldersInOrderOfFolders(): void
    {
        $first  = $this->dir . '/a';
        $second = $this->dir . '/b';
        $this->writeMigrationFile($first, '1.0.0', 'mig_twice', ['id'], false);
        $this->writeMigrationFile($second, '1.0.0', 'mig_twice', ['id'], false);

        // The folders in another order: the message gives them sorted
        $this->assertSame(
            "The versions '1.0.0' (in '" . $first . "') and '1.0.0' (in '" . $second . "') are the same version."
            . ' Use one config for each set of migrations, each with its own log (--log-table or --log-path).',
            $this->errorOf(fn () => Migrations::run([
                'config'         => $this->config(),
                'migrationsDir'  => [$second, $first],
                'migrationsInDb' => true,
            ]))
        );
    }

    /**
     * A version folder that is the same version as the start of a run stops
     * run before a version runs
     *
     * @see https://github.com/phalcon/migrations/issues/383
     */
    #[DataProvider('startVersionProvider')]
    public function testRunStopsForVersionOfTheStart(string $version, bool $tsBased, string $start): void
    {
        $migrations = $this->dir . '/migrations';
        $next       = $tsBased ? '1795874588275612_b' : '1.0.0';
        $this->writeMigrationFile($migrations, $version, 'mig_start', ['id'], false);
        $this->writeMigrationFile($migrations, $next, 'mig_start_next', ['id'], false);

        $message = $this->errorOf(fn () => $this->runMigrations($migrations, ['tsBased' => $tsBased]));

        $this->assertSame(
            "The version '" . $version . "' (in '" . $migrations . "') is the same version as the start of a run ("
            . $start . '), so run cannot apply it. Rename the version folder to a higher version.',
            $message
        );
        $this->assertSame(['phalcon_migrations'], $this->db()->listTables(''));
        $this->assertSame([], $this->logged());
    }

    /**
     * A logged version with no folder (for example of another branch) is not
     * the start: run warns, and applies the next versions (decision D6.1)
     *
     * @see https://github.com/phalcon/migrations/issues/335
     */
    public function testRunWarnsForLoggedVersionWithNoFolder(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_branch_a', ['id'], false);
        $this->runMigrations($migrations, []);
        $this->db()->execute("INSERT INTO phalcon_migrations (version) VALUES ('1.0.5')");
        $this->writeMigrationFile($migrations, '1.0.1', 'mig_branch_b', ['id'], false);

        $output = $this->runMigrations($migrations, []);

        $this->assertStringContainsString(
            Color::error('Version 1.0.5 is in the log, but it has no folder: run does not start from it', 'Warning: '),
            $output
        );
        $this->assertSame(['mig_branch_a', 'mig_branch_b', 'phalcon_migrations'], $this->db()->listTables(''));
    }

    public function testRunWithPrefixMigratesTablesOfPrefix(): void
    {
        $migrations = $this->dir . '/migrations';
        foreach (['shop_items', 'shop_orders', 'users'] as $table) {
            $this->writeMigrationFile($migrations, '1.0.0', $table, ['id'], false);
        }

        $output = $this->runMigrations($migrations, ['tableName' => 'shop_*']);

        $this->assertStringContainsString('Version 1.0.0 was successfully migrated', $output);
        $this->assertSame(['phalcon_migrations', 'shop_items', 'shop_orders'], $this->db()->listTables(''));
    }

    /**
     * Each version folder takes its own tables of the prefix, also after the first folder
     */
    public function testRunWithPrefixMigratesTablesOfPrefixInEachVersion(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', 'shop_items', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.0', 'users', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.1', 'shop_orders', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.1', 'staff', ['id'], false);

        $this->runMigrations($migrations, ['tableName' => 'shop_*']);

        $this->assertSame(['phalcon_migrations', 'shop_items', 'shop_orders'], $this->db()->listTables(''));
        $this->assertSame(['1.0.0', '1.0.1'], $this->logged());
    }

    public function testRunWithTableNamesAppliesMissedLowestVersion(): void
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.1', 'mig_low_b', ['id'], false);
        $this->runMigrations($migrations, []);
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_low_a', ['id'], false);
        $this->writeMigrationFile($migrations, '1.0.0', 'mig_low_x', ['id'], false);

        $this->runMigrations($migrations, ['tableName' => 'mig_low_a']);

        $this->assertSame(['mig_low_a', 'mig_low_b', 'phalcon_migrations'], $this->db()->listTables(''));
        $this->assertSame(['1.0.0', '1.0.1'], $this->logged());
    }

    public function testRunWithTableNamesMigratesOnlyThoseTables(): void
    {
        $migrations = $this->dir . '/migrations';
        foreach (['mig_a', 'mig_b', 'mig_c'] as $table) {
            $this->writeMigrationFile($migrations, '1.0.0', $table, ['id'], false);
        }

        $output = $this->runMigrations($migrations, ['tableName' => 'mig_a,mig_c']);

        $this->assertStringContainsString('Version 1.0.0 was successfully migrated', $output);
        $this->assertSame(['mig_a', 'mig_c', 'phalcon_migrations'], $this->db()->listTables(''));
    }

    /**
     * A space after a comma is not a part of the name
     *
     * @see https://github.com/phalcon/migrations/issues/334
     */
    public function testRunWithTableNamesWithSpaces(): void
    {
        $migrations = $this->dir . '/migrations';
        foreach (['mig_space_a', 'mig_space_b'] as $table) {
            $this->writeMigrationFile($migrations, '1.0.0', $table, ['id'], false);
        }

        $this->runMigrations($migrations, ['tableName' => 'mig_space_a, mig_space_b']);

        $this->assertSame(['mig_space_a', 'mig_space_b', 'phalcon_migrations'], $this->db()->listTables(''));
    }

    public function testRunWithTextFolderOfNoVersionsPrintsWarning(): void
    {
        $migrations = $this->dir . '/migrations';
        mkdir($migrations);

        $output = $this->quiet(fn () => Migrations::run([
            'config'         => $this->config(),
            'migrationsDir'  => $migrations,
            'migrationsInDb' => true,
        ]));

        $this->assertSame(Color::error('Migrations were not found at:' . $migrations, 'Warning: '), $output);
        $this->assertSame([], $this->logged());
    }

    /**
     * The column names of the table
     */
    private function columns(string $table): array
    {
        return array_keys($this->db()->listColumns('', $table));
    }

    private function config(string $file = 'db.sqlite'): Config
    {
        return Config::fromArray([
            'database' => [
                'adapter' => 'sqlite',
                'dbname'  => $this->dir . '/' . $file,
            ],
        ]);
    }

    private function db(): AdapterInterface
    {
        return AdapterFactory::create(Connection::fromConfig($this->config()));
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
     * The SQL that export prints for the migrations folder
     */
    private function export(string $migrations, array $options): string
    {
        return $this->quiet(fn () => Migrations::export($options + [
            'config'        => $this->config(),
            'migrationsDir' => [$migrations],
        ]));
    }

    /**
     * The value of a private static property
     */
    private function getStatic(string $class, string $property): mixed
    {
        return (new ReflectionProperty($class, $property))->getValue();
    }

    /**
     * The names of the hook_log table, in the order of the inserts
     */
    private function hookLog(): array
    {
        return array_column($this->db()->fetchAll('SELECT name FROM hook_log ORDER BY rowid'), 'name');
    }

    /**
     * The versions in the log table, sorted as strings
     */
    private function logged(): array
    {
        $versions = array_column($this->db()->fetchAll('SELECT version FROM phalcon_migrations'), 'version');
        sort($versions);

        return $versions;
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
     * Runs the migrations of the folder with the database log, and returns the output
     */
    private function runMigrations(string $migrations, array $options): string
    {
        return $this->quiet(fn () => Migrations::run($options + [
            'config'         => $this->config(),
            'migrationsDir'  => [$migrations],
            'migrationsInDb' => true,
        ]));
    }

    private function setStatic(string $class, string $property, mixed $value): void
    {
        (new ReflectionProperty($class, $property))->setValue(null, $value);
    }

    /**
     * Writes a migration file with the given code
     */
    private function writeFile(string $dir, string $version, string $table, string $code): void
    {
        if (!is_dir($dir . '/' . $version)) {
            mkdir($dir . '/' . $version, 0755, true);
        }
        file_put_contents($dir . '/' . $version . '/' . $table . '.php', $code . "\n");
    }
}
