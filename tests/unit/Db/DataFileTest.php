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

namespace Phalcon\Migrations\Tests\Unit\Db;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\DataFile;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Exception\CannotReadFile;
use Phalcon\Migrations\Exception\CannotWriteFile;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;

use function count;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function get_resources;
use function iterator_to_array;

/**
 * The format and the path of the data files, and the query of the export (#345). The query tests
 * use an SQLite connection in memory for its quotes only.
 */
final class DataFileTest extends AbstractTestCase
{
    public function testExistsOnlyAfterTheWrite(): void
    {
        $file = new DataFile($this->getOutputDir('data-file') . '/users.dat');

        $this->assertFalse($file->exists());

        $file->write([], []);

        $this->assertTrue($file->exists());
    }

    public function testExportQueryOfATableWithNoPrimaryKeyHasNoOrder(): void
    {
        $columns = [new Column('n', ['type' => Column::TYPE_INTEGER, 'notNull' => false])];

        $this->assertSame(
            'SELECT * FROM "dump_order"',
            DataFile::exportQuery($this->connection(), 'dump_order', [new Index('idx_n', ['n'], '')], $columns)
        );
    }

    /**
     * The columns of the primary index, not of an index before it, in quotes
     */
    public function testExportQueryOrdersByTheColumnsOfThePrimaryIndex(): void
    {
        $indexes = [
            new Index('idx_n', ['n'], ''),
            new Index('pk_order', ['code', 'n'], Index::TYPE_PRIMARY),
        ];

        $this->assertSame(
            'SELECT * FROM "dump_order" ORDER BY "code", "n"',
            DataFile::exportQuery($this->connection(), 'dump_order', $indexes, [])
        );
    }

    /**
     * SQLite has no index for a primary key of one column: the primary columns give the order
     */
    public function testExportQueryOrdersByThePrimaryColumnsWithNoPrimaryIndex(): void
    {
        $columns = [
            new Column('code', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true, 'primary' => true]),
            new Column('n', ['type' => Column::TYPE_INTEGER, 'notNull' => false]),
        ];

