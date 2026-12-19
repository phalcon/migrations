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

use Phalcon\Migrations\Db\Adapter\Mysql;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;

/**
 * The ON UPDATE of a MariaDB INVISIBLE column: a comma follows it in the extra
 * of the column. The test stack has no MariaDB server, so the read SQL runs on
 * the extra text of each database.
 *
 * @see https://github.com/phalcon/migrations/issues/524
 */
final class Issue524Test extends AbstractMysqlTestCase
{
    public function testOnUpdateSqlReadsTheFirstWordOfEachExtra(): void
    {
        $connection = Connection::fromConfig(static::getMigrationsConfig());
        $connection->connect();
        $adapter = new class ($connection) extends Mysql {
            public function onUpdate(string $extra): ?string
            {
                $row = $this->connection->fetchOne(
                    'SELECT ' . static::ON_UPDATE_SQL . ' AS on_update FROM (SELECT :extra AS extra) AS c',
                    ['extra' => $extra]
                );

                return $row['on_update'];
            }
        };

        // MariaDB: a comma follows the word
        $this->assertSame('current_timestamp()', $adapter->onUpdate('on update current_timestamp(), INVISIBLE'));
        $this->assertSame('current_timestamp(3)', $adapter->onUpdate('on update current_timestamp(3), INVISIBLE'));
        $this->assertSame('current_timestamp()', $adapter->onUpdate('on update current_timestamp()'));

        // MySQL (#510)
        $this->assertSame('CURRENT_TIMESTAMP', $adapter->onUpdate('DEFAULT_GENERATED on update CURRENT_TIMESTAMP'));
        $this->assertSame(
            'CURRENT_TIMESTAMP',
            $adapter->onUpdate('DEFAULT_GENERATED on update CURRENT_TIMESTAMP INVISIBLE')
        );
        $this->assertSame(
            'CURRENT_TIMESTAMP(3)',
            $adapter->onUpdate('on update CURRENT_TIMESTAMP(3) NOT SECONDARY INVISIBLE')
        );

        // No ON UPDATE
        $this->assertNull($adapter->onUpdate('INVISIBLE'));
        $this->assertNull($adapter->onUpdate(''));
    }
}
