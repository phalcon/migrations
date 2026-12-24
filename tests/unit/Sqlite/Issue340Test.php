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
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Utils\Config;

use function array_keys;
use function sprintf;

/**
 * A rename keeps the data when the type of the column stays the same. The
 * other attributes of the column can change in the same version. On SQLite,
 * the morph renames the column only. The morph stops before it drops a column
 * with data and adds a column.
 *
 * @see https://github.com/phalcon/migrations/issues/340
 */
final class Issue340Test extends AbstractTestCase
{
    private const RENAME = "The morph of the table '%s' renames the column '%s' to '%s' and drops the column '%s' next"
        . ' to it, which has data. The morph cannot tell which of the two columns is the rename. Drop the column in'
        . ' one version, and do the rename in the next version.';

    private const STOP = "The morph of the table '%s' drops the column '%s', which has data, and adds the column '%s'."
        . ' The morph cannot tell a rename from a new column. To rename a column, keep its type and its place'
        . ' (see "Renamed columns"). To replace a column, drop it in one version and add the new column in the'
        . ' next version.';

    protected function setUp(): void
    {
        parent::setUp();

        Migration::setup(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => $this->getOutputDir('issue-340') . '/db.sqlite'],
        ]));
    }

    public function testAddAndDropOfAColumnWithOnlyNullValuesDoesNotStop(): void
    {
        $this->morph('issue_340_nulls', [$this->int('id'), $this->int('group', ['notNull' => false])]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_nulls (id, "group") VALUES (1, NULL)');

        $this->morph('issue_340_nulls', [$this->int('id'), $this->varchar('label', ['notNull' => false])]);

        $this->assertSame(['id', 'label'], $this->columns('issue_340_nulls'));
    }

    public function testAddAndDropOnATableWithNoRowsDoesNotStop(): void
    {
        $this->morph('issue_340_empty', [$this->int('id'), $this->int('qty')]);

        $this->morph('issue_340_empty', [$this->int('id'), $this->varchar('quantity', ['notNull' => false])]);

        $this->assertSame(['id', 'quantity'], $this->columns('issue_340_empty'));
    }

    public function testAddOfAColumnDoesNotStop(): void
    {
        $this->morph('issue_340_add', [$this->int('id'), $this->int('qty')]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_add (id, qty) VALUES (1, 7)');

        $this->morph('issue_340_add', [
            $this->int('id'),
            $this->int('qty'),
            $this->varchar('note', ['notNull' => false]),
        ]);

        $this->assertSame(['id', 'qty', 'note'], $this->columns('issue_340_add'));
    }

    /**
     * A numeric name is an integer key of an array: the drop gets the name
     */
    public function testDropOfAColumnWithANumericName(): void
    {
        $this->morph('issue_340_numeric', [$this->int('id'), $this->int('2024', ['notNull' => false])]);

        $this->morph('issue_340_numeric', [$this->int('id')]);

        $this->assertSame(['id'], $this->columns('issue_340_numeric'));
    }

    public function testDropOfAColumnWithDataDoesNotStop(): void
    {
        $this->morph('issue_340_drop', [$this->int('id'), $this->int('qty')]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_drop (id, qty) VALUES (1, 7)');

        $this->morph('issue_340_drop', [$this->int('id')]);

        $this->assertSame(['id'], $this->columns('issue_340_drop'));
    }

    /**
     * A generated column has no data of its own
     */
    public function testDropOfAGeneratedColumnAndAnAddDoesNotStop(): void
    {
        $this->tableWithAGeneratedColumn('issue_340_gen', [$this->int('qty')]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_gen (id, qty) VALUES (1, 7)');

        $this->morph(
            'issue_340_gen',
            [$this->int('id'), $this->int('qty'), $this->varchar('note', ['notNull' => false])]
        );

        $this->assertSame(['id', 'qty', 'note'], $this->columns('issue_340_gen'));
        $this->assertSame(7, (int) $this->row('issue_340_gen')['qty']);
    }

    /**
     * The message has only the column with data of its own
     */
    public function testDropOfAGeneratedColumnAndOfAColumnWithDataStops(): void
    {
        $this->tableWithAGeneratedColumn('issue_340_gen_two', [$this->int('qty'), $this->int('old')]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_gen_two (id, qty, old) VALUES (1, 7, 9)');

        $message = $this->morphError(
            'issue_340_gen_two',
            [$this->int('id'), $this->int('qty'), $this->varchar('note', ['notNull' => false])]
        );

        $this->assertSame(sprintf(self::STOP, 'issue_340_gen_two', 'old', 'note'), $message);
        $this->assertSame(['id', 'qty', 'old', 'twice'], $this->columns('issue_340_gen_two'));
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
     * The rename comes from the next column, and the column before it is dropped
     */
    public function testRenameAfterADroppedColumnStops(): void
    {
        $null = ['notNull' => false];
        $this->morph('issue_340_after', [$this->int('x', $null), $this->int('a', $null), $this->int('id')]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_after (x, a, id) VALUES (7, 8, 1)');

        $message = $this->morphError('issue_340_after', [$this->int('a2', $null), $this->int('id')]);

        $this->assertSame(sprintf(self::RENAME, 'issue_340_after', 'a', 'a2', 'x'), $message);
        $this->assertSame(['x', 'a', 'id'], $this->columns('issue_340_after'));
    }

    public function testRenameAndADropOfAColumnNotNextToItDoesNotStop(): void
    {
        $null = ['notNull' => false];
        $this->morph('issue_340_apart', [
            $this->int('id'),
            $this->int('a', $null),
            $this->int('b', $null),
            $this->int('c', $null),
            $this->int('d', $null),
        ]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_apart (id, a, b, c, d) VALUES (1, 7, 8, 9, 10)');

        $this->morph('issue_340_apart', [
            $this->int('id'),
            $this->int('a2', $null),
            $this->int('b', $null),
            $this->int('d', $null),
        ]);

        $this->assertSame(['id', 'a2', 'b', 'd'], $this->columns('issue_340_apart'));
        $this->assertSame(7, (int) $this->row('issue_340_apart')['a2']);
    }

    /**
     * The rename can be of "x" or of "b": the morph cannot tell
     */
    public function testRenameNextToADroppedColumnAtTheEndStops(): void
    {
        $null = ['notNull' => false];
        $this->morph('issue_340_tail', [
            $this->int('id'),
            $this->int('a', $null),
            $this->int('x', $null),
            $this->int('b', $null),
        ]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_tail (id, a, x, b) VALUES (1, 7, 8, 9)');

        $message = $this->morphError('issue_340_tail', [
            $this->int('id'),
            $this->int('a', $null),
            $this->int('b2', $null),
        ]);

        $this->assertSame(sprintf(self::RENAME, 'issue_340_tail', 'x', 'b2', 'b'), $message);
        $this->assertSame(['id', 'a', 'x', 'b'], $this->columns('issue_340_tail'));
    }

    /**
     * The file drops "middle" and renames "last", or renames "middle" and
     * drops "last": the morph cannot tell
     */
    public function testRenameNextToADroppedColumnStops(): void
    {
        $null = ['notNull' => false];
        $before = [
            $this->int('id'),
            $this->int('first', $null),
            $this->int('middle', $null),
            $this->int('last', $null),
            $this->int('email', $null),
        ];
        $this->morph('issue_340_people', $before);
        Migration::getAdapter()->execute(
            'INSERT INTO issue_340_people (id, first, middle, last, email) VALUES (1, 7, 8, 9, 10)'
        );

        $message = $this->morphError('issue_340_people', [
            $this->int('id'),
            $this->int('first', $null),
            $this->int('surname', $null),
            $this->int('email', $null),
        ]);

        $row = $this->row('issue_340_people');
        $this->assertSame(sprintf(self::RENAME, 'issue_340_people', 'middle', 'surname', 'last'), $message);
        $this->assertSame(['id', 'first', 'middle', 'last', 'email'], $this->columns('issue_340_people'));
        $this->assertSame(8, (int) $row['middle']);
        $this->assertSame(9, (int) $row['last']);
    }

    public function testRenameNextToADroppedColumnWithOnlyNullValuesDoesNotStop(): void
    {
        $null = ['notNull' => false];
        $this->morph('issue_340_blank', [
            $this->int('id'),
            $this->int('first', $null),
            $this->int('middle', $null),
            $this->int('last', $null),
            $this->int('email', $null),
        ]);
        Migration::getAdapter()->execute(
            'INSERT INTO issue_340_blank (id, first, middle, last, email) VALUES (1, 7, 8, NULL, 10)'
        );

        $this->morph('issue_340_blank', [
            $this->int('id'),
            $this->int('first', $null),
            $this->int('surname', $null),
            $this->int('email', $null),
        ]);

        $this->assertSame(['id', 'first', 'surname', 'email'], $this->columns('issue_340_blank'));
        $this->assertSame(8, (int) $this->row('issue_340_blank')['surname']);
    }

    /**
     * The stop of a rename counts a generated column: MySQL cannot rename a column that a generated
     * column uses
     */
    public function testRenameNextToADroppedGeneratedColumnStops(): void
    {
        $this->tableWithAGeneratedColumn('issue_340_gen_rename', [$this->int('qty')]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_gen_rename (id, qty) VALUES (1, 7)');

        $message = $this->morphError('issue_340_gen_rename', [$this->int('id'), $this->int('quantity')]);

        $this->assertStringContainsString(
            "renames the column 'qty' to 'quantity' and drops the column 'twice'",
            $message
        );
        $this->assertSame(['id', 'qty', 'twice'], $this->columns('issue_340_gen_rename'));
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

    /**
     * The rename has a pair, so the morph drops no column with data
     */
    public function testRenameWithAChangeAndANewColumnDoesNotStop(): void
    {
        $this->morph('issue_340_new', [$this->int('id'), $this->int('qty', ['default' => '0'])]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_new (id, qty) VALUES (1, 7)');

        $this->morph('issue_340_new', [
            $this->int('id'),
            $this->int('quantity', ['default' => '1']),
            $this->varchar('note', ['notNull' => false]),
        ]);

        $this->assertSame(['id', 'quantity', 'note'], $this->columns('issue_340_new'));
        $this->assertSame(7, (int) $this->row('issue_340_new')['quantity']);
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

    public function testRenameWithAnotherTypeStops(): void
    {
        $this->morph('issue_340_type', [$this->int('id'), $this->int('qty')]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_type (id, qty) VALUES (1, 7)');

        $message = $this->morphError('issue_340_type', [$this->int('id'), $this->varchar('quantity')]);

        $this->assertSame(sprintf(self::STOP, 'issue_340_type', 'qty', 'quantity'), $message);
        $this->assertSame(['id', 'qty'], $this->columns('issue_340_type'));
        $this->assertSame(7, (int) $this->row('issue_340_type')['qty']);
    }

    public function testStopNamesEachColumn(): void
    {
        $null = ['notNull' => false];
        $this->morph('issue_340_each', [$this->int('id'), $this->int('a', $null), $this->int('b', $null)]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_each (id, a, b) VALUES (1, 7, 8)');

        $message = $this->morphError('issue_340_each', [
            $this->int('id'),
            $this->varchar('c', $null),
            $this->varchar('d', $null),
        ]);

        $this->assertSame(
            "The morph of the table 'issue_340_each' drops the columns 'a', 'b', which have data, and adds the"
            . " columns 'c', 'd'. The morph cannot tell a rename from a new column. To rename a column, keep its"
            . ' type and its place (see "Renamed columns"). To replace a column, drop it in one version and add'
            . ' the new column in the next version.',
            $message
        );
        $this->assertSame(['id', 'a', 'b'], $this->columns('issue_340_each'));
    }

    /**
     * Two columns of the file find the same column of the table by place: the
     * morph cannot tell which of them is the rename, so neither pairs
     */
    public function testTwoColumnsAtThePlaceOfOneColumnStop(): void
    {
        $null = ['notNull' => false];
        $this->morph('issue_340_one', [$this->int('id'), $this->int('x', $null), $this->int('b', $null)]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_one (id, x, b) VALUES (1, 7, 8)');

        $message = $this->morphError('issue_340_one', [
            $this->int('id'),
            $this->int('n1', $null),
            $this->int('n2', $null),
            $this->int('b', $null),
        ]);

        $row = $this->row('issue_340_one');
        $this->assertSame(
            "The morph of the table 'issue_340_one' drops the column 'x', which has data, and adds the columns"
            . " 'n1', 'n2'. The morph cannot tell a rename from a new column. To rename a column, keep its type"
            . ' and its place (see "Renamed columns"). To replace a column, drop it in one version and add the new'
            . ' column in the next version.',
            $message
        );
        $this->assertSame(['id', 'x', 'b'], $this->columns('issue_340_one'));
        $this->assertSame(7, (int) $row['x']);
        $this->assertSame(8, (int) $row['b']);
    }

    /**
     * The neighbor of the second renamed column is a renamed column too, so
     * it has no pair
     */
    public function testTwoRenamedColumnsAtTheEndStop(): void
    {
        $this->morph('issue_340_end', [$this->int('id'), $this->int('a'), $this->int('b')]);
        Migration::getAdapter()->execute('INSERT INTO issue_340_end (id, a, b) VALUES (1, 7, 8)');

        $message = $this->morphError('issue_340_end', [$this->int('id'), $this->int('a2'), $this->int('b2')]);

        $row = $this->row('issue_340_end');
        $this->assertSame(sprintf(self::STOP, 'issue_340_end', 'b', 'b2'), $message);
        $this->assertSame(['id', 'a', 'b'], $this->columns('issue_340_end'));
        $this->assertSame(7, (int) $row['a']);
        $this->assertSame(8, (int) $row['b']);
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

    /**
     * @param Column[] $columns
     */
    private function morphError(string $table, array $columns): string
    {
        try {
            $this->morph($table, $columns);
        } catch (RuntimeException $exception) {
            return $exception->getMessage();
        }

        $this->fail('The morph did not stop');
    }

    private function row(string $table): array
    {
        return Migration::getAdapter()->fetchOne('SELECT * FROM ' . $table);
    }

    /**
     * The columns id, the given columns, and the generated column twice
     *
     * @param Column[] $columns
     */
    private function tableWithAGeneratedColumn(string $table, array $columns): void
    {
        $this->morph($table, [
            $this->int('id'),
            ...$columns,
            $this->int('twice', ['notNull' => false, 'generated' => 'qty * 2', 'stored' => true]),
        ]);
    }

    private function varchar(string $name, array $more = []): Column
    {
        return new Column($name, $more + ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true]);
    }
}
