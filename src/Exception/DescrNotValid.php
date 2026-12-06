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

class DescrNotValid extends InvalidArgumentException
{
    /**
     * The description of a timestamped version: groups of lower case letters
     * and digits, with _ between them
     */
    public function __construct(string $descr)
    {
        parent::__construct(
            "The description '{$descr}' is not valid: use lower case letters and digits, in groups with _"
            . ' between them (for example add_users)'
        );
    }
}
