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

use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Issue438Trait;

use function array_values;

/**
 * MySQL drops the foreign keys of a version before the tables of the version
 *
 * @see https://github.com/phalcon/migrations/issues/438
 */
final class Issue438Test extends AbstractMysqlTestCase
{
    use Issue438Trait;

    /**
     * MySQL keeps the index of a dropped foreign key: the first step of the version drops it too,
     * also for a file with no indexes key, so that the new foreign key makes its own index
     *
     * @see https://github.com/phalcon/migrations/issues/361
     */
    public function testChangedForeignKeyInAFileWithNoIndexesKeyGetsItsOwnIndex(): void
    {
        foreach (['1.0.0', '1.1.0'] as $version) {
            $this->writeTable($version, 'issue_438_a_users', ['id']);
            $this->writeTable(
                $version,
                'issue_438_b_orders',
                ['id', 'user_id', 'owner_id'],
                ['user_id' => ['issue_438_a_users', 'id']]
            );
        }

        $this->replaceInFile('1.1.0', 'issue_438_b_orders', "'columns' => ['user_id']", "'columns' => ['owner_id']");
        $this->removeDefinitionKey('1.1.0', 'issue_438_b_orders', 'indexes');

        [, $error] = $this->runVersions();

        $references = array_values(
            Migration::getAdapter()->listReferences((string) Migration::getSchema(), 'issue_438_b_orders')
        );
        $indexes    = [];
        $schema     = (string) Migration::getSchema();
        foreach (Migration::getAdapter()->listIndexes($schema, 'issue_438_b_orders') as $index) {
            $indexes[$index->getName()] = $index->getColumns();
        }

        $this->assertNull($error);
        $this->assertSame(['owner_id'], $references[0]->getColumns());
        $this->assertSame(['owner_id'], $indexes['fk_issue_438_b_orders_user_id'] ?? null);
        $this->assertNotContains(['user_id'], $indexes);
    }

    /**
     * The index of a dropped foreign key (#361) is also the key of a foreign key of the later
     * table issue_438_c_items: the first step drops it after the foreign keys of all the tables
     */
    public function testIndexOfADroppedForeignKeyGoesAfterTheForeignKeysOfLaterTables(): void
    {
        $this->writeTable('1.0.0', 'issue_438_a_users', ['id']);
        $this->writeTable(
            '1.0.0',
            'issue_438_b_orders',
            ['id', 'user_id'],
            ['user_id' => ['issue_438_a_users', 'id']],
            [],
            ['user_id']
        );
        $this->writeTable(
            '1.0.0',
            'issue_438_c_items',
            ['id', 'order_user'],
            ['order_user' => ['issue_438_b_orders', 'user_id']]
        );

        // The unique index has the name of the foreign key of its table
        $this->replaceInFile(
            '1.0.0',
            'issue_438_b_orders',
            "new Index('issue_438_b_orders_user_id'",
            "new Index('fk_issue_438_b_orders_user_id'"
        );

        $this->writeTable('1.1.0', 'issue_438_a_users', ['id']);
        $this->writeTable('1.1.0', 'issue_438_b_orders', ['id', 'user_id']);
        $this->writeTable('1.1.0', 'issue_438_c_items', ['id', 'order_user']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame([], $this->referencedTables('issue_438_b_orders'));
        $this->assertSame([], $this->referencedTables('issue_438_c_items'));
        $this->assertNotContains('fk_issue_438_b_orders_user_id', $this->indexNames('issue_438_b_orders'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }
}
