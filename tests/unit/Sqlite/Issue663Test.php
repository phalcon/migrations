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
use Phalcon\Migrations\Tests\Issue663Trait;

/**
 * @see https://github.com/phalcon/migrations/issues/663
 */
final class Issue663Test extends AbstractSqliteTestCase
{
    use Issue663Trait;

    /**
     * The table with the content does not exist
     */
    private const TABLE_WITH_ERROR = [
        "CREATE VIRTUAL TABLE issue_663_error USING fts5(id, content='issue_663_none')",
    ];
}
