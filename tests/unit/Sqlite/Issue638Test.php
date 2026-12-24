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

/**
 * The type of a column in a file can have another letter case than the constant: the morph
 * compares it with no letter case
 *
 * @see https://github.com/phalcon/migrations/issues/638
 */
final class Issue638Test extends AbstractSqliteTestCase
{
    private const TABLE = 'issue_638';

    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());
    }

    /**
     * The pair of a renamed column needs the same type. With no pair, the morph stops, because
     * the column has data (#340).
     */
    public function testRenamedColumnKeepsItsValue(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, a TEXT)'
        );
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . " (id, a) VALUES (1, 'x')");

        (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            new Column('b', ['type' => 'VARCHAR', 'size' => 20, 'notNull' => false]),
        ]]);

        $this->assertSame(
            ['id' => 1, 'b' => 'x'],
            $this->getPhalconDb()->fetchOne('SELECT * FROM ' . self::TABLE)
        );
    }
}
