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

use Phalcon\Migrations\Exception\MissedVersionSharesTables;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;

/**
 * MySQL with lower_case_table_names 0 (the CI) has two tables for two names with another letter case: the missed
 * version takes back no table. With another value, the names are one table, and the run stops.
 *
 * @see https://github.com/phalcon/migrations/issues/745
 */
final class Issue745Test extends AbstractMysqlTestCase
{
    use VersionFilesTrait;

    public function testMissedVersionWithTheNameInAnotherCase(): void
    {
        $this->writeTable('1.0.0', 'Issue_745_T', ['id']);
        $this->writeTable('1.1.0', 'Issue_745_T', ['id', 'x']);
        [, $error] = $this->runVersions();
        $this->assertNull($error);
        $this->writeTable('1.0.5', 'issue_745_t', ['id']);

        [, $error] = $this->runVersions();

        $this->assertSame(['id', 'x'], $this->columnNames('Issue_745_T'));
        $server = $this->getPhalconDb()->fetchOne('SELECT @@lower_case_table_names AS value');
        if ((int) $server['value'] !== 0) {
            $this->assertInstanceOf(MissedVersionSharesTables::class, $error);

            return;
        }

        $this->assertNull($error);
        $this->assertSame(['id'], $this->columnNames('issue_745_t'));
    }
}
