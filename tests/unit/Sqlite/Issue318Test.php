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
use Phalcon\Migrations\Tests\Issue318IndexTrait;
use Phalcon\Migrations\Tests\VersionFilesTrait;

/**
 * SQLite with --skip-transaction: a failed version puts back the indexes that it dropped. SQLite
 * does not change the foreign keys of a table that exists.
 *
 * @see https://github.com/phalcon/migrations/issues/318
 */
final class Issue318Test extends AbstractSqliteTestCase
{
    use Issue318IndexTrait;
    use VersionFilesTrait;
}
