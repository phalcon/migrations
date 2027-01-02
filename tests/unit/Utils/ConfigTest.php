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

namespace Phalcon\Migrations\Tests\Unit\Utils;

use ArrayObject;
use Generator;
use Phalcon\Migrations\Exception\ExportTablesNotValid;
use Phalcon\Migrations\Exception\LockWaitNotValid;
use Phalcon\Migrations\Exception\RemovedOption;
use Phalcon\Migrations\Exception\UnknownOption;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

use function array_combine;
use function array_map;
use function var_export;

final class ConfigTest extends AbstractTestCase
{
    /**
     * A text value of a boolean option (a quoted INI or YAML value, an
     * environment variable)
     *
     * @see https://github.com/phalcon/migrations/issues/282
     */
    public static function booleanTextProvider(): array
    {
        return [
            'false'        => ['false', false],
            'FALSE'        => ['FALSE', false],
            'no'           => ['no', false],
            'n'            => ['n', false],
            'off'          => ['off', false],
            '0'            => ['0', false],
            'empty'        => ['', false],
            'spaces false' => [' false ', false],
            'true'         => ['true', true],
            'yes'          => ['yes', true],
            'y'            => ['y', true],
            'on'           => ['on', true],
            '1'            => ['1', true],
        ];
    }

    /**
     * The values of lock-wait that are not a whole number of seconds, 0 or more
     *
     * @see https://github.com/phalcon/migrations/issues/348
     */
    public static function lockWaitNotValidProvider(): array
    {
        return [
            'an empty text'   => [''],
            'a negative text' => ['-1'],
            'a decimal text'  => ['1.5'],
            'a word'          => ['abc'],
            'a negative int'  => [-1],
            'a float'         => [1.5],
            'a boolean'       => [true],
            'null'            => [null],
        ];
    }

    /**
     * A value of lock-wait (the PHP API, the config, the CLI) and its seconds
     *
     * @see https://github.com/phalcon/migrations/issues/348
     */
    public static function lockWaitProvider(): array
    {
        return [
            'zero'               => [0, 0],
            'an int'             => [5, 5],
            'a text'             => ['5', 5],
            'a text with spaces' => [' 5 ', 5],
            'a text of zero'     => ['0', 0],
        ];
    }

    /**
     * A key near a known key, and the known key of the message
     *
     * @see https://github.com/phalcon/migrations/issues/415
     */
    public static function nearKeysProvider(): array
    {
        return [
            'migratons'          => ['migratons', 'migrations'],
            'migration'          => ['migration', 'migrations'],
            'ts-base'            => ['ts-base', 'ts-based'],
            'tsBased'            => ['tsBased', 'ts-based'],
            'log_in_db'          => ['log_in_db', 'log-in-db'],
            'logpath'            => ['logpath', 'log-path'],
            'log-tabel'          => ['log-tabel', 'log-table'],
            'namespaces'         => ['namespaces', 'namespace'],
            'truncte'            => ['truncte', 'truncate'],
            'Truncate'           => ['Truncate', 'truncate'],
            'skip-foreign-check' => ['skip-foreign-check', 'skip-foreign-checks'],
            // Near only when the case and the separators do not count: 3 "-" or "_" changes, 20 case changes
            'EXPORT_DATA_FROM_TABLES' => ['EXPORT_DATA_FROM_TABLES', 'export-data-from-tables'],
            // Near only with no separators: 2 "-" changes and 1 letter, and no old name is near
            'skipforeigncheck'   => ['skipforeigncheck', 'skip-foreign-checks'],
            // 2 changes from log-path and from log-table: the first in alphabetical order
            'log-tabh'           => ['log-tabh', 'log-path'],
            // Near an old name: the new name
            'migrations-dir'      => ['migrations-dir', 'migrations'],
            'migrations_dir'      => ['migrations_dir', 'migrations'],
            'MigrationsDir'       => ['MigrationsDir', 'migrations'],
            'migrations-ts-based' => ['migrations-ts-based', 'ts-based'],
        ];
    }

