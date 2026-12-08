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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Issue344Trait;

/**
 * SQLite keeps the foreign keys of a new table in its CREATE TABLE, and does not check the
 * referenced table there: the order of the tables does not change the version
 *
 * @see https://github.com/phalcon/migrations/issues/344
 */
final class Issue344Test extends AbstractSqliteTestCase
{
    use Issue344Trait;
}
