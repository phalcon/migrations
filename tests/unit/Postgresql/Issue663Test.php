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
use Phalcon\Migrations\Tests\Issue663Trait;

/**
 * @see https://github.com/phalcon/migrations/issues/663
 */
final class Issue663Test extends AbstractPostgresqlTestCase
{
    use Issue663Trait;

    /**
     * The rows include the rows of the foreign table, and its wrapper cannot read (55000)
     */
    private const TABLE_WITH_ERROR = [
        'CREATE TABLE issue_663_error (id INTEGER NOT NULL)',
        'CREATE FOREIGN DATA WRAPPER issue_663_wrapper',
        'CREATE SERVER issue_663_server FOREIGN DATA WRAPPER issue_663_wrapper',
        'CREATE FOREIGN TABLE issue_663_foreign () INHERITS (issue_663_error) SERVER issue_663_server',
    ];

    protected function tearDown(): void
    {
        // The wrapper is not in the schema of the test
        $this->getPhalconDb()->execute('DROP FOREIGN DATA WRAPPER IF EXISTS issue_663_wrapper CASCADE');

        parent::tearDown();
    }
}
