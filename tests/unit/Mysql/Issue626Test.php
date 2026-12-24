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

use Phalcon\Migrations\Exception\BinaryDefaultCut;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function copy;
use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function str_contains;
use function strpos;
use function strstr;
use function substr;
use function var_export;

/**
 * MySQL: information_schema shows a BINARY or VARBINARY default only up to its first byte 0x00.
 * generate wrote 0x for 0x00FF, and a run of the file on a new database made the text 0x. Now
 * the read gets each byte from SHOW CREATE TABLE, and a run of an old file stops.
 *
 * @see https://github.com/phalcon/migrations/issues/626
 */
final class Issue626Test extends AbstractMysqlTestCase
{
    private const DIR   = 'mysql-test/issue-626';
    private const TABLE = 'issue_626';

    /**
     * The type of the live column, its default, the default of the old file, and the live bytes
     *
     * @return array<string, array{string, string, string, string}>
     */
    public static function cutProvider(): array
    {
        return [
            'binary'       => ['BINARY(3)', '0x6100FF', '0x61', '6100FF'],
            'varbinary'    => ['VARBINARY(4)', '0x00FF', '0x', '00FF'],
            'binary empty' => ['BINARY(3)', "''", '0x', '000000'],
            'lower case'   => ['VARBINARY(4)', '0xAB00CD', '0xab', 'AB00CD'],
            'upper case'   => ['VARBINARY(4)', '0xAB00CD', '0xAB', 'AB00CD'],
        ];
    }

    /**
     * The type of the column and the default of an old file: 0x with no digits
     *
     * @return array<string, array{string, string}>
     */
    public static function emptyHexProvider(): array
    {
        return [
            'varbinary'  => ['VARBINARY(4)', '0x'],
            'binary'     => ['BINARY(3)', '0x'],
            'upper case' => ['VARBINARY(4)', '0X'],
        ];
    }

    /**
     * The type of the column, the default of the file, and the bytes of the new table
     *
     * @return array<string, array{string, string, string}>
     */
    public static function newDatabaseProvider(): array
    {
        return [
            'part of the bytes' => ['VARBINARY(4)', '0x61', '61'],
            'binary empty'      => ['BINARY(3)', '', '000000'],
            'text column'       => ['VARCHAR(4)', '0x', '3078'],
        ];
    }

    /**
     * The type of the live column, its default, the default of the file, the bytes after the
     * run, and a change of the column
     *
     * @return array<string, array{string, string, string, string, bool}>
     */
    public static function noStopProvider(): array
    {
        return [
            'text'           => ['VARBINARY(4)', "'xy'", '0x7879', '7879', false],
            'binary pad'     => ['BINARY(4)', "'ab'", '0x6162', '61620000', false],
            'empty'          => ['VARBINARY(4)', "''", '', '', false],
            'another byte'   => ['VARBINARY(4)', '0x6100FF', '0x6101', '6101', true],
            'no zero byte'   => ['VARBINARY(4)', '0x61FF', '0x61', '61', true],
            'longer in file' => ['VARBINARY(4)', '0x61', '0x6100', '6100', true],
            'expression'     => ['VARBINARY(4)', '(0x6100FF)', '0x61', '61', true],
            'same bytes'     => ['VARBINARY(4)', '(0xAB)', '0xab', 'AB', true],
            // The compare ignores the letter case of the hex digits (#639)
            'lower case'     => ['BINARY(3)', '0xAB', '0xab', 'AB0000', false],
            'other digits'   => ['VARBINARY(4)', '0xAB', '0xac', 'AC', true],
            'text column'    => ['VARCHAR(4)', "'0xab'", '0xAB', '30784142', true],
        ];
    }

    public function testGenerateWritesEachByte(): void
    {
        $this->createTable();

        $this->generate();
        $code = (string) file_get_contents($this->getOutputPath(self::DIR) . '/1.0.0/' . self::TABLE . '.php');

        $this->assertMatchesRegularExpression("/'a',\s*\[[^\]]*'default' => \"0x00FF\"/", $code);
        $this->assertMatchesRegularExpression("/'b',\s*\[[^\]]*'default' => \"0x6100FF\"/", $code);
        $this->assertMatchesRegularExpression("/'e',\s*\[[^\]]*'default' => \"\"/", $code);
        $this->assertMatchesRegularExpression("/'n',\s*\[[^\]]*'default' => \"0x00FF\"/", $code);
    }

    /**
     * With no live column, only the default 0x with no digits stops: a cut such as 0x61 can be a
     * real default, and a text column can have the text 0x
     */
    #[DataProvider('newDatabaseProvider')]
    public function testRunOfAFileOnANewDatabaseDoesNotStop(string $type, string $file, string $bytes): void
    {
        $this->writeFile($type, $file);

        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertSame($bytes, $this->liveBytes());
    }

