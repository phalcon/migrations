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

namespace Phalcon\Migrations\Tests\Unit\Db\Dialect;

use Phalcon\Migrations\Db\Dialect\DialectFactory;
use Phalcon\Migrations\Db\Dialect\MysqlDialect;
use Phalcon\Migrations\Db\Dialect\PostgresqlDialect;
use Phalcon\Migrations\Db\Dialect\SqliteDialect;
use Phalcon\Migrations\Exception\UnsupportedDatabaseDriver;
use Phalcon\Migrations\Tests\AbstractTestCase;

/**
 * @see https://github.com/phalcon/migrations/issues/342
 */
final class DialectFactoryTest extends AbstractTestCase
{
    public function testCreatesTheDialectOfTheAdapter(): void
    {
        $this->assertInstanceOf(MysqlDialect::class, DialectFactory::create('mysql'));
        $this->assertInstanceOf(PostgresqlDialect::class, DialectFactory::create('PostgreSQL'));
        $this->assertInstanceOf(SqliteDialect::class, DialectFactory::create('sqlite'));
    }

    public function testUnknownAdapterThrows(): void
    {
        $this->expectException(UnsupportedDatabaseDriver::class);
        $this->expectExceptionMessage('Unsupported database driver: oracle');

        DialectFactory::create('oracle');
    }
}
