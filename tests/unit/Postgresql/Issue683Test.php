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
 * The default of a column as a PHP boolean: true is 1 and false is 0. PostgreSQL shows the default of
 * a BOOLEAN column as true or false, also for another text of the same value.
 *
 * @see https://github.com/phalcon/migrations/issues/683
 */
final class Issue683Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_683';

    /**
     * The options of the column in the file, and its default in the table
     *
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function defaultProvider(): array
    {
        return [
            'BOOLEAN, false' => [['type' => Column::TYPE_BOOLEAN, 'default' => false], 'false'],
            'BOOLEAN, true' => [['type' => Column::TYPE_BOOLEAN, 'default' => true], 'true'],
            'BOOLEAN, true as an expression' => [
                ['type' => Column::TYPE_BOOLEAN, 'default' => true, 'defaultExpression' => true],
                'true',
            ],
            'BOOLEAN, the text true as an expression' => [
                ['type' => Column::TYPE_BOOLEAN, 'default' => 'true', 'defaultExpression' => true],
                'true',
            ],
            'BOOLEAN, the number 0' => [['type' => Column::TYPE_BOOLEAN, 'default' => 0], 'false'],
            'BOOLEAN, the number 1' => [['type' => Column::TYPE_BOOLEAN, 'default' => 1], 'true'],
            'BOOLEAN, the text 1' => [['type' => Column::TYPE_BOOLEAN, 'default' => '1'], 'true'],
            'BOOLEAN, the text Off' => [['type' => Column::TYPE_BOOLEAN, 'default' => ' Off '], 'false'],
            'BOOLEAN, the text TRUE' => [['type' => Column::TYPE_BOOLEAN, 'default' => 'TRUE'], 'true'],
            'INTEGER, false' => [['type' => Column::TYPE_INTEGER, 'default' => false], '0'],
            'INTEGER, false as an expression' => [
                ['type' => Column::TYPE_INTEGER, 'default' => false, 'defaultExpression' => true],
                '0',
            ],
            'INTEGER, true' => [['type' => Column::TYPE_INTEGER, 'default' => true], '1'],
            'VARCHAR, false' => [
                ['type' => Column::TYPE_VARCHAR, 'size' => 5, 'default' => false],
                "'0'::character varying",
            ],
            'VARCHAR, true' => [
                ['type' => Column::TYPE_VARCHAR, 'size' => 5, 'default' => true],
                "'1'::character varying",
            ],
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('defaultProvider')]
    public function testASecondMorphSendsNoChange(array $options, string $default): void
    {
        $this->morph($options);

        $this->assertSame($default, $this->liveDefault());
        $this->assertSame([], $this->morph($options));
    }

    /**
     * An earlier version made the table with the empty text as the default
     */
    public function testATextColumnOfAnEarlierVersionChangesOneTime(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INTEGER NOT NULL, c VARCHAR(5) DEFAULT '')"
        );
        $options = ['type' => Column::TYPE_VARCHAR, 'size' => 5, 'default' => false];

        $this->assertCount(1, $this->morph($options));
        $this->assertSame("'0'::character varying", $this->liveDefault());
        $this->assertSame([], $this->morph($options));
    }

    private function liveDefault(): string
    {
        return $this->getPhalconDb()->fetchOne(
            'SELECT pg_get_expr(d.adbin, d.adrelid) AS value FROM pg_attrdef d'
            . ' WHERE d.adrelid = CAST(:table AS regclass)',
            ['table' => self::TABLE]
        )['value'];
    }

    /**
     * The morph of the test table, with the columns id and c
     *
     * @param array<string, mixed> $options The options of the column c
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
