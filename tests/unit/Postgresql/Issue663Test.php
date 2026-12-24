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
     * A division by zero (22012)
     */
    private const QUERY_WITH_ERROR = 'SELECT 1 / (id - 7) AS id FROM issue_663_a';
}
