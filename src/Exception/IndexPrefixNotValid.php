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

class IndexPrefixNotValid extends InvalidArgumentException
{
    /**
     * A prefix length for a name that is not a column of the index, or a length that is not an
     * integer above 0 (#624)
     */
    public function __construct(string $index, string $column)
    {
        parent::__construct(
            "The index '{$index}' has a prefix length for '{$column}' that is not valid. A prefix "
            . 'length is an integer above 0, for a column of the index.'
        );
    }
}
