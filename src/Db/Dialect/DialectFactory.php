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

namespace Phalcon\Migrations\Db\Dialect;

use Phalcon\Migrations\Exception\InvalidArgumentException;
use Phalcon\Migrations\Exception\UnsupportedDatabaseDriver;

use function strtolower;

/**
 * The dialect of an adapter name of the config
 *
 * @internal
 */
final class DialectFactory
{
    /**
     * @throws InvalidArgumentException
     */
    public static function create(string $adapter): DialectInterface
    {
        return match (strtolower($adapter)) {
            'mysql'      => new MysqlDialect(),
            'postgresql' => new PostgresqlDialect(),
            'sqlite'     => new SqliteDialect(),
            default      => throw new UnsupportedDatabaseDriver($adapter),
        };
    }
}
