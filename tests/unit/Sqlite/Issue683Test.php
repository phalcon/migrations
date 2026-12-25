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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_filter;
use function array_values;
use function str_starts_with;

/**
 * The default of a column as a PHP boolean: true is 1 and false is 0. The table had the empty text as
 * the default for false.
 *
 * @see https://github.com/phalcon/migrations/issues/683
 */
final class Issue683Test extends AbstractSqliteTestCase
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
            'BOOLEAN, false' => [['type' => Column::TYPE_BOOLEAN, 'default' => false], "'0'"],
            'BOOLEAN, the text false' => [['type' => Column::TYPE_BOOLEAN, 'default' => 'false'], "'0'"],
            'BOOLEAN, the text true' => [['type' => Column::TYPE_BOOLEAN, 'default' => 'true'], "'1'"],
            'BOOLEAN, the text true as an expression' => [
                ['type' => Column::TYPE_BOOLEAN, 'default' => 'true', 'defaultExpression' => true],
                "'1'",
            ],
            'BOOLEAN, true' => [['type' => Column::TYPE_BOOLEAN, 'default' => true], "'1'"],
            'INTEGER, false' => [['type' => Column::TYPE_INTEGER, 'default' => false], "'0'"],
            'INTEGER, false as an expression' => [
                ['type' => Column::TYPE_INTEGER, 'default' => false, 'defaultExpression' => true],
                '0',
            ],
            'VARCHAR, false' => [['type' => Column::TYPE_VARCHAR, 'default' => false], "'0'"],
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
     * @see https://github.com/phalcon/migrations/issues/687
     */
    public function testTheBooleanTextOfATableReadsAsANumber(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE ' . self::TABLE
            . " (a BOOLEAN DEFAULT 'true', b BOOLEAN DEFAULT false, c TEXT DEFAULT 'true')"
        );

        $columns = $db->listColumns('main', self::TABLE);

        $this->assertSame(1, $columns['a']->getDefault());
        $this->assertSame(0, $columns['b']->getDefault());
        $this->assertFalse($columns['b']->isDefaultExpression());
        $this->assertSame('true', $columns['c']->getDefault());
    }

    /**
     * SQLite cannot change a default: the empty text of an earlier version stays, with no stop
     */
    public function testTheDefaultOfAnEarlierVersionStays(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INTEGER NOT NULL, c INTEGER DEFAULT '')"
        );

        $this->assertSame([], $this->morph(['type' => Column::TYPE_BOOLEAN, 'default' => false]));
        $this->assertSame("''", $this->liveDefault());
    }

    private function liveDefault(): string
    {
        return $this->getPhalconDb()->fetchOne(
            "SELECT dflt_value AS value FROM pragma_table_info(:table) WHERE name = 'c'",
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
