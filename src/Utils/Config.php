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

namespace Phalcon\Migrations\Utils;

use Phalcon\Migrations\Exception\ExportTablesNotValid;
use Phalcon\Migrations\Exception\InvalidArgumentException;
use Phalcon\Migrations\Exception\LockWaitNotValid;
use Phalcon\Migrations\Exception\RemovedOption;
use Phalcon\Migrations\Exception\UnknownOption;
use Traversable;

use function array_combine;
use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function explode;
use function get_debug_type;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function iterator_to_array;
use function levenshtein;
use function preg_match;
use function str_replace;
use function strtolower;
use function trim;
use function var_export;

final class Config
{
    /**
     * The keys of the application block, in alphabetical order
     */
    private const KEYS = [
        'descr',
        'export-data-from-tables',
        'lock-wait',
        'log-in-db',
        'log-path',
        'log-table',
        'migrations',
        'namespace',
        'no-auto-increment',
        'skip-foreign-checks',
        'skip-lock',
        'skip-ref-schema',
        'skip-transaction',
        'truncate',
        'ts-based',
    ];

    /**
     * The old names of the keys (#82), removed in 6.0, and the new names
     */
    private const REMOVED = [
        'exportDataFromTables' => 'export-data-from-tables',
        'logInDb'              => 'log-in-db',
        'migrationsDir'        => 'migrations',
        'migrationsTsBased'    => 'ts-based',
    ];

    private function __construct(
        public readonly ?string $adapter = null,
        public readonly ?string $charset = null,
        public readonly ?string $dbname = null,
        public readonly ?string $descr = null,
        public readonly array $exportDataFromTables = [],
        public readonly ?string $host = null,
        /**
         * The seconds that run waits for the run lock of another run (#348)
         */
        public readonly int $lockWait = 0,
        /**
         * The log is in the database: the default in 6.0 (#415)
         */
        public readonly bool $logInDb = true,
        public readonly ?string $logPath = null,
        public readonly ?string $logTable = null,
        public readonly ?string $migrationsDir = null,
        public readonly bool $migrationsTsBased = false,
        public readonly ?string $namespace = null,
        public readonly bool $noAutoIncrement = false,
        public readonly ?string $password = null,
        public readonly ?int $port = null,
        public readonly ?string $schema = null,
        public readonly bool $skipForeignChecks = false,
        public readonly bool $skipLock = false,
        public readonly bool $skipRefSchema = false,
        public readonly bool $skipTransaction = false,
        public readonly bool $truncate = false,
        public readonly ?string $username = null,
    ) {
    }

    public static function fromArray(array $data): self
    {
        $db  = $data['database']    ?? [];
        $app = $data['application'] ?? [];
        // A block that is not an array, for example a framework config object
        if ($app instanceof Traversable) {
            $app = iterator_to_array($app);
        } elseif (!is_array($app)) {
            $app = [];
        }

        self::checkKeys($app);

        $exportDataFromTables = $app['export-data-from-tables'] ?? [];
        if (is_string($exportDataFromTables)) {
            $exportDataFromTables = array_map('trim', explode(',', $exportDataFromTables));
        } elseif ($exportDataFromTables instanceof Traversable) {
            $exportDataFromTables = iterator_to_array($exportDataFromTables, false);
        } elseif (!is_array($exportDataFromTables)) {
            throw new ExportTablesNotValid(get_debug_type($exportDataFromTables));
        }

        // An empty text or false, for example from getenv(), is no value (#776, #802)
        $value = static fn (string $key): mixed
            => in_array($db[$key] ?? '', ['', false], true) ? null : $db[$key];

        // The PDO name pgsql is an alias of postgresql: one name for the dialect
        $adapter = $value('adapter');
        if (is_string($adapter) && strtolower($adapter) === 'pgsql') {
            $adapter = 'postgresql';
        }

        return new self(
            adapter:              $adapter,
            charset:              $value('charset'),
            dbname:               $value('dbname'),
            descr:                $app['descr']    ?? null,
            exportDataFromTables: $exportDataFromTables,
            host:                 $value('host'),
            lockWait:             self::lockWaitSeconds($app['lock-wait']  ?? 0),
            logInDb:              self::toBool($app['log-in-db']           ?? true),
            logPath:              $app['log-path']                    ?? null,
            logTable:             $app['log-table']                   ?? null,
            migrationsDir:        $app['migrations']                  ?? null,
            migrationsTsBased:    self::toBool($app['ts-based']            ?? false),
            namespace:            $app['namespace']                   ?? null,
            noAutoIncrement:      self::toBool($app['no-auto-increment']   ?? false),
            password:             $value('password'),
            port:                 $value('port') === null ? null : (int) $value('port'),
            schema:               $value('schema'),
            skipForeignChecks:    self::toBool($app['skip-foreign-checks'] ?? false),
            skipLock:             self::toBool($app['skip-lock']           ?? false),
            skipRefSchema:        self::toBool($app['skip-ref-schema']     ?? false),
            skipTransaction:      self::toBool($app['skip-transaction']    ?? false),
            truncate:             self::toBool($app['truncate']            ?? false),
            username:             $value('username'),
        );
    }

    /**
     * The seconds of the option lock-wait (#348): an int of 0 or more, or a
     * text of digits (the CLI, an INI file, an environment variable)
     *
     * @throws LockWaitNotValid
     */
    public static function lockWaitSeconds(mixed $value): int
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
     * Stop for an old name of a key (#82), and for a key near a known key: a
     * typo. A key far from all the known keys can be a key of the application.
     *
     * @throws InvalidArgumentException
     */
    private static function checkKeys(array $app): void
    {
        foreach (array_keys($app) as $key) {
            if (!is_string($key) || in_array($key, self::KEYS, true)) {
                continue;
            }

            if (isset(self::REMOVED[$key])) {
                throw new RemovedOption($key, self::REMOVED[$key]);
            }

            $nearest = self::nearest($key);
            if ($nearest !== null) {
                throw new UnknownOption($key, $nearest);
            }
        }
    }

    /**
     * The known key 2 changes or fewer from the key, when the case of the letters, '-' and '_' do
     * not count. An old name gives its new name. On a tie, the first known key in
     * alphabetical order, then the old names.
     */
    private static function nearest(string $key): ?string
    {
        $normal   = static fn (string $name): string => str_replace(['-', '_'], '', strtolower($name));
        $name     = $normal($key);
        $nearest  = null;
        $distance = 3;
        foreach (array_merge(array_combine(self::KEYS, self::KEYS), self::REMOVED) as $from => $known) {
            $changes = levenshtein($name, $normal($from));
            if ($changes < $distance) {
                $nearest  = $known;
                $distance = $changes;
            }
        }

        return $nearest;
    }

    /**
     * A boolean option. A text (a quoted INI or YAML value, an environment
     * variable) takes the words of the CLI: false, no, n, off, 0 and an empty
     * text are false.
     */
    private static function toBool(mixed $value): bool
    {
        if (is_string($value)) {
            return !in_array(strtolower(trim($value)), ['', '0', 'false', 'n', 'no', 'off'], true);
        }

        return (bool) $value;
    }

    public function toArray(): array
    {
        return array_filter(
            [
                'adapter'  => $this->adapter,
                'charset'  => $this->charset,
                'dbname'   => $this->dbname,
                'host'     => $this->host,
                'password' => $this->password,
                'port'     => $this->port,
                'schema'   => $this->schema,
                'username' => $this->username,
            ],
            static fn($value) => $value !== null
        );
    }
}
