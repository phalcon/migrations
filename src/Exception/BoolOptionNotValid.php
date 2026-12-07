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

class BoolOptionNotValid extends InvalidArgumentException
{
    /**
     * An option of the PHP API that accepts only true or false. The value is
     * in PHP form (var_export), so a text has quotes
     */
    public function __construct(string $option, string $value)
    {
        parent::__construct('The option ' . $option . ' accepts only true or false, not ' . $value);
    }
}
