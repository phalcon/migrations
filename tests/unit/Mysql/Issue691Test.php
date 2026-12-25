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
use Phalcon\Migrations\Exception\GeneratedColumnChangeNotSupported;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * MySQL has no ALTER TABLE for a change to or from a VIRTUAL column. The morph stops before its
 * first change of the table: MySQL cannot take back a change.
 *
 * @see https://github.com/phalcon/migrations/issues/691
 */
final class Issue691Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_691';

    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());
    }

    /**
     * The SQL of the table after the column id, and the columns of the file after id
     *
     * @return array<string, array{string, Column[]}>
     */
    public static function changeProvider(): array
    {
        $virtual = new Column('g', ['type' => Column::TYPE_INTEGER, 'notNull' => false, 'generated' => '(`id` + 1)']);

        return [
            'a changed column' => [
                'a VARCHAR(10), g INT AS (id + 1) STORED',
                [new Column('a', ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'notNull' => false]), $virtual],
            ],
            'a new column' => [
                'g INT AS (id + 1) STORED',
                [new Column('n', ['type' => Column::TYPE_INTEGER, 'notNull' => false]), $virtual],
            ],
            'an index on an expression' => [
                'g INT AS (id + 1) STORED, INDEX i ((id * 2))',
                [$virtual],
            ],
        ];
    }

    /**
     * @param Column[] $columns
     */
    #[DataProvider('changeProvider')]
    public function testTheStopChangesNothingInTheTable(string $table, array $columns): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL, ' . $table . ')');
        $before = $this->createSql();

        try {
            (new MigrationFake())->morphTable(self::TABLE, [
                'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]), ...$columns],
                'indexes' => [],
            ]);
            $this->fail('The morph must stop');
        } catch (GeneratedColumnChangeNotSupported $exception) {
            $this->assertStringContainsString("the column 'g' of the table 'issue_691'", $exception->getMessage());
        }

        $this->assertSame($before, $this->createSql());
    }

    private function createSql(): string
    {
        return $this->getPhalconDb()->fetchOne('SHOW CREATE TABLE ' . self::TABLE)['Create Table'];
    }
}
