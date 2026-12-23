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

use Phalcon\Migrations\Db\Adapter\Mysql;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function str_repeat;

/**
 * The read of a long MariaDB text default. The pattern of a MariaDB literal failed on a text of
 * 8191 bytes or more ("JIT stack limit exhausted"), so the read took the text in quotes as an
 * expression. The MySQL read of a BINARY or VARBINARY default from SHOW CREATE TABLE (#626) uses
 * the same pattern.
 *
 * @see https://github.com/phalcon/migrations/issues/588
 */
final class Issue588Test extends AbstractMysqlTestCase
{
    /**
     * The type of the column and a long default that is not one literal
     *
     * @return array<string, array{string, string}>
     */
    public static function expressionProvider(): array
    {
        return [
            'literals in a call' => ['varchar', "concat('" . str_repeat('x', 9000) . "','y')"],
            'two literals'       => ['varchar', "'" . str_repeat('x', 9000) . "' + 'b'"],
            'end of line'        => ['text', "'" . str_repeat('x', 9000) . "'\n"],
        ];
    }

    /**
     * The type of the column, the long default as MariaDB shows it and the text of the read
     *
     * @return array<string, array{string, string, string}>
     */
    public static function literalProvider(): array
    {
        return [
            'the limit'          => ['text', "'" . str_repeat('x', 8191) . "'", str_repeat('x', 8191)],
            'over the limit'     => ['text', "'" . str_repeat('x', 9000) . "'", str_repeat('x', 9000)],
            'far over the limit' => ['text', "'" . str_repeat('x', 100000) . "'", str_repeat('x', 100000)],
            'quotes'             => ['varchar', "'" . str_repeat("it''s", 3000) . "'", str_repeat("it's", 3000)],
            'two bytes a letter' => ['text', "'" . str_repeat('é', 5000) . "'", str_repeat('é', 5000)],
            'escapes'            => [
                'text',
                "'" . str_repeat("a\\\\b\\nc\\'d\\Ze''f", 800) . "'",
                str_repeat("a\\b\nc'd\x1Ae'f", 800),
            ],
        ];
    }

    #[DataProvider('expressionProvider')]
    public function testReadOfALongMariadbExpressionDefault(string $type, string $default): void
    {
        $column = $this->column($type, $default);

        $this->assertSame($default, $column->getDefault());
        $this->assertTrue($column->isDefaultExpression());
    }

    #[DataProvider('literalProvider')]
    public function testReadOfALongMariadbLiteralDefault(string $type, string $default, string $expected): void
    {
        $column = $this->column($type, $default);

        $this->assertSame($expected, $column->getDefault());
        $this->assertFalse($column->isDefaultExpression());
    }

    /**
     * MySQL: SHOW CREATE TABLE shows a text default of a VARBINARY column in quotes. The read
     * gives each byte in hex.
     */
    public function testReadOfALongMysqlBinaryDefault(): void
    {
        $this->getPhalconDb()->execute(
            "CREATE TABLE issue_588 (id INT NOT NULL PRIMARY KEY, vb VARBINARY(10000) DEFAULT '"
            . str_repeat('x', 9000) . "')"
        );

        $column = $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], 'issue_588')['vb'];

        $this->assertSame('0x' . str_repeat('78', 9000), $column->getDefault());
        $this->assertFalse($column->isDefaultExpression());
    }

    /**
     * The column of a row of the read on MariaDB
     */
    private function column(string $type, string $default): Column
    {
        $connection = Connection::fromConfig(static::getMigrationsConfig());
        $adapter    = new class ($connection) extends Mysql {
            /**
             * @param array<string, mixed> $row
             */
            public function column(array $row): Column
            {
                return $this->buildColumn($row, true, null);
            }

            protected function isMariadb(): bool
            {
                return true;
            }
        };

        return $adapter->column([
            'name'          => 'c',
            'type'          => $type,
            'extended'      => $type,
            'default_value' => $default,
        ]);
    }
}
