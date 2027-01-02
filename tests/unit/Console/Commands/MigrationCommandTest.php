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

namespace Phalcon\Migrations\Tests\Unit\Console\Commands;

use PDOException;
use Phalcon\Cop\Parser;
use Phalcon\Migrations\Console\Commands\Migration;
use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\RunLock;
use Phalcon\Migrations\Exception\CleanNeedsForce;
use Phalcon\Migrations\Exception\ConfigFileNotValid;
use Phalcon\Migrations\Exception\ConfigFormatNotSupported;
use Phalcon\Migrations\Exception\ConfigNotFound;
use Phalcon\Migrations\Exception\InvalidBooleanOption;
use Phalcon\Migrations\Exception\LockWaitNotValid;
use Phalcon\Migrations\Exception\OptionNeedsValue;
use Phalcon\Migrations\Exception\RemovedCliOption;
use Phalcon\Migrations\Exception\RunLockTaken;
use Phalcon\Migrations\Exception\UnknownAction;
use Phalcon\Migrations\Exception\UnknownOption;
use Phalcon\Migrations\Exception\YamlExtensionNotLoaded;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Tests\Fakes\Console\Commands\MigrationFake;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Throwable;

use function array_column;
use function array_keys;
use function array_merge;
use function error_reporting;
use function file_get_contents;
use function file_put_contents;
use function function_exists;
use function glob;
use function hrtime;
use function is_file;
use function json_encode;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function substr;
use function var_export;

use const E_USER_DEPRECATED;
use const PHP_EOL;

final class MigrationCommandTest extends AbstractTestCase
{
    protected function tearDown(): void
    {
        // Remove the files of the action tests
        $this->removeDir($this->getOutputPath('cmd-actions'));

        parent::tearDown();
    }

    /**
     * The migrations folder when no option and no config give it
     */
    public static function defaultMigrationsDirProvider(): array
    {
        return [
            'app folder'  => ['app/migrations'],
            'apps folder' => ['apps/migrations'],
            'no folder'   => ['migrations'],
        ];
    }

    /**
     * A setting that keeps the file log (#59, #415)
     */
    public static function fileLogSettingProvider(): array
    {
        return [
            'false on the CLI'    => [[], ['--log-in-db=false']],
            'false in the config' => [['log-in-db' => false], []],
        ];
    }

    public static function flagValuesProvider(): array
    {
        return [
            'false'     => [['--log-in-db=false'], false],
            'FALSE'     => [['--log-in-db=FALSE'], false],
            'no'        => [['--log-in-db=no'], false],
            'n'         => [['--log-in-db=n'], false],
            'off'       => [['--log-in-db=off'], false],
            '0'         => [['--log-in-db=0'], false],
            'next word' => [['--log-in-db', 'false'], false],
            'true'      => [['--log-in-db=true'], true],
            'Yes'       => [['--log-in-db=Yes'], true],
            'y'         => [['--log-in-db=y'], true],
            'on'        => [['--log-in-db=on'], true],
            '1'         => [['--log-in-db=1'], true],
            'no value'  => [['--log-in-db'], true],
        ];
    }

    /**
     * The application block, the flags, and the seconds of the wait (#348)
     */
    public static function lockWaitProvider(): array
    {
        return [
            'the CLI'      => [[], ['--lock-wait=1'], 1],
            'the config'   => [['lock-wait' => 1], [], 1],
            'the CLI wins' => [['lock-wait' => 2], ['--lock-wait=0'], 0],
        ];
    }

    /**
     * Each option that needs a value
     */
    public static function optionWithNoValueProvider(): array
    {
        return [
            'config'                  => ['config'],
            'data'                    => ['data'],
            'descr'                   => ['descr'],
            'directory'               => ['directory'],
            'export-data-from-tables' => ['export-data-from-tables'],
            'lock-wait'               => ['lock-wait'],
            'log-path'                => ['log-path'],
            'log-table'               => ['log-table'],
            'migrations'              => ['migrations'],
            'namespace'               => ['namespace'],
            'table'                   => ['table'],
            'version'                 => ['version'],
        ];
    }

    /**
     * The application block, the flags, and true when the run stops for the run lock (#348)
     */
    public static function skipLockProvider(): array
    {
        return [
            'the CLI'      => [[], ['--skip-lock'], false],
            'the config'   => [['skip-lock' => true], [], false],
            'the CLI wins' => [['skip-lock' => true], ['--skip-lock=false'], true],
            'neither'      => [[], [], true],
        ];
    }

    /**
     * The application block, the flags, and true when the version has no transaction (#350)
     */
    public static function skipTransactionProvider(): array
    {
        return [
            'the CLI'    => [[], ['--skip-transaction'], true],
            'the config' => [['skip-transaction' => true], [], true],
            'neither'    => [[], [], false],
        ];
    }

    /**
     * The options, and the message
     */
    public static function unknownOptionProvider(): array
    {
        return [
            'a typing error'            => [
                ['--tables=cmd_unknown_a'],
                "Unknown option '--tables'. Did you mean '--table'?",
            ],
            'another case'              => [
                ['--Table=cmd_unknown_a'],
                "Unknown option '--Table'. Did you mean '--table'?",
            ],
            'an underscore'             => [
                ['--data_only'],
                "Unknown option '--data_only'. Did you mean '--data-only'?",
            ],
            'an option of migrate-files' => [
                ['--dry-run'],
                "Unknown option '--dry-run'. Use --help to see the options.",
            ],
            'one letter'                => [
                ['-y'],
                "Unknown option '-y'. Use --help to see the options.",
            ],
            'one dash, with an h'       => [
                ['-log-path', 'x.log'],
                "Unknown option '-l'. Use --help to see the options.",
            ],
            'the opposite'              => [
                ['--no-data-only'],
                "Unknown option '--no-data-only'. Use --help to see the options.",
            ],
            'no near option'            => [
                ['--no-such-thing'],
                "Unknown option '--no-such-thing'. Use --help to see the options.",
            ],
        ];
    }

    /**
     * The two extensions of a YAML file
     */
    public static function yamlExtensionProvider(): array
    {
        return [
            'yaml' => ['yaml'],
            'yml'  => ['yml'],
        ];
    }

    public function testExportFromTablesFromConfig(): void
    {
        $command = $this->makeCommand([]);
        $config  = Config::fromArray([
            'application' => ['export-data-from-tables' => ['orders', 'products']],
        ]);

        $tables = $command->publicExportFromTables($config);

        $this->assertSame(['orders', 'products'], $tables);
    }

