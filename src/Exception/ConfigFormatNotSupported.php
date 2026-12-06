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

class ConfigFormatNotSupported extends InvalidArgumentException
{
    public function __construct(string $file)
    {
        parent::__construct(
            "The config file '{$file}' must have one of these extensions: php, ini, json, yaml, yml."
        );
    }
}
