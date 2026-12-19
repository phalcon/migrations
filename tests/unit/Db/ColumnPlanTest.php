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
