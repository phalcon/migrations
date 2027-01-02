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
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Exception\IndexOptionNotSupported;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;

/**
 * MySQL has no COLLATE for a column part of an index: the package stops, and does not make an index with another rule
 *
 * @see https://github.com/phalcon/migrations/issues/794
 */
final class Issue794Test extends AbstractMysqlTestCase
{
    use VersionFilesTrait;

    public function testAddIndexStops(): void
    {
        $adapter = Migration::getAdapter();
        $adapter->execute('CREATE TABLE issue_794 (id INT NOT NULL PRIMARY KEY, note VARCHAR(20))');

        $this->expectException(IndexOptionNotSupported::class);
        $adapter->addIndex('issue_794', '', $this->index());
    }

    public function testCreateTableStops(): void
    {
        $this->expectException(IndexOptionNotSupported::class);

        Migration::getAdapter()->createTable('issue_794', '', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                new Column('note', ['type' => Column::TYPE_VARCHAR, 'size' => 20]),
            ],
            'indexes' => [$this->index()],
        ]);
    }

    private function index(): Index
    {
        return new Index('issue_794_ix', ['note'], collations: ['note' => 'utf8mb4_bin']);
    }
}
