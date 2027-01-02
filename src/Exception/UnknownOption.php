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

class UnknownOption extends InvalidArgumentException
{
    /**
     * A key of the application block near a known key (#415), or an option of the command line (#804)
     */
    public function __construct(string $key, ?string $suggestion = null)
    {
        parent::__construct(
            "Unknown option '{$key}'. "
            . ($suggestion === null ? 'Use --help to see the options.' : "Did you mean '{$suggestion}'?")
        );
    }
}
