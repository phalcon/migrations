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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;

use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * On SQLite a column of each type can hold a text. The data file wrote an empty value of a numeric
 * column as NULL, and the read gave false for an empty field of a boolean column. Thus an empty
 * text came back as SQL NULL, and in a NOT NULL column the run stopped. Now the data file of
 * SQLite has no rules of the column types.
 *
 * @see https://github.com/phalcon/migrations/issues/615
 */
final class Issue615Test extends AbstractSqliteTestCase
{
    private const DIR   = 'sqlite-test/issue-615';
    private const TABLE = 'issue_615';

    /**
     * A table that keeps its BOOLEAN column at the load: an empty field is an empty text, not
     * false (the rule of a data file of PostgreSQL)
     */
    public function testLoadKeepsAnEmptyFieldOfABooleanColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, f BOOLEAN)');
        $dir = $this->getOutputDir(self::DIR);
        mkdir($dir . '/1.0.0');
        file_put_contents($dir . '/1.0.0/' . self::TABLE . '.dat', "1,\n2,1\n3,0\n4,NULL\n");

        Migration::setup(static::getMigrationsConfig());
        Migration::setMigrationPath($dir . '/');
        $migration = new MigrationFake();
        $migration->setVersion('1.0.0');
        $migration->batchInsert(self::TABLE, ['id', 'f']);

        $this->assertSame(
            [
                ['id' => 1, 'f' => "''", 'ft' => 'text'],
                ['id' => 2, 'f' => '1', 'ft' => 'integer'],
                ['id' => 3, 'f' => '0', 'ft' => 'integer'],
                ['id' => 4, 'f' => 'NULL', 'ft' => 'null'],
            ],
            $db->fetchAll('SELECT id, quote(f) AS f, typeof(f) AS ft FROM ' . self::TABLE . ' ORDER BY id')
        );
    }

    public function testRunKeepsAnEmptyTextOfANotNullColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, s STRING NOT NULL)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (1, ''), (2, 'x')");

        $this->roundTrip();

        $this->assertSame(
            [['id' => 1, 's' => '', 'st' => 'text'], ['id' => 2, 's' => 'x', 'st' => 'text']],
            $db->fetchAll('SELECT id, s, typeof(s) AS st FROM ' . self::TABLE . ' ORDER BY id')
        );
    }

    /**
     * An empty blob comes back as an empty text: the data file does not keep the storage class
     * (#607). The other values come back as before.
     */
    public function testRunKeepsAnEmptyTextOfEachNumericType(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE ' . self::TABLE
            . ' (id INTEGER PRIMARY KEY, s STRING, b BINARY(16), j JSON, n INTEGER, f BOOLEAN)'
        );
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, '', X'', '', '', ''), (2, 'x', X'00FF', '{}', 5, 1),"
            . ' (3, NULL, NULL, NULL, NULL, 0), (4, NULL, NULL, NULL, NULL, NULL)'
        );

        $this->roundTrip();

        $this->assertSame(
            [
                [
                    'id' => 1,
                    's'  => '',
                    'st' => 'text',
                    'b'  => '',
                    'bt' => 'text',
                    'j'  => '',
                    'jt' => 'text',
                    'n'  => '',
                    'nt' => 'text',
                    'f'  => '',
                    'ft' => 'text',
                ],
                [
                    'id' => 2,
                    's'  => '78',
                    'st' => 'text',
                    'b'  => '00FF',
                    'bt' => 'blob',
                    'j'  => '7B7D',
                    'jt' => 'text',
                    'n'  => '35',
                    'nt' => 'integer',
                    'f'  => '31',
                    'ft' => 'integer',
                ],
                [
                    'id' => 3,
                    's'  => '',
                    'st' => 'null',
                    'b'  => '',
                    'bt' => 'null',
                    'j'  => '',
                    'jt' => 'null',
                    'n'  => '',
                    'nt' => 'null',
                    'f'  => '30',
                    'ft' => 'integer',
                ],
                [
                    'id' => 4,
                    's'  => '',
                    'st' => 'null',
                    'b'  => '',
                    'bt' => 'null',
                    'j'  => '',
                    'jt' => 'null',
                    'n'  => '',
                    'nt' => 'null',
                    'f'  => '',
                    'ft' => 'null',
                ],
            ],
            $db->fetchAll(
                'SELECT id, hex(s) AS s, typeof(s) AS st, hex(b) AS b, typeof(b) AS bt, hex(j) AS j,'
                . ' typeof(j) AS jt, hex(n) AS n, typeof(n) AS nt, hex(f) AS f, typeof(f) AS ft FROM '
                . self::TABLE . ' ORDER BY id'
            )
        );
    }

    /**
     * A table with one data column has an empty text as an empty line (#613)
     */
    public function testRunKeepsAnEmptyTextOfOneBooleanColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (f BOOLEAN)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (''), (1), (0), (NULL)");

        $this->roundTrip();

        $this->assertSame(
            "\n1\n0\nNULL\n",
            file_get_contents($this->getOutputPath(self::DIR . '/1.0.0/' . self::TABLE . '.dat'))
        );
        $this->assertSame(
            [
                ['f' => "''", 'ft' => 'text'],
                ['f' => '1', 'ft' => 'integer'],
                ['f' => '0', 'ft' => 'integer'],
                ['f' => 'NULL', 'ft' => 'null'],
            ],
            $db->fetchAll('SELECT quote(f) AS f, typeof(f) AS ft FROM ' . self::TABLE . ' ORDER BY rowid')
        );
    }

    private function generate(): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir(self::DIR),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
                'exportData'    => 'always',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * generate with the data, drop the table, then run
     */
    private function roundTrip(): void
    {
        $this->generate();
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);
        $this->runMigration();
    }

    private function runMigration(): void
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath(self::DIR),
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
