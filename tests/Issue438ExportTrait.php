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
 * The test of export and the collect mode, for MySQL, PostgreSQL and SQLite. The class also uses
 * VersionFilesTrait.
 *
 * @see https://github.com/phalcon/migrations/issues/438
 */
trait Issue438ExportTrait
{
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
