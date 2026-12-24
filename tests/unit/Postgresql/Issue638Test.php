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
 * The type of a column in a file can have another letter case than the constant: the morph
 * compares it with no letter case
 *
 * @see https://github.com/phalcon/migrations/issues/638
 */
final class Issue638Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_638';

    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function definitionProvider(): array
    {
        return [
            'DECIMAL(10,2)'        => [['type' => 'DECIMAL', 'size' => 10, 'scale' => 2]],
            'FLOAT(24)'            => [['type' => 'FLOAT', 'size' => 24]],
            'INTEGER, a default'   => [['type' => 'INTEGER', 'default' => 5]],
            'TIMESTAMP, a default' => [['type' => 'TIMESTAMP', 'default' => 'CURRENT_TIMESTAMP']],
            'VARCHAR(20)'          => [['type' => 'VARCHAR', 'size' => 20]],
        ];
    }

    /**
     * PostgreSQL has no automatic cast from VARCHAR to INTEGER: the change needs USING (#622)
     */
    public function testChangeOfTheTypeHasTheCast(): void
    {
        $this->createTable('c VARCHAR(20)');
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . " (id, c) VALUES (1, '7')");

        $statements = $this->morph('c', ['type' => 'INTEGER']);

        $this->assertCount(1, $statements);
        $this->assertStringContainsString(' USING ', $statements[0]);
        $this->assertSame(7, $this->value('c'));
        $this->assertSame([], $this->morph('c', ['type' => 'INTEGER']));
    }

    public function testMorphChangesTheSizeOneTime(): void
    {
        $this->createTable('c VARCHAR(20)');

        $statements = $this->morph('c', ['type' => 'VARCHAR', 'size' => 30]);

        $this->assertCount(1, $statements);
        $this->assertStringContainsString('CHARACTER VARYING(30)', $statements[0]);
        $this->assertSame([], $this->morph('c', ['type' => 'VARCHAR', 'size' => 30]));
    }

    /**
     * The pair of a renamed column needs the same type. With no pair, the morph stops, because
     * the column has data (#340).
     */
    public function testRenamedColumnKeepsItsValue(): void
    {
        $this->createTable('a VARCHAR(20)');
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . " (id, a) VALUES (1, 'x')");

        $this->morph('b', ['type' => 'VARCHAR', 'size' => 20]);

        $this->assertSame('x', $this->value('b'));
    }

    /**
     * @param array<string, mixed> $definition
     */
    #[DataProvider('definitionProvider')]
    public function testSecondMorphChangesNothing(array $definition): void
    {
        $this->morph('c', $definition);

        $this->assertSame([], $this->morph('c', $definition));
    }

    private function createTable(string $column): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, ' . $column . ')'
        );
    }

    /**
     * The ALTER statements of the morph of the test table with the column id and one more column
     *
     * @param array<string, mixed> $definition
     *
     * @return list<string>
     */
    private function morph(string $name, array $definition): array
    {
        $logged     = [];
        $connection = Migration::getAdapter()->getConnection();
        $connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                new Column($name, $definition + ['notNull' => false]),
            ]]);
        } finally {
            $connection->setLogger(null);
        }

        return array_values(array_filter($logged, static fn (string $sql): bool => str_starts_with($sql, 'ALTER')));
    }

    private function value(string $column): mixed
    {
        return $this->getPhalconDb()->fetchOne('SELECT ' . $column . ' FROM ' . self::TABLE)[$column];
    }
}
