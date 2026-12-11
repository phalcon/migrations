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

use Phalcon\Migrations\Exception\FailedToDropIndex;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Version\IncrementalItem;

use function array_values;
use function ob_get_clean;
use function ob_start;
use function strpos;
use function substr_count;

/**
 * The tests of the foreign key drops of a version (MySQL, PostgreSQL): a version can drop an index
 * or a column of one table and the foreign key of another table that needs it, in each order of
 * the table names. The table issue_438_a_users comes before issue_438_b_orders by name, and
 * issue_438_c_users comes after it.
 *
 * @see https://github.com/phalcon/migrations/issues/438
 */
trait Issue438Trait
{
    use VersionFilesTrait;

    /**
     * The first run of morph() reads the definitions: its error stops the version before a table
     * changes, also with no version transaction
     */
    public function testErrorInTheFirstReadOfMorphStopsTheVersionBeforeAChange(): void
    {
        $this->writeTable('1.0.0', 'issue_438_a_users', ['id']);
        $this->writeTable('1.0.0', 'issue_438_b_orders', ['id']);
        $this->writeTable('1.1.0', 'issue_438_a_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_438_b_orders', ['id']);
        $this->wrapMorphTable('1.1.0', 'issue_438_b_orders', '', " throw new \\RuntimeException('No morph');");

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        [, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertSame('No morph', $error?->getMessage());
        $this->assertNotContains('code', $this->columnNames('issue_438_a_users'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The collect mode of export changes nothing, also for a file with no columns key
     */
    public function testExportOfAFileWithNoColumnsChangesNothing(): void
    {
        $this->writeTable('1.0.0', 'issue_438_keys', ['id', 'code'], [], [], ['code']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);

        $this->writeTable('1.1.0', 'issue_438_keys', ['id', 'code']);
        $this->removeDefinitionKey('1.1.0', 'issue_438_keys', 'columns');

        ob_start();
        try {
            Migrations::export(['config' => static::getMigrationsConfig(), 'migrationsDir' => [$this->dir]]);
        } finally {
            $output = (string) ob_get_clean();
        }

        $this->assertSame('', $output);
        $this->assertContains('issue_438_keys_code', $this->indexNames('issue_438_keys'));
    }

    /**
     * A file with no references key does not change the foreign keys of its table
     */
    public function testFileWithNoReferencesKeyKeepsItsForeignKey(): void
    {
        $this->writeIndexAndForeignKey('1.0.0', 'issue_438_a_users');
        $this->writeTable('1.1.0', 'issue_438_a_users', ['id', 'code', 'extra'], [], [], ['code']);
        $this->writeTable('1.1.0', 'issue_438_b_orders', ['id', 'user_code']);
        $this->removeDefinitionKey('1.1.0', 'issue_438_b_orders', 'references');

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['issue_438_a_users'], $this->referencedTables('issue_438_b_orders'));
        $this->assertContains('extra', $this->columnNames('issue_438_a_users'));
    }

    /**
     * migrateVersion() with two equal versions changes nothing, as migrate() does: the first step
     * drops no foreign key. run() does not call it with two equal versions.
     */
    public function testMigrateVersionWithEqualVersionsDropsNoForeignKey(): void
    {
        $this->writeIndexAndForeignKey('1.0.0', 'issue_438_a_users');
        $this->writeTable('1.1.0', 'issue_438_a_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_438_b_orders', ['id', 'user_code']);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        $version = new IncrementalItem('1.1.0');
        Migration::setMigrationPath($this->dir);
        Migration::setMigrationsDirs([$this->dir]);
        Migration::migrateVersion(['issue_438_a_users', 'issue_438_b_orders'], $version, $version);

        $this->assertSame(['issue_438_a_users'], $this->referencedTables('issue_438_b_orders'));
        $this->assertContains('issue_438_a_users_code', $this->indexNames('issue_438_a_users'));
    }

    /**
     * The first step of the version reads the definition with morph(), also of a new table
     */
    public function testMorphRunsTwoTimesInARun(): void
    {
        $this->writeTable('1.0.0', 'issue_438_a_users', ['id']);
        $this->wrapMorphTable('1.0.0', 'issue_438_a_users', "echo 'morph of issue_438_a_users;'; ", '');

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(2, substr_count($output, 'morph of issue_438_a_users;'));
    }

    /**
     * A new table has no foreign key to drop: the first step goes on to the later tables
     */
    public function testNewTableFirstInTheVersionDoesNotStopTheDrops(): void
    {
        $this->writeIndexAndForeignKey('1.0.0', 'issue_438_a_users');
        $this->writeTable('1.1.0', 'issue_438_a_items', ['id']);
        $this->writeTable('1.1.0', 'issue_438_a_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_438_b_orders', ['id', 'user_code']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertContains('issue_438_a_items', $this->tables());
        $this->assertSame([], $this->referencedTables('issue_438_b_orders'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * The version stops after its foreign key drops, with no version transaction: the next run
     * finds no foreign key to drop and finishes the version
     */
    public function testNextRunFinishesAVersionThatStoppedAfterTheDrops(): void
    {
        $this->writeIndexAndForeignKey('1.0.0', 'issue_438_a_users');
        $this->writeTable('1.1.0', 'issue_438_a_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_438_b_orders', ['id', 'user_code']);
        $this->writeTable('1.1.0', 'issue_438_c_items', ['id'], [], [
            'up' => "\$this->getConnection()->execute('INSERT INTO issue_438_missing VALUES (1)');",
        ]);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        [, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertNotNull($error);
        $this->assertNotInstanceOf(FailedToDropIndex::class, $error);

        $this->writeTable('1.1.0', 'issue_438_c_items', ['id']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame([], $this->referencedTables('issue_438_b_orders'));
        $this->assertNotContains('issue_438_a_users_code', $this->indexNames('issue_438_a_users'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * The rollback to 1.0.0 drops the unique index of issue_438_a_users and the foreign key of
     * the later table issue_438_b_orders to it
     */
    public function testRollbackDropsAUniqueIndexAndTheForeignKeyToIt(): void
    {
        $this->writeTable('1.0.0', 'issue_438_a_users', ['id', 'code']);
        $this->writeTable('1.0.0', 'issue_438_b_orders', ['id', 'user_code']);
        $this->writeIndexAndForeignKey('1.1.0', 'issue_438_a_users');

        [, $error] = $this->runVersions();

        $this->assertNull($error);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);
        $this->assertSame([], $this->referencedTables('issue_438_b_orders'));
        $this->assertNotContains('issue_438_a_users_code', $this->indexNames('issue_438_a_users'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The table issue_438_a_items has no file before 1.1.0, so the rollback has no morph() for
     * it: the first step goes on to the later tables
     */
    public function testRollbackDropsTheForeignKeysAfterATableWithNoEarlierFile(): void
    {
        $this->writeTable('1.0.0', 'issue_438_a_users', ['id', 'code']);
        $this->writeTable('1.0.0', 'issue_438_b_orders', ['id', 'user_code']);
        $this->writeTable('1.1.0', 'issue_438_a_items', ['id']);
        $this->writeIndexAndForeignKey('1.1.0', 'issue_438_a_users');

        [, $error] = $this->runVersions();

        $this->assertNull($error);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);
        $this->assertSame([], $this->referencedTables('issue_438_b_orders'));
        $this->assertNotContains('issue_438_a_users_code', $this->indexNames('issue_438_a_users'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The second read of issue_438_b_orders in the first step finds no foreign key to drop
     */
    public function testTableTwiceInTheVersionDropsTheForeignKeyOneTime(): void
    {
        $this->writeIndexAndForeignKey('1.0.0', 'issue_438_a_users');
        $this->writeTable('1.1.0', 'issue_438_a_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_438_b_orders', ['id', 'user_code']);

        [, $error] = $this->runVersions(['tableName' => 'issue_438_a_users,issue_438_b_orders,issue_438_b_orders']);

        $this->assertNull($error);
        $this->assertSame([], $this->referencedTables('issue_438_b_orders'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * The drop of the foreign key of issue_438_b_orders comes before the new column of the
     * earlier table issue_438_a_users
     */
    public function testVerbosePrintsTheForeignKeyDropsFirst(): void
    {
        $this->writeTable('1.0.0', 'issue_438_a_users', ['id']);
        $this->writeTable(
            '1.0.0',
            'issue_438_b_orders',
            ['id', 'user_code'],
            ['user_code' => ['issue_438_c_users', 'code']]
        );
        $this->writeTable('1.0.0', 'issue_438_c_users', ['id', 'code'], [], [], ['code']);
        $this->writeTable('1.1.0', 'issue_438_a_users', ['id', 'issue_438_note']);
        $this->writeTable('1.1.0', 'issue_438_b_orders', ['id', 'user_code']);
        $this->writeTable('1.1.0', 'issue_438_c_users', ['id', 'code'], [], [], ['code']);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        [$output, $error] = $this->runVersions(['verbose' => true]);

        $drop = strpos($output, 'fk_issue_438_b_orders_user_code');
        $add  = strpos($output, 'issue_438_note');

        $this->assertNull($error);
        $this->assertNotFalse($drop);
        $this->assertNotFalse($add);
        $this->assertLessThan($add, $drop);
    }

    /**
     * The foreign key keeps its name and now refers to the primary key: the unique index that it
     * needed goes in the same version
     */
    public function testVersionChangesAForeignKeyAndDropsTheIndexItNeeded(): void
    {
        $this->writeIndexAndForeignKey('1.0.0', 'issue_438_a_users');
        $this->writeTable('1.1.0', 'issue_438_a_users', ['id', 'code']);
        $this->writeTable(
            '1.1.0',
            'issue_438_b_orders',
            ['id', 'user_code'],
            ['user_code' => ['issue_438_a_users', 'id']]
        );

        [, $error] = $this->runVersions();

        $references = array_values(
            Migration::getAdapter()->listReferences((string) Migration::getSchema(), 'issue_438_b_orders')
        );

        $this->assertNull($error);
        $this->assertCount(1, $references);
        $this->assertSame(['id'], $references[0]->getReferencedColumns());
    }

    public function testVersionDropsAColumnAndTheForeignKeyToIt(): void
    {
        $this->writeIndexAndForeignKey('1.0.0', 'issue_438_a_users');
        $this->writeTable('1.1.0', 'issue_438_a_users', ['id']);
        $this->writeTable('1.1.0', 'issue_438_b_orders', ['id', 'user_code']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame([], $this->referencedTables('issue_438_b_orders'));
        $this->assertNotContains('code', $this->columnNames('issue_438_a_users'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    public function testVersionDropsAUniqueIndexAndTheForeignKeyToIt(): void
    {
        $this->writeIndexAndForeignKey('1.0.0', 'issue_438_a_users');
        $this->writeTable('1.1.0', 'issue_438_a_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_438_b_orders', ['id', 'user_code']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame([], $this->referencedTables('issue_438_b_orders'));
        $this->assertNotContains('issue_438_a_users_code', $this->indexNames('issue_438_a_users'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * The table of the foreign key comes first by name: the version ran also before #438
     */
    public function testVersionDropsTheIndexOfALaterTableAsBefore(): void
    {
        $this->writeIndexAndForeignKey('1.0.0', 'issue_438_c_users');
        $this->writeTable('1.1.0', 'issue_438_c_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_438_b_orders', ['id', 'user_code']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame([], $this->referencedTables('issue_438_b_orders'));
        $this->assertNotContains('issue_438_c_users_code', $this->indexNames('issue_438_c_users'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * The table of the users has a unique index on code; issue_438_b_orders has a foreign key on
     * user_code to it
     */
    private function writeIndexAndForeignKey(string $version, string $users): void
    {
        $this->writeTable($version, $users, ['id', 'code'], [], [], ['code']);
        $this->writeTable($version, 'issue_438_b_orders', ['id', 'user_code'], ['user_code' => [$users, 'code']]);
    }
}
