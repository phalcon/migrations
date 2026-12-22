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

use Phalcon\Migrations\Exception\Db\UnknownColumnTypeException;
use Phalcon\Migrations\Exception\FailedToModifyColumn;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;

use function array_column;
use function copy;
use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;

/**
 * MySQL BINARY, VARBINARY and YEAR read as VARCHAR before: the file had TYPE_VARCHAR, and a run
 * made a VARCHAR column (BINARY and VARBINARY), or stopped with 1064 (YEAR, with no size). Now
 * they have their own constants. Another type with no constant stops generate.
 *
 * @see https://github.com/phalcon/migrations/issues/582
 */
final class Issue582Test extends AbstractMysqlTestCase
{
    private const DIR   = 'mysql-test/issue-582';
    private const TABLE = 'issue_582';

    /**
     * MySQL makes BINARY as BINARY(1): the next run finds no change
     */
    public function testBinaryWithNoSizeChangesNothing(): void
    {
        $this->writeFile('1.0.0', "new Column('b', ['type' => Column::TYPE_BINARY, 'notNull' => false])");
        $this->writeFile('1.0.1', "new Column('b', ['type' => Column::TYPE_BINARY, 'notNull' => false])");

        $this->runMigration('1.0.0');
        $output = $this->runMigration();

        $this->assertSame('binary(1)', $this->columnTypes()['b']);
        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
    }

