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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * SQLite does not change a plain column to a generated column: the column keeps its data, and the
 * morph does not stop.
 *
 * @see https://github.com/phalcon/migrations/issues/655
 */
final class Issue655Test extends AbstractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Migration::setup(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => $this->getOutputDir('issue-655') . '/db.sqlite'],
        ]));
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
    public function testAColumnKeepsItsData(string $name): void
    {
        $adapter = Migration::getAdapter();
        $adapter->execute('CREATE TABLE issue_655 (id INTEGER NOT NULL PRIMARY KEY, a INTEGER, x INTEGER)');
        $adapter->execute('INSERT INTO issue_655 (id, a, x) VALUES (1, 5, 9)');

        (new MigrationFake())->morphTable('issue_655', ['columns' => [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column('a', ['type' => Column::TYPE_INTEGER, 'notNull' => false]),
            new Column($name, [
                'type'      => Column::TYPE_INTEGER,
                'notNull'   => false,
                'generated' => 'a * 2',
                'stored'    => true,
            ]),
        ]]);

        $this->assertEquals(['id' => 1, 'a' => 5, $name => 9], $adapter->fetchOne('SELECT * FROM issue_655'));
    }
}