    public function testExportFromTablesFromParser(): void
    {
        $command = $this->makeCommand(['--export-data-from-tables=table1, table2']);
        $config  = Config::fromArray([]);

        $tables = $command->publicExportFromTables($config);

        // A space after a comma is not a part of the name (#334)
        $this->assertSame(['table1', 'table2'], $tables);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/82
     */
    #[DataProvider('flagValuesProvider')]
    public function testFlagReadsValue(array $argv, bool $expected): void
    {
        // The default is the other value, so the test shows that the CLI wins
        $this->assertSame($expected, $this->makeCommand($argv)->publicFlag('log-in-db', !$expected));
    }

    public function testFlagReturnsDefaultWhenNotGiven(): void
    {
        $command = $this->makeCommand([]);

        $this->assertTrue($command->publicFlag('log-in-db', true));
        $this->assertFalse($command->publicFlag('log-in-db'));
    }

    public function testFlagThrowsOnUnknownValue(): void
    {
        $this->expectException(InvalidBooleanOption::class);
        $this->expectExceptionMessage(
            "The value 'flase' of --log-in-db is not valid. Use --log-in-db, or --log-in-db=<value>"
            . ' with true, false, yes, no, y, n, on, off, 1 or 0.'
        );

        $this->makeCommand(['--log-in-db=flase'])->publicFlag('log-in-db');
    }

    public function testGetConfigFindsPhpFile(): void
    {
        $dir     = $this->getOutputDir('migration-cmd-find-config');
        $confDir = $dir . '/config';
        mkdir($confDir, 0755, true);
        $this->writePhpConfig($confDir . '/config.php');

        $command = $this->makeCommand([]);
        $config  = $command->publicGetConfig($dir . '/');

        $this->assertSame('mysql', $config->adapter);
    }

    public function testGetConfigThrowsWhenNoFileFound(): void
    {
        $dir     = $this->getOutputDir('migration-cmd-no-config');
        $command = $this->makeCommand([]);

        $this->expectException(ConfigNotFound::class);
        $this->expectExceptionMessage("Can't locate the configuration file");

        $command->publicGetConfig($dir . '/');
    }

    public function testGetHelp(): void
    {
        $command = $this->makeCommand([]);

        ob_start();
        $command->getHelp();
        // The text with no colors
        $output = (string) preg_replace('/\e\[[0-9;]*m/', '', (string) ob_get_clean());

        $this->assertStringEqualsFile(__DIR__ . '/../../../_data/console/migration-help.txt', $output);
    }

    public function testGetPossibleParams(): void
    {
        $command = $this->makeCommand([]);

        $params = $command->getPossibleParams();

        // The provider has each option that needs a value (#737)
        $withValue = [];
        foreach (array_keys($params) as $param) {
            if (str_ends_with($param, '=s')) {
                $withValue[] = substr($param, 0, -2);
            }
        }

        $this->assertEqualsCanonicalizing(array_keys(self::optionWithNoValueProvider()), $withValue);
        $this->assertIsArray($params);
        $this->assertArrayHasKey('config=s', $params);
        $this->assertArrayHasKey('data-only', $params);
        $this->assertArrayHasKey('export-data-from-tables=s', $params);
        $this->assertArrayNotHasKey('exportDataFromTables=s', $params);
        $this->assertArrayHasKey('lock-wait=s', $params);
        $this->assertArrayHasKey('log-path=s', $params);
        $this->assertArrayHasKey('log-table=s', $params);
        $this->assertArrayHasKey('migrations=s', $params);
        $this->assertArrayHasKey('namespace=s', $params);
        $this->assertArrayHasKey('skip-foreign-checks', $params);
        $this->assertArrayHasKey('skip-lock', $params);
        $this->assertArrayHasKey('skip-ref-schema', $params);
        $this->assertArrayHasKey('skip-transaction', $params);
        $this->assertArrayHasKey('truncate', $params);
        $this->assertArrayHasKey('help', $params);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/59
     */
    public function testImportLogAction(): void
    {
        $dir = $this->getOutputDir('cmd-import-log');
        $this->writeSqliteConfig($dir, []);
        $db = AdapterFactory::create(Connection::fromConfig(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => $dir . '/db.sqlite'],
        ])));
        $db->execute('CREATE TABLE cmd_import_live (id INTEGER NOT NULL PRIMARY KEY)');
        file_put_contents($dir . '/versions.log', "1.0.0\n1.0.1\n");

        Migrations::resetStorage();
        ob_start();
        try {
            $this->makeCommand([
                'import-log',
                '--directory=' . $dir,
                '--config=config.php',
                '--log-path=' . $dir . '/versions.log',
            ])->run();
        } finally {
            $output = (string) ob_get_clean();
            Migrations::resetStorage();
        }