    /**
     * PHP gives a column name of digits as an int key: the column of the stop has the name as a
     * text
     */
    public function testGenerateStopsOnAColumnWithANameOfDigits(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, `7` GEOMETRY NULL)'
        );

        try {
            $this->generate([]);
            $this->fail('generate did not stop');
        } catch (UnknownColumnTypeException $exception) {
            $this->assertSame('7', $exception->getColumn()->getName());
        }
    }

    /**
     * MySQL GEOMETRY has no constant: generate stops, and the version folder that it made is
     * removed
     */
    public function testGenerateStopsOnAGeometryColumn(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, g GEOMETRY NULL)'
        );

        try {
            $this->generate([]);
            $this->fail('generate did not stop');
        } catch (UnknownColumnTypeException $exception) {
            $this->assertSame(
                'Unrecognized data type "geometry" for column "g" of the table "' . self::TABLE . '".',
                $exception->getMessage()
            );
        }

        $this->assertDirectoryDoesNotExist($this->getOutputPath(self::DIR) . '/1.0.0');
    }

    /**
     * A file of an earlier version, which the database has not run, has TYPE_VARCHAR for a
     * BINARY column: its run now changes the column (upgrade step 61)
     */
    public function testRunOfAnOldFileChangesABinaryColumn(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, b BINARY(16) NULL)'
        );
        $this->writeFile(
            '1.0.0',
            "new Column('b', ['type' => Column::TYPE_VARCHAR, 'size' => 16, 'notNull' => false])"
        );

        $output = $this->runMigration();

        $this->assertStringContainsString('CHANGE COLUMN `b`', $output);
        $this->assertSame('varchar(16)', $this->columnTypes()['b']);
    }

    /**
     * generate of an earlier version wrote a YEAR column as TYPE_VARCHAR with no size: the run of
     * such a file now stops (upgrade step 61), and the column does not change
     */
    public function testRunOfAnOldFileStopsOnAYearColumn(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, y YEAR NULL)'
        );
        $this->writeFile('1.0.0', "new Column('y', ['type' => Column::TYPE_VARCHAR, 'notNull' => false])");

        try {
            $this->runMigration();
            $this->fail('The run did not stop');
        } catch (FailedToModifyColumn $exception) {
            $this->assertStringContainsString("'y'", $exception->getMessage());
        }

        $this->assertSame('year', $this->columnTypes()['y']);
    }

    /**
     * MySQL shows the literal default of a BINARY or VARBINARY column as a hex literal, for
     * example 0x7879 for 'xy': the run writes it with no quotes, and the next run changes nothing.
     * An empty binary default, and a text default that looks like a hex literal, stay in quotes.
     */
    public function testRunOfTheGeneratedFileKeepsTheBinaryDefaults(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE ' . self::TABLE . " (id INT NOT NULL PRIMARY KEY, vb VARBINARY(8) NULL DEFAULT 'xy',"
            . " b BINARY(4) NOT NULL DEFAULT 'ab', b1 BINARY(1) NOT NULL DEFAULT 0x01,"
            . " e VARBINARY(8) NOT NULL DEFAULT '', t VARCHAR(8) NOT NULL DEFAULT '0x12')"
        );
        $this->generate([]);
        $dir = $this->getOutputPath(self::DIR);
        mkdir($dir . '/1.0.1');
        copy($dir . '/1.0.0/' . self::TABLE . '.php', $dir . '/1.0.1/' . self::TABLE . '.php');
        $db->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration('1.0.0');
        $output = $this->runMigration();
        $db->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');
        $row = $db->fetchOne(
            'SELECT HEX(vb) AS vb, HEX(b) AS b, HEX(b1) AS b1, HEX(e) AS e, HEX(t) AS t FROM ' . self::TABLE
        );

        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
        $this->assertSame(
            ['7879', '61620000', '01', '', '30783132'],
            [$row['vb'], $row['b'], $row['b1'], $row['e'], $row['t']]
        );
    }

    public function testRunOfTheGeneratedFileMakesTheTypes(): void
    {
        $this->createTable();
        $this->generate([]);
        $code = (string) file_get_contents($this->getOutputPath(self::DIR) . '/1.0.0/' . self::TABLE . '.php');
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration();

        $this->assertMatchesRegularExpression(
            "/'b',\s*\[\s*'type' => Column::TYPE_BINARY,[^\]]*'size' => 16,/",
            $code
        );
        $this->assertMatchesRegularExpression(
            "/'vb',\s*\[\s*'type' => Column::TYPE_VARBINARY,[^\]]*'size' => 16,/",
            $code
        );
        $this->assertMatchesRegularExpression("/'y',\s*\[\s*'type' => Column::TYPE_YEAR,(?![^\]]*'size')/", $code);
        $this->assertSame(
            ['id' => 'int', 'b' => 'binary(16)', 'vb' => 'varbinary(16)', 'y' => 'year'],
            $this->columnTypes()
        );
    }

    /**
     * A UUID in a BINARY(16) column: each byte comes back, also a new line and a double quote
     */
    public function testRunWithTheDataKeepsTheBinaryValues(): void
    {
        $this->createTable();
        $db = $this->getPhalconDb();
        $db->execute(
            'INSERT INTO ' . self::TABLE . " (id, b) VALUES (1, UNHEX('00FF0A22000102030405060708090A0B')),"
            . " (2, UNHEX('5C2C0D0A7F80FEFF1112131415161718'))"
        );
        $this->generate(['exportData' => 'always']);
        $db->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration();

        $this->assertSame(
            ['00FF0A22000102030405060708090A0B', '5C2C0D0A7F80FEFF1112131415161718'],
            array_column($db->fetchAll('SELECT HEX(b) AS h FROM ' . self::TABLE . ' ORDER BY id'), 'h')
        );
    }

    public function testSecondRunOfTheGeneratedFileChangesNothing(): void
    {
        $this->createTable();
        $this->generate([]);
        $dir = $this->getOutputPath(self::DIR);
        mkdir($dir . '/1.0.1');
        copy($dir . '/1.0.0/' . self::TABLE . '.php', $dir . '/1.0.1/' . self::TABLE . '.php');
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration('1.0.0');
        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
    }

    /**
     * MySQL 8.0.19 and later make YEAR(4) as YEAR: the size is not stored, and the next run finds
     * no change
     */
    public function testYearWithASizeChangesNothing(): void
    {
        $this->writeFile('1.0.0', "new Column('y', ['type' => Column::TYPE_YEAR, 'size' => 4, 'notNull' => false])");
        $this->writeFile('1.0.1', "new Column('y', ['type' => Column::TYPE_YEAR, 'size' => 4, 'notNull' => false])");

        $this->runMigration('1.0.0');
        $output = $this->runMigration();

        $this->assertSame('year', $this->columnTypes()['y']);
        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
    }

    /**
     * @return array<string, string> The type of each column, as MySQL shows it
     */
    private function columnTypes(): array
    {
        return array_column(
            $this->getPhalconDb()->fetchAll(
                'SELECT COLUMN_NAME AS n, COLUMN_TYPE AS t FROM information_schema.COLUMNS'
                . " WHERE TABLE_SCHEMA = '" . $_ENV['MYSQL_TEST_DB_DATABASE'] . "'"
                . " AND TABLE_NAME = '" . self::TABLE . "' ORDER BY ORDINAL_POSITION"
            ),
            't',
            'n'
        );
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, b BINARY(16) NULL, '
            . 'vb VARBINARY(16) NULL, y YEAR NULL)'
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    private function generate(array $options): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir(self::DIR),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ] + $options);
        } finally {
            ob_end_clean();
        }
    }

    private function runMigration(?string $version = null): string
    {
        $options = [
            'config'         => static::getMigrationsConfig(),
            'migrationsDir'  => $this->getOutputPath(self::DIR),
            'migrationsInDb' => true,
            'verbose'        => true,
        ];
        if ($version !== null) {
            $options['version'] = $version;
        }

        ob_start();
        try {
            Migrations::run($options);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * The file of a version: the table with the column id and one more column. The version 1.0.0
     * starts an empty folder.
     */
    private function writeFile(string $version, string $column): void
    {
        $dir = $version === '1.0.0' ? $this->getOutputDir(self::DIR) : $this->getOutputPath(self::DIR);
        mkdir($dir . '/' . $version);
        file_put_contents(
            $dir . '/' . $version . '/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n"
            . "            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),\n"
            . '            ' . $column . ",\n"
            . "        ], 'indexes' => [new Index('PRIMARY', ['id'], 'PRIMARY')]]);\n    }\n};\n"
        );
    }
}
