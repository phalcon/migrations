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

namespace Phalcon\Migrations\Generator;

use function implode;
use function sprintf;

class Snippet
{
    /**
     * With $keepEmpty, an empty list gives an empty array for the key, not
     * an empty string.
     */
    public function definitionToString(string $key, array $items, bool $keepEmpty = false): string
    {
        if (empty($items)) {
            return $keepEmpty ? sprintf("    '%s' => [],\n", $key) : '';
        }

        $template = "    '%s' => [
        %s,
    ],\n";

        return sprintf($template, $key, implode(",\n        ", $items));
    }

    public function getColumnTemplate(): string
    {
        return "new Column(
            %s,
            [
                %s
            ]
        )";
    }

    public function getIndexTemplate(): string
    {
        return "new Index(%s, [%s], %s)";
    }

    /**
     * An index with named arguments: the condition of a partial index (PostgreSQL and SQLite, #747), the
     * INCLUDE columns and NULLS NOT DISTINCT (PostgreSQL, #786)
     */
    public function getIndexWithArgumentsTemplate(): string
    {
        return "new Index(%s, [%s], %s, %s)";
    }

    /**
     * An index with the prefix lengths of its column parts (MySQL, #624)
     */
    public function getIndexWithLengthsTemplate(): string
    {
        return "new Index(%s, [%s], %s, [%s])";
    }

    public function getMorphTemplate(): string
    {
        return "\$this->morphTable(%s, [\n%s]);";
    }

    public function getOptionTemplate(): string
    {
        return "%s";
    }

    public function getReferenceTemplate(): string
    {
        return "new Reference(
            %s,
            [
                %s
            ]
        )";
    }
}
