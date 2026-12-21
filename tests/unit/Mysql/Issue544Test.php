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

/**
 * The read of a MariaDB default. MariaDB gives a literal in quotes, with '' for a quote and \\,
 * \n, \r, \0 for a backslash, a new line, a carriage return and a NUL. It gives a number with no
 * quotes, and an expression as its plain text, with no DEFAULT_GENERATED.
 *
 * @see https://github.com/phalcon/migrations/issues/544
 * @see https://github.com/phalcon/migrations/issues/549
 */
final class Issue544Test extends AbstractMysqlTestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function expressionProvider(): array
    {
        return [
            'function'           => ['varchar', 'uuid()'],
            'sum'                => ['int', '(1 + 1)'],
            'column'             => ['int', '(`a` + 1)'],
            'literals in a call' => ['varchar', "concat('x','y')"],
            'bit'                => ['bit', "b'101'"],
            'two literals'       => ['varchar', "'a' + 'b'"],
            'time function'      => ['datetime', 'current_timestamp() + interval 1 day'],
            'quote in a call'    => ['varchar', "concat('it\\'s','y')"],
            'NOW() on a number'  => ['bigint', 'current_timestamp()'],
            'NOW() on a date'    => ['date', 'current_timestamp()'],
            'NOW() on a text'    => ['varchar', 'current_timestamp()'],
            'end of line'        => ['varchar', "'abc'\n"],
            'number, end'        => ['int', "7\n"],
        ];
    }

    /**
     * @return array<string, array{string, string, mixed}>
     */
    public static function literalProvider(): array
    {
        return [
            'text'                   => ['varchar', "'abc'", 'abc'],
            'quote'                  => ['varchar', "'it''s'", "it's"],
            'empty text'             => ['varchar', "''", ''],
            'text NULL'              => ['varchar', "'NULL'", 'NULL'],
            'backslash'              => ['varchar', "'a\\\\b'", 'a\\b'],
            'new line'               => ['varchar', "'x\\ny'", "x\ny"],
            'carriage return'        => ['varchar', "'x\\ry'", "x\ry"],
            'NUL'                    => ['varchar', "'x\\0y'", "x\0y"],
            'tab'                    => ['varchar', "'x\ty'", "x\ty"],
            'UTF-8'                  => ['varchar', "'é'", 'é'],
            'date'                   => ['date', "'2020-01-01'", '2020-01-01'],
            'enum'                   => ['enum', "'b'", 'b'],
            'name of the time'       => ['varchar', "'CURRENT_TIMESTAMP'", 'CURRENT_TIMESTAMP'],
            'integer'                => ['int', '7', 7],
            'negative integer'       => ['int', '-3', -3],
            'decimal'                => ['decimal', '1.50', '1.50'],
            // A float default is the text of the database (#529)
            'double'                 => ['double', '1000', '1000'],
            'exponent'               => ['double', '1e20', '1e20'],
            'negative exponent'      => ['double', '-1.5e-7', '-1.5e-7'],
            'time function'          => ['datetime', 'current_timestamp(3)', 'current_timestamp(3)'],
            'time function, TS'      => ['timestamp', 'current_timestamp()', 'current_timestamp()'],
            'backslash, n'           => ['varchar', "'a\\\\nb'", 'a\\nb'],
            'backslash, quote'       => ['varchar', "'\\\\'''", "\\'"],
            'TEXT quote'             => ['text', "'it\\'s'", "it's"],
            'BLOB quote'             => ['blob', "'q\\'r'", "q'r"],
            'TEXT Ctrl-Z'            => ['text', "'a\\Zb'", "a\x1Ab"],
        ];
    }

    #[DataProvider('expressionProvider')]
    public function testReadOfAMariadbExpressionDefault(string $type, string $default): void
    {
        $column = $this->column(true, $type, $default);

        $this->assertSame($default, $column->getDefault());
        $this->assertTrue($column->isDefaultExpression());
    }

    #[DataProvider('literalProvider')]
    public function testReadOfAMariadbLiteralDefault(string $type, string $default, mixed $expected): void
    {
        $column = $this->column(true, $type, $default);

        $this->assertSame($expected, $column->getDefault());
        $this->assertFalse($column->isDefaultExpression());
    }

    /**
     * MySQL gives a literal with no quotes: a text in quotes is the text of the value
     */
    public function testReadOfMysqlKeepsATextInQuotes(): void
    {
        $quoted = $this->column(false, 'varchar', "'x'");
        $plain  = $this->column(false, 'varchar', 'abc');

        $this->assertSame("'x'", $quoted->getDefault());
        $this->assertFalse($quoted->isDefaultExpression());
        $this->assertSame('abc', $plain->getDefault());
        $this->assertFalse($plain->isDefaultExpression());
    }

    /**
     * The column of a row of the read, on MariaDB or on MySQL
     */
    private function column(bool $mariadb, string $type, string $default): Column
    {
        $connection = Connection::fromConfig(static::getMigrationsConfig());
        $adapter    = new class ($connection, $mariadb) extends Mysql {
            public function __construct(Connection $connection, private readonly bool $server)
            {
                parent::__construct($connection);
            }

            /**
             * @param array<string, mixed> $row
             */
            public function column(array $row): Column
            {
                return $this->buildColumn($row, true, null);
            }

            protected function isMariadb(): bool
            {
                return $this->server;
            }
        };

        return $adapter->column([
            'name'          => 'c',
            'type'          => $type,
            'extended'      => $type === 'enum' ? "enum('a','b')" : $type,
            'default_value' => $default,
        ]);
    }
}
