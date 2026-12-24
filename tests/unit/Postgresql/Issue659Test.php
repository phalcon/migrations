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
 * The SQL of a column has the rules of its type, also when the type in the file has another letter
 * case than the constant
 *
 * @see https://github.com/phalcon/migrations/issues/659
 */
final class Issue659Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_659';

    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());
    }

    /**
     * The options of the column in the file, and its type in the table
     *
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function columnProvider(): array
    {
        return [
            'BLOB'      => [['type' => 'BLOB'], 'bytea'],
            'DOUBLE'    => [['type' => 'DOUBLE'], 'double precision'],
            'FLOAT(10)' => [['type' => 'FLOAT', 'size' => 10], 'double precision'],
        ];
    }

    /**
     * @param array<string, mixed> $definition
     */
    #[DataProvider('columnProvider')]
    public function testMorphMakesTheColumn(array $definition, string $type): void
    {
        $this->morph($definition);

        $this->assertSame($type, $this->getPhalconDb()->fetchOne(
            "SELECT data_type FROM information_schema.columns WHERE table_name = :table AND column_name = 'c'",
            ['table' => self::TABLE]
        )['data_type']);
        $this->assertSame([], $this->morph($definition));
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
