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

use Phalcon\Migrations\Contracts\Exceptions\MigrationsThrowable;

/**
 * The parent of the logic errors: the code uses the API in the wrong way. The fix is a change of
 * the code.
 */
class LogicException extends \LogicException implements MigrationsThrowable
{
}
