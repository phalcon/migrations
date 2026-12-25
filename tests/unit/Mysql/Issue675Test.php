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
 * The size of a column as another text than '20' (#657): the numbers of a DECIMAL, a number with
 * zeros or spaces, and the values of an ENUM or a SET. A second morph sends no change.
 *
 * @see https://github.com/phalcon/migrations/issues/675
 */
final class Issue675Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_675';

    /**
     * The options of the column in the file, and its type in the table
     *
     * @return array<string, array{array<string, string>, string}>
     */
    public static function columnProvider(): array
    {
        return [
            'DECIMAL'             => [['type' => Column::TYPE_DECIMAL, 'size' => '10,2'], 'decimal(10,2)'],
            'DECIMAL and a zero'  => [['type' => Column::TYPE_DECIMAL, 'size' => '10,0'], 'decimal(10,0)'],
            'DECIMAL and spaces'  => [['type' => Column::TYPE_DECIMAL, 'size' => ' 10 , 2 '], 'decimal(10,2)'],
            'ENUM'                => [['type' => Column::TYPE_ENUM, 'size' => "'x','y'"], "enum('x','y')"],
            'ENUM and a default'  => [
                ['type' => Column::TYPE_ENUM, 'size' => "'x', 'y'", 'default' => 'y'],
                "enum('x','y')",
            ],
            'ENUM with a quote'   => [['type' => Column::TYPE_ENUM, 'size' => "'it''s','b,c'"], "enum('it''s','b,c')"],
            'ENUM, double quotes' => [['type' => Column::TYPE_ENUM, 'size' => '"x","y"'], "enum('x','y')"],
            'SET'                 => [['type' => Column::TYPE_SET, 'size' => "'x','y'"], "set('x','y')"],
            'VARCHAR and a space' => [['type' => Column::TYPE_VARCHAR, 'size' => ' 20'], 'varchar(20)'],
            'VARCHAR and a zero'  => [['type' => Column::TYPE_VARCHAR, 'size' => '020'], 'varchar(20)'],
        ];
    }

    /**
     * The options of the column in the first and in the second file, and its type after the second
     *
     * @return array<string, array{array<string, string>, array<string, string>, string}>
     */
    public static function otherColumnProvider(): array
    {
        return [
            'another scale' => [
                ['type' => Column::TYPE_DECIMAL, 'size' => '10,2'],
                ['type' => Column::TYPE_DECIMAL, 'size' => '10,3'],
                'decimal(10,3)',
            ],
            'another value' => [
                ['type' => Column::TYPE_ENUM, 'size' => "'x','y'"],
                ['type' => Column::TYPE_ENUM, 'size' => "'x','y','z'"],
                "enum('x','y','z')",
            ],
            'other SET'     => [
                ['type' => Column::TYPE_SET, 'size' => "'x','y'"],
                ['type' => Column::TYPE_SET, 'size' => "'y','x'"],
                "set('y','x')",
            ],
        ];
    }

    /**
     * @param array<string, string> $first
     * @param array<string, string> $second
     */
    #[DataProvider('otherColumnProvider')]
    public function testAnotherSizeChangesTheColumn(array $first, array $second, string $type): void
    {
        $this->morph($first);

        $this->assertCount(1, $this->morph($second));
        $this->assertSame($type, $this->liveType());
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
     * @return list<string> The ALTER statements that the morph sends
     */
    private function morph(array $options): array
    {
        Migration::setup(static::getMigrationsConfig());
        $logged = [];
        Migration::getAdapter()->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });

        (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column('c', $options + ['notNull' => false]),
        ]]);

        return array_values(array_filter($logged, fn (string $sql): bool => str_starts_with($sql, 'ALTER')));
    }
}
