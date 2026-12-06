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

class ReferenceNotValid extends InvalidArgumentException
{
    public function __construct(string $table, string|int $key)
    {
        parent::__construct("The item '{$key}' of the references of the table '{$table}' is not a Reference object.");
    }
}
