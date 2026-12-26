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

class OptionNeedsValue extends InvalidArgumentException
{
    /**
     * An option of the command line that needs a value and has none
     */
    public function __construct(string $option)
    {
        parent::__construct("The option --$option needs a value, for example --$option=<value>");
    }
}
