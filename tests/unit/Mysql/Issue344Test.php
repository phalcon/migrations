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

use Phalcon\Migrations\Exception\FailedToAddForeignKey;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Issue344Trait;
use Phalcon\Migrations\Version\ItemCollection as VersionCollection;

use function strpos;
use function strrpos;

/**
 * MySQL adds the foreign keys of a version after all the tables of the version. The version has
 * no transaction: a foreign key that fails leaves the new tables with no foreign key.
 *
 * @see https://github.com/phalcon/migrations/issues/344
 */
final class Issue344Test extends AbstractMysqlTestCase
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
     * A morph() that turns off the foreign key checks and turns them on again (the file of issue
     * #2) does not cover the foreign keys of its table: they come after the morph, with the checks
     * on, also with --skip-foreign-checks. With no SET in the morph, --skip-foreign-checks covers
     * them.
     */
    public function testMorphThatSetsTheChecksDoesNotCoverItsForeignKey(): void
    {
        $this->writeTable('1.0.0', 'issue_344_orders', ['id', 'user_id'], ['user_id' => ['issue_344_missing', 'id']]);
        $this->wrapMorphTable(
            '1.0.0',
            'issue_344_orders',
            "\$this->getConnection()->execute('SET FOREIGN_KEY_CHECKS=0'); ",
            " \$this->getConnection()->execute('SET FOREIGN_KEY_CHECKS=1');"
        );

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToAddForeignKey::class, $error);
        $this->assertSame([], $this->logged());

        [, $error] = $this->runVersions(['skip-foreign-checks' => true]);

        $this->assertInstanceOf(FailedToAddForeignKey::class, $error);
        $this->assertSame([], $this->logged());

        $this->writeTable('1.0.0', 'issue_344_orders', ['id', 'user_id'], ['user_id' => ['issue_344_missing', 'id']]);

        [, $error] = $this->runVersions(['skip-foreign-checks' => true]);

        $this->assertNull($error);
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The rows agree after the user deletes the row that does not agree: the next run adds the
     * foreign key and logs the version
     */
    public function testNextRunAddsTheForeignKeyAfterAFailure(): void
    {
        $this->writeLoadedOrdersAndUsers("1,9\n");

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToAddForeignKey::class, $error);

        Migration::getAdapter()->execute('DELETE FROM issue_344_orders WHERE user_id = 9');

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['issue_344_users'], $this->referencedTables('issue_344_orders'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The rollback to 1.0.0 adds the foreign key of issue_344_orders after the unique index of
     * issue_344_users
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
     * MySQL has no version transaction: the new tables stay, with no foreign key
     */
    public function testRowThatDoesNotAgreeStopsTheVersionAtTheForeignKey(): void
    {
        $this->writeLoadedOrdersAndUsers("1,9\n");

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToAddForeignKey::class, $error);
        $this->assertSame([], $this->logged());
        $this->assertContains('issue_344_orders', $this->tables());
        $this->assertContains('issue_344_users', $this->tables());
        $this->assertSame([], $this->referencedTables('issue_344_orders'));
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
