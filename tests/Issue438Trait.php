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

namespace Phalcon\Migrations\Tests;

use Phalcon\Migrations\Migrations;

use function ob_get_clean;
use function ob_start;

/**
 * The tests of the foreign key drops of a version (MySQL, PostgreSQL): a version can drop an index
 * or a column of one table and the foreign key of another table that needs it, in each order of
 * the table names. The table issue_438_a_users comes before issue_438_b_orders by name, and
 * issue_438_c_users comes after it.
 *
 * @see https://github.com/phalcon/migrations/issues/438
 */
trait Issue438Trait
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
}
