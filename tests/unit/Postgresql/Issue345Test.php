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
use Phalcon\Migrations\Tests\Issue345Trait;

/**
 * @see https://github.com/phalcon/migrations/issues/345
 */
final class Issue345Test extends AbstractPostgresqlTestCase
{
    use Issue345Trait;

    public function testErrorOfTheRollbackDoesNotReplaceTheErrorOfTheCallback(): void
    {
        $this->assertRollbackErrorDoesNotReplaceTheErrorOfTheCallback();
    }

    public function testSnapshotHidesARowThatAnotherConnectionCommits(): void
    {
        $this->assertSnapshotHidesARowOfAnotherConnection($this->snapshotAdapter());
    }
}
