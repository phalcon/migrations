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
use Phalcon\Migrations\Tests\Issue348Trait;

/**
 * @see https://github.com/phalcon/migrations/issues/348
 */
final class Issue348Test extends AbstractPostgresqlTestCase
{
    use Issue348Trait;

    /**
     * Two runs with another log table each do not stop each other
     */
    public function testOtherLogTableIsAnotherLock(): void
    {
        $this->assertTrue($this->lockOfOtherLogTable());
    }
}
