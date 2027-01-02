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

use Generator;
use PDO;
use PDOException;
use PDOStatement;
use Phalcon\Migrations\Db\Dialect\DialectFactory;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Db\Dialect\MysqlDialect;
use Phalcon\Migrations\Exception\DatabaseError;
use Phalcon\Migrations\Exception\DatabaseNameNotSet;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Exception\TransactionAlreadyOpen;
use Phalcon\Migrations\Exception\TransactionEndedBySql;
use Phalcon\Migrations\Exception\TransactionEndsVersion;
use Phalcon\Migrations\Exception\UnsupportedDatabaseAdapter;
use Phalcon\Migrations\Observer\Profiler;
use Phalcon\Migrations\Utils\Config;

use function assert;
use function class_exists;
use function constant;
use function is_array;
use function is_int;
use function microtime;
use function sprintf;
use function strtolower;

final class Connection
{
    /** @var callable|null */
    private $logger = null;
    private ?PDO $pdo      = null;
    private ?Profiler $profiler = null;

    /**
     * commit() and rollback() cannot end a level at or below the floor (#350)
     */
    private int $transactionFloor = 0;

    /**
     * The count of the open levels: 1 is the transaction, each higher level a savepoint (#350)
     */
    private int $transactionLevel = 0;

    private function __construct(
        private readonly string $dsn,
        private readonly ?string $username,
        private readonly ?string $password,
        private readonly array $options,
        private readonly array $queries,
        private readonly DialectInterface $dialect,
    ) {
    }

    /**
     * @throws DatabaseNameNotSet when SQLite has no name
     */
    public static function fromConfig(Config $config): self
    {
        $driver  = strtolower((string) $config->adapter);
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];

        switch ($driver) {
            case 'mysql':
                $dsn = sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                    $config->host,
                    $config->port ?? 3306,
                    $config->dbname,
                    $config->charset ?? 'utf8mb4'
                );
                break;

            case 'postgresql':
                $dsn = sprintf(
                    'pgsql:host=%s;port=%d;dbname=%s',
                    $config->host,
                    $config->port ?? 5432,
                    $config->dbname
                );
                break;

            case 'sqlite':
                // With no name, SQLite uses a temporary database (#802)
                if ($config->dbname === null) {
                    throw new DatabaseNameNotSet();
                }

                $dsn = 'sqlite:' . $config->dbname;
                break;

