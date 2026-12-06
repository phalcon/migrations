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

class UnknownAction extends InvalidArgumentException
{
    public function __construct()
    {
        parent::__construct('Unknown action. Use help, h or ? to see all available commands');
    }
}
