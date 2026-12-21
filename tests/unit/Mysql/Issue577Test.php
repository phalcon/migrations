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
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

use function copy;
use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;
use function str_replace;

/**
 * The SQL writes the default of a BIT column, for example b'101', as a bit literal with no
 * quotes. A text in quotes is not a value of a BIT column.
 *
 * @see https://github.com/phalcon/migrations/issues/577
 */
final class Issue577Test extends AbstractMysqlTestCase
{
    private const DIR   = 'mysql-test/issue-577';
    private const TABLE = 'issue_577';

    /**
     * The type of the column, the default in the SQL, the default as MySQL shows it and the value
     * of a new row
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: int}>
     */
    public static function bitProvider(): array
    {
        return [
            'a bit literal' => ['BIT(3)', "b'101'", "b'101'", 5],
            'zero'          => ['BIT(1)', '0', "b'0'", 0],
            'leading zeros' => ['BIT(8)', "B'00000001'", "b'1'", 1],
        ];
    }

    /**
     * The default in the file and the default in the SQL
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function literalProvider(): array
    {
        return [
            'small letter'   => ["b'101'", " DEFAULT b'101'"],
            'capital letter' => ["B'101'", " DEFAULT B'101'"],
            'zero'           => ["b'0'", " DEFAULT b'0'"],
        ];
    }

    /**
     * The type of the column, the default in the file and the default in the SQL: a text in quotes
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function otherDefaultProvider(): array
    {
        return [
            'a text column'         => [Column::TYPE_VARCHAR, "b'101'", " DEFAULT 'b\\'101\\''"],
            'more after the bits'   => [Column::TYPE_BIT, "b'101' OR 1", " DEFAULT 'b\\'101\\' OR 1'"],
            'not a bit'             => [Column::TYPE_BIT, "b'12'", " DEFAULT 'b\\'12\\''"],
            'a new line at the end' => [Column::TYPE_BIT, "b'101'\n", " DEFAULT 'b\\'101\\'\\n'"],
            'a number'              => [Column::TYPE_BIT, '5', " DEFAULT '5'"],
        ];
    }

    #[DataProvider('otherDefaultProvider')]
    public function testBuildColumnQuotesAnotherDefault(string $type, string $default, string $sql): void
    {
        $this->assertStringEndsWith($sql, $this->columnSql($type, $default));
    }

    #[DataProvider('literalProvider')]
    public function testBuildColumnWritesTheBitLiteral(string $default, string $sql): void
    {
        $this->assertStringEndsWith($sql, $this->columnSql(Column::TYPE_BIT, $default));
    }

    /**
     * The live column has no default, and the file has one: the run changes the column
     */
    #[DataProvider('bitProvider')]
    public function testRunOfAFileWithABitDefaultChangesTheColumn(
        string $type,
        string $default,
        string $shown,
        int $value
    ): void {
        $this->createTable($type, '');
        $this->generate();
        $file  = $this->getOutputPath(self::DIR . '/1.0.0/' . self::TABLE . '.php');
        $count = 0;
        $code  = str_replace(
            "'type' => Column::TYPE_BIT,",
            "'type' => Column::TYPE_BIT,\n'default' => \"" . $shown . '",',
            (string) file_get_contents($file),
            $count
        );
        $this->assertSame(1, $count);
        file_put_contents($file, $code);

        $output = $this->runMigration();

        $this->assertStringContainsString('CHANGE COLUMN `b`', $output);
        $this->assertSame($shown, $this->columnDefault());
        $this->assertSame($value, $this->newRowValue());
    }

    #[DataProvider('bitProvider')]
    public function testRunOfTheGeneratedFileMakesTheTable(
        string $type,
        string $default,
        string $shown,
        int $value
    ): void {
        $this->createTable($type, ' DEFAULT ' . $default);
        $this->generate();
        $dir = $this->getOutputPath(self::DIR);
        mkdir($dir . '/1.0.1');
        copy($dir . '/1.0.0/' . self::TABLE . '.php', $dir . '/1.0.1/' . self::TABLE . '.php');
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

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
     * The SQL of a column with the type and the default
     */
    private function columnSql(string $type, string $default): string
    {
        $method = new ReflectionMethod($this->getPhalconDb(), 'buildColumnDefinitionSql');

        return (string) $method->invoke(
            $this->getPhalconDb(),
            new Column('b', ['type' => $type, 'size' => 20, 'default' => $default])
        );
    }

    private function createTable(string $type, string $default): void
    {
        $this->getPhalconDb()->execute(
            sprintf('CREATE TABLE %s (id INT NOT NULL PRIMARY KEY, b %s%s)', self::TABLE, $type, $default)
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
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The value of the column b in a new row
     */
    private function newRowValue(): int
    {
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');

        return (int) $this->getPhalconDb()->fetchOne('SELECT b + 0 AS v FROM ' . self::TABLE)['v'];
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
}
