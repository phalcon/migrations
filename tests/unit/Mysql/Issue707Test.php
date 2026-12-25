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

namespace Phalcon\Migrations\Tests\Unit\Mysql;

use ErrorException;
use Phalcon\Migrations\Exception\DatabaseError;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Version\ItemCollection;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function array_fill;
use function array_map;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function ini_set;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function restore_error_handler;
use function set_error_handler;
use function symlink;
use function unlink;

/**
 * The data file has the moment of a TIMESTAMP value: it does not depend on the time zone of the session
 *
 * @see https://github.com/phalcon/migrations/issues/707
 */
final class Issue707Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_707';

    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->getOutputDir('issue-707') . '/';
        mkdir($this->dir . '1.0.0');
        Migration::setup(static::getMigrationsConfig());
        Migration::setMigrationPath($this->dir);
    }

    protected function tearDown(): void
    {
        Migration::setup(static::getMigrationsConfig());
        $this->removeDir($this->dir);

        parent::tearDown();
    }

    /**
     * The size of a batch, and the number of the INSERTs for 5 rows
     *
     * @return array<string, array{int, int}>
     */
    public static function batchProvider(): array
    {
        return [
            'less than all' => [2, 3],
            'one'           => [1, 5],
            'zero'          => [0, 1],
            'less than 0'   => [-1, 1],
        ];
    }

    /**
     * The time zones of generate and of the load. Europe/Berlin has two moments for the local time
     * 02:30 of 2026-10-25.
     *
     * @return array<string, array{string, string}>
     */
    public static function timeZoneProvider(): array
    {
        return [
            'west to UTC'      => ['-05:00', '+00:00'],
            'UTC to east'      => ['+00:00', '+05:30'],
            'one summer time'  => ['Europe/Berlin', 'Europe/Berlin'],
            'summer time, UTC' => ['Europe/Berlin', '+00:00'],
        ];
    }

    /**
     * The batches of batchInsert() stay: 5 rows with the size 2 are 3 INSERTs. With a size of 0 or
     * less, all the rows are one INSERT.
     */
    #[DataProvider('batchProvider')]
    public function testBatchesOfRowsWithTheOffset(int $size, int $inserts): void
    {
        $this->createTable('t TIMESTAMP NULL');
        $this->write(implode('', array_fill(0, 5, "1,\"2026-01-02 12:00:00+00:00\"\n")));
        $before = $this->inserts();

        $this->load('-05:00', ['id', 't'], $size);

        $this->assertSame(array_fill(0, 5, '2026-01-02 12:00:00'), array_column($this->rows(), 't'));
        $this->assertSame($inserts, $this->inserts() - $before);
    }

    public function testDataFileHasTheMomentInUtc(): void
    {
        $this->createTable('t TIMESTAMP(3) NULL, d DATETIME NULL, c VARCHAR(30)');
        $this->insert(
            "(1, '2026-01-02 12:00:00.5', '2026-01-02 12:00:00', '2026-01-02 12:00:00'), (2, NULL, NULL, NULL)"
        );

        $this->assertSame(
            "1,\"2026-01-02 12:00:00.500+00:00\",\"2026-01-02 12:00:00\",\"2026-01-02 12:00:00\"\n2,NULL,NULL,NULL\n",
            $this->generate('-05:00')
        );
        $this->assertSame('-05:00', $this->timeZone());
    }

    /**
     * An error in the write of the data file, with rows that are still open: the trace of the error
     * holds them
     */
    public function testErrorOfTheExportPutsBackTheTimeZone(): void
    {
        $this->createTable('t TIMESTAMP NULL');
        $this->insert(implode(',', array_fill(0, 5000, "(1, '2026-01-02 12:00:00')")));
        Migration::getAdapter()->execute("SET time_zone = '-05:00'");
        $file       = $this->dir . '1.0.0/' . self::TABLE . '.dat';
        $ignoreArgs = (string) ini_set('zend.exception_ignore_args', '0');
        // A device that is always full
        symlink('/dev/full', $file);
        set_error_handler(static function (int $level, string $message): never {
            throw new ErrorException($message, 0, $level);
        });
        try {
            Migration::generate(ItemCollection::createItem('1.0.0'), self::TABLE, 'always');
            $this->fail('The export has no error');
        } catch (ErrorException $error) {
            $this->assertStringContainsString('No space left on device', $error->getMessage());
            $this->assertSame('-05:00', $this->timeZone());
        } finally {
            restore_error_handler();
            ini_set('zend.exception_ignore_args', $ignoreArgs);
            // The link, not the device: removeDir() deletes the real path
            unlink($file);
        }
    }

    /**
     * An error of the load: the caller gets it, and the session gets its time zone back
     */
    public function testErrorOfTheLoadPutsBackTheTimeZone(): void
    {
        $this->createTable('t TIMESTAMP NOT NULL');
        $this->write("1,\"2026-01-02 12:00:00+00:00\"\n2,\"2026-13-02 12:00:00+00:00\"\n");

        try {
            $this->load('-05:00', ['id', 't']);
            $this->fail('The load has no error');
        } catch (DatabaseError $error) {
            $this->assertStringContainsString('2026-13-02 12:00:00', $error->getMessage());
        }

        $this->assertSame('-05:00', $this->timeZone());
        $this->assertSame([], $this->rows());
    }

    #[DataProvider('timeZoneProvider')]
    public function testLoadGivesTheMomentsOfTheExport(string $export, string $load): void
    {
        $this->createTable('t TIMESTAMP(6) NULL, d DATETIME NULL');
        $this->insert(
            "(1, '2026-10-25 00:30:00', '2026-10-25 02:30:00'), (2, '2026-10-25 01:30:00.25', NULL), "
            . "(3, '2026-03-29 01:30:00', '2026-03-29 02:30:00'), (4, NULL, NULL)"
        );
        $rows = $this->rows();

        $this->generate($export);
        $this->load($load, ['id', 't', 'd']);

        $this->assertSame($rows, $this->rows());
        $this->assertSame($load, $this->timeZone());
    }

    /**
     * An old file has no offset: the time zone of the session gives the moment, as before
     */
    public function testOldFileLoadsInTheTimeZoneOfTheSession(): void
    {
        $this->createTable('t TIMESTAMP NULL');
        $this->write("1,\"2026-01-02 07:00:00\"\n");

        $this->load('-05:00', ['id', 't']);

        $this->assertSame([['id' => 1, 't' => '2026-01-02 12:00:00']], $this->rows());
    }

    /**
     * The public API: generate for all the tables, then run on an empty database
     */
    public function testPublicApiKeepsTheMoments(): void
    {
        $this->createTable('t TIMESTAMP NULL');
        $this->insert("(1, '2026-01-02 12:00:00')");
        $rows    = $this->rows();
        $dir     = $this->dir . 'api';
        $options = ['config' => static::getMigrationsConfig(), 'migrationsDir' => $dir];

        ob_start();
        try {
            Migrations::generate($options + ['exportData' => 'always', 'tableName' => '@']);
            $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);
            Migrations::run($options + ['migrationsInDb' => true]);
        } finally {
            ob_end_clean();
        }

        $this->assertSame(
            "1,\"2026-01-02 12:00:00+00:00\"\n",
            file_get_contents($dir . '/1.0.0/' . self::TABLE . '.dat')
        );
        $this->assertSame($rows, $this->rows());
    }

    /**
     * Rows with and without the offset: each row has its own rule
     */
    public function testRowsWithAndWithoutTheOffset(): void
    {
        $this->createTable('t TIMESTAMP NULL, u TIMESTAMP NULL');
        $this->write(
            "1,NULL,NULL\n2,\"2026-01-02 12:00:00+00:00\",NULL\n3,NULL,\"2026-01-02 12:00:00+00:00\"\n"
            . "4,\"2026-01-02 07:00:00\",NULL\n5,\"2026-01-02 12:00:00+00:00\",NULL\n"
        );

        $this->load('-05:00', ['id', 't', 'u']);

        $noon = '2026-01-02 12:00:00';
        $this->assertSame(
            [[1, null, null], [2, $noon, null], [3, null, $noon], [4, $noon, null], [5, $noon, null]],
            array_map('array_values', $this->rows())
        );
    }

    /**
     * A row with no moment goes into the INSERT of the rows before it: 6 rows are one INSERT
     */
    public function testRowsWithNoMomentDoNotCutTheInsert(): void
    {
        $this->createTable('t TIMESTAMP NULL');
        $this->write(implode('', array_map(
            static fn (int $id): string => $id . ',' . ($id % 2 === 0 ? 'NULL' : '"2026-01-02 12:00:00+00:00"') . "\n",
            [1, 2, 3, 4, 5, 6]
        )));
        $before = $this->inserts();

        $this->load('-05:00', ['id', 't']);

        $this->assertCount(6, $this->rows());
        $this->assertSame(1, $this->inserts() - $before);
    }

    /**
     * A DATETIME has no time zone: generate does not change the session
     */
    public function testTableWithNoMomentDoesNotChangeTheSession(): void
    {
        $this->createTable('d DATETIME NULL');
        $this->insert("(1, '2026-01-02 12:00:00')");
        // With the log of the SQL
        Migration::setup(static::getMigrationsConfig(), true);

        ob_start();
        try {
            Migration::generate(ItemCollection::createItem('1.0.0'), self::TABLE, 'always');
        } finally {
            $output = (string) ob_get_clean();
        }

        $this->assertStringContainsString('FROM `' . self::TABLE . '`', $output);
        $this->assertStringNotContainsString('time_zone', $output);
    }

    /**
     * MySQL gives a zero date back in each time zone
     */
    public function testZeroDateStays(): void
    {
        $this->createTable('t TIMESTAMP NULL');
        $this->getPhalconDb()->execute("SET SESSION sql_mode = ''");
        try {
            $this->insert("(1, '0000-00-00 00:00:00'), (2, '2026-01-02 12:00:00')");
        } finally {
            $this->getPhalconDb()->execute('SET SESSION sql_mode = @@global.sql_mode');
        }

        $rows = $this->rows();

        $this->assertSame(
            "1,\"0000-00-00 00:00:00+00:00\"\n2,\"2026-01-02 12:00:00+00:00\"\n",
            $this->generate('-05:00')
        );

        Migration::getAdapter()->execute("SET SESSION sql_mode = ''");
        $this->load('-05:00', ['id', 't']);

        $this->assertSame($rows, $this->rows());
    }

    private function createTable(string $columns): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL, ' . $columns . ')');
    }

    /**
     * The data file that generate writes in a session with the time zone
     */
    private function generate(string $timeZone): string
    {
        Migration::getAdapter()->execute("SET time_zone = '$timeZone'");
        Migration::generate(ItemCollection::createItem('1.0.0'), self::TABLE, 'always');

        return (string) file_get_contents($this->dir . '1.0.0/' . self::TABLE . '.dat');
    }

    /**
     * Inserts the rows in a UTC session
     */
    private function insert(string $values): void
    {
        $this->getPhalconDb()->execute("SET time_zone = '+00:00'");
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . ' VALUES ' . $values);
    }

    /**
     * The number of the INSERTs of the session of the model
     */
    private function inserts(): int
    {
        return (int) Migration::getAdapter()->fetchOne("SHOW SESSION STATUS LIKE 'Com_insert'")['Value'];
    }

    /**
     * Loads the data file into the empty table, in a session with the time zone
     */
    private function load(string $timeZone, array $fields, int $size = 1024): void
    {
        $this->getPhalconDb()->execute('DELETE FROM ' . self::TABLE);
        Migration::getAdapter()->execute("SET time_zone = '$timeZone'");
        $migration = new MigrationFake();
        $migration->setVersion('1.0.0');
        $migration->batchInsert(self::TABLE, $fields, $size);
    }

    /**
     * The rows in a UTC session
     */
    private function rows(): array
    {
        $this->getPhalconDb()->execute("SET time_zone = '+00:00'");

        return $this->getPhalconDb()->fetchAll('SELECT * FROM ' . self::TABLE . ' ORDER BY id');
    }

    private function timeZone(): string
    {
        return Migration::getAdapter()->fetchOne('SELECT @@session.time_zone AS value')['value'];
    }

    private function write(string $data): void
    {
        file_put_contents($this->dir . '1.0.0/' . self::TABLE . '.dat', $data);
    }
}
