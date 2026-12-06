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

class InvalidBooleanOption extends InvalidArgumentException
{
    public function __construct(string $option, string $value)
    {
        parent::__construct(
            "The value '{$value}' of --{$option} is not valid. Use --{$option}, or --{$option}=<value>"
            . ' with true, false, yes, no, y, n, on, off, 1 or 0.'
        );
    }
}
