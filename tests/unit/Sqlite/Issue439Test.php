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
use PHPUnit\Framework\Attributes\DataProvider;

use function strpos;

/**
 * SQLite cannot drop a column that an index has: the package drops the indexes of the column
 * first, and the morph adds again the indexes of the file. SQLite cannot drop a column of the
 * primary key, of a UNIQUE constraint or of a foreign key, also of a foreign key of another table:
 * the morph stops before it changes the table.
 *
 * @see https://github.com/phalcon/migrations/issues/439
 */
final class Issue439Test extends AbstractSqliteTestCase
{
    use Issue439Trait;

    /**
     * An object of the schema that stops the drop of the column code. The morph drops an index
     * with an expression that the file does not have before the column drop (#410).
     */
    public static function failedDropProvider(): array
    {
        return [
            'a partial index' => ['CREATE INDEX issue_439_users_part ON issue_439_users (note) WHERE code > 0'],
            'a view'          => ['CREATE VIEW issue_439_users_view AS SELECT code FROM issue_439_users'],
        ];
    }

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
     * The column extra comes after note: the morph does not pair it with code as a rename (#340).
     * With no transaction, the add of extra stays if the morph does not stop first.
     */
    public function testDropOfAColumnOfAUniqueConstraintStopsBeforeAChange(): void
    {
        $this->writeTable('1.0.0', 'issue_439_other', ['id']);
        $this->writeTable('1.1.0', 'issue_439_users', ['id', 'note', 'extra']);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        Migration::getAdapter()->execute(
            'CREATE TABLE issue_439_users (id INTEGER NOT NULL PRIMARY KEY, code INTEGER UNIQUE, note INTEGER)'
        );

        [, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertSame(['id', 'code', 'note'], $this->columnNames('issue_439_users'));
        $this->assertInstanceOf(MorphDropsKeyColumn::class, $error);
        $this->assertStringContainsString("drops the column 'code'", $error->getMessage());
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
     * SQLite drops the column that a foreign key of another table refers to, and that foreign key
     * then fails on each insert. The morph stops before it changes the table.
     */
    public function testDropOfAColumnThatAnotherTableRefersToStopsBeforeAChange(): void
    {
        $this->writeTable('1.0.0', 'issue_439_a_users', ['id', 'code'], [], [], ['code']);
        $this->writeTable(
            '1.0.0',
            'issue_439_b_orders',
            ['id', 'user_code'],
            ['user_code' => ['issue_439_a_users', 'code']]
        );
        $this->writeTable('1.1.0', 'issue_439_a_users', ['id']);
        $this->writeTable(
            '1.1.0',
            'issue_439_b_orders',
            ['id', 'user_code'],
            ['user_code' => ['issue_439_a_users', 'code']]
        );

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(MorphDropsKeyColumn::class, $error);
        $this->assertStringContainsString(
            "'issue_439_a_users' drops the column 'code'",
            $error->getMessage()
        );
        $this->assertSame(['id', 'code'], $this->columnNames('issue_439_a_users'));
        $this->assertSame(['issue_439_a_users_code'], $this->indexNames('issue_439_a_users'));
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
     * The message names each dropped column of a key: the second column of the primary key, the
     * columns of a UNIQUE constraint, and the columns that a foreign key of another table refers
     * to (they have a unique index, which is not a key)
     */
    public function testDropOfTheColumnsOfEveryKeyNamesEachColumn(): void
    {
        $this->writeTable('1.0.0', 'issue_439_other', ['id']);
        $this->writeTable('1.1.0', 'issue_439_a_users', ['id']);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        $adapter = Migration::getAdapter();
        $adapter->execute(
            'CREATE TABLE issue_439_a_users (id INTEGER NOT NULL, code INTEGER NOT NULL, a INTEGER, '
            . 'b INTEGER, x INTEGER, y INTEGER, PRIMARY KEY (id, code), UNIQUE (a, b))'
        );
        $adapter->execute('CREATE UNIQUE INDEX issue_439_a_users_xy ON issue_439_a_users (x, y)');
        $adapter->execute(
            'CREATE TABLE issue_439_b_orders (id INTEGER NOT NULL PRIMARY KEY, user_x INTEGER, '
            . 'user_y INTEGER, FOREIGN KEY (user_x, user_y) REFERENCES issue_439_a_users (x, y))'
        );

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(MorphDropsKeyColumn::class, $error);
        $this->assertStringContainsString(
            "drops the columns 'code', 'a', 'b', 'x', 'y', which are",
            $error->getMessage()
        );
        $this->assertSame(['id', 'code', 'a', 'b', 'x', 'y'], $this->columnNames('issue_439_a_users'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * With no transaction, a drop that fails after the index drops gives back the indexes of the
     * column: the table stays as it was
     */
    #[DataProvider('failedDropProvider')]
    public function testFailedDropGivesBackTheIndexesOfTheColumn(string $sql): void
    {
        $this->writeTable('1.0.0', 'issue_439_users', ['id', 'code', 'note'], [], [], ['code']);
        $this->writeTable('1.1.0', 'issue_439_users', ['id', 'note']);

        [, $error] = $this->runVersions(['version' => '1.0.0', 'skip-transaction' => true]);

        $this->assertNull($error);

        Migration::getAdapter()->execute($sql);

        [, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertInstanceOf(FailedToDropColumn::class, $error);
        $this->assertStringContainsString('after drop column', $error->getMessage());
        $this->assertSame(['id', 'code', 'note'], $this->columnNames('issue_439_users'));
        $this->assertContains('issue_439_users_code', $this->indexNames('issue_439_users'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The file keeps the index with a part on an expression that uses the column: the drop of the
     * column fails as before (#410). A column part on the column stops the run before (#578).
     */
    public function testIndexWithAnExpressionInTheFileStopsTheDropOfItsColumn(): void
    {
        $this->writeTable('1.0.0', 'issue_439_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_439_users', ['id']);
        $this->replaceInFile(
            '1.1.0',
            'issue_439_users',
            "new Index('PRIMARY', ['id'], 'PRIMARY')",
            "new Index('PRIMARY', ['id'], 'PRIMARY'), new Index('issue_439_users_expr',"
            . " ['id', new \\Phalcon\\Migrations\\Db\\IndexExpression('abs(code)')])"
        );

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        Migration::getAdapter()->execute('CREATE INDEX issue_439_users_expr ON issue_439_users (id, abs(code))');

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropColumn::class, $error);
        $this->assertSame(['id', 'code'], $this->columnNames('issue_439_users'));
        $this->assertContains('issue_439_users_expr', $this->indexNames('issue_439_users'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The file does not have the index with a part on an expression: the morph drops it before
     * the drop of its column (#410)
     */
    public function testIndexWithAnExpressionThatTheFileDropsGoesBeforeTheDropOfItsColumn(): void
    {
        $this->writeTable('1.0.0', 'issue_439_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_439_users', ['id']);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        Migration::getAdapter()->execute('CREATE INDEX issue_439_users_expr ON issue_439_users (code, abs(id))');

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['id'], $this->columnNames('issue_439_users'));
        $this->assertNotContains('issue_439_users_expr', $this->indexNames('issue_439_users'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
        $this->assertStringContainsString(
            'The index issue_439_users_expr of the table issue_439_users has a part on an expression'
            . ' and is not in the migration file: the morph drops it',
            $output
        );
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

        // The profiler of the verbose run prints each query
        Migration::getAdapter()->getConnection()->setProfiler(null);

        $this->assertSame(['issue_439_users_note'], $this->indexNames('issue_439_users'));
    }
}
