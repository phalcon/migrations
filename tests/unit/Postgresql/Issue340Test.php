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

namespace Phalcon\Migrations\Tests\Unit\Postgresql;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;

use function array_keys;
use function sprintf;

/**
 * A rename keeps the data when the type of the column stays the same. The
 * morph renames the column and changes its other attributes.
 *
 * @see https://github.com/phalcon/migrations/issues/340
 */
final class Issue340Test extends AbstractPostgresqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());
    }

    public function testNewColumnBeforeAColumnWithTheSameDefinitionIsAnAdd(): void
    {
        $this->morph('issue_340_before', [$this->int('id'), $this->int('b', ['notNull' => false])]);
        $this->insert('issue_340_before', '(id, b) VALUES (1, 7)');

        $this->morph('issue_340_before', [
            $this->int('id'),
            $this->int('a_new', ['notNull' => false]),
            $this->int('b', ['notNull' => false]),
        ]);

        $row = $this->row('issue_340_before');
        $this->assertEqualsCanonicalizing(['id', 'a_new', 'b'], array_keys($this->columns('issue_340_before')));
        $this->assertSame(7, (int) $row['b']);
        $this->assertNull($row['a_new']);
    }

    public function testRenameThatAllowsNullKeepsTheData(): void
    {
        $this->morph('issue_340_null', [$this->int('id'), $this->int('qty')]);
        $this->insert('issue_340_null', '(id, qty) VALUES (1, 7)');

        $this->morph('issue_340_null', [$this->int('id'), $this->int('quantity', ['notNull' => false])]);

        $columns = $this->columns('issue_340_null');
        $this->assertSame(['id', 'quantity'], array_keys($columns));
        $this->assertFalse($columns['quantity']->isNotNull());
        $this->assertSame(7, (int) $this->row('issue_340_null')['quantity']);
    }

    public function testRenameWithANewDefaultKeepsTheData(): void
    {
        $after = [$this->int('id'), $this->int('quantity', ['default' => '1'])];
        $this->morph('issue_340_default', [$this->int('id'), $this->int('qty', ['default' => '0'])]);
        $this->insert('issue_340_default', '(id, qty) VALUES (1, 7)');

        $this->morph('issue_340_default', $after);

        $columns = $this->columns('issue_340_default');
        $this->assertSame(['id', 'quantity'], array_keys($columns));
        $this->assertSame('1', (string) $columns['quantity']->getDefault());
        $this->assertSame(7, (int) $this->row('issue_340_default')['quantity']);

        // A second morph with the same file
        $this->morph('issue_340_default', $after);

        $this->assertSame(['id', 'quantity'], array_keys($this->columns('issue_340_default')));
        $this->assertSame(7, (int) $this->row('issue_340_default')['quantity']);
    }

    /**
     * @return Column[]
     */
    private function columns(string $table): array
    {
        return $this->getPhalconDb()->listColumns($this->getDefaultSchema(), $table);
    }

    private function insert(string $table, string $values): void
    {
        $this->getPhalconDb()->execute(
            sprintf('INSERT INTO "%s"."%s" %s', $this->getDefaultSchema(), $table, $values)
        );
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
        return $this->getPhalconDb()->fetchOne(
            sprintf('SELECT * FROM "%s"."%s"', $this->getDefaultSchema(), $table)
        );
    }
}
