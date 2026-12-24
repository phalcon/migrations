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

use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Utils\Config;

/**
 * The schema of the database of an action on MySQL (#478)
 */
final class DatabaseTest extends AbstractMysqlTestCase
{
    public function testSchemaIsTheDefaultOfTheDialect(): void
    {
        $this->assertSame(
            $_ENV['MYSQL_TEST_DB_DATABASE'],
            Database::fromConfig(static::getMigrationsConfig())->schema
        );
    }

    public function testSchemaIsTheSchemaOfTheConfig(): void
    {
        $config = Config::fromArray([
            'database' => ['schema' => 'custom'] + static::getMigrationsConfig()->toArray(),
        ]);

        $this->assertSame('custom', Database::fromConfig($config)->schema);
    }
}
