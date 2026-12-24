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
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_keys;

/**
 * MySQL writes the result of the expression over the values of a plain column that becomes a STORED
 * generated column. The morph stops before it changes the table when the column has data.
 *
 * @see https://github.com/phalcon/migrations/issues/655
 */
final class Issue655Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_655';

    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());
    }

    /**
     * The name of the generated column in the file. The column of the table is x.
     *
     * @return array<string, array{string}>
     */
    public static function nameProvider(): array
    {
        return [
            'the same name' => ['x'],
            'a rename'      => ['g'],
        ];
    }

    #[DataProvider('nameProvider')]
    public function testAColumnWithDataStops(string $name): void
    {
        $this->createTable('x INT', '(id, a, x) VALUES (1, 5, NULL), (2, 5, 9)');

        try {
            $this->morph([$this->stored($name), $this->int('added')]);
            $this->fail('The morph did not stop');
        } catch (MorphReplacesColumnData $exception) {
            $this->assertSame(
                "The morph of the table 'issue_655' changes the column 'x', which has data, to the STORED generated "
                . "column '" . $name . "'. MySQL and MariaDB write the result of the expression over the data. To "
                . 'replace the column, drop it in one version and add the generated column in the next version.',
                $exception->getMessage()
            );
        }

        $this->assertSame(['id', 'a', 'x'], array_keys($this->columns()));
        $this->assertEquals(['id' => 2, 'a' => 5, 'x' => 9], $this->row(2));
    }

    #[DataProvider('nameProvider')]
    public function testAColumnWithNoRowChanges(string $name): void
    {
        $this->createTable('x INT');

        $this->morph([$this->stored($name)]);

        $this->assertTrue($this->columns()[$name]->isStored());
    }

    #[DataProvider('nameProvider')]
    public function testAColumnWithOnlyNullChanges(string $name): void
    {
        $this->createTable('x INT', '(id, a) VALUES (1, 5)');

        $this->morph([$this->stored($name)]);

        $this->assertTrue($this->columns()[$name]->isStored());
        $this->assertEquals(['id' => 1, 'a' => 5, $name => 10], $this->row(1));
    }

    public function testAnotherExpressionDoesNotStop(): void
    {
        $this->createTable('x INT AS (a * 3) STORED', '(id, a) VALUES (1, 5)');

        $this->morph([$this->stored('x')]);

        $this->assertEquals(['id' => 1, 'a' => 5, 'x' => 10], $this->row(1));
    }

    /**
     * MySQL cannot do this change: the stop of #525
     */
    public function testAVirtualColumnKeepsItsStop(): void
    {
        $this->createTable('x INT', '(id, a, x) VALUES (1, 5, 9)');

        $this->expectException(GeneratedColumnChangeNotSupported::class);

        $this->morph([$this->int('x', ['generated' => '(`a` * 2)'])]);
    }

    /**
     * The way of the message
     */
    public function testDropAndThenAddReplacesTheColumn(): void
    {
        $this->createTable('x INT', '(id, a, x) VALUES (1, 5, 9)');

        $this->morph([]);
        $this->morph([$this->stored('x')]);

        $this->assertEquals(['id' => 1, 'a' => 5, 'x' => 10], $this->row(1));
    }

    /**
     * The option stored has no effect on a plain column
     */
    public function testStoredWithNoExpressionDoesNotStop(): void
    {
        $this->createTable('x INT', '(id, a, x) VALUES (1, 5, 9)');

        $this->morph([$this->int('x', ['stored' => true])]);

        $this->assertEquals(['id' => 1, 'a' => 5, 'x' => 9], $this->row(1));
    }

    /**
     * @return Column[]
     */
    private function columns(): array
    {
        return $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);
    }

    /**
     * The table with the columns id and a, one more column, and the rows
     */
    private function createTable(string $column, ?string $rows = null): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, a INT, ' . $column . ')'
        );
        if ($rows !== null) {
            $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . ' ' . $rows);
        }
    }

    /**
     * @param array<string, mixed> $more
     */
    private function int(string $name, array $more = []): Column
    {
        return new Column($name, $more + ['type' => Column::TYPE_INTEGER, 'notNull' => false]);
    }

    /**
     * The columns id and a, then the given columns
     *
     * @param Column[] $columns
     */
    private function morph(array $columns): void
    {
        (new MigrationFake())->morphTable(self::TABLE, [
            'columns' => [$this->int('id', ['notNull' => true]), $this->int('a'), ...$columns],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        return $this->getPhalconDb()->fetchOne('SELECT * FROM ' . self::TABLE . ' WHERE id = ' . $id);
    }

    private function stored(string $name): Column
    {
        return $this->int($name, ['generated' => '(`a` * 2)', 'stored' => true]);
    }
}
