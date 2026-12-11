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
use Phalcon\Migrations\Tests\Issue438ExportTrait;
use Phalcon\Migrations\Tests\VersionFilesTrait;

use function substr_count;

/**
 * SQLite does not change the foreign keys of a table that exists: a version has no foreign key
 * drops before its tables
 *
 * @see https://github.com/phalcon/migrations/issues/438
 */
final class Issue438Test extends AbstractSqliteTestCase
{
    use Issue438ExportTrait;
    use VersionFilesTrait;

    /**
     * SQLite has no first step in a version: morph() runs one time
     */
    public function testMorphRunsOneTimeInARun(): void
    {
        $this->writeTable('1.0.0', 'issue_438_a_users', ['id']);
        $this->wrapMorphTable('1.0.0', 'issue_438_a_users', "echo 'morph of issue_438_a_users;'; ", '');

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(1, substr_count($output, 'morph of issue_438_a_users;'));
    }
}
