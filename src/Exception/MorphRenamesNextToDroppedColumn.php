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

namespace Phalcon\Migrations\Exception;

class MorphRenamesNextToDroppedColumn extends RuntimeException
{
    /**
     * The morph renames a column and drops a column with data next to it: the rename can be of the
     * dropped column (#340)
     */
    public function __construct(
        string $table,
        string $from,
        string $to,
        string $dropped
    ) {
        parent::__construct(
            "The morph of the table '{$table}' renames the column '{$from}' to '{$to}' and drops the column "
            . "'{$dropped}' next to it, which has data. The morph cannot tell which of the two columns is the "
            . 'rename. Drop the column in one version, and do the rename in the next version.'
        );
    }
}
