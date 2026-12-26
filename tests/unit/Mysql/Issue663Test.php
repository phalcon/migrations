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

namespace Phalcon\Migrations\Tests\Unit\Mysql;

use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Issue663Trait;

/**
 * @see https://github.com/phalcon/migrations/issues/663
 */
final class Issue663Test extends AbstractMysqlTestCase
{
    use Issue663Trait;

    /**
     * A MERGE table cannot read an InnoDB table (1168)
     */
    private const TABLE_WITH_ERROR = [
        'CREATE TABLE issue_663_error (id INTEGER NOT NULL) ENGINE=MERGE UNION=(issue_663_a)',
    ];
}
