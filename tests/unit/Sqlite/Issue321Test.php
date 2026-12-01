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
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Utils\Config;

use function array_keys;

/**
 * SQLite makes TEXT of a TYPE_VARCHAR column, and reads TEXT as TYPE_TEXT with
 * no size. The compare of the morph treats the TYPE_VARCHAR column of the file
 * as TYPE_TEXT with no size (decision D1.2).
 *
 * @see https://github.com/phalcon/migrations/issues/321
 */
final class Issue321Test extends AbstractTestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->getOutputDir('issue-321');
        Migration::setup(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => $this->dir . '/db.sqlite'],
        ]));
    }

    public function testRenameOfNullableVarcharColumnWithDefaultKeepsTheData(): void
    {
        $column = static fn (string $name): Column => new Column($name, [
            'type'    => Column::TYPE_VARCHAR,
            'size'    => 100,
            'notNull' => false,
            'default' => 'none',
        ]);
        (new MigrationFake())->morphTable('issue_321_null', ['columns' => [$this->id(), $column('name')]]);
        Migration::getAdapter()->execute("INSERT INTO issue_321_null (id, name) VALUES (1, 'Ann')");

        (new MigrationFake())->morphTable('issue_321_null', ['columns' => [$this->id(), $column('title')]]);

        $adapter = Migration::getAdapter();
        $this->assertSame(['id', 'title'], array_keys($adapter->listColumns('', 'issue_321_null')));
        $this->assertSame('Ann', $adapter->fetchOne('SELECT title FROM issue_321_null')['title'] ?? null);
    }

    public function testRenameOfVarcharColumnKeepsTheData(): void
    {
        (new MigrationFake())->morphTable('issue_321', ['columns' => [$this->id(), $this->varchar('name')]]);
        Migration::getAdapter()->execute("INSERT INTO issue_321 (id, name) VALUES (1, 'Ann')");

        // The same definition at the same place, with a new name: a rename
        (new MigrationFake())->morphTable('issue_321', ['columns' => [$this->id(), $this->varchar('title')]]);

        $adapter = Migration::getAdapter();
        $this->assertSame(['id', 'title'], array_keys($adapter->listColumns('', 'issue_321')));
        $this->assertSame('Ann', $adapter->fetchOne('SELECT title FROM issue_321')['title'] ?? null);
    }

    private function id(): Column
    {
        return new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]);
    }

    private function varchar(string $name): Column
    {
        return new Column($name, ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => true]);
    }
}