    /**
     * The keys of a usual Phalcon project config, and a key far from all
     * the known keys (6 changes from descr)
     *
     * @see https://github.com/phalcon/migrations/issues/415
     */
    public static function projectKeysProvider(): array
    {
        $keys = [
            'appDir',
            'baseUri',
            'cacheDir',
            'controllersDir',
            'cryptSalt',
            'data',
            'debug',
            'description',
            'env',
            'libraryDir',
            'logsDir',
            'modelsDir',
            'name',
            'pluginsDir',
            'publicUrl',
            'timezone',
            'version',
            'viewsDir',
        ];

        return array_combine($keys, array_map(static fn (string $key): array => [$key], $keys));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/415
     */
    public static function removedNamesProvider(): array
    {
        return [
            'exportDataFromTables' => ['exportDataFromTables', 'export-data-from-tables'],
            'logInDb'              => ['logInDb', 'log-in-db'],
            'migrationsDir'        => ['migrationsDir', 'migrations'],
            'migrationsTsBased'    => ['migrationsTsBased', 'ts-based'],
        ];
    }

    /**
     * An application block that is not an array (a framework config) has
     * the same check
     */
    public function testFromArrayChecksApplicationObject(): void
    {
        $this->expectException(UnknownOption::class);
        $this->expectExceptionMessage("Unknown option 'migratons'. Did you mean 'migrations'?");

        Config::fromArray(['application' => new ArrayObject(['migratons' => 'm'])]);
    }

    /**
     * The keys of the application are not an error
     */
    #[DataProvider('projectKeysProvider')]
    public function testFromArrayIgnoresKeyOfTheApplication(string $key): void
    {
        $config = Config::fromArray(['application' => [$key => 'x', 'migrations' => 'm']]);

        $this->assertSame('m', $config->migrationsDir);
    }

    public function testFromArrayIgnoresKeyThatIsNotText(): void
    {
        $config = Config::fromArray(['application' => ['x', 'migrations' => 'm']]);

        $this->assertSame('m', $config->migrationsDir);
    }

    #[DataProvider('booleanTextProvider')]
    public function testFromArrayReadsBooleanText(string $text, bool $expected): void
    {
        $config = Config::fromArray([
            'application' => [
                'log-in-db'           => $text,
                'no-auto-increment'   => $text,
                'skip-foreign-checks' => $text,
                'skip-lock'           => $text,
                'skip-ref-schema'     => $text,
                'skip-transaction'    => $text,
                'truncate'            => $text,
                'ts-based'            => $text,
            ],
        ]);

        $this->assertSame($expected, $config->logInDb);
        $this->assertSame($expected, $config->migrationsTsBased);
        $this->assertSame($expected, $config->noAutoIncrement);
        $this->assertSame($expected, $config->skipForeignChecks);
        $this->assertSame($expected, $config->skipLock);
        $this->assertSame($expected, $config->skipRefSchema);
        $this->assertSame($expected, $config->skipTransaction);
        $this->assertSame($expected, $config->truncate);
    }

    /**
     * A text of digits (a quoted INI or YAML value, an environment variable)
     *
     * @see https://github.com/phalcon/migrations/issues/348
     */
    public function testFromArrayReadsLockWaitText(): void
    {
        $config = Config::fromArray(['application' => ['lock-wait' => ' 5 ']]);

        $this->assertSame(5, $config->lockWait);
    }

    /**
     * The PDO name pgsql is an alias of postgresql
     *
     * @see https://github.com/phalcon/migrations/issues/326
     */
    public function testFromArrayTakesPgsqlAsPostgresql(): void
    {
        foreach (['pgsql', 'PgSQL'] as $adapter) {
            $this->assertSame('postgresql', Config::fromArray(['database' => ['adapter' => $adapter]])->adapter);
        }

        // Other names do not change
        $this->assertSame('MySQL', Config::fromArray(['database' => ['adapter' => 'MySQL']])->adapter);
        $this->assertNull(Config::fromArray([])->adapter);
    }

    public function testFromArrayWithApplicationFields(): void
    {
        $config = Config::fromArray([
            'application' => [
                'descr'                   => 'test description',
                'export-data-from-tables' => ['table1', 'table2'],
                'lock-wait'               => 5,
                'log-in-db'               => true,
                'log-path'                => 'logs/migrations.log',
                'log-table'               => 'app_migrations',
                'migrations'              => '/migrations',
                'namespace'               => 'App\\Migrations',
                'no-auto-increment'       => true,
                'skip-foreign-checks'     => true,
                'skip-lock'               => true,
                'skip-ref-schema'         => true,
                'skip-transaction'        => true,
                'truncate'                => true,
                'ts-based'                => true,
            ],
        ]);

        $this->assertSame('test description', $config->descr);
        $this->assertSame(['table1', 'table2'], $config->exportDataFromTables);
        $this->assertSame(5, $config->lockWait);
        $this->assertTrue($config->logInDb);
        $this->assertSame('logs/migrations.log', $config->logPath);
        $this->assertSame('app_migrations', $config->logTable);
        $this->assertSame('/migrations', $config->migrationsDir);
        $this->assertTrue($config->migrationsTsBased);
        $this->assertSame('App\\Migrations', $config->namespace);
        $this->assertTrue($config->noAutoIncrement);
        $this->assertTrue($config->skipForeignChecks);
        $this->assertTrue($config->skipLock);
        $this->assertTrue($config->skipRefSchema);
        $this->assertTrue($config->skipTransaction);
        $this->assertTrue($config->truncate);
    }

    /**
     * A block that is not an array (for example from a framework config) is
     * read as before.
     */
    public function testFromArrayWithApplicationObject(): void
    {
        $config = Config::fromArray([
            'application' => new ArrayObject(['log-in-db' => true, 'migrations' => 'db/m']),
        ]);

        $this->assertTrue($config->logInDb);
        $this->assertSame('db/m', $config->migrationsDir);
    }

    public function testFromArrayWithApplicationScalarGivesDefaults(): void
    {
        $config = Config::fromArray(['application' => false]);

        $this->assertTrue($config->logInDb);
        $this->assertNull($config->migrationsDir);
    }

    public function testFromArrayWithDatabaseFields(): void
    {
        $config = Config::fromArray([
            'database' => [
                'adapter'  => 'mysql',
                'charset'  => 'utf8mb4',
                'dbname'   => 'test_db',
                'host'     => 'localhost',
                'password' => 'secret',
                'port'     => '3306',
                'schema'   => 'public',
                'username' => 'root',
            ],
        ]);

        $this->assertSame('mysql', $config->adapter);
        $this->assertSame('utf8mb4', $config->charset);
        $this->assertSame('test_db', $config->dbname);
        $this->assertSame('localhost', $config->host);
        $this->assertSame('secret', $config->password);
        $this->assertSame(3306, $config->port);
        $this->assertSame('public', $config->schema);
        $this->assertSame('root', $config->username);
    }

    public function testFromArrayWithEmptyData(): void
    {
        $config = Config::fromArray([]);

        $this->assertNull($config->adapter);
        $this->assertNull($config->charset);
        $this->assertNull($config->dbname);
        $this->assertNull($config->descr);
        $this->assertSame([], $config->exportDataFromTables);
        $this->assertNull($config->host);
        $this->assertSame(0, $config->lockWait);
        $this->assertTrue($config->logInDb);
        $this->assertNull($config->logPath);
        $this->assertNull($config->logTable);
        $this->assertNull($config->migrationsDir);
        $this->assertFalse($config->migrationsTsBased);
        $this->assertNull($config->namespace);
        $this->assertFalse($config->noAutoIncrement);
        $this->assertNull($config->password);
        $this->assertNull($config->port);
        $this->assertNull($config->schema);
        $this->assertFalse($config->skipForeignChecks);
        $this->assertFalse($config->skipLock);
        $this->assertFalse($config->skipRefSchema);
        $this->assertFalse($config->skipTransaction);
        $this->assertFalse($config->truncate);
        $this->assertNull($config->username);
    }

    /**
     * An empty text or false, for example from getenv(), is no value (#776, #802). The text 0 is a value.
     */
    #[TestWith(['adapter'])]
    #[TestWith(['charset'])]
    #[TestWith(['dbname'])]
    #[TestWith(['host'])]
    #[TestWith(['password'])]
    #[TestWith(['port'])]
    #[TestWith(['schema'])]
    #[TestWith(['username'])]
    public function testFromArrayWithEmptyDatabaseValueGivesNoValue(string $key): void
    {
        $this->assertNull(Config::fromArray(['database' => [$key => '']])->$key);
        $this->assertNull(Config::fromArray(['database' => [$key => false]])->$key);
        $this->assertEquals('0', Config::fromArray(['database' => [$key => '0']])->$key);
        // The block can be an object of the application
        $this->assertEquals('0', Config::fromArray(['database' => new ArrayObject([$key => '0'])])->$key);
    }

    /**
     * A framework config object gives its lists as objects
     *
     * @see https://github.com/phalcon/migrations/issues/737
     */
    public function testFromArrayWithExportDataFromTablesAsObject(): void
    {
        $config = Config::fromArray(['application' => ['export-data-from-tables' => new ArrayObject(['a', 'b'])]]);

        $this->assertSame(['a', 'b'], $config->exportDataFromTables);

        // The two parts have the same keys
        $names = (static function (): Generator {
            yield from ['a', 'b'];
            yield from ['c'];
        })();
        $config = Config::fromArray(['application' => ['export-data-from-tables' => $names]]);

        $this->assertSame(['a', 'b', 'c'], $config->exportDataFromTables);
    }

    public function testFromArrayWithExportDataFromTablesAsString(): void
    {
        $config = Config::fromArray([
            'application' => [
                'export-data-from-tables' => 'table1, table2,table3',
            ],
        ]);

        // A space after a comma is not a part of the name (#334)
        $this->assertSame(['table1', 'table2', 'table3'], $config->exportDataFromTables);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/737
     */
    #[TestWith([123, 'int'])]
    #[TestWith([true, 'bool'])]
    #[TestWith([false, 'bool'])]
    #[TestWith([1.5, 'float'])]
    public function testFromArrayWithExportDataFromTablesNotValidThrows(mixed $value, string $type): void
    {
        $this->expectException(ExportTablesNotValid::class);
        $this->expectExceptionMessage(
            "The option export-data-from-tables (exportDataFromTables) needs a list of table names, not $type"
        );

        Config::fromArray(['application' => ['export-data-from-tables' => $value]]);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/348
     */
    public function testFromArrayWithLockWaitThatIsNotValidThrows(): void
    {
        $this->expectException(LockWaitNotValid::class);
        $this->expectExceptionMessage("not 'abc'");

        Config::fromArray(['application' => ['lock-wait' => 'abc']]);
    }

    #[DataProvider('nearKeysProvider')]
    public function testFromArrayWithNearKeyThrows(string $key, string $known): void
    {
        $this->expectException(UnknownOption::class);
        $this->expectExceptionMessage("Unknown option '{$key}'. Did you mean '{$known}'?");

        Config::fromArray(['application' => [$key => 'x']]);
    }

    /**
     * An old name stops also next to its new name
     */
    public function testFromArrayWithNewAndRemovedNameThrows(): void
    {
        $this->expectException(RemovedOption::class);
        $this->expectExceptionMessage(
            "The 'exportDataFromTables' option was removed in 6.0. Use 'export-data-from-tables'."
        );

        Config::fromArray([
            'application' => [
                'export-data-from-tables' => ['new'],
                'exportDataFromTables'    => ['old'],
                'log-in-db'               => false,
                'logInDb'                 => true,
                'migrations'              => '/new',
                'migrationsDir'           => '/old',
                'migrationsTsBased'       => true,
                'ts-based'                => false,
            ],
        ]);
    }

    /**
     * 6.0: a config with no log-in-db key uses the database log
     *
     * @see https://github.com/phalcon/migrations/issues/415
     */
    public function testFromArrayWithNoLogInDbGivesTrue(): void
    {
        $this->assertTrue(Config::fromArray([])->logInDb);
        $this->assertTrue(Config::fromArray(['application' => []])->logInDb);
        $this->assertTrue(Config::fromArray(['application' => ['migrations' => 'm']])->logInDb);
        $this->assertFalse(Config::fromArray(['application' => ['log-in-db' => false]])->logInDb);
        $this->assertTrue(Config::fromArray(['application' => ['log-in-db' => '1']])->logInDb);
    }

    #[DataProvider('removedNamesProvider')]
    public function testFromArrayWithRemovedNameThrows(string $old, string $new): void
    {
        $this->expectException(RemovedOption::class);
        $this->expectExceptionMessage("The '{$old}' option was removed in 6.0. Use '{$new}'.");

        Config::fromArray(['application' => [$old => 'x']]);
    }

    #[DataProvider('lockWaitProvider')]
    public function testLockWaitSecondsOfValue(mixed $value, int $expected): void
    {
        $this->assertSame($expected, Config::lockWaitSeconds($value));
    }

    #[DataProvider('lockWaitNotValidProvider')]
    public function testLockWaitSecondsOfValueThatIsNotValidThrows(mixed $value): void
    {
        $this->expectException(LockWaitNotValid::class);
        $this->expectExceptionMessage('not ' . var_export($value, true));

        Config::lockWaitSeconds($value);
    }

    public function testToArrayExcludesNullValues(): void
    {
        $config = Config::fromArray([]);

        $this->assertSame([], $config->toArray());
    }

    public function testToArrayIncludesOnlyDatabaseFields(): void
    {
        $config = Config::fromArray([
            'database' => [
                'adapter'  => 'mysql',
                'dbname'   => 'test_db',
                'host'     => 'localhost',
                'password' => 'secret',
                'port'     => 3306,
                'schema'   => 'public',
                'username' => 'root',
            ],
        ]);

        $result = $config->toArray();

        $this->assertSame('mysql', $result['adapter']);
        $this->assertSame('test_db', $result['dbname']);
        $this->assertSame('localhost', $result['host']);
        $this->assertSame('secret', $result['password']);
        $this->assertSame(3306, $result['port']);
        $this->assertSame('public', $result['schema']);
        $this->assertSame('root', $result['username']);
    }

    public function testToArrayOmitsSchemaWhenNull(): void
    {
        $config = Config::fromArray([
            'database' => [
                'adapter' => 'mysql',
                'dbname'  => 'test_db',
            ],
        ]);

        $result = $config->toArray();

        $this->assertArrayNotHasKey('schema', $result);
    }
}
