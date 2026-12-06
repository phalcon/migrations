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

class RemovedCliOption extends InvalidArgumentException
{
    /**
     * An old name of a CLI option (#82, #415)
     */
    public function __construct(string $old, string $new)
    {
        parent::__construct("The '--{$old}' option was removed in 6.0. Use '--{$new}'.");
    }
}
