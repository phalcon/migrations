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

namespace Phalcon\Migrations\Db;

use function array_keys;
use function array_map;
use function array_unshift;
use function count;
use function in_array;

/**
 * The plan of the columns of a morph of a table that exists: the pair in the table of each column
 * of the file, the adds, the drops (the columns of the table with no pair) and the renames. No
 * database.
 *
 * @internal
 */
final readonly class ColumnPlan
{
    /**
     * @param array<int|string, FieldDefinition>      $fields  The columns of the file for the morph, by
     *                                                         name (#667)
     * @param array<int|string, FieldDefinition|null> $pairs   By the name of the column of the file
     * @param list<string>                            $added   The columns of the file with no pair
     * @param list<string>                            $dropped The columns of the table with no pair, in
     *                                                         the order of the drops (#525)
     * @param array<int|string, string>               $renames The new name of each column by its old
     *                                                         name (#438); an old name of digits is
     *                                                         an int key
     */
    private function __construct(
        public array $fields,
        public array $pairs,
        public array $added,
        public array $dropped,
        public array $renames
    ) {
    }

    /**
     * The pair in the table of each column of the file, or null for an add. A column of the table
     * that two columns of the file find has no pair: the morph cannot tell which of them is the
     * rename (#340).
     *
     * @param FieldDefinition[] $fields      The columns of the file, by name
     * @param FieldDefinition[] $localFields The columns of the table, by name
     */
    public static function between(array $fields, array $localFields): self
    {
        $pairs = [];
        foreach ($fields as $name => $field) {
            $pairs[$name] = $field->getPairedDefinition($localFields, $fields);
        }

        $pairs = array_map(
            static fn (?FieldDefinition $pair): ?FieldDefinition => count(array_keys($pairs, $pair, true)) > 1
                ? null
                : $pair,
            $pairs
        );

        $added   = [];
        $renames = [];
        foreach ($fields as $name => $field) {
            $pair = $pairs[$name];
            if ($pair === null) {
                $added[] = $field->getName();

                continue;
            }

            $fields[$name] = $field->withTimeZoneOf($pair);
            if ($pair->getName() !== $field->getName()) {
                $renames[$pair->getName()] = $field->getName();
            }
        }

        // A generated column uses other columns, also an earlier generated column: MySQL drops it
        // before them, so the generated columns come first, in the reverse order (#525)
        $dropped   = [];
        $generated = [];
        foreach ($localFields as $localField) {
            if (in_array($localField, $pairs, true)) {
                continue;
            }

            if ($localField->getColumn()->getGenerated() !== null) {
                array_unshift($generated, $localField->getName());
            } else {
                $dropped[] = $localField->getName();
            }
        }

        return new self($fields, $pairs, $added, [...$generated, ...$dropped], $renames);
    }
}
