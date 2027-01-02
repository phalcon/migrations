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

class DatabaseNameNotSet extends InvalidArgumentException
{
    public function __construct()
    {
        parent::__construct(
            "The configuration has no database name. Set 'dbname' in the 'database' block to the path of the SQLite"
            . ' database file, or to :memory:.'
        );
    }
}
