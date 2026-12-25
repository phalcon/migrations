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
use Phalcon\Migrations\Exception\FailedToModifyColumn;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_filter;
use function array_values;
use function str_starts_with;

/**
 * The default of a column as a PHP boolean: true is 1 and false is 0. The SQL had the empty text for
 * false, which MySQL refuses for a number, and a second morph changed the column again.
 *
 * @see https://github.com/phalcon/migrations/issues/683
 */
final class Issue683Test extends AbstractMysqlTestCase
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
            'BIT, false' => [['type' => Column::TYPE_BIT, 'size' => 1, 'default' => false], "b'0'"],
            'BIT, true' => [['type' => Column::TYPE_BIT, 'size' => 1, 'default' => true], "b'1'"],
            'BOOLEAN, false' => [['type' => Column::TYPE_BOOLEAN, 'default' => false], '0'],
            'BOOLEAN, the text false' => [['type' => Column::TYPE_BOOLEAN, 'default' => 'false'], '0'],
            'BOOLEAN, the text true' => [['type' => Column::TYPE_BOOLEAN, 'default' => 'true'], '1'],
            'BOOLEAN, the text true as an expression' => [
                ['type' => Column::TYPE_BOOLEAN, 'default' => 'true', 'defaultExpression' => true],
                '1',
            ],
            'BOOLEAN, true' => [['type' => Column::TYPE_BOOLEAN, 'default' => true], '1'],
            'INTEGER, false' => [['type' => Column::TYPE_INTEGER, 'default' => false], '0'],
            'INTEGER, false as an expression' => [
                ['type' => Column::TYPE_INTEGER, 'default' => false, 'defaultExpression' => true],
                '0',
            ],
            'INTEGER, true' => [['type' => Column::TYPE_INTEGER, 'default' => true], '1'],
            // MySQL takes only an expression as the default of a TEXT column
            'TEXT, true as an expression' => [
                ['type' => Column::TYPE_TEXT, 'default' => true, 'defaultExpression' => true],
                '1',
            ],
            'VARCHAR, false' => [['type' => Column::TYPE_VARCHAR, 'size' => 5, 'default' => false], '0'],
            'VARCHAR, true' => [['type' => Column::TYPE_VARCHAR, 'size' => 5, 'default' => true], '1'],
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
     * MySQL refuses the default 0 of a SET column that does not have this value
     */
    public function testASetWithNoValue0Stops(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INT NOT NULL, c SET('a','b') NULL DEFAULT '')"
        );
        $options = ['type' => Column::TYPE_SET, 'size' => "'a','b'"];

        $this->assertSame([], $this->morph($options + ['default' => '']));

        $this->expectException(FailedToModifyColumn::class);
        $this->expectExceptionMessage('1067');

        $this->morph($options + ['default' => false]);
    }

    /**
     * An earlier version made the table with the empty text as the default
     */
    public function testATextColumnOfAnEarlierVersionChangesOneTime(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INT NOT NULL, c VARCHAR(5) NULL DEFAULT '')"
        );
        $options = ['type' => Column::TYPE_VARCHAR, 'size' => 5, 'default' => false];

        $this->assertCount(1, $this->morph($options));
        $this->assertSame('0', $this->liveDefault());
        $this->assertSame([], $this->morph($options));
    }

    private function liveDefault(): string
    {
        return $this->getPhalconDb()->fetchOne(
            'SELECT COLUMN_DEFAULT AS value FROM information_schema.COLUMNS'
            . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = 'c'",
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
