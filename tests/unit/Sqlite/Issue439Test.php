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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Exception\FailedToDropColumn;
use Phalcon\Migrations\Exception\MorphDropsKeyColumn;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Issue439Trait;

use function strpos;

/**
 * SQLite cannot drop a column that an index has: the package drops the indexes of the column
 * first, and the morph adds again the indexes of the file. SQLite cannot drop a column of the
 * primary key or of a foreign key of the table: the morph stops before it changes the table.
 *
 * @see https://github.com/phalcon/migrations/issues/439
 */
final class Issue439Test extends AbstractSqliteTestCase
{
    use Issue439Trait;

    public function testDropOfAColumnOfAForeignKeyStopsBeforeAChange(): void
    {
        $this->writeTable('1.0.0', 'issue_439_a_users', ['id']);
        $this->writeTable(
            '1.0.0',
            'issue_439_b_orders',
            ['id', 'user_id'],
            ['user_id' => ['issue_439_a_users', 'id']]
        );
        $this->writeTable('1.1.0', 'issue_439_a_users', ['id']);
        $this->writeTable('1.1.0', 'issue_439_b_orders', ['id']);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(MorphDropsKeyColumn::class, $error);
        $this->assertStringContainsString(
            "'issue_439_b_orders' drops the column 'user_id'",
            $error->getMessage()
        );
        $this->assertSame(['id', 'user_id'], $this->columnNames('issue_439_b_orders'));
        $this->assertSame(['issue_439_a_users'], $this->referencedTables('issue_439_b_orders'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    public function testDropOfAColumnOfAPrimaryKeyOfTwoColumnsStopsBeforeAChange(): void
    {
        $this->writeTable('1.0.0', 'issue_439_users', ['id', 'code']);
        $this->replaceInFile(
            '1.0.0',
            'issue_439_users',
            "new Index('PRIMARY', ['id'], 'PRIMARY')",
            "new Index('PRIMARY', ['id', 'code'], 'PRIMARY')"
        );
        $this->writeTable('1.1.0', 'issue_439_users', ['id']);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(MorphDropsKeyColumn::class, $error);
        $this->assertStringContainsString("drops the column 'code'", $error->getMessage());
        $this->assertSame(['id', 'code'], $this->columnNames('issue_439_users'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The message names the dropped column of the primary key and the dropped column of the
     * foreign key, also when they are the second column of their key
     */
    public function testDropOfAColumnOfEachKeyNamesBothColumns(): void
    {
        foreach (['1.0.0', '1.1.0'] as $version) {
            $this->writeTable($version, 'issue_439_a_users', ['id', 'code']);
            $this->replaceInFile(
                $version,
                'issue_439_a_users',
                "new Index('PRIMARY', ['id'], 'PRIMARY')",
                "new Index('PRIMARY', ['id', 'code'], 'PRIMARY')"
            );
        }

        $this->writeTable(
            '1.0.0',
            'issue_439_b_orders',
            ['id', 'code', 'user_id', 'user_code'],
            ['user_id' => ['issue_439_a_users', 'id']]
        );
        $this->replaceInFile(
            '1.0.0',
            'issue_439_b_orders',
            "new Index('PRIMARY', ['id'], 'PRIMARY')",
            "new Index('PRIMARY', ['id', 'code'], 'PRIMARY')"
        );
        $this->replaceInFile(
            '1.0.0',
            'issue_439_b_orders',
            "'columns' => ['user_id'], 'referencedColumns' => ['id']",
            "'columns' => ['user_id', 'user_code'], 'referencedColumns' => ['id', 'code']"
        );
        $this->writeTable('1.1.0', 'issue_439_b_orders', ['id', 'user_id']);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(MorphDropsKeyColumn::class, $error);
        $this->assertStringContainsString(
            "drops the columns 'code', 'user_code', which are",
            $error->getMessage()
        );
        $this->assertSame(['id', 'code', 'user_id', 'user_code'], $this->columnNames('issue_439_b_orders'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The column extra comes after note: the morph does not pair it with user_id as a rename
     * (#340). With no transaction, the add of extra stays if the morph does not stop first.
     */
    public function testDropOfAKeyColumnStopsBeforeTheAddOfAColumn(): void
    {
        $this->writeTable('1.0.0', 'issue_439_a_users', ['id']);
        $this->writeTable(
            '1.0.0',
            'issue_439_b_orders',
            ['id', 'user_id', 'note'],
            ['user_id' => ['issue_439_a_users', 'id']]
        );
        $this->writeTable('1.1.0', 'issue_439_a_users', ['id']);
        $this->writeTable('1.1.0', 'issue_439_b_orders', ['id', 'note', 'extra']);

        [, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertSame(['id', 'user_id', 'note'], $this->columnNames('issue_439_b_orders'));
        $this->assertInstanceOf(MorphDropsKeyColumn::class, $error);
        $this->assertStringContainsString("drops the column 'user_id'", $error->getMessage());
        $this->assertSame(['1.0.0'], $this->logged());
    }

    public function testDropOfTheColumnOfAPrimaryKeyStopsBeforeAChange(): void
    {
        $this->writeTable('1.0.0', 'issue_439_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_439_users', ['code']);
        $this->replaceInFile('1.1.0', 'issue_439_users', "['id'], 'PRIMARY'", "['code'], 'PRIMARY'");

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(MorphDropsKeyColumn::class, $error);
        $this->assertStringContainsString("drops the column 'id'", $error->getMessage());
        $this->assertSame(['id', 'code'], $this->columnNames('issue_439_users'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * An index with a part on an expression stays (#391): the drop of its column fails as before
     */
    public function testIndexWithAnExpressionStopsTheDropOfItsColumn(): void
    {
        $this->writeTable('1.0.0', 'issue_439_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_439_users', ['id']);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        Migration::getAdapter()->execute('CREATE INDEX issue_439_users_expr ON issue_439_users (code, abs(id))');

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropColumn::class, $error);
        $this->assertSame(['id', 'code'], $this->columnNames('issue_439_users'));
        $this->assertContains('issue_439_users_expr', $this->indexNames('issue_439_users'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The index of the dropped column goes first. The index of the other column stays.
     */
    public function testVerbosePrintsTheIndexDropBeforeTheColumnDrop(): void
    {
        $this->writeTable('1.0.0', 'issue_439_users', ['id', 'code', 'note'], [], [], ['code', 'note']);
        $this->writeTable('1.1.0', 'issue_439_users', ['id', 'note'], [], [], ['note']);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        [$output, $error] = $this->runVersions(['verbose' => true]);

        $drop   = strpos($output, 'DROP INDEX IF EXISTS "issue_439_users_code"');
        $column = strpos($output, 'DROP COLUMN "code"');

        $this->assertNull($error);
        $this->assertNotFalse($drop);
        $this->assertNotFalse($column);
        $this->assertLessThan($column, $drop);
        $this->assertStringNotContainsString('DROP INDEX IF EXISTS "issue_439_users_note"', $output);
    }
}
