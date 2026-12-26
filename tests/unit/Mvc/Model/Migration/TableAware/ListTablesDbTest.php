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

namespace Phalcon\Migrations\Tests\Unit\Mvc\Model\Migration\TableAware;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Exception\ParametersNotDefined;
use Phalcon\Migrations\Exception\TablePrefixNoMatch;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Mvc\Model\Migration\TableAware\ListTablesDb;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;

final class ListTablesDbTest extends AbstractTestCase
{
    private ListTablesDb $listTables;

    protected function setUp(): void
    {
        parent::setUp();

        Migration::setup(Config::fromArray([
            'database' => [
                'adapter' => 'sqlite',
                'dbname'  => ':memory:',
            ],
        ]));

        $this->listTables = new ListTablesDb();
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/759
     */
    public function testListTablesForPrefixAcceptsThePrefixZero(): void
    {
        $this->createTables(['0', '0abc', '10']);

        $this->assertSame('0,0abc', $this->listTables->listTablesForPrefix('0'));
    }

    public function testListTablesForPrefixFiltersTables(): void
    {
        $this->createTables(['prefix_one', 'other', 'prefix_two']);

        $this->assertSame('prefix_one,prefix_two', $this->listTables->listTablesForPrefix('prefix_'));
        $this->assertSame('prefix_one,prefix_two', $this->listTables->listTablesForPrefix('PREFIX_'));
    }

    public function testListTablesForPrefixReturnsEmptyStringWithoutTables(): void
    {
        $this->assertSame('', $this->listTables->listTablesForPrefix('prefix_'));
    }

    public function testListTablesForPrefixThrowsOnEmptyPrefix(): void
    {
        $this->expectException(ParametersNotDefined::class);
        $this->expectExceptionMessage("Parameters weren't defined in " . ListTablesDb::class . '::listTablesForPrefix');

        $this->listTables->listTablesForPrefix('');
    }

    public function testListTablesForPrefixThrowsWhenNoTableMatches(): void
    {
        $this->createTables(['other']);

        $this->expectException(TablePrefixNoMatch::class);
        $this->expectExceptionMessage("Specified table prefix doesn't match with any table name");

        $this->listTables->listTablesForPrefix('prefix_');
    }

    private function createTables(array $tables): void
    {
        foreach ($tables as $table) {
            Migration::getAdapter()->createTable($table, '', [
                'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER])],
            ]);
        }
    }
}
