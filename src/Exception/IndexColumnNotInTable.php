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

class IndexColumnNotInTable extends RuntimeException
{
    /**
     * An index of the migration file, or of a direct addIndex() on SQLite (#605), has a column
     * that the table does not have. SQLite makes such an index on a text, with no error (#578).
     */
    public function __construct(string $table, string $index, string $column)
    {
        parent::__construct(
            "The index '{$index}' of the table '{$table}' has the column '{$column}', "
            . 'which the table does not have.'
        );
    }
}
