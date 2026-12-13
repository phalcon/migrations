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

namespace Phalcon\Migrations\Tests;

use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Dialect\DialectFactory;
use Phalcon\Migrations\Db\RunLock;
use Phalcon\Migrations\Exception\BoolOptionNotValid;
use Phalcon\Migrations\Exception\LockWaitNotValid;
use Phalcon\Migrations\Exception\RunLockTaken;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use Throwable;

use function fclose;
use function fgets;
use function hrtime;
use function json_encode;
use function preg_match_all;
use function proc_close;
use function proc_open;
use function str_repeat;
use function var_export;

use const PHP_BINARY;

/**
 * The tests of the run lock: two runs on one database do not apply versions
 * at the same time
 *
 * @see https://github.com/phalcon/migrations/issues/348
 */
trait Issue348Trait
{
    use VersionFilesTrait;

    /**
     * The options of run with a value of lock-wait that is not valid, also with skip-lock
     */
    public static function lockWaitNotValidProvider(): array
    {
        return [
            'a word'                => [['lock-wait' => 'abc']],
            'a negative int'        => [['lock-wait' => -1]],
            'a word with skip-lock' => [['lock-wait' => 'abc', 'skip-lock' => true]],
        ];
    }

    /**
     * The values of skip-lock in the PHP API that are not true or false
     */
    public static function skipLockNotValidProvider(): array
    {
        return [
            'a text of false' => ['false'],
            'a word'          => ['no'],
            'an int'          => [0],
        ];
    }

    /**
     * A version that fails ends the lock: the error of the run is the error of the version
     */
    public function testFailedRunFreesTheLock(): void
    {
        $this->writeTable(
            '1.0.0',
            'issue_348_items',
            ['id'],
            [],
            ['up' => "\$this->getConnection()->execute('INSERT INTO issue_348_missing VALUES (1)');"]
        );

        [, $error] = $this->runVersions();

        $this->assertNotNull($error);
        $this->assertNotInstanceOf(RunLockTaken::class, $error);
        $this->assertTrue($this->lockIsFree());
    }

    /**
     * The lock of the database also protects the file log
     */
    public function testFileLogRunWithTheLockTakenStops(): void
    {
        $this->writeTable('1.0.0', 'issue_348_items', ['id']);

        [, $error] = $this->runWithTheLockTaken([
            'migrationsInDb' => false,
            'log-path'       => $this->dir . '/migration-version',
        ]);

        $this->assertInstanceOf(RunLockTaken::class, $error);
    }

    /**
     * The version tries the lock on a new connection, and writes 0 when the
     * lock is refused and 1 when it is free: the run holds the lock while a
     * version runs
     */
    public function testLockIsHeldWhileAVersionRuns(): void
    {
        $this->writeTable(
            '1.0.0',
            'issue_348_items',
            ['id'],
            [],
            [
                'up' => '$config = \\' . static::class . '::getMigrationsConfig();'
                    . ' $lock = new \\' . RunLock::class . '(\\' . Connection::class . '::fromConfig($config),'
                    . " \$config, 'phalcon_migrations');"
                    . ' $free = $lock->acquire(0);'
                    . ' $lock->release();'
                    . " \$this->getConnection()->execute('INSERT INTO issue_348_items (id) VALUES ('"
                    . " . (\$free ? 1 : 0) . ')');",
            ]
        );

        [$output, $error] = $this->runVersions();

        $this->assertNull($error, $output);
        $this->assertSame([0], $this->ids('issue_348_items'));
    }

    public function testLongLockNameLocks(): void
    {
        $first  = $this->lock(str_repeat('a', 70));
        $second = $this->lock(str_repeat('a', 70));
        try {
            $this->assertTrue($first->acquire(0));
            $this->assertFalse($second->acquire(0));
        } finally {
            $first->release();
            $second->release();
        }
    }

    /**
     * A config with no schema has the lock of the default schema: public on
     * PostgreSQL, the database on MySQL (SQLite has no schema)
     */
    public function testNoSchemaIsTheDefaultSchema(): void
    {
        $config   = static::getMigrationsConfig();
        $database = $config->toArray();
        unset($database['schema']);
        $first              = $this->lock('phalcon_migrations', Config::fromArray(['database' => $database]));
        $database['schema'] = DialectFactory::create((string) $config->adapter)
            ->defaultSchema((string) $config->dbname);
        $second             = $this->lock('phalcon_migrations', Config::fromArray(['database' => $database]));
        try {
            $this->assertTrue($first->acquire(0));
            $this->assertFalse($second->acquire(0));
        } finally {
            $first->release();
            $second->release();
        }
    }

    /**
     * Two runs with another log table each do not stop each other
     */
    public function testOtherLogTableIsAnotherLock(): void
    {
        $first  = $this->lock();
        $second = $this->lock('issue_348_other_log');
        try {
            $this->assertTrue($first->acquire(0));
            $this->assertTrue($second->acquire(0));
        } finally {
            $first->release();
            $second->release();
        }
    }

    public function testReleaseWithNoLockDoesNothing(): void
    {
        $first  = $this->lock();
        $second = $this->lock();
        try {
            $first->release();

            $this->assertTrue($second->acquire(0));
        } finally {
            $second->release();
        }
    }

    public function testRunFreesTheLock(): void
    {
        $this->writeTable('1.0.0', 'issue_348_items', ['id']);

        [$output, $error] = $this->runVersions();

        $this->assertNull($error, $output);
        $this->assertTrue($this->lockIsFree());
    }

