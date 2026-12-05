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

class ConfigMustBeInstance extends InvalidArgumentException
{
    /**
     * The caller gave a config that is not a Config object
     */
    public function __construct()
    {
        parent::__construct(
            'The option config must be an object of Phalcon\\Migrations\\Utils\\Config (Config::fromArray())'
        );
    }
}
