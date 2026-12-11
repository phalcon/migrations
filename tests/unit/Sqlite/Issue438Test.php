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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;

use function ob_get_clean;
use function ob_start;
use function substr_count;

/**
 * SQLite does not change the foreign keys of a table that exists: a version has no foreign key
 * drops before its tables
 *
 * @see https://github.com/phalcon/migrations/issues/438
 */
final class Issue438Test extends AbstractSqliteTestCase
{
    use VersionFilesTrait;

    /**
     * The collect mode of export changes nothing, also for a file with no columns key
     */
    public function testExportOfAFileWithNoColumnsChangesNothing(): void
    {
        $this->writeTable('1.0.0', 'issue_438_keys', ['id', 'code'], [], [], ['code']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);

        $this->writeTable('1.1.0', 'issue_438_keys', ['id', 'code']);
        $this->removeDefinitionKey('1.1.0', 'issue_438_keys', 'columns');

        ob_start();
        try {
            Migrations::export(['config' => static::getMigrationsConfig(), 'migrationsDir' => [$this->dir]]);
        } finally {
            $output = (string) ob_get_clean();
        }

        $this->assertSame('', $output);
        $this->assertContains('issue_438_keys_code', $this->indexNames('issue_438_keys'));
    }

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
