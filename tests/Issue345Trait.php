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

use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Dialect\DialectFactory;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Throwable;

use function ob_get_clean;
use function ob_start;
use function preg_match_all;

/**
 * The data export of generate reads all the tables in one read transaction
 *
 * @see https://github.com/phalcon/migrations/issues/345
 */
trait Issue345Trait
{
    /**
     * The options of generate with no data export
     */
    public static function noSnapshotProvider(): array
    {
        return [
            'no data'             => [['verbose' => true]],
            'a dry run with data' => [['dry' => true, 'exportData' => 'always']],
        ];
    }

    public static function tableNameProvider(): array
    {
        return [
            'all the tables' => ['@'],
            'named tables'   => ['issue_345_a,issue_345_b'],
        ];
    }

    public function testErrorInTheSnapshotRollsBackAndGivesTheErrorOfTheCallback(): void
    {
        $adapter = $this->snapshotAdapter();
        $error   = new RuntimeException('stop');
        $caught  = null;

        try {
            $this->dialect()->readSnapshot($adapter, static function () use ($error): never {
                throw $error;
            });
        } catch (Throwable $exception) {
            $caught = $exception;
        }

        $this->assertSame($error, $caught);
        $this->assertSame(0, $adapter->getConnection()->getTransactionLevel());
        $this->assertFalse($adapter->getConnection()->inTransaction());
    }

    /**
     * The database can end the transaction by itself: the rollback then fails, and the caller
     * gets the error of the callback
     */
    public function testErrorOfTheRollbackDoesNotReplaceTheErrorOfTheCallback(): void
    {
        $adapter = $this->snapshotAdapter();
        $error   = new RuntimeException('stop');
        $caught  = null;

        try {
            $this->dialect()->readSnapshot($adapter, static function () use ($adapter, $error): never {
                $adapter->execute('COMMIT');

                throw $error;
            });
        } catch (Throwable $exception) {
            $caught = $exception;
        }

        $this->assertSame($error, $caught);
        $this->assertSame(0, $adapter->getConnection()->getTransactionLevel());
        $this->assertFalse($adapter->getConnection()->inTransaction());
    }

    #[DataProvider('tableNameProvider')]
    public function testGenerateWithDataStartsOneSnapshot(string $tableName): void
    {
        foreach (['issue_345_a', 'issue_345_b'] as $table) {
            $this->getPhalconDb()->execute('CREATE TABLE ' . $table . ' (id INTEGER NOT NULL PRIMARY KEY)');
            $this->getPhalconDb()->execute('INSERT INTO ' . $table . ' VALUES (1)');
        }
        $dir = $this->getOutputDir('issue-345-snapshot');

        $output = $this->generate($dir, ['exportData' => 'always', 'verbose' => true, 'tableName' => $tableName]);

        // SQLite: PDO sends BEGIN, with no output
        $this->assertSame(
            static::getMigrationsConfig()->adapter === 'sqlite' ? 0 : 1,
            preg_match_all('/START TRANSACTION/', $output)
        );
        $this->assertFileExists($dir . '/1.0.0/issue_345_a.dat');
        $this->assertFileExists($dir . '/1.0.0/issue_345_b.dat');
    }

    #[DataProvider('noSnapshotProvider')]
    public function testGenerateWithNoDataOrDryStartsNoSnapshot(array $options): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE issue_345_a (id INTEGER NOT NULL PRIMARY KEY)');
        $dir = $this->getOutputDir('issue-345-no-snapshot');

        $output = $this->generate($dir, $options);

        // The output has the SQL of the run
        $this->assertNotSame('', $output);
        $this->assertSame(0, preg_match_all('/START TRANSACTION/', $output));
    }

    public function testSnapshotEndsTheTransaction(): void
    {
        $adapter = $this->snapshotAdapter();

        $this->dialect()->readSnapshot($adapter, function () use ($adapter): void {
            $this->assertSame(1, $adapter->getConnection()->getTransactionLevel());
            $this->assertTrue($adapter->getConnection()->inTransaction());
        });

        $this->assertSame(0, $adapter->getConnection()->getTransactionLevel());
        $this->assertFalse($adapter->getConnection()->inTransaction());
    }

    public function testSnapshotGivesTheResultOfTheCallback(): void
    {
        $this->assertSame('done', $this->dialect()->readSnapshot($this->snapshotAdapter(), fn (): string => 'done'));
    }

    /**
     * A row that another connection commits in the snapshot is not seen (MySQL and PostgreSQL)
     */
    private function assertSnapshotHidesARowOfAnotherConnection(AdapterInterface $adapter): void
    {
        $other = $this->getPhalconDb();
        $other->execute('CREATE TABLE issue_345_rows (id INTEGER NOT NULL PRIMARY KEY)');
        $count = static fn (): int => (int) $adapter->fetchOne('SELECT COUNT(*) AS n FROM issue_345_rows')['n'];

        $seen = $this->dialect()->readSnapshot($adapter, static function () use ($count, $other): array {
            $before = $count();
            $other->execute('INSERT INTO issue_345_rows VALUES (1)');

            return [$before, $count()];
        });

        $this->assertSame([0, 0], $seen);
        $this->assertSame(1, $count());
    }

    private function dialect(): DialectInterface
    {
        return DialectFactory::create((string) static::getMigrationsConfig()->adapter);
    }

    /**
     * Generates the tables of $options (all the tables when not given) in the version 1.0.0,
     * and returns the output
     */
    private function generate(string $dir, array $options): string
    {
        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$dir],
                'tableName'     => '@',
                'version'       => '1.0.0',
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * The adapter of the migrations, with a connection of its own
     */
    private function snapshotAdapter(): AdapterInterface
    {
        Migration::setup(static::getMigrationsConfig());

        return Migration::getAdapter();
    }
}
