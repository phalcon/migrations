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

class IndexWhereNotSupported extends RuntimeException
{
    /**
     * A partial index, on MySQL (#747)
     */
    public function __construct(string $index)
    {
        parent::__construct(
            "The index '{$index}' has a WHERE condition. MySQL has no partial indexes: remove the condition from "
            . 'the migration file.'
        );
    }
}
