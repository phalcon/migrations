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

namespace Phalcon\Migrations\Tests\Unit\Db;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\ColumnPlan;
use Phalcon\Migrations\Db\FieldDefinition;
use Phalcon\Migrations\Tests\AbstractTestCase;

use function array_keys;

/**
 * The plan of the columns of a morph of a table that exists: the pairs, the adds, the drops and the
 * renames. No database.
 */
final class ColumnPlanTest extends AbstractTestCase
{
    public function testBetweenGivesNoPairToTwoColumnsThatFindOneColumn(): void
    {
        $table = $this->fields([
            'a'   => Column::TYPE_INTEGER,
            'old' => Column::TYPE_INTEGER,
            'c'   => Column::TYPE_INTEGER,
        ]);
        $file  = $this->fields([
            'a'  => Column::TYPE_INTEGER,
            'n1' => Column::TYPE_INTEGER,
            'n2' => Column::TYPE_INTEGER,
            'c'  => Column::TYPE_INTEGER,
        ]);

        $plan = ColumnPlan::between($file, $table);

        $this->assertNull($plan->pairs['n1']);
        $this->assertNull($plan->pairs['n2']);
        $this->assertSame(['n1', 'n2'], $plan->added);
        $this->assertSame(['old'], $plan->dropped);
        $this->assertSame([], $plan->renames);
    }

    public function testBetweenGivesTheAddsAndTheDrops(): void
    {
        $plan = ColumnPlan::between(
            $this->fields(['id' => Column::TYPE_INTEGER, 'a' => Column::TYPE_INTEGER]),
            $this->fields(['id' => Column::TYPE_INTEGER, 'b' => Column::TYPE_VARCHAR])
        );

        $this->assertNull($plan->pairs['a']);
        $this->assertSame(['a'], $plan->added);
        $this->assertSame(['b'], $plan->dropped);
        $this->assertSame([], $plan->renames);
    }

    /**
     * A generated column uses other columns, also an earlier generated column: MySQL drops it
     * before them (error 3108 for the other order)
     *
     * @see https://github.com/phalcon/migrations/issues/525
     */
    public function testBetweenGivesTheDropsOfTheGeneratedColumnsFirst(): void
    {
        $table = $this->fields(
            [
                'id' => Column::TYPE_INTEGER,
                'a'  => Column::TYPE_INTEGER,
                'g1' => Column::TYPE_INTEGER,
                'b'  => Column::TYPE_INTEGER,
                'g2' => Column::TYPE_INTEGER,
            ],
            ['g1' => '(`a` * 2)', 'g2' => '(`g1` + 1)']
        );

        $plan = ColumnPlan::between($this->fields(['id' => Column::TYPE_INTEGER]), $table);

        $this->assertSame(['g2', 'g1', 'a', 'b'], $plan->dropped);
    }

    public function testBetweenGivesTheRenameOfAColumnAtThePlace(): void
    {
        $table = $this->fields(['id' => Column::TYPE_INTEGER, 'name' => Column::TYPE_VARCHAR]);

        $plan = ColumnPlan::between(
            $this->fields(['id' => Column::TYPE_INTEGER, 'title' => Column::TYPE_VARCHAR]),
            $table
        );

        $this->assertSame($table['name'], $plan->pairs['title']);
        $this->assertSame([], $plan->added);
        $this->assertSame([], $plan->dropped);
        $this->assertSame(['name' => 'title'], $plan->renames);
    }

    /**
     * A file of an earlier version has TYPE_TIMESTAMP for a TIMESTAMPTZ column: the column of the plan
     * has the type of the table, also for a rename. The other columns of the file stay.
     *
     * @see https://github.com/phalcon/migrations/issues/667
     */
    public function testBetweenKeepsTheTimeZoneOfTheTable(): void
    {
        $table = $this->fields([
            'a'   => Column::TYPE_TIMESTAMPTZ,
            'b'   => Column::TYPE_TIMESTAMPTZ,
            'c'   => Column::TYPE_TIMESTAMP,
            'old' => Column::TYPE_TIMESTAMPTZ,
        ]);

        $file  = $this->fields([
            'a'   => Column::TYPE_TIMESTAMP,
            'b'   => Column::TYPE_TIMESTAMPTZ,
            'c'   => Column::TYPE_TIMESTAMPTZ,
            'new' => Column::TYPE_TIMESTAMP,
            'add' => Column::TYPE_TIMESTAMP,
        ]);

        $plan = ColumnPlan::between($file, $table);

        $this->assertSame(['a', 'b', 'c', 'new', 'add'], array_keys($plan->fields));
        $this->assertSame('a', $plan->fields['a']->getName());
        $this->assertSame(Column::TYPE_TIMESTAMPTZ, $plan->fields['a']->getColumn()->getType());
        $this->assertFalse($plan->fields['a']->isChanged($table['a']));
        $this->assertSame(Column::TYPE_TIMESTAMP, $file['a']->getColumn()->getType());
        $this->assertSame($file['b'], $plan->fields['b']);
        $this->assertSame($file['c'], $plan->fields['c']);
        $this->assertSame('new', $plan->fields['new']->getName());
        $this->assertSame(Column::TYPE_TIMESTAMPTZ, $plan->fields['new']->getColumn()->getType());
        $this->assertSame($file['add'], $plan->fields['add']);
        $this->assertSame($table['old'], $plan->pairs['new']);
        $this->assertSame(['add'], $plan->added);
        $this->assertSame([], $plan->dropped);
        $this->assertSame(['old' => 'new'], $plan->renames);
    }

    public function testBetweenPairsTheColumnsOfTheSameName(): void
    {
        $table = $this->fields(['id' => Column::TYPE_INTEGER, 'name' => Column::TYPE_VARCHAR]);

        $plan = ColumnPlan::between(
            $this->fields(['id' => Column::TYPE_INTEGER, 'name' => Column::TYPE_VARCHAR]),
            $table
        );

        $this->assertSame(['id' => $table['id'], 'name' => $table['name']], $plan->pairs);
        $this->assertSame([], $plan->added);
        $this->assertSame([], $plan->dropped);
        $this->assertSame([], $plan->renames);
    }

    /**
     * @param array<string, string> $types     The type of each column, by name, in this order
     * @param array<string, string> $generated The expression of each generated column, by name
     *
     * @return FieldDefinition[] The fields in this order, linked, by name
     */
    private function fields(array $types, array $generated = []): array
    {
        $fields   = [];
        $previous = null;
        foreach ($types as $name => $type) {
            $column = new Column($name, ['type' => $type, 'generated' => $generated[$name] ?? null]);
            $field  = new FieldDefinition($column);
            $field->setPrevious($previous);
            $previous?->setNext($field);
            $previous      = $field;
            $fields[$name] = $field;
        }

        return $fields;
    }
}
