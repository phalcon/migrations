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

use Phalcon\Migrations\Exception\FailedToAddForeignKey;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Issue344Trait;
use Phalcon\Migrations\Version\ItemCollection as VersionCollection;

use function file_get_contents;
use function file_put_contents;
use function str_replace;
use function strpos;
use function strrpos;

/**
 * PostgreSQL adds the foreign keys of a version after all the tables of the version, in the
 * version transaction
 *
 * @see https://github.com/phalcon/migrations/issues/344
 */
final class Issue344Test extends AbstractPostgresqlTestCase
{
    use Issue344Trait;

    /**
     * A version that fails before its foreign keys leaves no list: migrate() of one table adds
     * its foreign key at once
     */
    public function testFailedVersionLeavesNoForeignKeyList(): void
    {
        $this->writeOrdersAndUsers();
        $this->writeTable('1.0.0', 'issue_344_zz', ['id'], [], [
            'up' => "\$this->getConnection()->execute('INSERT INTO issue_344_missing VALUES (1)');",
        ]);

        [, $error] = $this->runVersions();

        $this->assertNotNull($error);

        $this->migrateOrdersAndUsers();

        $this->assertSame(['issue_344_users'], $this->referencedTables('issue_344_orders'));
    }

    public function testMigrateOfOneTableAddsItsForeignKeyAtOnce(): void
    {
        $this->writeOrdersAndUsers();

        $this->migrateOrdersAndUsers();

        $this->assertSame(['issue_344_users'], $this->referencedTables('issue_344_orders'));
    }

    /**
     * The morph of 1.1.0 drops the foreign key of issue_344_orders before the unique index of
     * issue_344_users. The rollback to 1.0.0 adds the foreign key after the unique index.
     */
    public function testRollbackAddsTheForeignKeyAfterTheKeyOfALaterTable(): void
    {
        $this->writeTable(
            '1.0.0',
            'issue_344_orders',
            ['id', 'user_code'],
            ['user_code' => ['issue_344_users', 'code']]
        );
        $this->writeTable('1.0.0', 'issue_344_users', ['id', 'code'], [], [], ['code']);
        $this->writeTable('1.1.0', 'issue_344_orders', ['id', 'user_code']);
        $this->writeTable('1.1.0', 'issue_344_users', ['id', 'code']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame([], $this->referencedTables('issue_344_orders'));

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);
        $this->assertSame(['issue_344_users'], $this->referencedTables('issue_344_orders'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The add of a foreign key checks the rows of the table, also with
     * session_replication_role = replica
     */
    public function testRowThatDoesNotAgreeStopsTheVersionAlsoWithSkipForeignChecks(): void
    {
        $this->writeLoadedOrdersAndUsers("1,9\n");

        [, $error] = $this->runVersions(['skip-foreign-checks' => true]);

        $this->assertInstanceOf(FailedToAddForeignKey::class, $error);
        $this->assertSame([], $this->logged());
        $this->assertNotContains('issue_344_orders', $this->tables());
        $this->assertNotContains('issue_344_users', $this->tables());
    }

    /**
     * The version transaction rolls back: no new table stays
     */
    public function testRowThatDoesNotAgreeStopsTheVersionAtTheForeignKey(): void
    {
        $this->writeLoadedOrdersAndUsers("1,9\n");

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToAddForeignKey::class, $error);
        $this->assertSame([], $this->logged());
        $this->assertNotContains('issue_344_orders', $this->tables());
        $this->assertNotContains('issue_344_users', $this->tables());
    }

    /**
     * PostgreSQL keeps the name of a foreign key for each table: two tables of the version can
     * have a foreign key with the same name
     */
    public function testTwoTablesGetForeignKeysWithTheSameName(): void
    {
        $this->writeTable('1.0.0', 'issue_344_accounts', ['id', 'user_id'], ['user_id' => ['issue_344_users', 'id']]);
        $this->writeTable('1.0.0', 'issue_344_orders', ['id', 'user_id'], ['user_id' => ['issue_344_users', 'id']]);
        $this->writeTable('1.0.0', 'issue_344_users', ['id']);
        foreach (['issue_344_accounts', 'issue_344_orders'] as $table) {
            $file = $this->dir . '/1.0.0/' . $table . '.php';
            file_put_contents(
                $file,
                str_replace("'fk_" . $table . "_user_id'", "'fk_user_id'", (string) file_get_contents($file))
            );
        }

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['issue_344_users'], $this->referencedTables('issue_344_accounts'));
        $this->assertSame(['issue_344_users'], $this->referencedTables('issue_344_orders'));
    }

    public function testVerbosePrintsTheForeignKeysAfterTheTables(): void
    {
        $this->writeOrdersAndUsers();

        [$output, $error] = $this->runVersions(['verbose' => true]);

        $create = strrpos($output, 'CREATE TABLE');
        $add    = strpos($output, 'ADD CONSTRAINT');

        $this->assertNull($error);
        $this->assertNotFalse($create);
        $this->assertNotFalse($add);
        $this->assertGreaterThan($create, $add);
    }

    /**
     * migrate() of issue_344_users, then of issue_344_orders, with no run
     */
    private function migrateOrdersAndUsers(): void
    {
        VersionCollection::setType(VersionCollection::TYPE_INCREMENTAL);
        Migration::setMigrationPath($this->dir);
        $version = VersionCollection::createItem('1.0.0');

        Migration::migrate('issue_344_users', null, $version);
        Migration::migrate('issue_344_orders', null, $version);
    }
}
