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

use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Utils\Config;

/**
 * The schema of the database of an action on PostgreSQL (#478)
 */
final class DatabaseTest extends AbstractPostgresqlTestCase
{
    /**
     * The connection stopped with a syntax error: SET search_path TO ""
     *
     * @see https://github.com/phalcon/migrations/issues/776
     */
    public function testEmptySchemaIsTheDefaultOfTheDialect(): void
    {
        $config = Config::fromArray([
            'database' => ['schema' => ''] + static::getMigrationsConfig()->toArray(),
        ]);

        $this->assertSame('public', Database::fromConfig($config)->schema);
    }

    public function testSchemaIsTheDefaultOfTheDialect(): void
    {
        $database = static::getMigrationsConfig()->toArray();
        unset($database['schema']);

        $this->assertSame('public', Database::fromConfig(Config::fromArray(['database' => $database]))->schema);
    }

    public function testSchemaIsTheSchemaOfTheConfig(): void
    {
        $config = Config::fromArray([
            'database' => ['schema' => 'custom'] + static::getMigrationsConfig()->toArray(),
        ]);

        $this->assertSame('custom', Database::fromConfig($config)->schema);
    }
}
