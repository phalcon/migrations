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

class IndexWhereNotValid extends InvalidArgumentException
{
    /**
     * A primary key with a condition (#747)
     */
    public function __construct(string $index)
    {
        parent::__construct(
            "The primary key '{$index}' has a WHERE condition. A primary key is for all the rows: remove the "
            . 'condition.'
        );
    }
}
