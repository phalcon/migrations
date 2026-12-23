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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Dialect\MysqlDialect;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

use function file_put_contents;
use function mkdir;
use function ob_get_clean;
use function ob_start;
use function str_repeat;
use function substr;
use function substr_count;
use function var_export;

/**
 * MySQL: a number default of a BIT column was a text in quotes, so the default was the ASCII code
 * of the digits (53 for '5'), or the error 1067 on fewer than 8 bits. Now the SQL writes the
 * number with no quotes, and the compare takes the number and the bit literal of the same value
 * as one value.
 *
 * @see https://github.com/phalcon/migrations/issues/603
 */
final class Issue603Test extends AbstractMysqlTestCase
{
    private const DIR   = 'mysql-test/issue-603';
    private const MAX   = '18446744073709551615';
    private const TABLE = 'issue_603';

    /**
     * The type of the column, the default in the file, the default as MySQL shows it and the
     * value of a new row
     *
     * @return array<string, array{string, mixed, string, string}>
     */
    public static function fileProvider(): array
    {
        return [
            'a text'             => ['BIT(8)', '5', "b'101'", '5'],
            'an integer'         => ['BIT(8)', 5, "b'101'", '5'],
            'zeros at the start' => ['BIT(8)', '005', "b'101'", '5'],
            'zero'               => ['BIT(8)', '0', "b'0'", '0'],
            'true'               => ['BIT(8)', true, "b'1'", '1'],
            'false'              => ['BIT(8)', false, "b'0'", '0'],
            'three bits'         => ['BIT(3)', '5', "b'101'", '5'],
            'over PHP_INT_MAX'   => ['BIT(64)', self::MAX, "b'" . str_repeat('1', 64) . "'", self::MAX],
        ];
    }

    /**
     * The definition of the column and the default of its normal form
     *
     * @return array<string, array{array<string, mixed>, mixed}>
     */
    public static function normalProvider(): array
    {
        return [
            'an integer'         => [['type' => Column::TYPE_BIT, 'default' => 5], "b'101'"],
            'a text'             => [['type' => Column::TYPE_BIT, 'default' => '5'], "b'101'"],
            'zeros at the start' => [['type' => Column::TYPE_BIT, 'default' => '005'], "b'101'"],
            'zero text'          => [['type' => Column::TYPE_BIT, 'default' => '0'], "b'0'"],
            'zero'               => [['type' => Column::TYPE_BIT, 'default' => 0], "b'0'"],
            'a float'            => [['type' => Column::TYPE_BIT, 'default' => 5.0], "b'101'"],
            'false'              => [['type' => Column::TYPE_BIT, 'default' => false], "b'0'"],
            'true'               => [['type' => Column::TYPE_BIT, 'default' => true], "b'1'"],
            'over PHP_INT_MAX'   => [
                ['type' => Column::TYPE_BIT, 'default' => self::MAX],
                "b'" . str_repeat('1', 64) . "'",
            ],
            'a power of 2'       => [
                ['type' => Column::TYPE_BIT, 'default' => '9223372036854775808'],
                "b'1" . str_repeat('0', 63) . "'",
            ],
            'negative text'      => [['type' => Column::TYPE_BIT, 'default' => '-1'], '-1'],
            'negative'           => [['type' => Column::TYPE_BIT, 'default' => -1], -1],
            'a decimal'          => [['type' => Column::TYPE_BIT, 'default' => '5.0'], '5.0'],
            'a space'            => [['type' => Column::TYPE_BIT, 'default' => ' 5'], ' 5'],
            'hex'                => [['type' => Column::TYPE_BIT, 'default' => '0x05'], '0x05'],
            'a new line'         => [['type' => Column::TYPE_BIT, 'default' => "5\n"], "5\n"],
            'a text column'      => [['type' => Column::TYPE_VARCHAR, 'default' => '5'], '5'],
        ];
    }

    /**
     * The default in the file and the default in the SQL: the number with no quotes
     *
     * @return array<string, array{mixed, string}>
     */
    public static function numberProvider(): array
    {
        return [
            'a text'             => ['5', ' DEFAULT 5'],
            'an integer'         => [5, ' DEFAULT 5'],
            'zeros at the start' => ['005', ' DEFAULT 005'],
            'zero'               => ['0', ' DEFAULT 0'],
            'a float'            => [5.0, ' DEFAULT 5'],
            'true'               => [true, ' DEFAULT 1'],
            'false'              => [false, ' DEFAULT 0'],
            'over PHP_INT_MAX'   => [self::MAX, ' DEFAULT ' . self::MAX],
        ];
    }

