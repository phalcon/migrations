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
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;

/**
 * With NO_BACKSLASH_ESCAPES, a text in the SQL can have \' in it, and PDO finds its end at a wrong place: a later ? or
 * :name is then a placeholder
 *
 * @see https://github.com/phalcon/migrations/issues/798
 */
final class Issue798Test extends AbstractMysqlTestCase
{
    use VersionFilesTrait;

    private const TEXT = "a\\'s :n ?? b ?";

    public function testAddAndChangeKeepTheText(): void
    {
        $adapter = Migration::getAdapter();
        $schema  = (string) Migration::getSchema();
        $adapter->execute('CREATE TABLE issue_798 (id INT, old VARCHAR(40))');
        $adapter->execute("SET SESSION sql_mode = 'NO_BACKSLASH_ESCAPES'");

        $adapter->addColumn('issue_798', $schema, $this->column('new'));
        $adapter->modifyColumn(
            'issue_798',
            $schema,
            $this->column('old'),
            $adapter->listColumns($schema, 'issue_798')['old']
        );

        $adapter->execute('INSERT INTO issue_798 (id) VALUES (1)');
        $this->assertSame(
            ['old' => self::TEXT, 'new' => self::TEXT],
            $adapter->fetchOne('SELECT old, new FROM issue_798')
        );
        $columns = $adapter->listColumns($schema, 'issue_798');
        $this->assertSame(self::TEXT, $columns['old']->getComment());
        $this->assertSame(self::TEXT, $columns['new']->getComment());
    }

    private function column(string $name): Column
    {
        return new Column($name, [
            'type'    => Column::TYPE_VARCHAR,
            'size'    => 40,
            'notNull' => false,
            'default' => self::TEXT,
            'comment' => self::TEXT,
        ]);
    }
}
