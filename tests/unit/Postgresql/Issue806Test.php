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

use Phalcon\Migrations\Exception\DatabaseTableNotFound;
use Phalcon\Migrations\Exception\TableNotInMigrations;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

/**
 * PostgreSQL compares the exact names of the tables: clean and export stop for a name in another letter case
 *
 * @see https://github.com/phalcon/migrations/issues/806
 */
final class Issue806Test extends AbstractPostgresqlTestCase
{
    public function testCleanStopsForANameInAnotherCase(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE "Users" ("id" INTEGER)');

        $error = null;
        try {
            Migrations::clean([
                'config'         => static::getMigrationsConfig(),
                'migrationsInDb' => true,
                'tableName'      => 'Users,users',
            ]);
        } catch (DatabaseTableNotFound $error) {
        }

        $this->assertStringContainsString("no table 'users'", (string) $error?->getMessage());
        $this->assertTrue($this->getPhalconDb()->tableExists('Users', $this->getDefaultSchema()));
    }

    public function testExportStopsForANameInAnotherCase(): void
    {
        $dir = $this->getOutputDir('issue-806');
        $this->writeMigrationFile($dir, '1.0.0', 'Users', ['id'], false);

        $this->expectException(TableNotInMigrations::class);
        $this->expectExceptionMessage("the name of the table 'users'");

        Migrations::export([
            'config'        => static::getMigrationsConfig(),
            'migrationsDir' => $dir,
            'tableName'     => 'Users,users',
        ]);
    }
}
