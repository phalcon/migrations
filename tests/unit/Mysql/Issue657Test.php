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
use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * The size of a column as a text, for example '20', is the same as the number: a second morph sends
 * no change.
 *
 * @see https://github.com/phalcon/migrations/issues/657
 */
final class Issue657Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_657';

    /**
     * The options of the column in the file, and its type in the table
     *
     * @return array<string, array{array<string, string>, string}>
     */
    public static function columnProvider(): array
    {
        return [
            'BIT'       => [['type' => Column::TYPE_BIT, 'size' => '3'], 'bit(3)'],
            'CHAR'      => [['type' => Column::TYPE_CHAR, 'size' => '5'], 'char(5)'],
            'DATETIME'  => [['type' => Column::TYPE_DATETIME, 'size' => '3'], 'datetime(3)'],
            'DECIMAL'   => [['type' => Column::TYPE_DECIMAL, 'size' => '10', 'scale' => '2'], 'decimal(10,2)'],
            'TIME'      => [['type' => Column::TYPE_TIME, 'size' => '3'], 'time(3)'],
            'TIMESTAMP' => [['type' => Column::TYPE_TIMESTAMP, 'size' => '3'], 'timestamp(3)'],
            'VARBINARY' => [['type' => Column::TYPE_VARBINARY, 'size' => '4'], 'varbinary(4)'],
            'VARCHAR'   => [['type' => Column::TYPE_VARCHAR, 'size' => '20'], 'varchar(20)'],
        ];
    }

    public function testAnotherSizeChangesTheColumn(): void
    {
        $this->morph(['type' => Column::TYPE_VARCHAR, 'size' => '10']);

        $this->assertSame(['c'], $this->morph(['type' => Column::TYPE_VARCHAR, 'size' => '20']));
        $this->assertSame('varchar(20)', $this->liveType());
    }

    /**
     * @param array<string, string> $options
     */
    #[DataProvider('columnProvider')]
    public function testASecondMorphSendsNoChange(array $options, string $type): void
    {
        $this->morph($options);

        $this->assertSame($type, $this->liveType());
        $this->assertSame([], $this->morph($options));
    }

    private function liveType(): string
    {
        return $this->getPhalconDb()->fetchOne(
            'SELECT column_type AS type FROM information_schema.columns'
            . " WHERE table_schema = DATABASE() AND table_name = :table AND column_name = 'c'",
            ['table' => self::TABLE]
        )['type'];
    }

    /**
     * The morph of the test table, with the columns id and c
     *
     * @param array<string, string> $options The options of the column c
     *
     * @return list<string> The columns that the morph changes
     */
    private function morph(array $options): array
    {
        $config  = static::getMigrationsConfig();
        $adapter = new class (Connection::fromConfig($config)) extends Mysql {
            /**
             * @var list<string>
             */
            public array $changed = [];

            public function modifyColumn(string $table, string $schema, Column $new, Column $current): void
            {
                $this->changed[] = $new->getName();
                parent::modifyColumn($table, $schema, $new, $current);
            }
        };
        Migration::setup($config);
        (new ReflectionProperty(Migration::class, 'database'))->setValue(null, new Database($adapter, $config));

        try {
            (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('c', $options + ['notNull' => false]),
            ]]);
        } finally {
            Migration::setup($config);
        }

        return $adapter->changed;
    }
}
