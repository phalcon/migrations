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

class TablePrefixNoMatch extends RuntimeException
{
    public function __construct()
    {
        parent::__construct("Specified table prefix doesn't match with any table name");
    }
}
