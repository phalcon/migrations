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

class IndexOptionNotSupported extends RuntimeException
{
    /**
     * An index with INCLUDE columns or NULLS NOT DISTINCT, on MySQL or SQLite (#786), or with a collation, on
     * MySQL (#794)
     */
    public function __construct(string $index)
    {
        parent::__construct(
            "The index '{$index}' has INCLUDE columns, NULLS NOT DISTINCT or a collation that this database does not "
            . 'support: remove them from the migration file.'
        );
    }
}
