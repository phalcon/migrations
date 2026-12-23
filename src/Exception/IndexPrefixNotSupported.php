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

class IndexPrefixNotSupported extends RuntimeException
{
    /**
     * An index with a prefix length, on a database other than MySQL (#624)
     */
    public function __construct(string $index)
    {
        parent::__construct(
            "The index '{$index}' has a prefix length. Only MySQL has prefix lengths: remove them from the "
            . 'migration file.'
        );
    }
}
