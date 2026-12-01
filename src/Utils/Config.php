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

use Traversable;

use function array_filter;
use function array_key_exists;
use function array_map;
use function explode;
use function in_array;
use function is_array;
use function is_string;
use function iterator_to_array;
use function strtolower;
use function trigger_error;
use function trim;

use const E_USER_DEPRECATED;

final class Config
{
    private function __construct(
        public readonly ?string $adapter = null,
        public readonly ?string $charset = null,
        public readonly ?string $dbname = null,
        public readonly ?string $descr = null,
        public readonly array $exportDataFromTables = [],
        public readonly ?string $host = null,
        /**
         * The log is in the database. Null: the config does not choose the log.
         */
        public readonly ?bool $logInDb = null,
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
        public readonly bool $skipRefSchema = false,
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

        $exportDataFromTables = self::option($app, 'export-data-from-tables', 'exportDataFromTables') ?? [];
        if (is_string($exportDataFromTables)) {
            $exportDataFromTables = array_map('trim', explode(',', $exportDataFromTables));
        }

        // Null when the config does not choose the log (a deprecation notice; #59)
        $logInDb = self::option($app, 'log-in-db', 'logInDb');

        // The PDO name pgsql is an alias of postgresql: one name for the dialect
        $adapter = $db['adapter'] ?? null;
        if (is_string($adapter) && strtolower($adapter) === 'pgsql') {
            $adapter = 'postgresql';
        }

        return new self(
            adapter:              $adapter,
            charset:              $db['charset']   ?? null,
            dbname:               $db['dbname']    ?? null,
            descr:                $app['descr']    ?? null,
            exportDataFromTables: $exportDataFromTables,
            host:                 $db['host']      ?? null,
            logInDb:              $logInDb === null ? null : self::toBool($logInDb),
            logPath:              $app['log-path']                    ?? null,
            logTable:             $app['log-table']                   ?? null,
            migrationsDir:        self::option($app, 'migrations', 'migrationsDir'),
            migrationsTsBased:    self::toBool(self::option($app, 'ts-based', 'migrationsTsBased', false)),
            namespace:            $app['namespace']                   ?? null,
            noAutoIncrement:      self::toBool($app['no-auto-increment']   ?? false),
            password:             $db['password']  ?? null,
            port:                 isset($db['port']) ? (int) $db['port'] : null,
            schema:               $db['schema']    ?? null,
            skipForeignChecks:    self::toBool($app['skip-foreign-checks'] ?? false),
            skipRefSchema:        self::toBool($app['skip-ref-schema']     ?? false),
            truncate:             self::toBool($app['truncate']            ?? false),
            username:             $db['username']  ?? null,
        );
    }

    /**
     * Returns the value of a config option. The new name wins. The old name
     * gives a deprecation notice (6.0 removes it).
     */
    private static function option(array $app, string $name, string $deprecated, mixed $default = null): mixed
    {
        if (array_key_exists($name, $app)) {
            return $app[$name];
        }

        if (array_key_exists($deprecated, $app)) {
            trigger_error(
                "The '" . $deprecated . "' option is deprecated. Use '" . $name . "' instead.",
                E_USER_DEPRECATED
            );

            return $app[$deprecated];
        }

        return $default;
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