    /**
     * Another process holds the lock for 2 seconds: the run waits, then runs
     */
    public function testRunWaitsForAnotherProcessThenRuns(): void
    {
        $this->writeTable('1.0.0', 'issue_348_items', ['id']);

        $process = proc_open(
            [
                PHP_BINARY,
                __DIR__ . '/_data/issue-348/hold-lock.php',
                (string) json_encode(static::getMigrationsConfig()->toArray()),
                '2',
            ],
            [1 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($process);
        try {
            $this->assertSame("locked\n", fgets($pipes[1]));

            $start             = hrtime(true);
            [$output, $error] = $this->runVersions(['lock-wait' => 10]);

            $this->assertNull($error, $output);
            $this->assertContains('issue_348_items', $this->tables());
            $this->assertGreaterThanOrEqual(1.0, (hrtime(true) - $start) / 1e9);
        } finally {
            fclose($pipes[1]);
            proc_close($process);
        }
    }

    public function testRunWithLockWaitStopsAfterTheWait(): void
    {
        $this->writeTable('1.0.0', 'issue_348_items', ['id']);

        $start     = hrtime(true);
        [, $error] = $this->runWithTheLockTaken(['lock-wait' => 1]);

        $this->assertInstanceOf(RunLockTaken::class, $error);
        $this->assertGreaterThanOrEqual(1.0, (hrtime(true) - $start) / 1e9);
    }

    /**
     * The check is before the connection of the run: the test reads no table
     */
    #[DataProvider('lockWaitNotValidProvider')]
    public function testRunWithLockWaitThatIsNotValidStops(array $options): void
    {
        $this->writeTable('1.0.0', 'issue_348_items', ['id']);

        [, $error] = $this->runVersions($options);

        $this->assertInstanceOf(LockWaitNotValid::class, $error);
    }

    /**
     * Null is no value, as in the config: lock-wait 0 and skip-lock false
     */
    public function testRunWithNullLockOptionsTakesTheLock(): void
    {
        $this->writeTable('1.0.0', 'issue_348_items', ['id']);

        [, $error] = $this->runWithTheLockTaken(['lock-wait' => null, 'skip-lock' => null]);

        $this->assertInstanceOf(RunLockTaken::class, $error);
    }

    /**
     * skip-lock takes no lock and prints nothing about a lock
     */
    public function testRunWithSkipLockRunsWithNoMessage(): void
    {
        $this->writeTable('1.0.0', 'issue_348_items', ['id']);

        [$output, $error] = $this->runWithTheLockTaken(['skip-lock' => true]);

        $this->assertNull($error, $output);
        $this->assertContains('issue_348_items', $this->tables());
        $this->assertStringNotContainsStringIgnoringCase('lock', $output);
    }

    /**
     * A text such as 'false' is not false. The check is before the connection
     * of the run: the test reads no table.
     */
    #[DataProvider('skipLockNotValidProvider')]
    public function testRunWithSkipLockThatIsNotABooleanStops(mixed $value): void
    {
        $this->writeTable('1.0.0', 'issue_348_items', ['id']);

        [, $error] = $this->runWithTheLockTaken(['skip-lock' => $value]);

        $this->assertInstanceOf(BoolOptionNotValid::class, $error);
        $this->assertSame(
            'The option skip-lock accepts only true or false, not ' . var_export($value, true),
            $error->getMessage()
        );
    }

    public function testRunWithTheLockTakenStopsAndChangesNothing(): void
    {
        $this->writeTable('1.0.0', 'issue_348_items', ['id']);

        [, $error] = $this->runWithTheLockTaken();

        $this->assertInstanceOf(RunLockTaken::class, $error);
        $this->assertSame(
            "Another run holds the migrations lock of the database '" . static::getMigrationsConfig()->dbname
            . "'. Wait for it to end, or use --lock-wait or --skip-lock",
            $error->getMessage()
        );
        $this->assertNotContains('issue_348_items', $this->tables());
    }

    public function testSecondLockOnTheDatabaseIsRefused(): void
    {
        $first  = $this->lock();
        $second = $this->lock();
        try {
            $this->assertTrue($first->acquire(0));
            $this->assertFalse($second->acquire(0));

            $first->release();

            $this->assertTrue($second->acquire(0));
        } finally {
            $first->release();
            $second->release();
        }
    }

    /**
     * A wait of one second is two tries: the verbose output shows the SQL of
     * the first try only (MySQL and PostgreSQL; the SQLite lock has no SQL)
     */
    public function testVerboseRunWithLockWaitPrintsTheLockSqlOnce(): void
    {
        $this->writeTable('1.0.0', 'issue_348_items', ['id']);

        [$output, $error] = $this->runWithTheLockTaken(['lock-wait' => 1, 'verbose' => true]);

        $this->assertInstanceOf(RunLockTaken::class, $error);
        $this->assertSame(
            static::getMigrationsConfig()->adapter === 'sqlite' ? 0 : 1,
            preg_match_all('/GET_LOCK\(|pg_try_advisory_lock\(/', $output)
        );
    }

    /**
     * A lock on a new connection of the database, as a second process takes
     * it. With no config, the test database.
     */
    private function lock(string $logTable = 'phalcon_migrations', ?Config $config = null): RunLock
    {
        $config ??= static::getMigrationsConfig();

        return new RunLock(Connection::fromConfig($config), $config, $logTable);
    }

    /**
     * True when no run holds the lock of the database
     */
    private function lockIsFree(): bool
    {
        $lock = $this->lock();
        try {
            return $lock->acquire(0);
        } finally {
            $lock->release();
        }
    }

    /**
     * Runs the versions of the folder while another connection holds the lock
     *
     * @return array{0: string, 1: Throwable|null} The output and the error of the run
     */
    private function runWithTheLockTaken(array $options = []): array
    {
        $lock = $this->lock();
        try {
            $this->assertTrue($lock->acquire(0));

            return $this->runVersions($options);
        } finally {
            $lock->release();
        }
    }
}