        $this->assertSame(
            'SELECT * FROM "dump_order" ORDER BY "code"',
            DataFile::exportQuery($this->connection(), 'dump_order', [], $columns)
        );
    }

    public function testNumericColumnsAreTheColumnsOfTheSixNumericTypes(): void
    {
        $columns = [
            new Column('b1', ['type' => Column::TYPE_BIGINTEGER]),
            new Column('b2', ['type' => Column::TYPE_DECIMAL]),
            new Column('b3', ['type' => Column::TYPE_INTEGER]),
            new Column('b4', ['type' => Column::TYPE_MEDIUMINTEGER]),
            new Column('b5', ['type' => Column::TYPE_SMALLINTEGER]),
            new Column('b6', ['type' => Column::TYPE_TINYINTEGER]),
            new Column('f1', ['type' => Column::TYPE_FLOAT]),
            new Column('f2', ['type' => Column::TYPE_DOUBLE]),
            new Column('f3', ['type' => Column::TYPE_BOOLEAN]),
            new Column('f4', ['type' => Column::TYPE_VARCHAR]),
        ];

        $this->assertSame(
            ['b1' => true, 'b2' => true, 'b3' => true, 'b4' => true, 'b5' => true, 'b6' => true],
            DataFile::numericColumns($columns)
        );
    }

    public function testPathOfTheTable(): void
    {
        $this->assertSame('/m/1.0.0/users.dat', DataFile::path('/m/', '1.0.0', 'users'));
    }

    /**
     * The generator closes the file also when the caller does not read to the end
     */
    public function testReadClosesTheFileWhenTheCallerStopsEarly(): void
    {
        $path = $this->getOutputDir('data-file') . '/users.dat';
        file_put_contents($path, "1,a\n2,b\n");
        $open = count(get_resources('stream'));

        $lines = (new DataFile($path))->read();
        foreach ($lines as $line) {
            $this->assertSame(['1', 'a'], $line);
            break;
        }
        unset($lines);

        $this->assertSame($open, count(get_resources('stream')));
    }

    /**
     * The error of the system is in the message, with no PHP warning
     */
    public function testReadOfAFileThatDoesNotExistThrows(): void
    {
        $path = $this->getOutputDir('data-file') . '/missing.dat';

        $this->expectException(CannotReadFile::class);
        $this->expectExceptionMessage("Unable to read '" . $path . "' file. No such file or directory");

        iterator_to_array((new DataFile($path))->read());
    }

    /**
     * A hand-edited file can have an empty line: one SQL NULL field, as batchInsert() reads it
     */
    public function testReadOfAnEmptyLineGivesOneNullField(): void
    {
        $path = $this->getOutputDir('data-file') . '/users.dat';
        file_put_contents($path, "1,a\n\n");

        $this->assertSame([['1', 'a'], [null]], iterator_to_array((new DataFile($path))->read()));
    }

    /**
     * An older file wrote a boolean false as an empty field: '0' in a boolean column only
     */
    public function testReadOfAnOldFileGivesZeroForAnEmptyBooleanField(): void
    {
        $path = $this->getOutputDir('data-file') . '/users.dat';
        file_put_contents($path, "1,,\n");

        $this->assertSame([['1', '0', '']], iterator_to_array((new DataFile($path))->read([1 => true])));
    }

    public function testRoundTripGivesBackEachValue(): void
    {
        $data = require dirname(__DIR__, 2) . '/_data/issue-345/rows.php';
        $file = new DataFile($this->getOutputDir('data-file') . '/rows_345.dat');
        $file->write($data['rows'], DataFile::numericColumns($data['columns']));

        $this->assertSame(
            [
                ['1', null, null, null],
                ['2', null, '1.5', ''],
                ['3', '7', '0', 'NULL'],
                ['4', '0', '-2.25', 'it\'s "quoted"'],
                ['5', '1', '3', 'back\\slash'],
                ['6', '2', '4', "line\nbreak"],
                ['7', '3', '5', 'a,b c'],
                ['8', '4', '6', 'ünïcödé'],
                ['9', '5', '7', "tab\tand\r\ncrlf"],
                ['10', '6', '8', '\\NULL'],
                ['11', '7', '9', 'ends\\'],
                ['12', '8', '10', 'x\\"y'],
            ],
            iterator_to_array($file->read())
        );
    }

    public function testWriteEmptiesAnOldFile(): void
    {
        $path = $this->getOutputDir('data-file') . '/users.dat';
        file_put_contents($path, "old\n");

        (new DataFile($path))->write([], []);

        $this->assertSame('', file_get_contents($path));
    }

    /**
     * The same rows give the same bytes as Generate::createDumpFiles() of 5.x (the fixture)
     */
    public function testWriteGivesTheBytesOfTheOldWriter(): void
    {
        $data = require dirname(__DIR__, 2) . '/_data/issue-345/rows.php';
        $path = $this->getOutputDir('data-file') . '/rows_345.dat';

        (new DataFile($path))->write($data['rows'], DataFile::numericColumns($data['columns']));

        $this->assertFileEquals(dirname(__DIR__, 2) . '/_data/issue-345/old-writer.dat', $path);
    }

    public function testWriteOfABooleanGivesOneOrZero(): void
    {
        $path = $this->getOutputDir('data-file') . '/users.dat';

        (new DataFile($path))->write(
            [['id' => 1, 'flag' => true], ['id' => 2, 'flag' => false]],
            ['id' => true]
        );

        $this->assertSame("1,1\n2,0\n", file_get_contents($path));
    }

    /**
     * fopen() decides, not a check before it: the error of the system is in the message, with no
     * PHP warning
     */
    public function testWriteToADirectoryThrows(): void
    {
        $path = $this->getOutputDir('data-file');

        $this->expectException(CannotWriteFile::class);
        $this->expectExceptionMessage("Unable to write '" . $path . "' file. Is a directory");

        (new DataFile($path))->write([], []);
    }

    public function testWriteToAFolderThatDoesNotExistThrows(): void
    {
        $path = $this->getOutputDir('data-file') . '/missing/users.dat';

        $this->expectException(CannotWriteFile::class);
        $this->expectExceptionMessage("Unable to write '" . $path . "' file. No such file or directory");

        (new DataFile($path))->write([], []);
    }

    /**
     * An SQLite connection in memory: the export query gets the quotes of its dialect
     */
    private function connection(): Connection
    {
        return Connection::fromConfig(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => ':memory:'],
        ]));
    }
}
