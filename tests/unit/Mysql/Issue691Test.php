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
use Phalcon\Migrations\Exception\MorphReplacesColumnData;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

use function ob_end_clean;
use function ob_start;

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
     * The column x has data, and the file makes it a STORED column: this stop comes first, as before
     */
    public function testTheStopForTheDataComesFirst(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL, g INT AS (id + 1) STORED, x INT)');
        $db->execute('INSERT INTO ' . self::TABLE . ' (id, x) VALUES (1, 5)');

        $this->expectException(MorphReplacesColumnData::class);

        $generated = ['type' => Column::TYPE_INTEGER, 'notNull' => false, 'generated' => '(`id` + 1)'];
        (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column('g', $generated),
            new Column('x', ['stored' => true] + $generated),
        ]]);
    }

    /**
     * @param Column[] $columns
     */
    #[DataProvider('changeProvider')]
    public function testTheStopOfAMorphChangesNothingInTheTable(string $table, array $columns): void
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

    public function testTheStopOfARunChangesNoColumn(): void
    {
        $db      = $this->getPhalconDb();
        $options = [
            'config'         => static::getMigrationsConfig(),
            'migrationsDir'  => $this->getOutputDir(__FUNCTION__),
            'migrationsInDb' => true,
            'tableName'      => self::TABLE,
        ];
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL, a VARCHAR(20), g INT AS (id + 1) VIRTUAL)');

        ob_start();
        try {
            Migrations::generate(['version' => '6.9.1'] + $options);
            $db->execute('DROP TABLE ' . self::TABLE);
            $db->execute('CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL, a VARCHAR(10), g INT AS (id + 1) STORED)');
            $before = $this->createSql();
            Migrations::run($options);
            $this->fail('The run must stop');
        } catch (GeneratedColumnChangeNotSupported) {
            $this->assertSame($before, $this->createSql());
        } finally {
            ob_end_clean();
        }
    }

    private function createSql(): string
    {
        return $this->getPhalconDb()->fetchOne('SHOW CREATE TABLE ' . self::TABLE)['Create Table'];
    }
}
