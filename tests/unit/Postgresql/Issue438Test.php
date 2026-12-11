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

namespace Phalcon\Migrations\Tests\Unit\Postgresql;

use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Issue438Trait;

/**
 * PostgreSQL drops the foreign keys of a version before the tables of the version, in the
 * version transaction
 *
 * @see https://github.com/phalcon/migrations/issues/438
 */
final class Issue438Test extends AbstractPostgresqlTestCase
{
    use Issue438Trait;
}
