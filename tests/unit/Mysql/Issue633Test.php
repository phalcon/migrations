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
 * MariaDB shows a tab and a backspace in a TEXT or BLOB default as \t and \b. The read gave a
 * backslash and the letter. The MySQL read of a BINARY or VARBINARY default from SHOW CREATE
 * TABLE (#626) uses the same decode: MySQL shows a tab and a backspace with no escape.
 *
 * @see https://github.com/phalcon/migrations/issues/633
 */
final class Issue633Test extends AbstractMysqlTestCase
{
    /**
     * The type of the column, the default as MariaDB shows it and the text of the read
     *
     * @return array<string, array{string, string, string}>
     */
    public static function mariadbProvider(): array
    {
        return [
            'a tab'                => ['text', "'a\\tz'", "a\tz"],
            'a backspace'          => ['blob', "'a\\bz'", "a\x08z"],
            'two escapes'          => ['mediumtext', "'a\\tb\\bc'", "a\tb\x08c"],
            'a backslash before t' => ['text', "'a\\\\tz'", "a\\tz"],
            'a backslash before b' => ['longblob', "'a\\\\bz'", "a\\bz"],
        ];
    }

    /**
     * The default in the SQL of the table and the hex of the read
     *
     * @return array<string, array{string, string}>
     */
    public static function mysqlProvider(): array
    {
        return [
            'a tab'                => ["'a\\tz'", '0x61097A'],
            'a backspace'          => ["'a\\bz'", '0x61087A'],
            'a backslash before t' => ["'a\\\\tz'", '0x615C747A'],
        ];
    }

    #[DataProvider('mariadbProvider')]
    public function testReadOfAMariadbDefault(string $type, string $default, string $expected): void
    {
        $column = $this->column($type, $default);

        $this->assertSame($expected, $column->getDefault());
        $this->assertFalse($column->isDefaultExpression());
    }

    #[DataProvider('mysqlProvider')]
    public function testReadOfAMysqlBinaryDefault(string $default, string $expected): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_633 (id INT NOT NULL PRIMARY KEY, vb VARBINARY(10) DEFAULT ' . $default . ')'
        );

        $column = $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], 'issue_633')['vb'];

        $this->assertSame($expected, $column->getDefault());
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

            public function isMariadb(): bool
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
