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

use Error;
use Generator;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Columns;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\DataFile;
use Phalcon\Migrations\Db\Dialect\MysqlDialect;
use Phalcon\Migrations\Db\Dialect\SqliteDialect;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Exception\CannotReadFile;
use Phalcon\Migrations\Exception\CannotWriteFile;
use Phalcon\Migrations\Exception\TableHasOnlyGeneratedColumns;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Tests\Fakes\Utils\FakeFullDiskWrapper;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\TestWith;
use stdClass;

use function count;
use function dirname;
use function escapeshellarg;
use function file_get_contents;
use function file_put_contents;
use function filesize;
use function fopen;
use function fwrite;
use function get_resources;
use function ini_set;
use function iterator_to_array;
use function restore_error_handler;
use function rewind;
use function set_error_handler;
use function shell_exec;
use function sprintf;
use function stream_wrapper_register;
use function stream_wrapper_unregister;
use function symlink;
use function trigger_error;
use function unlink;
use function var_export;

use const E_USER_WARNING;
use const INF;
use const NAN;
use const PHP_BINARY;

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

    /**
     * The database calculates the value of a generated column: the data file has no field of it
     *
     * @see https://github.com/phalcon/migrations/issues/543
     */
    public function testExportQueryOfATableWithAGeneratedColumnListsTheOtherColumns(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'primary' => true]),
            new Column('a', ['type' => Column::TYPE_INTEGER, 'notNull' => false]),
            new Column('b', ['type' => Column::TYPE_INTEGER, 'generated' => '(`a` * 2)']),
        ];

        $this->assertSame(
            'SELECT "id", "a" FROM "dump_order" ORDER BY "id"',
            DataFile::exportQuery($this->connection(), 'dump_order', [], $columns)
        );
    }

    public function testExportQueryOfATableWithNoPrimaryKeyHasNoOrder(): void
    {
        $columns = [new Column('n', ['type' => Column::TYPE_INTEGER, 'notNull' => false])];

        $this->assertSame(
            'SELECT "n" FROM "dump_order"',
            DataFile::exportQuery($this->connection(), 'dump_order', [new Index('idx_n', ['n'], '')], $columns)
        );
    }

    /**
     * The data file must not get the values of the generated columns: a run does not accept them
     * (MySQL error 3105). With no other column, the data file cannot keep the rows: the export
     * stops before its query (#547).
     */
    public function testExportQueryOfATableWithOnlyGeneratedColumnsStops(): void
    {
        $this->expectException(TableHasOnlyGeneratedColumns::class);
        $this->expectExceptionMessage(
            "The table 'dump_order' has only generated columns: a data file cannot keep its rows. "
            . 'Generate the data of the other tables only, with export-data-from-tables.'
        );

        DataFile::exportQuery(
            $this->connection(),
            'dump_order',
            [],
            [new Column('g', ['type' => Column::TYPE_INTEGER, 'generated' => '(1)'])]
        );
    }

    /**
     * An index is the primary key by its type or by its name
     *
     * @see https://github.com/phalcon/migrations/issues/329
     */
    public function testExportQueryOrdersByEachKindOfPrimaryIndex(): void
    {
        foreach ([['pk', Index::TYPE_PRIMARY], ['pk', Index::TYPE_PRIMARY_ALT], ['PRIMARY', '']] as [$name, $type]) {
            $this->assertSame(
                'SELECT * FROM "dump_order" ORDER BY "code"',
                DataFile::exportQuery($this->connection(), 'dump_order', [new Index($name, ['code'], $type)], [])
            );
        }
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
            'SELECT "code", "n" FROM "dump_order" ORDER BY "code"',
            DataFile::exportQuery($this->connection(), 'dump_order', [], $columns)
        );
    }

    /**
     * The primary index wins over the primary flags of the columns, also in another order
     */
    public function testExportQueryOrdersByThePrimaryIndexBeforeTheColumnFlags(): void
    {
        $columns = [
            new Column('a', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            new Column('b', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
        ];
        $indexes = [new Index('PRIMARY', ['b', 'a'], Index::TYPE_PRIMARY)];

        $this->assertSame(
            'SELECT "a", "b" FROM "dump_order" ORDER BY "b", "a"',
            DataFile::exportQuery($this->connection(), 'dump_order', $indexes, $columns)
        );
    }

    /**
     * With no alias: the order comes from the column
     *
     * @see https://github.com/phalcon/migrations/issues/784
     */
    public function testExportQueryReadsAllTheDigitsOfAShortFloat(): void
    {
        $columns = [
            new Column('1', ['type' => Column::TYPE_FLOAT, 'primary' => true]),
            new Column('d', ['type' => Column::TYPE_DOUBLE]),
        ];

        $this->assertSame(
            'SELECT "1" * 1e0, "d" FROM "dump_order" ORDER BY "1"',
            DataFile::exportQuery($this->connection(), 'dump_order', [], $columns, ['1' => '"1" * 1e0'])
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
     * A table with one data column writes an empty text as an empty line: one empty field. SQL NULL
     * is the field NULL.
     *
     * @see https://github.com/phalcon/migrations/issues/613
     */
    public function testReadOfAnEmptyLineGivesOneEmptyField(): void
    {
        $path = $this->getOutputDir('data-file') . '/users.dat';
        file_put_contents($path, "1,a\n\n");

        $this->assertSame([['1', 'a'], ['']], iterator_to_array((new DataFile($path))->read()));
    }

    /**
     * An older file wrote a boolean false as an empty field, and so as an empty line in a table
     * with one data column
     *
     * @see https://github.com/phalcon/migrations/issues/613
     */
    public function testReadOfAnEmptyLineOfABooleanColumnGivesZero(): void
    {
        $path = $this->getOutputDir('data-file') . '/flags.dat';
        file_put_contents($path, "\n1\n");

        $this->assertSame([['0'], ['1']], iterator_to_array((new DataFile($path))->read([0 => true])));
    }

    /**
     * A file saved on Windows has "\r\n" at the end of each line, and a file written by hand can
     * have no line end after the last line
     *
     * @see https://github.com/phalcon/migrations/issues/613
     */
    public function testReadOfAnEmptyLineWithACarriageReturnGivesOneEmptyField(): void
    {
        $path = $this->getOutputDir('data-file') . '/crlf.dat';
        file_put_contents($path, "a\r\n\r\nb");

        $this->assertSame([['a'], [''], ['b']], iterator_to_array((new DataFile($path))->read()));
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

    /**
     * @see https://github.com/phalcon/migrations/issues/753
     */
    #[TestWith(['a longer text'])]
    #[TestWith(['old'])]
    #[TestWith([''])]
    public function testReplaceTextGivesTheNewText(string $text): void
    {
        $path = $this->getOutputDir('data-file') . '/users.php';
        file_put_contents($path, 'old text');

        (new DataFile($path))->replaceText($text);

        $this->assertStringEqualsFile($path, $text);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/753
     */
    public function testReplaceTextKeepsTheOldTextOnAFullDisk(): void
    {
        FakeFullDiskWrapper::$content = 'old text';
        FakeFullDiskWrapper::$size    = 10;
        stream_wrapper_register('full-disk', FakeFullDiskWrapper::class);
        try {
            (new DataFile('full-disk://users.php'))->replaceText('a longer text');
            $this->fail('The write has no error');
        } catch (CannotWriteFile $error) {
            $this->assertSame("Unable to write 'full-disk://users.php' file. The write failed", $error->getMessage());
        } finally {
            stream_wrapper_unregister('full-disk');
        }

        $this->assertSame('old text', FakeFullDiskWrapper::$content);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/753
     */
    public function testReplaceTextMakesNoFile(): void
    {
        $path = $this->getOutputDir('data-file') . '/users.php';

        try {
            (new DataFile($path))->replaceText('text');
            $this->fail('The write has no error');
        } catch (CannotWriteFile $error) {
            $this->assertSame("Unable to write '$path' file. No such file or directory", $error->getMessage());
        }

        $this->assertFileDoesNotExist($path);
    }

    public function testRoundTripGivesBackEachValue(): void
    {
        $data = require dirname(__DIR__, 2) . '/_data/issue-345/rows.php';
        $file = new DataFile($this->getOutputDir('data-file') . '/rows_345.dat');
        $file->write($data['rows'], Columns::fromIterable($data['columns'])->numeric());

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

    /**
     * @see https://github.com/phalcon/migrations/issues/613
     */
    public function testRoundTripOfOneColumnGivesBackAnEmptyText(): void
    {
        $path = $this->getOutputDir('data-file') . '/one.dat';
        $file = new DataFile($path);

        $file->write([['t' => ''], ['t' => 'a'], ['t' => null]], []);

        $this->assertSame("\na\nNULL\n", file_get_contents($path));
        $this->assertSame([[''], ['a'], [null]], iterator_to_array($file->read()));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/784
     */
    public function testShortFloatFieldsGiveTheFieldsOfTheDialect(): void
    {
        $columns = [
            new Column('1', ['type' => Column::TYPE_FLOAT]),
            new Column('d', ['type' => Column::TYPE_DOUBLE]),
            new Column('a"b', ['type' => Column::TYPE_FLOAT]),
        ];

        $this->assertSame(
            [1 => '"1" * 1e0', 'a"b' => '"a""b" * 1e0'],
            DataFile::shortFloatFields($this->connection(), new MysqlDialect(), $columns)
        );
        $this->assertSame([], DataFile::shortFloatFields($this->connection(), new SqliteDialect(), $columns));
    }

    public function testWriteEmptiesAnOldFile(): void
    {
        $path = $this->getOutputDir('data-file') . '/users.dat';
        file_put_contents($path, "old\n");

        (new DataFile($path))->write([], []);

        $this->assertSame('', file_get_contents($path));
    }

    /**
     * A warning for the text of a value is no error of the disk
     *
     * @see https://github.com/phalcon/migrations/issues/727
     */
    public function testWriteGivesAWarningOfAFieldToTheErrorHandler(): void
    {
        $path = $this->getOutputDir('data-file') . '/users.dat';

        $this->assertSame(['Array to string conversion'], $this->warnings(
            static fn () => (new DataFile($path))->write([['a' => ['x']], ['a' => 'y']], [])
        ));
        $this->assertSame("Array\ny\n", file_get_contents($path));
    }

    /**
     * The rows come from the database during the write: only a warning of the write is an error of the file
     *
     * @see https://github.com/phalcon/migrations/issues/727
     */
    public function testWriteGivesAWarningOfTheRowsToTheErrorHandler(): void
    {
        $path = $this->getOutputDir('data-file') . '/users.dat';
        $rows = (static function (): Generator {
            yield ['a' => 'x'];
            trigger_error('A warning of the rows', E_USER_WARNING);
            yield ['a' => 'y'];
        })();

        $this->assertSame(
            ['A warning of the rows'],
            $this->warnings(static fn () => (new DataFile($path))->write($rows, []))
        );
        $this->assertSame("x\ny\n", file_get_contents($path));
    }

    /**
     * The same rows give the same bytes as Generate::createDumpFiles() of 5.x (the fixture)
     */
    public function testWriteGivesTheBytesOfTheOldWriter(): void
    {
        $data = require dirname(__DIR__, 2) . '/_data/issue-345/rows.php';
        $path = $this->getOutputDir('data-file') . '/rows_345.dat';

        (new DataFile($path))->write($data['rows'], Columns::fromIterable($data['columns'])->numeric());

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
     * PHP 8.5 gives a warning for the cast of a NaN to a text
     *
     * @see https://github.com/phalcon/migrations/issues/755
     */
    #[TestWith([NAN, 'NAN'])]
    #[TestWith([INF, 'INF'])]
    #[TestWith([-INF, '-INF'])]
    #[TestWith([-0.0, '-0'])]
    #[TestWith([1.5, '1.5'])]
    #[TestWith([1.0E+25, '1.0E+25'])]
    public function testWriteOfAFloatGivesNoMessage(float $value, string $field): void
    {
        $path = $this->getOutputDir('data-file') . '/users.dat';

        $this->assertSame([], $this->warnings(
            static fn () => (new DataFile($path))->write([['a' => $value]], ['a' => true])
        ));
        $this->assertSame($field . "\n", file_get_contents($path));
    }

    /**
     * The PHP setting precision cuts the digits of the text. A value that is complete keeps its text.
     *
     * @see https://github.com/phalcon/migrations/issues/784
     */
    #[TestWith(['14', 0.1, '0.1'])]
    #[TestWith(['14', 0.30000000000000004, '0.30000000000000004'])]
    #[TestWith(['14', 9007199254740992.0, '9007199254740992'])]
    #[TestWith(['14', -1.7976931348623157E+308, '-1.7976931348623157E+308'])]
    #[TestWith(['3', 1234.5, '1234.5'])]
    #[TestWith(['17', 0.1, '0.10000000000000001'])]
    public function testWriteOfAFloatKeepsItsValue(string $precision, float $value, string $field): void
    {
        $path   = $this->getOutputDir('data-file') . '/users.dat';
        $before = (string) ini_set('precision', $precision);
        try {
            (new DataFile($path))->write([['a' => $value]], ['a' => true]);
        } finally {
            ini_set('precision', $before);
        }

        $this->assertSame($field . "\n", file_get_contents($path));
    }

    /**
     * A moment has the offset of UTC. NULL and another column have no offset.
     *
     * @see https://github.com/phalcon/migrations/issues/707
     */
    public function testWriteOfAMomentHasTheOffset(): void
    {
        $path = $this->getOutputDir('data-file') . '/moments.dat';
        $rows = [];
        foreach (['2026-01-02 12:00:00', '2026-01-02 12:00:00.500', null] as $value) {
            $rows[] = ['t' => $value, 'd' => $value];
        }

        (new DataFile($path))->write($rows, [], ['t' => true]);

        $this->assertSame(
            "\"2026-01-02 12:00:00+00:00\",\"2026-01-02 12:00:00\"\n"
            . "\"2026-01-02 12:00:00.500+00:00\",\"2026-01-02 12:00:00.500\"\n"
            . "NULL,NULL\n",
            file_get_contents($path)
        );
    }

    /**
     * The disk takes the first bytes of the row: fputcsv() then gives their count, not false. The limit of the
     * file size is for one process, so the write is in a second one.
     *
     * @see https://github.com/phalcon/migrations/issues/727
     */
    public function testWriteOfAPartOfARowThrows(): void
    {
        $path = $this->getOutputDir('data-file') . '/users.dat';
        $code = sprintf(
            'require %s; (new %s(%s))->write([["a" => str_repeat("x", 5000)]], []); echo "no error";',
            var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', true),
            DataFile::class,
            var_export($path, true)
        );

        $output = (string) shell_exec(sprintf(
            "trap '' XFSZ; ulimit -f 1; %s -d display_errors=1 -r %s 2>&1",
            escapeshellarg(PHP_BINARY),
            escapeshellarg($code)
        ));

        $this->assertGreaterThan(0, filesize($path));
        $this->assertStringContainsString(CannotWriteFile::class . ": Unable to write '" . $path . "' file.", $output);
        $this->assertStringContainsString('File too large', $output);
        $this->assertStringNotContainsString('no error', $output);
    }

    /**
     * The value of a MySQL FLOAT as a DOUBLE: 6 digits when they give the same FLOAT, else all the digits. The same
     * value in another column is a DOUBLE.
     *
     * @see https://github.com/phalcon/migrations/issues/784
     */
    #[TestWith([0.10000000149011612, '0.1', '0.10000000149011612'])]
    #[TestWith([1234.5, '1234.5', '1234.5'])]
    #[TestWith([16777216.0, '16777216', '16777216'])]
    #[TestWith([3.1415927410125732, '3.1415927410125732', '3.1415927410125732'])]
    #[TestWith([3.4028234663852886E+38, '3.4028234663852886E+38', '3.4028234663852886E+38'])]
    #[TestWith([-0.0, '-0', '-0'])]
    #[TestWith([null, 'NULL', 'NULL'])]
    public function testWriteOfAShortFloatKeepsItsValue(?float $value, string $field, string $double): void
    {
        $path = $this->getOutputDir('data-file') . '/users.dat';

        (new DataFile($path))->write(
            [['`f` * 1e0' => $value, 'd' => $value]],
            ['f' => true, 'd' => true],
            [],
            ['f' => '`f` * 1e0']
        );

        $this->assertSame($field . ',' . $double . "\n", file_get_contents($path));
    }

    /**
     * PDO pgsql gives a BYTEA value as a stream: the field has its bytes, with the rules of a text
     *
     * @see https://github.com/phalcon/migrations/issues/609
     */
    public function testWriteOfAStreamGivesItsBytes(): void
    {
        $rows = [];
        foreach (['1' => "a\x00b\\'\"\xff", '2' => 'NULL', '3' => ''] as $id => $bytes) {
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, $bytes);
            rewind($stream);
            $rows[] = ['id' => (string) $id, 'b' => $stream];
        }
        $file = new DataFile($this->getOutputDir('data-file') . '/streams.dat');

        $file->write($rows, []);

        $this->assertSame([['1', "a\x00b\\'\"\xff"], ['2', 'NULL'], ['3', '']], iterator_to_array($file->read()));
    }

    /**
     * A text in a numeric column has the rules of a text, because the read removes the slashes of
     * each field. An empty value is still SQL NULL: the caller gives no numeric columns for SQLite
     * (#615).
     *
     * @see https://github.com/phalcon/migrations/issues/611
     */
    public function testWriteOfATextInANumericColumnHasTheRulesOfAText(): void
    {
        $values = ['a\\b', 'NULL', 'ends\\', "x'\"y\x00", '1.5', '', null];
        $rows   = [];
        foreach ($values as $position => $value) {
            $rows[] = ['id' => (string) ($position + 1), 'n' => $value];
        }
        $file = new DataFile($this->getOutputDir('data-file') . '/numeric.dat');

        $file->write($rows, ['id' => true, 'n' => true]);

        $this->assertSame(
            [
                ['1', 'a\\b'],
                ['2', 'NULL'],
                ['3', 'ends\\'],
                ['4', "x'\"y\x00"],
                ['5', '1.5'],
                ['6', null],
                ['7', null],
            ],
            iterator_to_array($file->read())
        );
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/753
     */
    #[TestWith(['text'])]
    #[TestWith([''])]
    public function testWriteTextMakesTheFile(string $text): void
    {
        $path = $this->getOutputDir('data-file') . '/users.php';

        (new DataFile($path))->writeText($text);

        $this->assertStringEqualsFile($path, $text);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/753
     */
    public function testWriteTextOfAPartOfTheTextThrows(): void
    {
        FakeFullDiskWrapper::$content = '';
        FakeFullDiskWrapper::$size    = 3;
        stream_wrapper_register('full-disk', FakeFullDiskWrapper::class);
        try {
            $this->expectException(CannotWriteFile::class);
            $this->expectExceptionMessage(
                "Unable to write 'full-disk://users.php' file."
                . ' Only 3 of 4 bytes written, possibly out of free disk space'
            );

            (new DataFile('full-disk://users.php'))->writeText('text');
        } finally {
            stream_wrapper_unregister('full-disk');
        }
    }

    public function testWriteToADirectoryThrows(): void
    {
        $path = $this->getOutputDir('data-file');

        $this->expectException(CannotWriteFile::class);
        $this->expectExceptionMessage("Unable to write '" . $path . "' file. Is a directory");

        (new DataFile($path))->write([], []);
    }

    /**
     * fopen() decides, not a check before it: the error of the system is in the message, with no
     * PHP warning
     */
    public function testWriteToAFolderThatDoesNotExistThrows(): void
    {
        $path = $this->getOutputDir('data-file') . '/missing/users.dat';

        $this->expectException(CannotWriteFile::class);
        $this->expectExceptionMessage("Unable to write '" . $path . "' file. No such file or directory");

        (new DataFile($path))->write([], []);
    }

    /**
     * A device that is always full: with no error, the file has only a part of the rows
     *
     * @see https://github.com/phalcon/migrations/issues/727
     */
    public function testWriteToAFullDiskThrows(): void
    {
        $path = $this->getOutputDir('data-file') . '/users.dat';
        symlink('/dev/full', $path);

        try {
            (new DataFile($path))->write([['a' => 'x'], ['a' => 'y']], []);
            $this->fail('The write has no error');
        } catch (CannotWriteFile $error) {
            $this->assertSame(
                "Unable to write '" . $path
                . "' file. Write of 2 bytes failed with errno=28 No space left on device",
                $error->getMessage()
            );
        } finally {
            // The link, not the device
            unlink($path);
        }
    }

    /**
     * The trace of the error holds the rows: write() closes them, because a connection with open
     * rows can refuse each query
     *
     * @see https://github.com/phalcon/migrations/issues/707
     */
    public function testWriteWithAnErrorClosesTheRows(): void
    {
        $closed = false;
        $rows   = (static function () use (&$closed): Generator {
            try {
                yield ['a' => new stdClass()];
            } finally {
                $closed = true;
            }
        })();

        foreach (['generator' => $rows, 'array' => [['a' => new stdClass()]]] as $name => $value) {
            $error = null;
            try {
                (new DataFile($this->getOutputDir('data-file') . '/users.dat'))->write($value, []);
            } catch (Error $error) {
                $this->assertStringContainsString('stdClass', $error->getMessage(), $name);
            }

            $this->assertInstanceOf(Error::class, $error, $name);
            $this->assertTrue($closed, $name);
        }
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

    /**
     * @return list<string> The messages that the error handler of the user gets
     */
    private function warnings(callable $call): array
    {
        $messages = [];
        set_error_handler(static function (int $level, string $message) use (&$messages): bool {
            $messages[] = $message;

            return true;
        });
        try {
            $call();
        } finally {
            restore_error_handler();
        }

        return $messages;
    }
}