        $this->assertStringContainsString('Imported 2 versions', $output);
        $this->assertSame(
            ['1.0.0', '1.0.1'],
            array_column($db->fetchAll('SELECT version FROM phalcon_migrations ORDER BY version'), 'version')
        );
    }

    public function testIsAbsolutePathWithAbsolutePath(): void
    {
        $command = $this->makeCommand([]);

        $this->assertTrue($command->publicIsAbsolutePath('/var/www/html'));
    }

    public function testIsAbsolutePathWithRelativePath(): void
    {
        $command = $this->makeCommand([]);

        $this->assertFalse($command->publicIsAbsolutePath('relative/path'));
        $this->assertFalse($command->publicIsAbsolutePath('migrations'));
    }

    /**
     * parse_ini_file() gives a PHP warning for this file: the run does not show it
     */
    public function testLoadConfigThrowsOnBadIni(): void
    {
        $file = $this->getOutputDir('migration-cmd-bad-ini') . '/config.ini';
        file_put_contents($file, '[database');

        [$exception, $warnings] = $this->loadConfigWithWarnings($file);

        $this->assertInstanceOf(ConfigFileNotValid::class, $exception);
        $this->assertSame("The config file '{$file}' is not valid INI.", $exception->getMessage());
        $this->assertSame([], $warnings);
    }

    public function testLoadConfigThrowsOnBadJson(): void
    {
        $file = $this->getOutputDir('migration-cmd-bad-json') . '/config.json';
        file_put_contents($file, '{"database":');

        $this->expectException(ConfigFileNotValid::class);
        $this->expectExceptionMessage("The config file '{$file}' is not valid JSON.");

        $this->makeCommand([])->publicLoadConfig($file);
    }

    /**
     * yaml_parse_file() gives a PHP warning for this file: the run does not show it
     */
    public function testLoadConfigThrowsOnBadYaml(): void
    {
        if (!function_exists('yaml_parse_file')) {
            $this->markTestSkipped('The yaml extension is not loaded');
        }

        $file = $this->getOutputDir('migration-cmd-bad-yaml') . '/config.yaml';
        file_put_contents($file, "database: [db\n");

        [$exception, $warnings] = $this->loadConfigWithWarnings($file);

        $this->assertInstanceOf(ConfigFileNotValid::class, $exception);
        $this->assertSame("The config file '{$file}' is not valid YAML.", $exception->getMessage());
        $this->assertSame([], $warnings);
    }

    public function testLoadConfigThrowsOnMissingExtension(): void
    {
        $dir  = $this->getOutputDir('migration-cmd-no-ext');
        $file = $dir . '/config';
        file_put_contents($file, 'something');

        $command = $this->makeCommand([]);

        $this->expectException(ConfigFormatNotSupported::class);
        $this->expectExceptionMessage(
            "The config file '{$file}' must have one of these extensions: php, ini, json, yaml, yml."
        );

        $command->publicLoadConfig($file);
    }

    public function testLoadConfigThrowsOnUnknownExtension(): void
    {
        $dir  = $this->getOutputDir('migration-cmd-bad-ext');
        $file = $dir . '/config.xml';
        file_put_contents($file, '<config/>');

        $command = $this->makeCommand([]);

        $this->expectException(ConfigFormatNotSupported::class);
        $this->expectExceptionMessage(
            "The config file '{$file}' must have one of these extensions: php, ini, json, yaml, yml."
        );

        $command->publicLoadConfig($file);
    }

    /**
     * A YAML file with one text: yaml_parse_file() gives the text, not an array
     */
    public function testLoadConfigThrowsOnYamlThatIsNotAnArray(): void
    {
        if (!function_exists('yaml_parse_file')) {
            $this->markTestSkipped('The yaml extension is not loaded');
        }

        $file = $this->getOutputDir('migration-cmd-yaml-text') . '/config.yaml';
        file_put_contents($file, "just a text\n");

        $this->expectException(ConfigFileNotValid::class);
        $this->expectExceptionMessage("The config file '{$file}' is not valid YAML.");

        $this->makeCommand([])->publicLoadConfig($file);
    }

    #[DataProvider('yamlExtensionProvider')]
    public function testLoadConfigThrowsOnYamlWithNoExtension(string $extension): void
    {
        if (function_exists('yaml_parse_file')) {
            $this->markTestSkipped('The yaml extension is loaded');
        }

        $file = $this->getOutputDir('migration-cmd-yaml') . '/config.' . $extension;
        file_put_contents($file, "database:\n  adapter: sqlite\n");

        $this->expectException(YamlExtensionNotLoaded::class);
        $this->expectExceptionMessage("The config file '{$file}' is YAML. To read it, PHP needs the yaml extension.");

        $this->makeCommand([])->publicLoadConfig($file);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/21
     */
    public function testLoadConfigThrowsWhenFileIsMissing(): void
    {
        $dir     = $this->getOutputDir('migration-cmd-missing-config');
        $command = $this->makeCommand([]);

        $this->expectException(ConfigNotFound::class);
        $this->expectExceptionMessage("Can't locate the configuration file");

        $command->publicLoadConfig($dir . '/missing.php');
    }

    public function testLoadConfigThrowsWhenPhpFileReturnsNoArray(): void
    {
        $file = $this->getOutputDir('migration-cmd-php-no-array') . '/config.php';
        file_put_contents($file, "<?php return 'x';");

        $this->expectException(ConfigFileNotValid::class);
        $this->expectExceptionMessage("The config file '{$file}' is not valid PHP.");

        $this->makeCommand([])->publicLoadConfig($file);
    }

    public function testLoadConfigWithIniFile(): void
    {
        $dir  = $this->getOutputDir('migration-cmd-ini');
        $file = $dir . '/config.ini';
        file_put_contents(
            $file,
            "[database]\nadapter=mysql\nhost=ini-host\ndbname=inidb\nusername=root\npassword=\n"
        );

        $command = $this->makeCommand([]);
        $config  = $command->publicLoadConfig($file);

        $this->assertSame('mysql', $config->adapter);
        $this->assertSame('ini-host', $config->host);
    }

    /**
     * The new names with hyphens in an INI file
     *
     * @see https://github.com/phalcon/migrations/issues/82
     */
    public function testLoadConfigWithIniFileAndNewNames(): void
    {
        $dir  = $this->getOutputDir('migration-cmd-ini-new-names');
        $file = $dir . '/config.ini';
        file_put_contents(
            $file,
            "[database]\nadapter=mysql\n[application]\nlog-in-db = true\nmigrations = db/m\n"
            . "ts-based = true\nexport-data-from-tables = a,b\n"
        );

        $config = $this->makeCommand([])->publicLoadConfig($file);

        $this->assertTrue($config->logInDb);
        $this->assertSame('db/m', $config->migrationsDir);
        $this->assertTrue($config->migrationsTsBased);
        $this->assertSame(['a', 'b'], $config->exportDataFromTables);
    }

    public function testLoadConfigWithJsonFile(): void
    {
        $dir  = $this->getOutputDir('migration-cmd-json');
        $file = $dir . '/config.json';
        file_put_contents($file, json_encode([
            'database' => [
                'adapter'  => 'mysql',
                'host'     => 'db-host',
                'dbname'   => 'mydb',
                'username' => 'user',
                'password' => 'pass',
            ],
        ]));

        $command = $this->makeCommand([]);
        $config  = $command->publicLoadConfig($file);

        $this->assertSame('mysql', $config->adapter);
        $this->assertSame('db-host', $config->host);
    }

    public function testLoadConfigWithJsonFileOfOtherCase(): void
    {
        $dir = $this->getOutputDir('migration-cmd-json-case');
        // The extension in upper case, and a space at the end of the name
        foreach (['config.JSON', 'config.json '] as $name) {
            file_put_contents($dir . '/' . $name, json_encode(['database' => ['adapter' => 'sqlite']]));

            $this->assertSame('sqlite', $this->makeCommand([])->publicLoadConfig($dir . '/' . $name)->adapter);
        }
    }

    public function testLoadConfigWithPhpFile(): void
    {
        $dir  = $this->getOutputDir('migration-cmd-config');
        $file = $dir . '/config.php';
        $this->writePhpConfig($file);

        $command = $this->makeCommand([]);
        $config  = $command->publicLoadConfig($file);

        $this->assertSame('mysql', $config->adapter);
        $this->assertSame('h', $config->host);
    }

    #[DataProvider('yamlExtensionProvider')]
    public function testLoadConfigWithYamlFile(string $extension): void
    {
        if (!function_exists('yaml_parse_file')) {
            $this->markTestSkipped('The yaml extension is not loaded');
        }

        $file = $this->getOutputDir('migration-cmd-yaml-file') . '/config.' . $extension;
        file_put_contents($file, "database:\n  adapter: mysql\n  host: db-host\n  dbname: mydb\n");

        $config = $this->makeCommand([])->publicLoadConfig($file);

        $this->assertSame('mysql', $config->adapter);
        $this->assertSame('db-host', $config->host);
    }

    public function testLogOptionsFromConfig(): void
    {
        $command = $this->makeCommand([]);
        $config  = Config::fromArray([
            'application' => [
                'log-path'  => 'logs/db1.log',
                'log-table' => 'db1_migrations',
            ],
        ]);

        $this->assertSame(
            [
                'log-path'  => '/project/logs/db1.log',
                'log-table' => 'db1_migrations',
            ],
            $command->publicLogOptions($config, '/project/')
        );
    }

    public function testLogOptionsFromParserWinOverConfig(): void
    {
        $command = $this->makeCommand(['--log-path=/var/log/db2.log', '--log-table=db2_migrations']);
        $config  = Config::fromArray([
            'application' => [
                'log-path'  => 'logs/db1.log',
                'log-table' => 'db1_migrations',
            ],
        ]);

        $this->assertSame(
            [
                'log-path'  => '/var/log/db2.log',
                'log-table' => 'db2_migrations',
            ],
            $command->publicLogOptions($config, '/project/')
        );
    }

    public function testLogOptionsWhenNotSet(): void
    {
        $command = $this->makeCommand([]);

        $this->assertSame(
            [
                'log-path'  => null,
                'log-table' => null,
            ],
            $command->publicLogOptions(Config::fromArray([]), '/project/')
        );
    }

    public function testPrintParameters(): void
    {
        $command = $this->makeCommand([]);

        ob_start();
        $command->publicPrintParameters([
            'config=s' => 'Configuration file',
            'force'    => 'Force overwrite',
        ]);
        $output = ob_get_clean();

        $this->assertStringContainsString('Options', $output);
        $this->assertStringContainsString('--config=s', $output);
        $this->assertStringContainsString('--force', $output);
    }

    public function testRunCleanWithDataOnlyEmptiesTheTable(): void
    {
        $dir = $this->getOutputDir('cmd-actions');
        $this->writeSqliteConfig($dir, ['log-in-db' => true]);
        $db = $this->sqliteDb($dir);
        $db->execute('CREATE TABLE cmd_clean_a (id INTEGER NOT NULL PRIMARY KEY)');
        $db->execute('CREATE TABLE cmd_clean_b (id INTEGER NOT NULL PRIMARY KEY)');
        $db->execute('INSERT INTO cmd_clean_a (id) VALUES (1)');
        $db->execute('INSERT INTO cmd_clean_b (id) VALUES (1)');

        $output = $this->runAction([
            'clean',
            '--directory=' . $dir,
            '--config=config.php',
            '--force',
            '--data-only',
            '--table=cmd_clean_a',
        ]);

        $this->assertStringContainsString('The data of table cmd_clean_a was deleted', $output);
        $this->assertStringNotContainsString('cmd_clean_b', $output);
        $this->assertSame(['cmd_clean_a', 'cmd_clean_b'], $db->listTables(''));
        $this->assertSame([], $db->fetchAll('SELECT id FROM cmd_clean_a'));
        $this->assertCount(1, $db->fetchAll('SELECT id FROM cmd_clean_b'));
    }

    public function testRunCleanWithForceDropsTables(): void
    {
        $dir = $this->getOutputDir('cmd-actions');
        $this->writeSqliteConfig($dir, ['log-in-db' => true]);
        $db = $this->sqliteDb($dir);
        $db->execute('CREATE TABLE cmd_clean (id INTEGER NOT NULL PRIMARY KEY)');

        $output = $this->runAction(['clean', '--directory=' . $dir, '--config=config.php', '--force']);

        $this->assertStringContainsString('Table cmd_clean was dropped', $output);
        $this->assertStringContainsString('The migrations log was reset', $output);
        $this->assertSame([Migrations::MIGRATION_LOG_TABLE], $db->listTables(''));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/82
     */
    public function testRunCleanWithForceFalseThrows(): void
    {
        $dir = $this->getOutputDir('cmd-clean-force-false');
        $this->writePhpConfig($dir . '/config.php');

        $command = $this->makeCommand(['clean', '--directory=' . $dir, '--config=config.php', '--force=false']);

        $this->expectException(CleanNeedsForce::class);
        $this->expectExceptionMessage('The clean action drops tables or deletes data: add --force to run it.');

        ob_start();
        try {
            $command->run();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/72
     */
    public function testRunCleanWithoutForceThrows(): void
    {
        $dir = $this->getOutputDir('cmd-clean-no-force');
        $this->writePhpConfig($dir . '/config.php');

        $command = $this->makeCommand(['clean', '--directory=' . $dir, '--config=config.php']);

        $this->expectException(CleanNeedsForce::class);
        $this->expectExceptionMessage('The clean action drops tables or deletes data: add --force to run it.');

        ob_start();
        try {
            $command->run();
        } finally {
            ob_end_clean();
        }
    }

    public function testRunExportPrintsSqlOfVersion(): void
    {
        $dir = $this->getOutputDir('cmd-actions');
        $this->writeSqliteConfig($dir, []);
        $this->writeMigrationFile($dir . '/m', '1.0.0', 'cmd_export', ['id'], false);
        $this->writeMigrationFile($dir . '/m', '1.0.1', 'cmd_export', ['id', 'code'], false);

        $output = $this->runAction([
            'export',
            '--directory=' . $dir,
            '--config=config.php',
            '--migrations=m',
            '--version=1.0.0',
        ]);

        // The schema of 1.0.0: no "code" column of 1.0.1
        $this->assertSame(
            "CREATE TABLE \"cmd_export\" (\n    \"id\" INTEGER NOT NULL,\n    PRIMARY KEY (\"id\")\n);"
            . PHP_EOL . PHP_EOL,
            $output
        );
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/82
     */
    public function testRunGenerateDescrOfCliWinsOverConfig(): void
    {
        $dir = $this->getOutputDir('cmd-descr-cli-wins');
        mkdir($dir . '/m');
        // A description needs ts-based (#333)
        $this->writeSqliteConfig($dir, ['descr' => 'config', 'ts-based' => true]);

        $command = $this->makeCommand([
            'generate',
            '--directory=' . $dir,
            '--config=config.php',
            '--migrations=m',
            '--descr=cli',
        ]);

        ob_start();
        try {
            $command->run();
        } finally {
            ob_end_clean();
            // generate sets the timestamp type, and the type is static
            ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
        }

        // An empty database also gives a version folder
        $this->assertCount(1, (array) glob($dir . '/m/*_cli'));
        $this->assertSame([], glob($dir . '/m/*_config'));
    }

    public function testRunGeneratePassesTheOptions(): void
    {
        $dir = $this->getOutputDir('cmd-actions');
        mkdir($dir . '/m');
        $this->writeSqliteConfig($dir, ['namespace' => 'Config\\Ns']);
        $db = $this->sqliteDb($dir);
        $db->execute('CREATE TABLE "cmd_gen" ("id" INTEGER NOT NULL)');
        $db->execute('INSERT INTO "cmd_gen" VALUES (1)');
        $db->execute('CREATE TABLE "cmd_gen_log" ("version" TEXT)');
        $base = ['generate', '--directory=' . $dir, '--config=config.php', '--migrations=m', '--log-table=cmd_gen_log'];

        // The version, the data, the namespace of the CLI, and the log table is not a table to generate
        $this->runAction(array_merge($base, ['--version=2.0.0', '--data=always', '--namespace=Cli\\Ns']));
        $code = (string) file_get_contents($dir . '/m/2.0.0/cmd_gen.php');
        // Force writes over the version
        $this->runAction(array_merge($base, ['--version=2.0.0', '--force']));
        $this->runAction(array_merge($base, ['--version=3.0.0', '--export-data-from-tables=cmd_gen']));
        // A dry run writes no files, and shows the SQL
        $dry = $this->runAction(array_merge($base, ['--version=4.0.0', '--dry']));

        $this->assertFileExists($dir . '/m/2.0.0/cmd_gen.dat');
        $this->assertFileDoesNotExist($dir . '/m/2.0.0/cmd_gen_log.php');
        $this->assertStringContainsString("\nnamespace Cli\\Ns;\n", $code);
        $this->assertStringContainsString(
            "\nnamespace Config\\Ns;\n",
            (string) file_get_contents($dir . '/m/2.0.0/cmd_gen.php')
        );
        $this->assertFileExists($dir . '/m/3.0.0/cmd_gen.dat');
        $this->assertDirectoryDoesNotExist($dir . '/m/4.0.0');
        $this->assertStringContainsString('PRAGMA "main".table_info("cmd_gen")', $dry);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/735
     */
    public function testRunGenerateTrimsTheDataTablesOfTheConfig(): void
    {
        $dir = $this->getOutputDir('cmd-trim-data-tables');
        mkdir($dir . '/m');
        $this->writeSqliteConfig($dir, ['export-data-from-tables' => ['cmd_trim ']]);
        $this->sqliteDb($dir)->execute('CREATE TABLE "cmd_trim" ("id" INTEGER)');

        $this->runAction(['generate', '--directory=' . $dir, '--config=config.php', '--migrations=m']);

        $this->assertFileExists($dir . '/m/1.0.0/cmd_trim.dat');
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/82
     */
    public function testRunGenerateTsBasedOfCliWinsOverConfig(): void
    {
        $dir = $this->getOutputDir('cmd-ts-based-cli-wins');
        mkdir($dir . '/m');
        $this->writeSqliteConfig($dir, ['ts-based' => true]);

        $command = $this->makeCommand([
            'generate',
            '--directory=' . $dir,
            '--config=config.php',
            '--migrations=m',
            '--ts-based=false',
        ]);

        ob_start();
        try {
            $command->run();
        } finally {
            ob_end_clean();
            ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
        }

        // A dotted version, not a timestamp version
        $this->assertDirectoryExists($dir . '/m/1.0.0');
    }

    public function testRunGenerateVerbosePrintsTheSqlAndWritesTheFiles(): void
    {
        $dir = $this->getOutputDir('cmd-verbose');
        mkdir($dir . '/m');
        $this->writeSqliteConfig($dir, []);
        $this->sqliteDb($dir)->execute('CREATE TABLE "cmd_verbose" ("id" INTEGER NOT NULL)');

        $output = $this->runAction(
            ['generate', '--directory=' . $dir, '--config=config.php', '--migrations=m', '--verbose']
        );

        $this->assertFileExists($dir . '/m/1.0.0/cmd_verbose.php');
        $this->assertStringContainsString('PRAGMA "main".table_info("cmd_verbose")', $output);
    }

    public function testRunGivesTheLogOptionsToEachAction(): void
    {
        $dir = $this->getOutputDir('cmd-actions');
        $this->writeMigrationFile($dir . '/m', '1.0.0', 'cmd_log_a', ['id'], false);
        $this->writeMigrationFile($dir . '/m', '1.0.1', 'cmd_log_b', ['id'], false);
        $this->writeSqliteConfig($dir, []);
        $base = ['--directory=' . $dir, '--config=config.php', '--migrations=m', '--log-in-db', '--log-table=cmd_log'];

        // The version and the SQL of verbose
        $run  = $this->runAction(array_merge(['run'], $base, ['--version=1.0.0', '--verbose']));
        $list = $this->runAction(array_merge(['list'], $base));
        $this->runAction(array_merge(['clean'], $base, ['--force']));

        $this->assertStringContainsString('CREATE TABLE "cmd_log_a"', $run);
        $this->assertStringContainsString('│ 1.0.0                     │            Y │', $list);
        $this->assertStringContainsString('│ 1.0.1                     │            N │', $list);
        // clean keeps the log table of its options, and resets it
        $this->assertSame(['cmd_log'], $this->sqliteDb($dir)->listTables(''));
        $this->assertSame([], $this->sqliteDb($dir)->fetchAll('SELECT version FROM "cmd_log"'));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/804
     */
    public function testRunKnowsTheOptionOfASubclass(): void
    {
        $dir = $this->getOutputDir('cmd-actions');
        $this->writeSqliteConfig($dir, []);
        $argv    = ['clean', '--directory=' . $dir, '--config=config.php', '--force', '--tenant=a', '--shard=2'];
        $command = new class ($this->makeParser($argv)) extends Migration {
            public function getPossibleParams(): array
            {
                return parent::getPossibleParams() + ['shard=i' => 'The shard', 'tenant=s' => 'The tenant'];
            }
        };

        ob_start();
        $command->run();
        $output = (string) ob_get_clean();
        Migrations::resetStorage();

        $this->assertStringContainsString('The migrations log was reset', $output);
    }

    public function testRunListPrintsVersionsAndStatus(): void
    {
        $dir = $this->getOutputDir('cmd-actions');
        mkdir($dir . '/m/1.0.0', 0755, true);
        mkdir($dir . '/m/1.0.1');
        mkdir($dir . '/.phalcon');
        file_put_contents($dir . '/.phalcon/migration-version', "1.0.0\n");
        $this->writeSqliteConfig($dir, ['log-in-db' => false]);

        $output = $this->runAction(['list', '--directory=' . $dir, '--config=config.php', '--migrations=m']);

        $this->assertStringContainsString(
            sprintf('│ %-25s │ %12s │', '1.0.0', 'Y') . PHP_EOL . sprintf('│ %-25s │ %12s │', '1.0.1', 'N'),
            $output
        );
    }

    /**
     * The CLI option and the config key give the wait to run: it stops after the wait.
     * The CLI wins, also with 0.
     *
     * @see https://github.com/phalcon/migrations/issues/348
     */
    #[DataProvider('lockWaitProvider')]
    public function testRunLockWaitOfCliAndConfig(array $application, array $flags, int $seconds): void
    {
        $start   = hrtime(true);
        $error   = $this->runWithTheLockTaken($this->getOutputDir('cmd-actions/lock-wait'), $application, $flags);
        $elapsed = (hrtime(true) - $start) / 1e9;

        $this->assertInstanceOf(RunLockTaken::class, $error);
        $this->assertGreaterThanOrEqual($seconds, $elapsed);
        $this->assertLessThan($seconds + 1, $elapsed);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/82
     */
    public function testRunLogInDbOfCliWinsOverConfig(): void
    {
        $dir = $this->getOutputDir('cmd-log-in-db-cli-wins');
        mkdir($dir . '/m/1.0.0', 0755, true);
        $this->writeSqliteConfig($dir, ['log-in-db' => true]);

        $command = $this->makeCommand([
            'run',
            '--directory=' . $dir,
            '--config=config.php',
            '--migrations=m',
            '--log-in-db=false',
        ]);

        ob_start();
        try {
            $command->run();
        } finally {
            ob_end_clean();
            Migrations::resetStorage();
        }

        // The file log, not the log table
        $this->assertTrue(is_file($dir . '/.phalcon/migration-version'));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/804
     */
    public function testRunMigrateFilesPrintsItsOwnHelp(): void
    {
        $output = $this->runAction(['migrate-files', '--help']);

        $this->assertStringContainsString('Updates migration files', $output);
        $this->assertStringNotContainsString('Generates/Run a Migration', $output);
    }

    public function testRunMigrateFilesUpdatesFiles(): void
    {
        $dir  = $this->getOutputDir('cmd-actions');
        $file = $dir . '/migration.php';
        file_put_contents($file, "<?php\nuse Phalcon\\Db\\Column;\n");

        $output = $this->runAction(['migrate-files', '--migrations=' . $dir]);

        $this->assertStringContainsString('Updated 1 file(s) out of 1 scanned.', $output);
        $this->assertSame("<?php\nuse Phalcon\\Migrations\\Db\\Column;\n", file_get_contents($file));
    }

    /**
     * The CLI flag and the config key take no run lock; the CLI wins over the config
     *
     * @see https://github.com/phalcon/migrations/issues/348
     */
    #[DataProvider('skipLockProvider')]
    public function testRunSkipLockOfCliAndConfig(array $application, array $flags, bool $stops): void
    {
        $error = $this->runWithTheLockTaken($this->getOutputDir('cmd-actions/skip-lock'), $application, $flags);

        if ($stops) {
            $this->assertInstanceOf(RunLockTaken::class, $error);
        } else {
            $this->assertNull($error);
        }
    }

    /**
     * The CLI flag and the config key turn the version transaction off: a version that fails
     * prints the message of a run with no transaction
     *
     * @see https://github.com/phalcon/migrations/issues/350
     */
    #[DataProvider('skipTransactionProvider')]
    public function testRunSkipTransactionOfCliAndConfig(array $application, array $flags, bool $message): void
    {
        $dir = $this->getOutputDir('cmd-actions/skip-transaction');
        mkdir($dir . '/m/1.0.0', 0755, true);
        file_put_contents(
            $dir . '/m/1.0.0/issue_350_b.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n"
            . "    public function morph(): void\n    {\n"
            . "        \$this->morphTable('issue_350_b', ['columns' => [new Column('id', ['notNull' => true,"
            . " 'primary' => true, 'type' => Column::TYPE_INTEGER])]]);\n    }\n\n"
            . "    public function up(): void\n    {\n"
            . "        \$this->getConnection()->execute('INSERT INTO issue_350_missing VALUES (1)');\n    }\n};\n"
        );
        $this->writeSqliteConfig($dir, $application);

        Migrations::resetStorage();
        ob_start();
        try {
            $this->makeCommand(array_merge(
                ['run', '--directory=' . $dir, '--config=config.php', '--migrations=m'],
                $flags
            ))->run();
            $this->fail('The run did not stop');
        } catch (PDOException) {
            // The version fails: the test reads the output
        } finally {
            $output = (string) ob_get_clean();
            Migrations::resetStorage();
        }

        $this->assertSame($message, str_contains($output, 'stopped with no transaction'));
    }

    /**
     * The next argument is an option, or there is none: the parser gives true. An empty text, for example from
     * a variable of the shell, is also no value.
     *
     * @see https://github.com/phalcon/migrations/issues/737
     * @see https://github.com/phalcon/migrations/issues/804
     */
    #[DataProvider('optionWithNoValueProvider')]
    public function testRunStopsForAnOptionWithNoValue(string $option): void
    {
        $dir = $this->getOutputDir('cmd-no-value');
        mkdir($dir . '/m/1.0.0', 0755, true);
        $this->writeSqliteConfig($dir, []);
        // The parser keeps an earlier value of the option
        $values = ['config' => 'config.php', 'directory' => $dir, 'migrations' => 'm'];
        unset($values[$option]);
        $argv = ['--force'];
        foreach ($values as $name => $value) {
            $argv[] = '--' . $name . '=' . $value;
        }

        foreach (['--' . $option, '--' . $option . '='] as $flag) {
            $error = null;
            try {
                $this->runAction(['run', $flag, ...$argv]);
            } catch (OptionNeedsValue $exception) {
                $error = $exception->getMessage();
            }

            $this->assertSame("The option --$option needs a value, for example --$option=<value>", $error);
            $this->assertFileDoesNotExist($dir . '/db.sqlite');
        }
    }

    /**
     * Each action checks each option, also an option that it does not use
     *
     * @see https://github.com/phalcon/migrations/issues/737
     */
    #[TestWith(['clean'])]
    #[TestWith(['export'])]
    #[TestWith(['generate'])]
    #[TestWith(['import-log'])]
    #[TestWith(['list'])]
    public function testRunStopsForAnOptionWithNoValueInEachAction(string $action): void
    {
        $dir = $this->getOutputDir('cmd-no-value');
        mkdir($dir . '/m');
        $this->writeSqliteConfig($dir, []);

        $this->expectException(OptionNeedsValue::class);
        $this->expectExceptionMessage('The option --lock-wait needs a value');

        $this->runAction(
            [$action, '--directory=' . $dir, '--config=config.php', '--migrations=m', '--force', '--lock-wait']
        );
    }

    /**
     * Before, clean dropped all the tables for an option that it did not know
     *
     * @see https://github.com/phalcon/migrations/issues/804
     */
    #[DataProvider('unknownOptionProvider')]
    public function testRunStopsForAnUnknownOption(array $flags, string $message): void
    {
        $dir = $this->getOutputDir('cmd-actions');
        $this->writeSqliteConfig($dir, []);
        $db = $this->sqliteDb($dir);
        $db->execute('CREATE TABLE cmd_unknown_a (id INTEGER)');
        $db->execute('CREATE TABLE cmd_unknown_b (id INTEGER)');

        $error = null;
        try {
            $this->runAction(array_merge(
                ['clean', '--directory=' . $dir, '--config=config.php', '--force'],
                $flags
            ));
        } catch (UnknownOption $exception) {
            $error = $exception->getMessage();
        }

        $this->assertSame($message, $error);
        $this->assertSame(['cmd_unknown_a', 'cmd_unknown_b'], $db->listTables(''));
    }

    /**
     * The check comes before the command reads the configuration
     *
     * @see https://github.com/phalcon/migrations/issues/804
     */
    public function testRunStopsForAnUnknownOptionWithNoConfiguration(): void
    {
        $this->expectException(UnknownOption::class);
        $this->expectExceptionMessage("Unknown option '--conifg'. Did you mean '--config'?");

        $this->runAction(
            ['run', '--directory=' . $this->getOutputDir('cmd-unknown-config'), '--conifg=config.php']
        );
    }

    /**
     * Only generate and run have --dry: clean gives no such suggestion
     *
     * @see https://github.com/phalcon/migrations/issues/804
     */
    #[TestWith(['generate'])]
    #[TestWith(['run'])]
    public function testRunSuggestsDryForDryRun(string $action): void
    {
        $this->expectException(UnknownOption::class);
        $this->expectExceptionMessage("Unknown option '--dry-run'. Did you mean '--dry'?");

        $this->runAction([$action, '--dry-run']);
    }

    /**
     * An absolute --config does not start in the --directory.
     *
     * @see https://github.com/phalcon/migrations/issues/21
     */
    public function testRunWithAbsoluteConfigPath(): void
    {
        $configDir  = $this->getOutputDir('cmd-absolute-config');
        $projectDir = $this->getOutputDir('cmd-absolute-config-project');
        $this->writePhpConfig($configDir . '/config.php');

        $command = $this->makeCommand([
            'unknown-action',
            '--directory=' . $projectDir,
            '--config=' . $configDir . '/config.php',
        ]);

        $this->expectException(UnknownAction::class);
        $this->expectExceptionMessage('Unknown action');

        ob_start();
        try {
            $command->run();
        } finally {
            ob_end_clean();
        }
    }

    public function testRunWithAppConfigFolderOrIniFile(): void
    {
        // The folder app/config/, and the extension ini
        $base = $this->getOutputDir('cmd-actions');
        $app  = $base . '/app';
        mkdir($app . '/app/config', 0755, true);
        mkdir($app . '/m');
        file_put_contents(
            $app . '/app/config/config.php',
            "<?php return ['database' => ['adapter' => 'sqlite', 'dbname' => '" . $app . "/db.sqlite'],"
            . " 'application' => ['migrations' => 'm']];"
        );
        $ini = $base . '/ini';
        mkdir($ini . '/config', 0755, true);
        mkdir($ini . '/m');
        file_put_contents(
            $ini . '/config/config.ini',
            "[database]\nadapter = sqlite\ndbname = " . $ini . "/db.sqlite\n[application]\nmigrations = m\n"
        );

        $this->assertStringContainsString(
            'Migrations were not found at ' . $app . '/m',
            $this->runAction(['list', '--directory=' . $app])
        );
        $this->assertStringContainsString(
            'Migrations were not found at ' . $ini . '/m',
            $this->runAction(['list', '--directory=' . $ini])
        );
    }

    #[DataProvider('defaultMigrationsDirProvider')]
    public function testRunWithDefaultMigrationsDir(string $migrations): void
    {
        $dir = $this->getOutputDir('cmd-actions');
        mkdir($dir . '/' . $migrations, 0755, true);
        $this->writeSqliteConfig($dir, []);

        $output = $this->runAction(['list', '--directory=' . $dir, '--config=config.php']);

        $this->assertStringContainsString('Migrations were not found at ' . $dir . '/' . $migrations, $output);
    }

    /**
     * run --dry prints the plan and makes no table, also no log table
     *
     * @see https://github.com/phalcon/migrations/issues/346
     */
    public function testRunWithDryPrintsThePlan(): void
    {
        $dir = $this->getOutputDir('cmd-run-dry');
        $this->writeMigrationFile($dir . '/m', '1.0.0', 'cmd_dry_a', ['id'], false);
        $this->writeSqliteConfig($dir, []);

        $output = $this->runAction(
            ['run', '--directory=' . $dir, '--config=config.php', '--migrations=m', '--log-in-db', '--dry']
        );

        $this->assertStringContainsString('Version 1.0.0 will be migrated', $output);
        $this->assertSame([], $this->sqliteDb($dir)->listTables(''));
    }

    public function testRunWithHActionPrintsHelp(): void
    {
        $command = $this->makeCommand(['h']);

        ob_start();
        $command->run();
        $output = ob_get_clean();

        $this->assertStringContainsString('Help', $output);
    }

    /**
     * The help comes also when an option has no value
     *
     * @see https://github.com/phalcon/migrations/issues/737
     */
    #[TestWith([['help', '--table']])]
    #[TestWith([['--log-table']])]
    public function testRunWithHelpActionAndNoValuePrintsHelp(array $argv): void
    {
        $this->assertStringContainsString('Help', $this->runAction($argv));
    }

    public function testRunWithHelpActionPrintsHelp(): void
    {
        $command = $this->makeCommand(['help']);

        ob_start();
        $command->run();
        $output = ob_get_clean();

        $this->assertStringContainsString('Help', $output);
    }

    /**
     * Before, clean dropped the tables. The help comes also next to an option that is not correct.
     *
     * @see https://github.com/phalcon/migrations/issues/804
     */
    #[TestWith([['--help']])]
    #[TestWith([['-h']])]
    #[TestWith([['-help']])]
    #[TestWith([['--help', '--tables=cmd_help', '--version']])]
    public function testRunWithHelpOptionPrintsHelp(array $flags): void
    {
        $dir = $this->getOutputDir('cmd-actions');
        $this->writeSqliteConfig($dir, []);
        $db = $this->sqliteDb($dir);
        $db->execute('CREATE TABLE cmd_help (id INTEGER)');

        $output = $this->runAction(array_merge(
            ['clean', '--directory=' . $dir, '--config=config.php', '--force'],
            $flags
        ));

        $this->assertStringContainsString('Generates/Run a Migration', $output);
        $this->assertSame(['cmd_help'], $db->listTables(''));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/348
     */
    public function testRunWithLockWaitThatIsNotValidThrows(): void
    {
        $error = $this->runWithTheLockTaken($this->getOutputDir('cmd-actions/lock-wait'), [], ['--lock-wait=abc']);

        $this->assertInstanceOf(LockWaitNotValid::class, $error);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/415
     */
    #[DataProvider('fileLogSettingProvider')]
    public function testRunWithLogInDbFalseKeepsTheFileLog(array $application, array $argv): void
    {
        $dir = $this->getOutputDir('cmd-log-file');
        mkdir($dir . '/m');
        $this->writeSqliteConfig($dir, $application);

        $messages = $this->deprecationsOf($this->makeCommand(array_merge([
            'run',
            '--directory=' . $dir,
            '--config=config.php',
            '--migrations=m',
        ], $argv)));

        $this->assertSame([], $messages);
        $this->assertFileExists($dir . '/.phalcon/migration-version');
        $this->assertSame([], $this->sqliteDb($dir)->listTables(''));
    }

    /**
     * A relative folder of the config starts in the --directory
     */
    public function testRunWithMigrationsDirOfConfig(): void
    {
        $dir = $this->getOutputDir('cmd-actions');
        mkdir($dir . '/db/m', 0755, true);
        $this->writeSqliteConfig($dir, ['migrations' => 'db/m']);

        $output = $this->runAction(['list', '--directory=' . $dir, '--config=config.php']);

        $this->assertStringContainsString('Migrations were not found at ' . $dir . '/db/m', $output);
    }

    /**
     * 6.0: with no setting, the log is in the database, with no notice
     *
     * @see https://github.com/phalcon/migrations/issues/415
     */
    public function testRunWithNoLogSettingUsesTheDatabaseLog(): void
    {
        $dir = $this->getOutputDir('cmd-log-default');
        mkdir($dir . '/m');
        $this->writeSqliteConfig($dir, []);

        $messages = $this->deprecationsOf($this->makeCommand([
            'run',
            '--directory=' . $dir,
            '--config=config.php',
            '--migrations=m',
        ]));

        $this->assertSame([], $messages);
        $this->assertSame(['phalcon_migrations'], $this->sqliteDb($dir)->listTables(''));
        $this->assertFileDoesNotExist($dir . '/.phalcon/migration-version');
    }

    public function testRunWithNullActionPrintsHelp(): void
    {
        $command = $this->makeCommand([]);

        ob_start();
        $command->run();
        $output = ob_get_clean();

        $this->assertStringContainsString('Help', $output);
    }

    /**
     * Without --config, the command finds config/config.php in the --directory
     */
    public function testRunWithoutConfigOptionFindsConfigFile(): void
    {
        $dir = $this->getOutputDir('cmd-actions');
        mkdir($dir . '/config');
        mkdir($dir . '/m');
        $this->writeSqliteConfig($dir . '/config', ['migrations' => 'm']);

        $output = $this->runAction(['list', '--directory=' . $dir]);

        $this->assertStringContainsString('Migrations were not found at ' . $dir . '/m', $output);
    }

    public function testRunWithQuestionMarkPrintsHelp(): void
    {
        $command = $this->makeCommand(['?']);

        ob_start();
        $command->run();
        $output = ob_get_clean();

        $this->assertStringContainsString('Help', $output);
    }

    /**
     * The old option stops each action, also next to the new option
     *
     * @see https://github.com/phalcon/migrations/issues/415
     * @see https://github.com/phalcon/migrations/issues/804
     */
    #[TestWith([['generate', '--exportDataFromTables=table1,table2']])]
    #[TestWith([['generate', '--export-data-from-tables=new', '--exportDataFromTables=old']])]
    #[TestWith([['run', '--exportDataFromTables=table1']])]
    public function testRunWithRemovedOptionThrows(array $argv): void
    {
        $this->expectException(RemovedCliOption::class);
        $this->expectExceptionMessage(
            "The '--exportDataFromTables' option was removed in 6.0. Use '--export-data-from-tables'."
        );

        $this->runAction($argv);
    }

    public function testRunWithUnknownActionThrows(): void
    {
        $dir = $this->getOutputDir('cmd-unknown');
        $this->writePhpConfig($dir . '/config.php');

        $command = $this->makeCommand(['unknown-action', '--directory=' . $dir, '--config=config.php']);

        $this->expectException(UnknownAction::class);
        $this->expectExceptionMessage('Unknown action');

        ob_start();
        try {
            $command->run();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The E_USER_DEPRECATED messages of the command
     */
    private function deprecationsOf(MigrationFake $command): array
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
        // The log storage is static: a log of an earlier test must not stay
        Migrations::resetStorage();
        ob_start();
        try {
            $command->run();
        } finally {
            ob_end_clean();
            restore_error_handler();
            Migrations::resetStorage();
        }

        return $messages;
    }

    /**
     * Loads the config file. Returns the exception and the warnings that PHP shows.
     *
     * @return array{0: Throwable|null, 1: string[]}
     */
    private function loadConfigWithWarnings(string $file): array
    {
        $exception = null;
        $warnings  = [];
        $reporting = error_reporting();
        set_error_handler(static function (int $level, string $message) use (&$warnings, $reporting): bool {
            // Only a warning that PHP shows: the @ operator changes error_reporting() during the call
            if (error_reporting() === $reporting) {
                $warnings[] = $message;
            }

            return true;
        });
        try {
            $this->makeCommand([])->publicLoadConfig($file);
        } catch (Throwable $error) {
            $exception = $error;
        } finally {
            restore_error_handler();
        }

        return [$exception, $warnings];
    }

    private function makeCommand(array $argv): MigrationFake
    {
        return new MigrationFake($this->makeParser($argv));
    }

    private function makeParser(array $argv): Parser
    {
        $parser = new Parser();
        $parser->parse(array_merge(['script'], $argv));

        return $parser;
    }

    /**
     * Runs the command and returns its output
     */
    private function runAction(array $argv): string
    {
        // The log storage is static: a log of an earlier test must not stay
        Migrations::resetStorage();
        ob_start();
        try {
            $this->makeCommand($argv)->run();
        } finally {
            $output = (string) ob_get_clean();
            Migrations::resetStorage();
        }

        return $output;
    }

    /**
     * Runs the command run on a folder with one version, while another
     * connection holds the run lock of its SQLite database (#348)
     *
     * @return Throwable|null The error of the run
     */
    private function runWithTheLockTaken(string $dir, array $application, array $flags): ?Throwable
    {
        mkdir($dir . '/m/1.0.0', 0755, true);
        file_put_contents(
            $dir . '/m/1.0.0/issue_348_c.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n"
            . "    public function morph(): void\n    {\n"
            . "        \$this->morphTable('issue_348_c', ['columns' => [new Column('id', ['notNull' => true,"
            . " 'primary' => true, 'type' => Column::TYPE_INTEGER])]]);\n    }\n};\n"
        );
        $this->writeSqliteConfig($dir, $application);

        $config = Config::fromArray(['database' => ['adapter' => 'sqlite', 'dbname' => $dir . '/db.sqlite']]);
        $lock   = new RunLock(Connection::fromConfig($config), $config, 'phalcon_migrations');
        $error  = null;
        Migrations::resetStorage();
        ob_start();
        try {
            $this->assertTrue($lock->acquire(0));
            $this->makeCommand(array_merge(
                ['run', '--directory=' . $dir, '--config=config.php', '--migrations=m'],
                $flags
            ))->run();
        } catch (Throwable $exception) {
            $error = $exception;
        } finally {
            ob_end_clean();
            $lock->release();
            Migrations::resetStorage();
        }

        return $error;
    }

    /**
     * The SQLite database of the config of writeSqliteConfig()
     */
    private function sqliteDb(string $dir): AdapterInterface
    {
        return AdapterFactory::create(Connection::fromConfig(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => $dir . '/db.sqlite'],
        ])));
    }

    private function writePhpConfig(string $file): void
    {
        $content  = "<?php\n";
        $content .= "return ['database' => [\n";
        $content .= "    'adapter' => 'mysql', 'host' => 'h',\n";
        $content .= "    'dbname' => 'd', 'username' => 'u', 'password' => '',\n";
        $content .= "]];\n";
        file_put_contents($file, $content);
    }

    /**
     * Writes config.php for a SQLite database in the folder
     */
    private function writeSqliteConfig(string $dir, array $application): void
    {
        file_put_contents(
            $dir . '/config.php',
            '<?php return ' . var_export([
                'application' => $application,
                'database'    => ['adapter' => 'sqlite', 'dbname' => $dir . '/db.sqlite'],
            ], true) . ';'
        );
    }
}
