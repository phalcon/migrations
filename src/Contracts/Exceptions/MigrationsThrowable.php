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

namespace Phalcon\Migrations\Contracts\Exceptions;

use Throwable;

/**
 * Each error of the package implements this interface. Catch it to get all the errors of the
 * package with one catch.
 */
interface MigrationsThrowable extends Throwable
{
}
