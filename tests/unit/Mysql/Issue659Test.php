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
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_filter;
use function array_values;
use function str_starts_with;

/**
 * The SQL of a column has the rules of its type, also when the type in the file has another letter
 * case than the constant
 *
 * @see https://github.com/phalcon/migrations/issues/659
 */
final class Issue659Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_659';

    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());
    }

    /**
     * The options of the column in the file, and its type and its default in the table
     *
     * @return array<string, array{array<string, mixed>, string, string|null}>
     */
    public static function columnProvider(): array
    {
        return [
            'BIT'       => [['type' => 'BIT', 'size' => 3, 'default' => "b'101'"], 'bit(3)', "b'101'"],
            'DATETIME'  => [['type' => 'DATETIME', 'default' => 'CURRENT_TIMESTAMP'], 'datetime', 'CURRENT_TIMESTAMP'],
            'ENUM'      => [['type' => 'ENUM', 'options' => ['a', 'B']], "enum('a','B')", null],
            'SET'       => [['type' => 'Set', 'options' => ['a', 'B']], "set('a','B')", null],
            'VARBINARY' => [['type' => 'VARBINARY', 'size' => 4, 'default' => '0xAB'], 'varbinary(4)', '0xAB'],
        ];
    }

    /**
     * @param array<string, mixed> $definition
     */
    #[DataProvider('columnProvider')]
    public function testMorphMakesTheColumn(array $definition, string $type, ?string $default): void
    {
        $this->morph($definition);

        $this->assertSame(['type' => $type, 'default' => $default], $this->liveColumn());
        $this->assertSame([], $this->morph($definition));
    }

    /**
     * An earlier run made the text 0xAB the default: the next run makes it the byte
     */
    public function testMorphReplacesTheTextDefault(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INT NOT NULL PRIMARY KEY, c VARBINARY(4) DEFAULT '0xAB')"
        );
        $definition = ['type' => 'VARBINARY', 'size' => 4, 'default' => '0xAB'];

        $this->assertCount(1, $this->morph($definition));
        $this->assertSame(['type' => 'varbinary(4)', 'default' => '0xAB'], $this->liveColumn());
        $this->assertSame([], $this->morph($definition));
    }

    /**
     * @return array<string, mixed>
     */
    private function liveColumn(): array
    {
        return $this->getPhalconDb()->fetchOne(
            'SELECT column_type AS type, column_default AS `default` FROM information_schema.columns'
            . " WHERE table_schema = DATABASE() AND table_name = :table AND column_name = 'c'",
            ['table' => self::TABLE]
        );
    }

    /**
     * The ALTER statements of the morph of the test table, with the columns id and c
     *
     * @param array<string, mixed> $definition The options of the column c
     *
     * @return list<string>
     */
    private function morph(array $definition): array
    {
        $logged     = [];
        $connection = Migration::getAdapter()->getConnection();
        $connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                new Column('c', $definition + ['notNull' => false]),
            ]]);
        } finally {
            $connection->setLogger(null);
        }

        return array_values(array_filter($logged, static fn (string $sql): bool => str_starts_with($sql, 'ALTER')));
    }
}