    /**
     * A default that is not a number of 0 or more, and the default in the SQL: a text in quotes,
     * as before
     *
     * @return array<string, array{mixed, string}>
     */
    public static function otherProvider(): array
    {
        return [
            'negative text'         => ['-1', " DEFAULT '-1'"],
            'negative'              => [-1, " DEFAULT '-1'"],
            'a decimal'             => ['5.0', " DEFAULT '5.0'"],
            'a space at the start'  => [' 5', " DEFAULT ' 5'"],
            'hex'                   => ['0x05', " DEFAULT '0x05'"],
            'a new line at the end' => ["5\n", " DEFAULT '5\\n'"],
        ];
    }

    #[DataProvider('otherProvider')]
    public function testBuildColumnQuotesAnotherValue(mixed $default, string $sql): void
    {
        $this->assertStringEndsWith($sql, $this->columnSql($default));
    }

    #[DataProvider('numberProvider')]
    public function testBuildColumnWritesTheNumber(mixed $default, string $sql): void
    {
        $this->assertStringEndsWith($sql, $this->columnSql($default));
    }

    /**
     * The compare finds no change between a number of a file and the bit literal of the server
     *
     * @param array<string, mixed> $definition
     */
    #[DataProvider('normalProvider')]
    public function testNormalizeColumnGivesTheBitLiteral(array $definition, mixed $default): void
    {
        $column = (new MysqlDialect())->normalizeColumn(new Column('b', $definition));

        $this->assertSame($default, $column->getDefault());
    }

    /**
     * A live column of an earlier version has the ASCII code of the digits: the run changes the
     * default to the number one time
     */
    public function testRunOfAFileChangesTheDefaultOfAnEarlierVersion(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INT NOT NULL PRIMARY KEY, b BIT(8) NULL DEFAULT '5')"
        );
        $this->writeFiles('BIT(8)', '5');

        $output = $this->runMigration();

        $this->assertSame(1, substr_count($output, 'CHANGE COLUMN `b`'));
        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertSame("b'101'", $this->columnDefault());
        $this->assertSame('5', $this->newRowValue());
    }

    /**
     * A new database: the run of 1.0.0 makes the table with the number, and the run of 1.0.1, with
     * the same file, finds no change
     */
    #[DataProvider('fileProvider')]
    public function testRunOfAFileWithANumberDefault(string $type, mixed $default, string $shown, string $value): void
    {
        $this->writeFiles($type, $default);

        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
        $this->assertSame($shown, $this->columnDefault());
        $this->assertSame($value, $this->newRowValue());
    }

    /**
     * The default of the column b, as MySQL shows it
     */
    private function columnDefault(): ?string
    {
        return $this->getPhalconDb()->fetchOne(
            "SELECT column_default AS d FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = '" . self::TABLE . "' AND column_name = 'b'"
        )['d'];
    }

    /**
     * The SQL of a BIT(8) column with the default
     */
    private function columnSql(mixed $default): string
    {
        $method = new ReflectionMethod($this->getPhalconDb(), 'buildColumnDefinitionSql');

        return (string) $method->invoke(
            $this->getPhalconDb(),
            new Column('b', ['type' => Column::TYPE_BIT, 'size' => 8, 'default' => $default])
        );
    }

    /**
     * The value of the column b in a new row, in decimal digits
     */
    private function newRowValue(): string
    {
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');

        return (string) $this->getPhalconDb()->fetchOne('SELECT b + 0 AS v FROM ' . self::TABLE)['v'];
    }

    /**
     * The output of the run, with the SQL that it sends
     */
    private function runMigration(): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath(self::DIR),
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * The versions 1.0.0 and 1.0.1: the same file with the columns id and b, of the type (for
     * example BIT(8)), with the default
     */
    private function writeFiles(string $type, mixed $default): void
    {
        $dir  = $this->getOutputDir(self::DIR);
        $size = (int) substr($type, 4, -1);
        $code = "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n"
            . "            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),\n"
            . "            new Column('b', ['type' => Column::TYPE_BIT, 'size' => {$size}, 'default' => "
            . var_export($default, true) . "]),\n"
            . "        ], 'indexes' => [new Index('PRIMARY', ['id'], 'PRIMARY')]]);\n    }\n};\n";
        foreach (['1.0.0', '1.0.1'] as $version) {
            mkdir($dir . '/' . $version);
            file_put_contents($dir . '/' . $version . '/' . self::TABLE . '.php', $code);
        }
    }
}
