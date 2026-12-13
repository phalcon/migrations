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
use Phalcon\Migrations\Tests\Issue318Trait;

/**
 * PostgreSQL with --skip-transaction: a failed version puts back the keys that it dropped. In the
 * version transaction, the rollback gives them back.
 *
 * @see https://github.com/phalcon/migrations/issues/318
 */
final class Issue318Test extends AbstractPostgresqlTestCase
{
    use Issue318Trait;
}