            default:
                throw new UnsupportedDatabaseAdapter($driver);
        }

        $dialect = DialectFactory::create($driver);
        // No order of the day and the month in the query: the order of the server stays (#699)
        $queries = $driver === 'postgresql' ? ['SET DateStyle TO ISO'] : [];
        if ($driver === 'postgresql' && $config->schema !== null) {
            $queries[] = 'SET search_path TO ' . $dialect->quoteIdentifier($config->schema);
        }

        return new self($dsn, $config->username, $config->password, $options, $queries, $dialect);
    }

    /**
     * At level 0 a transaction, at a higher level a savepoint (#350)
     */
    public function begin(): void
    {
        $this->checkTransactionState();

        if ($this->transactionLevel === 0) {
            $this->pdoCall(fn () => $this->pdo()->beginTransaction());
        } else {
            $this->pdoCall(
                fn () => $this->pdo()->exec('SAVEPOINT ' . $this->savepointName($this->transactionLevel + 1))
            );
        }

        $this->transactionLevel++;
    }

    /**
     * Starts the transaction with the SQL of the caller: the read transaction of the data
     * export (#345). With no SQL, PDO starts it. Then the level is 1, so that commit() and
     * rollback() end it.
     *
     * @internal
     *
     * @param list<string> $statements
     *
     * @throws TransactionAlreadyOpen when a transaction is open
     */
    public function beginWith(array $statements): void
    {
        if ($this->inTransaction()) {
            throw new TransactionAlreadyOpen();
        }

        if ($statements === []) {
            $this->pdoCall(fn () => $this->pdo()->beginTransaction());
        }

        foreach ($statements as $sql) {
            $this->execute($sql);
        }

        $this->transactionLevel = 1;
    }

    /**
     * At level 1 (or 0) the commit of the transaction, at a higher level the release of the
     * newest savepoint (#350)
     */
    public function commit(): void
    {
        $this->checkTransactionState();
        $this->checkTransactionFloor();

        if ($this->transactionLevel <= 1) {
            $this->pdoCall(fn () => $this->pdo()->commit());
        } else {
            $this->pdoCall(
                fn () => $this->pdo()->exec('RELEASE SAVEPOINT ' . $this->savepointName($this->transactionLevel))
            );
        }

        $this->transactionLevel--;
    }

    public function connect(): void
    {
        if ($this->pdo !== null) {
            return;
        }

        $this->pdoCall(function (): void {
            $this->pdo = new PDO($this->dsn, $this->username, $this->password, $this->options);

            foreach ($this->queries as $query) {
                $this->pdo->exec($query);
            }
        });
    }

    public function execute(string $sql, array $values = []): void
    {
        $this->log($sql);
        $this->perform($sql, $values);
    }

    /**
     * Runs a statement that an adapter made, with no placeholders: PDO must not read the operator ? of JSONB in an
     * expression as a placeholder (#747). Before PHP 8.4, on PostgreSQL, it also replaces a ? in a text that has \'
     * before it (#798). In execute(), the SQL of a user has ?? for this operator.
     *
     * @internal
     */
    public function executeDdl(string $sql): void
    {
        $this->log($sql);
        $this->profile($sql, fn () => $this->pdo()->exec($sql));
    }

    public function fetchAll(string $sql, array $values = []): array
    {
        $this->log($sql);

        return $this->pdoCall(fn () => $this->perform($sql, $values)->fetchAll(PDO::FETCH_ASSOC));
    }

    public function fetchColumn(string $sql, array $values = [], int $column = 0): array
    {
        $this->log($sql);

        return $this->pdoCall(fn () => $this->perform($sql, $values)->fetchAll(PDO::FETCH_COLUMN, $column));
    }

    public function fetchOne(string $sql, array $values = []): array
    {
        $this->log($sql);
        $result = $this->pdoCall(fn () => $this->perform($sql, $values)->fetch(PDO::FETCH_ASSOC));

        return is_array($result) ? $result : [];
    }

    public function fetchPairs(string $sql, array $values = []): array
    {
        $this->log($sql);

        return $this->pdoCall(fn () => $this->perform($sql, $values)->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    public function fetchValue(string $sql, array $values = []): mixed
    {
        $this->log($sql);

        return $this->pdoCall(fn () => $this->perform($sql, $values)->fetchColumn(0));
    }

    /**
     * The dialect of the database of this connection
     *
     * @internal
     */
    public function getDialect(): DialectInterface
    {
        return $this->dialect;
    }

    public function getDriverName(): string
    {
        return (string) $this->pdoCall(fn () => $this->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME));
    }

    public function getProfiler(): ?Profiler
    {
        return $this->profiler;
    }

    /**
     * The level that commit() and rollback() cannot end: above 0 in the version
     * transaction (#350)
     */
    public function getTransactionFloor(): int
    {
        return $this->transactionFloor;
    }

    /**
     * The count of the open levels: 0 with no transaction (#350)
     */
    public function getTransactionLevel(): int
    {
        return $this->transactionLevel;
    }

    /**
     * The transaction state of PDO (#350). On SQLite before PHP 8.4, it is the flag of PDO, not
     * the state of SQLite: PDO does not see a COMMIT that execute() sends.
     */
    public function inTransaction(): bool
    {
        return $this->pdoCall(fn () => $this->pdo()->inTransaction());
    }

    public function isConnected(): bool
    {
        return $this->pdo !== null;
    }

    /**
     * The rows one at a time. On MySQL the query is not buffered, so that a
     * large result is not all in memory: the connection runs no other query
     * until the end of the rows.
     */
    public function iterate(string $sql, array $values = []): Generator
    {
        $this->log($sql);

        $buffered = $this->dialect instanceof MysqlDialect ? $this->bufferedQueryAttribute() : null;
        $previous = $buffered === null ? null : $this->pdoCall(fn () => $this->pdo()->getAttribute($buffered));
        if ($buffered !== null) {
            $this->pdoCall(fn () => $this->pdo()->setAttribute($buffered, false));
        }

        $sth = null;
        try {
            $sth = $this->perform($sql, $values);
            $sth->setFetchMode(PDO::FETCH_ASSOC);

            while ($row = $sth->fetch()) {
                yield $row;
            }
        } catch (PDOException $error) {
            throw $error instanceof DatabaseError ? $error : new DatabaseError($error);
        } finally {
            if ($buffered !== null) {
                $this->pdoCall(function () use ($sth, $buffered, $previous): void {
                    $sth?->closeCursor();
                    $this->pdo()->setAttribute($buffered, $previous);
                });
            }
        }
    }

    public function quote(string $value): string
    {
        return (string) $this->pdoCall(fn () => $this->pdo()->quote($value));
    }

    /**
     * A rule of the dialect: it needs no connection (#343)
     */
    public function quoteIdentifier(string $name): string
    {
        return $this->dialect->quoteIdentifier($name);
    }

    /**
     * At level 1 (or 0) the rollback of the transaction, at a higher level the rollback to the
     * newest savepoint and its release (#350)
     */
    public function rollback(): void
    {
        $this->checkTransactionState();
        $this->checkTransactionFloor();

        if ($this->transactionLevel <= 1) {
            $this->pdoCall(fn () => $this->pdo()->rollBack());
        } else {
            $this->pdoCall(function (): void {
                $this->pdo()->exec('ROLLBACK TO SAVEPOINT ' . $this->savepointName($this->transactionLevel));
                $this->pdo()->exec('RELEASE SAVEPOINT ' . $this->savepointName($this->transactionLevel));
            });
        }

        $this->transactionLevel--;
    }

    /**
     * Ends all the levels with a rollback, with no check of the floor. The level and the
     * floor go to 0 (#350)
     */
    public function rollbackAll(): void
    {
        $this->transactionFloor = 0;
        $this->transactionLevel = 0;

        if ($this->inTransaction()) {
            $this->pdoCall(fn () => $this->pdo()->rollBack());
        }
    }

    public function setLogger(?callable $logger): void
    {
        $this->logger = $logger;
    }

    public function setProfiler(?Profiler $profiler): void
    {
        $this->profiler = $profiler;
    }

    /**
     * commit() and rollback() cannot end a level at or below the floor: run() sets the level
     * of the version transaction (#350)
     */
    public function setTransactionFloor(int $floor): void
    {
        $this->transactionFloor = $floor;
    }

    /**
     * The PDO attribute of the buffered query of MySQL: a constant of Pdo\Mysql
     * since PHP 8.4 (PDO::MYSQL_ATTR_USE_BUFFERED_QUERY is deprecated in 8.5)
     */
    private function bufferedQueryAttribute(): int
    {
        $prefix = class_exists('Pdo\\Mysql') ? 'Pdo\\Mysql::ATTR_' : 'PDO::MYSQL_ATTR_';

        return (int) constant($prefix . 'USE_BUFFERED_QUERY');
    }

    /**
     * @throws TransactionEndsVersion when the open level is at or below the floor
     */
    private function checkTransactionFloor(): void
    {
        if ($this->transactionLevel > 0 && $this->transactionLevel <= $this->transactionFloor) {
            throw new TransactionEndsVersion();
        }
    }

    /**
     * SQL can end the transaction with no call of this class (a COMMIT, a ROLLBACK, or a DDL on
     * MySQL). Then the level and the floor go to 0. In the version transaction (a floor above 0)
     * this is an error (#350).
     *
     * @throws RuntimeException when SQL ended the version transaction
     */
    private function checkTransactionState(): void
    {
        if ($this->transactionLevel === 0 || $this->inTransaction()) {
            return;
        }

        $inVersion              = $this->transactionFloor > 0;
        $this->transactionFloor = 0;
        $this->transactionLevel = 0;
        if ($inVersion) {
            throw new TransactionEndedBySql();
        }
    }

    private function log(string $sql): void
    {
        if ($this->logger !== null) {
            ($this->logger)($sql);
        }
    }

    private function pdo(): PDO
    {
        $this->connect();

        assert($this->pdo !== null);

        return $this->pdo;
    }

    /**
     * Runs calls of PDO: a PDOException of PDO becomes a DatabaseError, with the error of PDO as
     * the previous one (#420)
     *
     * @template T
     *
     * @param callable(): T $call
     *
     * @return T
     */
    private function pdoCall(callable $call): mixed
    {
        try {
            return $call();
        } catch (PDOException $error) {
            throw $error instanceof DatabaseError ? $error : new DatabaseError($error);
        }
    }

    private function perform(string $sql, array $values): PDOStatement
    {
        return $this->profile($sql, function () use ($sql, $values): PDOStatement {
            $sth = $this->pdo()->prepare($sql);
            foreach ($values as $key => $value) {
                $placeholder = is_int($key) ? $key + 1 : $key;
                $sth->bindValue($placeholder, $value);
            }

            $sth->execute();

            return $sth;
        });
    }

    /**
     * Runs calls of PDO for one statement, with its line of the profiler
     *
     * @template T
     *
     * @param callable(): T $call
     *
     * @return T
     */
    private function profile(string $sql, callable $call): mixed
    {
        $start = microtime(true);
        $this->profiler?->start($sql, $start);

        // A failed query (or connect) also ends its line of the profiler (#503)
        try {
            return $this->pdoCall($call);
        } finally {
            $this->profiler?->end($start, microtime(true));
        }
    }

    private function savepointName(int $level): string
    {
        return 'savepoint_' . $level;
    }
}