    /**
     * The live column is not BINARY or VARBINARY: its text default is not live bytes, and the run
     * changes the type
     */
    public function testRunOfAFileWithAnotherTypeDoesNotStop(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INT NOT NULL PRIMARY KEY, x VARCHAR(8) DEFAULT '0x6100FF')"
        );
        $this->writeFile('VARBINARY(4)', '0x61');

        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertStringContainsString('CHANGE COLUMN', $output);
        $this->assertSame('61', $this->liveBytes());
    }

    /**
     * A default that is not the live bytes cut at a byte 0x00 does not stop: the same default
     * makes no change, another default changes the column
     */
    #[DataProvider('noStopProvider')]
    public function testRunOfAFileWithNoCutDefaultDoesNotStop(
        string $type,
        string $live,
        string $file,
        string $after,
        bool $changes
    ): void {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INT NOT NULL PRIMARY KEY, x {$type} DEFAULT {$live})"
        );
        $this->writeFile($type, $file);

        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertSame($changes, str_contains($output, 'CHANGE COLUMN'));
        $this->assertSame($after, $this->liveBytes());
    }

    /**
     * An old file with the default 0x on a new database: the run stops before it makes the table
     */
    #[DataProvider('emptyHexProvider')]
    public function testRunOfAnOldFileOnANewDatabaseStops(string $type, string $file): void
    {
        $this->writeFile($type, $file);

        try {
            $this->runMigration();
            $this->fail('The run did not stop');
        } catch (BinaryDefaultCut $exception) {
            $this->assertSame(
                "The default of the column 'x' of the table '" . self::TABLE . "' in the migration file is {$file}: a"
                . ' migration file of an earlier version cuts such a default at its first byte 0x00, and the SQL'
                . ' sends 0x with no digits as a text. Write the full default.',
                $exception->getMessage()
            );
        }

        $this->assertSame([], $this->columnNames());
    }

    /**
     * An old file has the live default cut at its first byte 0x00: the run stops before a change
     */
    #[DataProvider('cutProvider')]
    public function testRunOfAnOldFileStops(string $type, string $live, string $file, string $bytes): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INT NOT NULL PRIMARY KEY, x {$type} DEFAULT {$live})"
        );
        $this->writeFile($type, $file);

        try {
            $this->runMigration();
            $this->fail('The run did not stop');
        } catch (BinaryDefaultCut $exception) {
            $this->assertSame(
                "The default of the column 'x' of the table '" . self::TABLE . "' in the migration file is {$file}, but"
                . " the database has 0x{$bytes}: a migration file of an earlier version cuts such a default at its"
                . ' first byte 0x00. Run generate again for the table, or write the full default.',
                $exception->getMessage()
            );
        }

        $this->assertSame($bytes, $this->liveBytes());
    }

    /**
     * An old file adds a column with the default 0x: the run stops before it adds the column
     */
    public function testRunOfAnOldFileThatAddsAColumnStops(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY)');
        $this->writeFile('VARBINARY(4)', '0x');

        try {
            $this->runMigration();
            $this->fail('The run did not stop');
        } catch (BinaryDefaultCut $exception) {
            $this->assertStringContainsString(' in the migration file is 0x: ', $exception->getMessage());
        }

        $this->assertSame(['id'], $this->columnNames());
    }

    /**
     * A new column of the file before the column with the cut default does not stop the check
     */
    public function testRunOfAnOldFileWithANewColumnStops(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, x VARBINARY(4) DEFAULT 0x6100FF)'
        );
        $this->writeFile('VARBINARY(4)', '0x61', true);

        $this->expectException(BinaryDefaultCut::class);

        $this->runMigration();
    }

    public function testRunOfTheGeneratedFileMakesEachByte(): void
    {
        $this->createTable();
        $this->generate();
        $dir = $this->getOutputPath(self::DIR);
        mkdir($dir . '/1.0.1');
        copy($dir . '/1.0.0/' . self::TABLE . '.php', $dir . '/1.0.1/' . self::TABLE . '.php');
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration('1.0.0');
        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
        $this->assertSame(['a' => '00FF', 'b' => '6100FF', 'e' => '000000', 'n' => '00FF'], $this->defaults());
    }

    /**
     * The names of the columns of the table: none when the table is not there
     *
     * @return array<int, mixed>
     */
    private function columnNames(): array
    {
        return array_column(
            $this->getPhalconDb()->fetchAll(
                'SELECT COLUMN_NAME AS name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
                . " AND TABLE_NAME = '" . self::TABLE . "' ORDER BY ORDINAL_POSITION"
            ),
            'name'
        );
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, a VARBINARY(4) DEFAULT 0x00FF,'
            . " b BINARY(3) DEFAULT 0x6100FF, e BINARY(3) DEFAULT '', n VARBINARY(4) NOT NULL DEFAULT 0x00FF)"
        );
    }

    /**
     * The bytes of the defaults, in a new row
     *
     * @return array<string, string>
     */
    private function defaults(): array
    {
        $db = $this->getPhalconDb();
        $db->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');
        $row = $db->fetchOne('SELECT HEX(a) AS a, HEX(b) AS b, HEX(e) AS e, HEX(n) AS n FROM ' . self::TABLE);

        return ['a' => $row['a'], 'b' => $row['b'], 'e' => $row['e'], 'n' => $row['n']];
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
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The bytes of the default of the column x, in a new row
     */
    private function liveBytes(): string
    {
        $db = $this->getPhalconDb();
        $db->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');

        return (string) $db->fetchOne('SELECT HEX(x) AS x FROM ' . self::TABLE)['x'];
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
     * The file of the version 1.0.0: the table with the columns id and x, of the type (for example
     * BINARY(3), VARBINARY(4) or VARCHAR(4), as the database writes it), with the default. With
     * $newColumn, the file also has the new column w before x.
     */
    private function writeFile(string $type, string $default, bool $newColumn = false): void
    {
        $dir      = $this->getOutputDir(self::DIR);
        $constant = 'TYPE_' . strstr($type, '(', true);
        $size     = (int) substr($type, (int) strpos($type, '(') + 1, -1);
        $new      = $newColumn ? "            new Column('w', ['type' => Column::TYPE_INTEGER]),\n" : '';
        mkdir($dir . '/1.0.0');
        file_put_contents(
            $dir . '/1.0.0/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n"
            . "            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),\n"
            . $new
            . "            new Column('x', ['type' => Column::{$constant}, 'size' => {$size}, 'notNull' => false,"
            . " 'default' => " . var_export($default, true) . "]),\n"
            . "        ], 'indexes' => [new Index('PRIMARY', ['id'], 'PRIMARY')]]);\n    }\n};\n"
        );
    }
}
