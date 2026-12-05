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

class CleanNeedsForce extends InvalidArgumentException
{
    public function __construct()
    {
        parent::__construct('The clean action drops tables or deletes data: add --force to run it.');
    }
}
