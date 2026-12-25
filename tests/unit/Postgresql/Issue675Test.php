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

namespace Phalcon\Migrations\Tests\Unit\Postgresql;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_filter;
use function array_values;
use function str_starts_with;

/**
 * The size of a column as another text than '20' (#657): the numbers of a DECIMAL, and a number
 * with zeros or spaces. A second morph sends no change.
 *
 * @see https://github.com/phalcon/migrations/issues/675
 */
final class Issue675Test extends AbstractPostgresqlTestCase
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
            'DECIMAL'                    => [['type' => Column::TYPE_DECIMAL, 'size' => '10,2'], 'numeric(10,2)'],
            'DECIMAL and a zero'         => [['type' => Column::TYPE_DECIMAL, 'size' => '10,0'], 'numeric(10,0)'],
            'DECIMAL and spaces'         => [['type' => Column::TYPE_DECIMAL, 'size' => ' 10 , 2 '], 'numeric(10,2)'],
            'DECIMAL, a negative scale'  => [['type' => Column::TYPE_DECIMAL, 'size' => '10,-2'], 'numeric(10,-2)'],
            'TIMESTAMP and a space'      => [
                ['type' => Column::TYPE_TIMESTAMP, 'size' => ' 3'],
                'timestamp(3) without time zone',
            ],
            'VARCHAR and a space'        => [['type' => Column::TYPE_VARCHAR, 'size' => '20 '], 'character varying(20)'],
            'VARCHAR and a zero'         => [['type' => Column::TYPE_VARCHAR, 'size' => '020'], 'character varying(20)'],
        ];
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
            'SELECT format_type(atttypid, atttypmod) AS type FROM pg_attribute'
            . " WHERE attrelid = CAST(:table AS regclass) AND attname = 'c'",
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
