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

namespace Phalcon\Migrations\Db\Adapter;

use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Dialect\MysqlDialect;
use Phalcon\Migrations\Db\Dialect\PostgresqlDialect;
use Phalcon\Migrations\Db\Dialect\SqliteDialect;
use Phalcon\Migrations\Exception\UnsupportedDatabaseDriver;

final class AdapterFactory
{
    public static function create(Connection $connection): AdapterInterface
    {
        // An error of the connection (for example a wrong password) stops the setup, not the first query
        $connection->connect();
        $dialect = $connection->getDialect();

        $adapterClass = match (true) {
            $dialect instanceof MysqlDialect      => Mysql::class,
            $dialect instanceof PostgresqlDialect => Postgresql::class,
            $dialect instanceof SqliteDialect     => Sqlite::class,
            default                               => throw new UnsupportedDatabaseDriver(
                $connection->getDriverName()
            ),
        };

        return new $adapterClass($connection);
    }
}
