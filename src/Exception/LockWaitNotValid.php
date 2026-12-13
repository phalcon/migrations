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

class LockWaitNotValid extends InvalidArgumentException
{
    /**
     * The option lock-wait of run. The value is in PHP form (var_export), so
     * a text has quotes
     */
    public function __construct(string $value)
    {
        parent::__construct('The option lock-wait accepts only a whole number of seconds, 0 or more, not ' . $value);
    }
}
