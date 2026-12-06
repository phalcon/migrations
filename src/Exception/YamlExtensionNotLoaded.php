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

class YamlExtensionNotLoaded extends RuntimeException
{
    public function __construct(string $file)
    {
        parent::__construct("The config file '{$file}' is YAML. To read it, PHP needs the yaml extension.");
    }
}
