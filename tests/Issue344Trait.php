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

namespace Phalcon\Migrations\Tests;

use function file_get_contents;
use function file_put_contents;
use function str_replace;
use function substr_count;

/**
 * The tests and the helpers of the order of the tables of a version: a foreign key can refer to
 * a table of the same version with a later name. The table issue_344_orders comes before the
 * table issue_344_users by name.
 *
 * @see https://github.com/phalcon/migrations/issues/344
 */
trait Issue344Trait
{
    use VersionFilesTrait;

    /**
     * A morph() that catches the error of its new table, with no version transaction: the table is
     * dropped, and the version keeps no foreign key of it
     */
    public function testCaughtErrorOfANewTableKeepsNoForeignKey(): void
    {
        $this->writeTable(
            '1.0.0',
            'issue_344_orders',
            ['id', 'user_id'],
            ['user_id' => ['issue_344_users', 'id']],
            ['afterCreateTable' => "throw new \\RuntimeException('No rows');"]
        );
        $this->writeTable('1.0.0', 'issue_344_users', ['id']);
        $this->wrapMorphTable('1.0.0', 'issue_344_orders', 'try { ', ' } catch (\\RuntimeException) {}');

        [, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertNull($error);
        $this->assertNotContains('issue_344_orders', $this->tables());
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * A table of an earlier version gets a foreign key to a new table of a later version. The two
     * versions run in one run, and each adds one foreign key: the list of the first version does
     * not go into the second.
     */
    public function testExistingTableGetsAForeignKeyToALaterNewTable(): void
    {
        $this->writeTable(
            '1.0.0',
            'issue_344_orders',
            ['id', 'account_id', 'user_id'],
            ['account_id' => ['issue_344_accounts', 'id']]
        );
        $this->writeTable('1.0.0', 'issue_344_accounts', ['id']);
        $this->writeTable(
            '1.1.0',
            'issue_344_orders',
            ['id', 'account_id', 'user_id'],
            ['account_id' => ['issue_344_accounts', 'id'], 'user_id' => ['issue_344_users', 'id']]
        );
        $this->writeTable('1.1.0', 'issue_344_accounts', ['id']);
        $this->writeTable('1.1.0', 'issue_344_users', ['id']);

        [$output, $error] = $this->runVersions(['verbose' => true]);

        $this->assertNull($error);
        $this->assertSame($this->changesForeignKeys() ? 2 : 0, substr_count($output, 'ADD CONSTRAINT'));
        $this->assertSame(
            $this->changesForeignKeys() ? ['issue_344_accounts', 'issue_344_users'] : ['issue_344_accounts'],
            $this->referencedTables('issue_344_orders')
        );
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * The foreign key refers to a column that gets its unique index in a table with a later name
     */
    public function testForeignKeyToAKeyThatALaterTableAdds(): void
    {
        $this->writeTable('1.0.0', 'issue_344_orders', ['id', 'user_code']);
        $this->writeTable('1.0.0', 'issue_344_users', ['id', 'code']);
        $this->writeTable(
            '1.1.0',
            'issue_344_orders',
            ['id', 'user_code'],
            ['user_code' => ['issue_344_users', 'code']]
        );
        $this->writeTable('1.1.0', 'issue_344_users', ['id', 'code'], [], [], ['code']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(
            $this->changesForeignKeys() ? ['issue_344_users'] : [],
            $this->referencedTables('issue_344_orders')
        );
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * Two foreign keys with no name: the version adds each of them
     */
    public function testNewTableGetsItsForeignKeysWithNoName(): void
    {
        $this->writeTable(
            '1.0.0',
            'issue_344_orders',
            ['id', 'account_id', 'user_id'],
            ['account_id' => ['issue_344_accounts', 'id'], 'user_id' => ['issue_344_users', 'id']]
        );
        $this->writeTable('1.0.0', 'issue_344_accounts', ['id']);
        $this->writeTable('1.0.0', 'issue_344_users', ['id']);
        $file = $this->dir . '/1.0.0/issue_344_orders.php';
        file_put_contents($file, str_replace(
            ["'fk_issue_344_orders_account_id'", "'fk_issue_344_orders_user_id'"],
            "''",
            (string) file_get_contents($file)
        ));

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['issue_344_accounts', 'issue_344_users'], $this->referencedTables('issue_344_orders'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    public function testNewTableGetsItsTwoForeignKeys(): void
    {
        $this->writeTable(
            '1.0.0',
            'issue_344_orders',
            ['id', 'account_id', 'user_id'],
            ['account_id' => ['issue_344_accounts', 'id'], 'user_id' => ['issue_344_users', 'id']]
        );
        $this->writeTable('1.0.0', 'issue_344_accounts', ['id']);
        $this->writeTable('1.0.0', 'issue_344_users', ['id']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['issue_344_accounts', 'issue_344_users'], $this->referencedTables('issue_344_orders'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    public function testNewTableRefersToALaterNewTable(): void
    {
        $this->writeOrdersAndUsers();

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['issue_344_users'], $this->referencedTables('issue_344_orders'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    public function testNewTableRefersToItself(): void
    {
        $this->writeTable(
            '1.0.0',
            'issue_344_categories',
            ['id', 'parent_id'],
            ['parent_id' => ['issue_344_categories', 'id']]
        );

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['issue_344_categories'], $this->referencedTables('issue_344_categories'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The rows of issue_344_orders load before the rows of issue_344_users, with no
     * --skip-foreign-checks: the foreign key comes after the two loads
     */
    public function testRowsOfNewTablesLoadInAnyTableOrder(): void
    {
        $this->writeLoadedOrdersAndUsers("1,1\n2,1\n");

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame([1, 2], $this->ids('issue_344_orders'));
        $this->assertSame(['issue_344_users'], $this->referencedTables('issue_344_orders'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    public function testTableOptionAddsTheForeignKeysAfterTheTables(): void
    {
        $this->writeOrdersAndUsers();

        [, $error] = $this->runVersions(['tableName' => 'issue_344_orders,issue_344_users']);

        $this->assertNull($error);
        $this->assertSame(['issue_344_users'], $this->referencedTables('issue_344_orders'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The second morph of a table in the version gives the add of its foreign key again (the
     * foreign key does not exist yet): the version adds it one time
     */
    public function testTableTwiceInTheVersionAddsItsForeignKeyOneTime(): void
    {
        $this->writeOrdersAndUsers();

        [, $error] = $this->runVersions(['tableName' => 'issue_344_users,issue_344_orders,issue_344_orders']);

        $this->assertNull($error);
        $this->assertSame(['issue_344_users'], $this->referencedTables('issue_344_orders'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    public function testTwoNewTablesReferToEachOther(): void
    {
        $this->writeTable('1.0.0', 'issue_344_a', ['id', 'b_id'], ['b_id' => ['issue_344_b', 'id']]);
        $this->writeTable('1.0.0', 'issue_344_b', ['id', 'a_id'], ['a_id' => ['issue_344_a', 'id']]);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['issue_344_b'], $this->referencedTables('issue_344_a'));
        $this->assertSame(['issue_344_a'], $this->referencedTables('issue_344_b'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The tables of writeOrdersAndUsers(); each loads the rows of its .dat file in
     * afterCreateTable(). The table issue_344_users has the row 1.
     */
    private function writeLoadedOrdersAndUsers(string $orders): void
    {
        $this->writeTable(
            '1.0.0',
            'issue_344_orders',
            ['id', 'user_id'],
            ['user_id' => ['issue_344_users', 'id']],
            ['afterCreateTable' => "\$this->batchInsert('issue_344_orders', ['id', 'user_id']);"]
        );
        $this->writeTable(
            '1.0.0',
            'issue_344_users',
            ['id'],
            [],
            ['afterCreateTable' => "\$this->batchInsert('issue_344_users', ['id']);"]
        );
        file_put_contents($this->dir . '/1.0.0/issue_344_orders.dat', $orders);
        file_put_contents($this->dir . '/1.0.0/issue_344_users.dat', "1\n");
    }

    /**
     * Version 1.0.0: issue_344_orders has a foreign key to issue_344_users
     */
    private function writeOrdersAndUsers(): void
    {
        $this->writeTable('1.0.0', 'issue_344_orders', ['id', 'user_id'], ['user_id' => ['issue_344_users', 'id']]);
        $this->writeTable('1.0.0', 'issue_344_users', ['id']);
    }
}
