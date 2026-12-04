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
 * A rename keeps the data when the type of the column stays the same. The
 * other attributes of the column can change in the same version. On SQLite,
 * the morph renames the column only.
 *
 * @see https://github.com/phalcon/migrations/issues/340
 */
final class Issue340Test extends AbstractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Migration::setup(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => $this->getOutputDir('issue-340') . '/db.sqlite'],
        ]));
    }

    public function testNewColumnBeforeAColumnWithTheSameDefinitionIsAnAdd(): void
    {
        $this->morph('issue_340_before', [$this->int('id'), $this->int('b', ['notNull' => false])]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_before (id, b) VALUES (1, 7)');

        $this->morph('issue_340_before', [
            $this->int('id'),
            $this->int('a_new', ['notNull' => false]),
            $this->int('b', ['notNull' => false]),
        ]);

        $row = $this->row('issue_340_before');
        $this->assertEqualsCanonicalizing(['id', 'a_new', 'b'], $this->columns('issue_340_before'));
        $this->assertSame(7, (int) $row['b']);
        $this->assertNull($row['a_new']);
    }

    /**
     * Two columns of the file find the same column of the table by place:
     * the first gets it, and the second is an add
     */
    public function testOneColumnOfTheTablePairsWithOneColumnOfTheFile(): void
    {
        $null = ['notNull' => false];
        $this->morph('issue_340_one', [$this->int('id'), $this->int('x', $null), $this->int('b', $null)]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_one (id, x, b) VALUES (1, 7, 8)');

        $this->morph('issue_340_one', [
            $this->int('id'),
            $this->int('n1', $null),
            $this->int('n2', $null),
            $this->int('b', $null),
        ]);

        $row = $this->row('issue_340_one');
        $this->assertEqualsCanonicalizing(['id', 'n1', 'n2', 'b'], $this->columns('issue_340_one'));
        $this->assertSame(7, (int) $row['n1']);
        $this->assertNull($row['n2']);
        $this->assertSame(8, (int) $row['b']);
    }

    public function testRenameOfTheFirstColumnWithANewDefaultKeepsTheData(): void
    {
        $this->morph('issue_340_first', [$this->int('code', ['default' => '0']), $this->int('id')]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_first (code, id) VALUES (7, 1)');

        // No column before it: the column after it gives the place
        $this->morph('issue_340_first', [$this->int('number', ['default' => '1']), $this->int('id')]);

        $this->assertSame(['number', 'id'], $this->columns('issue_340_first'));
        $this->assertSame(7, (int) $this->row('issue_340_first')['number']);
    }

    public function testRenameThatAllowsNullKeepsTheData(): void
    {
        $this->morph('issue_340_null', [$this->int('id'), $this->int('qty')]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_null (id, qty) VALUES (1, 7)');

        $this->morph('issue_340_null', [$this->int('id'), $this->int('quantity', ['notNull' => false])]);

        $this->assertSame(['id', 'quantity'], $this->columns('issue_340_null'));
        $this->assertSame(7, (int) $this->row('issue_340_null')['quantity']);
    }

    public function testRenameWithANewDefaultKeepsTheData(): void
    {
        $after = [$this->int('id'), $this->int('quantity', ['default' => '1'])];
        $this->morph('issue_340_default', [$this->int('id'), $this->int('qty', ['default' => '0'])]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_default (id, qty) VALUES (1, 7)');

        $this->morph('issue_340_default', $after);

        $this->assertSame(['id', 'quantity'], $this->columns('issue_340_default'));
        $this->assertSame(7, (int) $this->row('issue_340_default')['quantity']);

        // A second morph with the same file
        $this->morph('issue_340_default', $after);

        $this->assertSame(['id', 'quantity'], $this->columns('issue_340_default'));
        $this->assertSame(7, (int) $this->row('issue_340_default')['quantity']);
    }

    /**
     * @return string[]
     */
    private function columns(string $table): array
    {
        return array_keys(Migration::getAdapter()->listColumns('', $table));
    }

    private function int(string $name, array $more = []): Column
    {
        return new Column($name, $more + ['type' => Column::TYPE_INTEGER, 'notNull' => true]);
    }

    /**
     * @param Column[] $columns
     */
    private function morph(string $table, array $columns): void
    {
        (new MigrationFake())->morphTable($table, ['columns' => $columns]);
    }

    private function row(string $table): array
    {
        return Migration::getAdapter()->fetchOne('SELECT * FROM ' . $table);
    }
}
