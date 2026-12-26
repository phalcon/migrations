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
use Phalcon\Migrations\Tests\VersionFilesTrait;

/**
 * PostgreSQL has two tables for two names with another letter case: the missed version takes back no table
 *
 * @see https://github.com/phalcon/migrations/issues/745
 */
final class Issue745Test extends AbstractPostgresqlTestCase
{
    use VersionFilesTrait;

    public function testMissedVersionWithTheNameInAnotherCaseRuns(): void
    {
        $this->writeTable('1.0.0', 'Issue_745_T', ['id']);
        $this->writeTable('1.1.0', 'Issue_745_T', ['id', 'x']);
        [, $error] = $this->runVersions();
        $this->assertNull($error);
        $this->writeTable('1.0.5', 'issue_745_t', ['id']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['id', 'x'], $this->columnNames('Issue_745_T'));
        $this->assertSame(['id'], $this->columnNames('issue_745_t'));
    }
}
