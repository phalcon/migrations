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
     * The subquery gives two rows (1242)
     */
    private const QUERY_WITH_ERROR = 'SELECT (SELECT 1 UNION ALL SELECT 2) AS id';
}
