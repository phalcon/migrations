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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function ob_get_clean;
use function ob_start;
use function substr_count;

/**
 * PostgreSQL keeps the case of a table name: Users.php and users.php are files of two tables
 *
 * @see https://github.com/phalcon/migrations/issues/729
 */
final class Issue729Test extends AbstractPostgresqlTestCase
{
    public function testTwoNamesAreTwoTables(): void
    {
        $dir = $this->getOutputDir('issue-729');
        $this->writeMigrationFile($dir, '1.0.0', 'Users', ['id'], false);
        $this->writeMigrationFile($dir, '1.0.1', 'users', ['id', 'c'], false);

        ob_start();
        try {
            Migrations::export(['config' => static::getMigrationsConfig(), 'migrationsDir' => $dir]);
        } finally {
            $output = (string) ob_get_clean();
        }

        $this->assertSame(2, substr_count($output, 'CREATE TABLE'), $output);
        $this->assertSame(1, substr_count($output, '"c"'), $output);
    }
}
