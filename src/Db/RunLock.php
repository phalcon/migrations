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

namespace Phalcon\Migrations\Db;

use Phalcon\Migrations\Exception\CannotWriteFile;
use Phalcon\Migrations\Exception\LockWaitNotValid;
use Phalcon\Migrations\Utils\Config;
use Throwable;

use function dirname;
use function fclose;
use function file_exists;
use function flock;
use function fopen;
use function hexdec;
use function is_int;
use function is_string;
use function is_writable;
use function md5;
use function preg_match;
use function sleep;
use function strlen;
use function strtolower;
use function substr;
use function trim;
use function var_export;

use const LOCK_EX;
use const LOCK_NB;
use const LOCK_UN;

/**
 * The run lock: one run at a time on a database (#348). MySQL GET_LOCK(), a
 * PostgreSQL advisory lock, or a lock file next to the SQLite database. The
 * database or the operating system ends the lock with the connection or the
 * process, thus a crash leaves no lock.
 *
 * @internal
 */
final class RunLock
{
    /**
     * The longest name of a MySQL lock
     */
    private const MYSQL_NAME_LENGTH = 64;

    private const PREFIX = 'phalcon-migrations:';

    /**
     * The adapter of the config, as Connection::fromConfig() reads it
     */
    private string $driver;

    /**
     * The lock file of SQLite, when this object holds the lock
     *
     * @var resource|null
     */
    private $handle = null;

    private bool $held = false;

    private string $name;

    public function __construct(
        private readonly Connection $connection,
        private readonly Config $config,
        string $logTable
    ) {
        $schema       = (string) $config->schema;
        $this->driver = strtolower((string) $config->adapter);
        $this->name   = self::PREFIX . $config->dbname . ($schema !== '' ? '.' . $schema : '') . ':' . $logTable;
    }

    /**
     * The seconds of the option lock-wait: an int of 0 or more, or a text of
     * digits (the CLI, an INI file, an environment variable)
     *
     * @throws LockWaitNotValid
     */
    public static function seconds(mixed $value): int
    {
        if (is_int($value) && $value >= 0) {
            return $value;
        }

        if (is_string($value) && preg_match('/^\d+$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        throw new LockWaitNotValid(var_export($value, true));
    }

    /**
     * Takes the lock. With no lock, one more try each second, until the
     * seconds are over.
     *
     * @return bool True when this object holds the lock
     *
     * @throws CannotWriteFile
     */
    public function acquire(int $waitSeconds): bool
    {
        for ($try = 0;; $try++) {
            if ($this->tryLock()) {
                $this->held = true;

                return true;
            }

            if ($try >= $waitSeconds) {
                return false;
            }

            sleep(1);
        }
    }

    /**
     * Ends the lock of this object. An error of the database is not shown:
     * the database ends the lock with the connection
     */
    public function release(): void
    {
        if (!$this->held) {
            return;
        }

        $this->held = false;
        try {
            if ($this->driver === 'mysql') {
                $this->connection->fetchValue('SELECT RELEASE_LOCK(?)', [$this->mysqlName()]);
            } elseif ($this->driver === 'postgresql') {
                $this->connection->fetchValue('SELECT pg_advisory_unlock(CAST(? AS BIGINT))', [$this->key()]);
            } elseif ($this->handle !== null) {
                $handle       = $this->handle;
                $this->handle = null;
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        } catch (Throwable) {
            // The lock ends with the connection
        }
    }

    /**
     * The key of the PostgreSQL lock: 60 bits of the hash of the name, always
     * a positive int
     */
    private function key(): int
    {
        return (int) hexdec(substr(md5($this->name), 0, 15));
    }

    /**
     * The lock file next to the SQLite database. A database in memory has no
     * other process, thus no lock.
     *
     * @throws CannotWriteFile
     */
    private function lockFile(): bool
    {
        $dbname = (string) $this->config->dbname;
        if ($dbname === '' || $dbname === ':memory:') {
            return true;
        }

        $file = $dbname . '.lock';
        if (!is_writable(file_exists($file) ? $file : dirname($file))) {
            throw new CannotWriteFile($file);
        }

        $handle = fopen($file, 'c');
        if ($handle === false) {
            throw new CannotWriteFile($file);
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return false;
        }

        $this->handle = $handle;

        return true;
    }

    /**
     * The name of the MySQL lock. A name over the limit of MySQL becomes a hash
     */
    private function mysqlName(): string
    {
        return strlen($this->name) > self::MYSQL_NAME_LENGTH ? self::PREFIX . md5($this->name) : $this->name;
    }

    /**
     * @throws CannotWriteFile
     */
    private function tryLock(): bool
    {
        if ($this->driver === 'mysql') {
            return (int) $this->connection->fetchValue('SELECT GET_LOCK(?, 0)', [$this->mysqlName()]) === 1;
        }

        if ($this->driver === 'postgresql') {
            return $this->connection->fetchValue(
                'SELECT pg_try_advisory_lock(CAST(? AS BIGINT))',
                [$this->key()]
            ) === true;
        }

        return $this->lockFile();
    }
}
