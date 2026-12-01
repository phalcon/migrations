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

use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Mvc\Model\Migration\TableAware\ListTablesDb;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

/**
 * The tables of a prefix come from the schema of the config. PostgreSQL
 * finds no tables for an empty schema.
 */
final class ListTablesDbTest extends AbstractPostgresqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());
    }

    public function testListTablesForPrefixUsesSchemaOfConfig(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE "pg_lt_items" ("id" INTEGER NOT NULL PRIMARY KEY)');
        $db->execute('CREATE TABLE "other" ("id" INTEGER NOT NULL PRIMARY KEY)');

        $this->assertSame('pg_lt_items', (new ListTablesDb())->listTablesForPrefix('pg_lt_'));
    }
}
