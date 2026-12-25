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

use Phalcon\Migrations\Db\Dialect\DialectFactory;
use Phalcon\Migrations\Exception\CannotWriteFile;
use Phalcon\Migrations\Utils\Config;
use Throwable;

use function array_pad;
use function dirname;
use function explode;
use function fclose;
use function file_exists;
use function flock;
use function fopen;
use function hexdec;
use function is_dir;
use function is_readable;
use function is_writable;
use function md5;
use function parse_str;
use function rawurldecode;
use function realpath;
use function sleep;
use function str_starts_with;
use function strlen;
use function strpos;
use function strtolower;
use function substr;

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
        private readonly string $logTable
    ) {
        $this->driver = strtolower((string) $config->adapter);
        // No schema is the default schema: one lock for the same tables
        $schema     = (string) ($config->schema
            ?? DialectFactory::create($this->driver)->defaultSchema((string) $config->dbname));
        $this->name = self::PREFIX . $config->dbname . ($schema !== '' ? '.' . $schema : '') . ':' . $logTable;
    }

    /**
     * Takes the lock. With no lock, one more try each second, until the
     * seconds are over. The verbose output shows the SQL of the first try
     * only.
     *
     * @return bool True when this object holds the lock
     *
     * @throws CannotWriteFile
     */
    public function acquire(int $waitSeconds): bool
    {
        $profiler = $this->connection->getProfiler();
        try {
            for ($try = 0;; $try++) {
                if ($this->tryLock()) {
                    $this->held = true;

                    return true;
                }

                if ($try >= $waitSeconds) {
                    return false;
                }

                $this->connection->setProfiler(null);
                sleep(1);
            }
        } finally {
            $this->connection->setProfiler($profiler);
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
     * The file of the SQLite database, with no symbolic link; null for a
     * database in memory. A URI name (file:) gives the file of the URI.
     */
    private function databaseFile(): ?string
    {
        $dbname = (string) $this->config->dbname;
        if (str_starts_with($dbname, 'file:')) {
            [$path, $query] = array_pad(explode('?', explode('#', substr($dbname, 5))[0], 2), 2, '');
            parse_str($query, $parameters);
            if (($parameters['mode'] ?? '') === 'memory') {
                return null;
            }

            // The authority ("//" and a host) is not a part of the path
            if (str_starts_with($path, '//')) {
                $path = substr($path, (int) strpos($path . '/', '/', 2));
            }

            $dbname = rawurldecode($path);
        }

        if ($dbname === '' || $dbname === ':memory:') {
            return null;
        }

        return realpath($dbname) ?: $dbname;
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
     * The lock file of the log table next to the SQLite database. A database
     * in memory has no other process, and a folder that does not exist has no
     * database (the connection gives the error): no lock.
     *
     * @throws CannotWriteFile
     */
    private function lockFile(): bool
    {
        $database = $this->databaseFile();
        if ($database === null || !is_dir(dirname($database))) {
            return true;
        }

        // A lock file of another user can have no write access: flock() needs only read access. The log
        // table is the same table in each letter case (#681).
        $file   = $database . '.' . strtolower($this->logTable) . '.lock';
        $exists = file_exists($file);
        $handle = ($exists ? is_readable($file) : is_writable(dirname($file)))
            ? fopen($file, $exists ? 'r' : 'c')
            : false;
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
