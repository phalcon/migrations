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

namespace Phalcon\Migrations\Tests\Unit\Mvc\Model;

use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Mvc\Model\Migration before the first setup() of the process. The state of the model stays to the
 * end of the process: each test has its own process. The asserts are also true after a setup() with
 * another config. Thus the tests pin the case before setup() only while the bootstrap and
 * AbstractTestCase do not call setup().
 */
final class MigrationBeforeSetupTest extends AbstractTestCase
{
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testGetAdapterForIsNullBeforeSetup(): void
    {
        $this->assertNull(Migration::getAdapterFor(Config::fromArray([])));
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testGetDatabaseForIsNullBeforeSetup(): void
    {
        $this->assertNull(Migration::getDatabaseFor(Config::fromArray([])));
    }
}
