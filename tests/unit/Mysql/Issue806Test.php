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

use Phalcon\Migrations\Exception\DatabaseTableNotFound;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;

/**
 * clean stops for a name that is no table of the database. The export is in Issue709Test.
 *
 * @see https://github.com/phalcon/migrations/issues/806
 */
final class Issue806Test extends AbstractMysqlTestCase
{
    public function testCleanStopsForANameThatIsNotATable(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE `users` (`id` INT)');

        $error = null;
        try {
            Migrations::clean([
                'config'         => static::getMigrationsConfig(),
                'migrationsInDb' => true,
                'tableName'      => 'users,nope',
            ]);
        } catch (DatabaseTableNotFound $error) {
        }

        $this->assertStringContainsString("no table 'nope'", (string) $error?->getMessage());
        $this->assertTrue($this->getPhalconDb()->tableExists('users', $_ENV['MYSQL_TEST_DB_DATABASE']));
    }
}
