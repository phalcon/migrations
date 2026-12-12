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
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Version\IncrementalItem;

use function array_values;
use function ksort;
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
    use Issue438ExportTrait;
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
     * The version stops after its foreign key drops, with no version transaction: the put-back
     * gives back the foreign key (#318). The next run drops it again and finishes the version.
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
        $this->assertSame(['issue_438_a_users'], $this->referencedTables('issue_438_b_orders'));
        $this->assertSame(['1.0.0'], $this->logged());

        $this->writeTable('1.1.0', 'issue_438_c_items', ['id']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame([], $this->referencedTables('issue_438_b_orders'));
        $this->assertNotContains('issue_438_a_users_code', $this->indexNames('issue_438_a_users'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * A rename of the column that a foreign key of a later table refers to: the first step does
     * not drop the foreign key, and the rename keeps it, as before #438
     */
    public function testRenameOfAReferencedColumnKeepsTheForeignKeyToIt(): void
    {
        $this->writeIndexAndForeignKey('1.0.0', 'issue_438_a_users');
        $this->writeTable('1.1.0', 'issue_438_a_users', ['id', 'ref_code'], [], [], ['ref_code']);
        $this->replaceInFile('1.1.0', 'issue_438_a_users', "'issue_438_a_users_ref_code'", "'issue_438_a_users_code'");
        $this->writeTable(
            '1.1.0',
            'issue_438_b_orders',
            ['id', 'user_code'],
            ['user_code' => ['issue_438_a_users', 'ref_code']]
        );

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        [$output, $error] = $this->runVersions(['verbose' => true]);

        $references = array_values(
            Migration::getAdapter()->listReferences((string) Migration::getSchema(), 'issue_438_b_orders')
        );

        $this->assertNull($error);
        $this->assertStringNotContainsString('fk_issue_438_b_orders_user_code', $output);
        $this->assertCount(1, $references);
        $this->assertSame(['ref_code'], $references[0]->getReferencedColumns());
    }

    /**
     * A rename of two columns of foreign keys in one table: the first step does not drop the
     * foreign keys, and the renames keep them, as before #438
     */
    public function testRenameOfTwoColumnsKeepsTheirForeignKeys(): void
    {
        $this->writeTable('1.0.0', 'issue_438_a_users', ['id', 'code'], [], [], ['code']);
        $this->writeTable(
            '1.0.0',
            'issue_438_b_orders',
            ['id', 'user_code', 'note', 'item_code'],
            ['user_code' => ['issue_438_a_users', 'code'], 'item_code' => ['issue_438_a_users', 'code']]
        );
        $this->writeTable('1.1.0', 'issue_438_a_users', ['id', 'code'], [], [], ['code']);
        $this->writeTable(
            '1.1.0',
            'issue_438_b_orders',
            ['id', 'owner_code', 'note', 'product_code'],
            ['owner_code' => ['issue_438_a_users', 'code'], 'product_code' => ['issue_438_a_users', 'code']]
        );
        foreach (['owner_code' => 'user_code', 'product_code' => 'item_code'] as $new => $old) {
            $this->replaceInFile(
                '1.1.0',
                'issue_438_b_orders',
                "'fk_issue_438_b_orders_" . $new . "'",
                "'fk_issue_438_b_orders_" . $old . "'"
            );
        }

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        [$output, $error] = $this->runVersions(['verbose' => true]);

        $columns = [];
        $schema  = (string) Migration::getSchema();
        foreach (Migration::getAdapter()->listReferences($schema, 'issue_438_b_orders') as $reference) {
            $columns[$reference->getName()] = $reference->getColumns();
        }

        ksort($columns);

        $this->assertNull($error);
        $this->assertStringNotContainsString('fk_issue_438_b_orders_user_code', $output);
        $this->assertStringNotContainsString('fk_issue_438_b_orders_item_code', $output);
        $this->assertSame(
            [
                'fk_issue_438_b_orders_item_code' => ['product_code'],
                'fk_issue_438_b_orders_user_code' => ['owner_code'],
            ],
            $columns
        );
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
     * A foreign key with an update and a delete action that the version keeps: the first step
     * does not drop it
     */
    public function testVersionKeepsAForeignKeyWithActions(): void
    {
        foreach (['1.0.0', '1.1.0'] as $version) {
            $this->writeTable($version, 'issue_438_a_users', ['id']);
            $this->writeTable(
                $version,
                'issue_438_b_orders',
                ['id', 'user_id'],
                ['user_id' => ['issue_438_a_users', 'id']]
            );
            $this->replaceInFile(
                $version,
                'issue_438_b_orders',
                "'referencedColumns' => ['id']]",
                "'referencedColumns' => ['id'], 'onUpdate' => 'CASCADE', 'onDelete' => 'CASCADE']"
            );
        }

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        [$output, $error] = $this->runVersions(['verbose' => true]);

        $this->assertNull($error);
        $this->assertStringNotContainsString('fk_issue_438_b_orders_user_id', $output);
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
