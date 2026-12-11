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
use Phalcon\Migrations\Tests\Issue439Trait;

/**
 * PostgreSQL drops a column with an index: these tests guard the behavior of today
 *
 * @see https://github.com/phalcon/migrations/issues/439
 */
final class Issue439Test extends AbstractPostgresqlTestCase
{
    use Issue439Trait;
}
