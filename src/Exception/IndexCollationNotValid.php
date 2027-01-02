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

class IndexCollationNotValid extends InvalidArgumentException
{
    /**
     * A collation for a name that is not a column of the index, a collation that is not a text, or a collation in a
     * primary key (#794)
     */
    public function __construct(string $index, string $column)
    {
        parent::__construct(
            "The index '{$index}' has a collation for '{$column}' that is not valid. A collation is a text that is "
            . 'not empty, for a column of the index. A primary key cannot have a collation.'
        );
    }
}
