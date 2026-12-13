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

use Phalcon\Migrations\Exception\FailedToAddForeignKey;
use Phalcon\Migrations\Exception\FailedToAddPrimaryKey;
use Phalcon\Migrations\Exception\MorphDropsColumnsWithData;
use Phalcon\Migrations\Mvc\Model\Migration;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The tests of the put-back of a dropped foreign key and of a dropped primary key (MySQL,
 * PostgreSQL): a version changes a key, and the add of the new key fails after the drop of the
 * old key
 *
 * @see https://github.com/phalcon/migrations/issues/318
 */
trait Issue318Trait
{
    use Issue318IndexTrait;
    use VersionFilesTrait;

    /**
     * The new referenced column has no index and no unique constraint
     */
    #[DataProvider('modeProvider')]
    public function testFailedForeignKeyChangeKeepsTheOldForeignKey(array $options): void
    {
        $this->writeTable('1.0.0', 'issue_318_a_parent', ['id', 'code']);
        $this->writeTable(
            '1.0.0',
            'issue_318_b_child',
            ['id', 'parent_id'],
            ['parent_id' => ['issue_318_a_parent', 'id']]
        );
        $this->writeTable('1.1.0', 'issue_318_a_parent', ['id', 'code']);
        $this->writeTable(
            '1.1.0',
            'issue_318_b_child',
            ['id', 'parent_id'],
            ['parent_id' => ['issue_318_a_parent', 'code']]
        );

        $this->assertFailedVersionKeepsTheKeys($options, 'issue_318_b_child', '', FailedToAddForeignKey::class);
    }

    /**
     * The version changes the foreign key of issue_318_b_child to the column code, and the primary
     * key of issue_318_a_parent to code, which has two equal values. The foreign key to id needs
     * the primary key: the primary key comes back first.
     */
    public function testFailedPrimaryKeyChangeKeepsTheForeignKeyToIt(): void
    {
        $this->writeTable('1.0.0', 'issue_318_a_parent', ['id', 'code']);
        $this->writeTable(
            '1.0.0',
            'issue_318_b_child',
            ['id', 'parent_id'],
            ['parent_id' => ['issue_318_a_parent', 'id']]
        );
        $this->writeTable('1.1.0', 'issue_318_a_parent', ['id', 'code']);
        $this->replaceInFile(
            '1.1.0',
            'issue_318_a_parent',
            "new Index('PRIMARY', ['id'], 'PRIMARY')",
            "new Index('PRIMARY', ['code'], 'PRIMARY')"
        );
        $this->writeTable(
            '1.1.0',
            'issue_318_b_child',
            ['id', 'parent_id'],
            ['parent_id' => ['issue_318_a_parent', 'code']]
        );

        $this->assertFailedVersionKeepsTheKeys(
            ['skip-transaction' => true],
            'issue_318_b_child',
            'INSERT INTO issue_318_a_parent (id, code) VALUES (1, 7), (2, 7)',
            FailedToAddPrimaryKey::class,
            "The primary key of the table 'issue_318_a_parent' came back",
            "The foreign key 'fk_issue_318_b_child_parent_id' of the table 'issue_318_b_child' came back"
        );
    }

    /**
     * The new primary key is on the column code, which has two equal values
     */
    #[DataProvider('modeProvider')]
    public function testFailedPrimaryKeyChangeKeepsTheOldPrimaryKey(array $options): void
    {
        $this->writeTable('1.0.0', 'issue_318_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_318_users', ['id', 'code']);
        $this->replaceInFile(
            '1.1.0',
            'issue_318_users',
            "new Index('PRIMARY', ['id'], 'PRIMARY')",
            "new Index('PRIMARY', ['code'], 'PRIMARY')"
        );

        $this->assertFailedVersionKeepsTheKeys(
            $options,
            'issue_318_users',
            'INSERT INTO issue_318_users (id, code) VALUES (1, 7), (2, 7)',
            FailedToAddPrimaryKey::class
        );
    }

    /**
     * The file of 1.1.0 has no primary key, so the version drops it. Then the up() of the table
     * adds a second row with the id 1 and fails: the primary key cannot come back. The run has no
     * transaction (--skip-transaction).
     */
    public function testPrimaryKeyThatCannotComeBackPrintsAnErrorLine(): void
    {
        $this->writeTable('1.0.0', 'issue_318_users', ['id']);
        $this->writeTable('1.1.0', 'issue_318_users', ['id'], [], [
            'up' => "\$this->getConnection()->execute('INSERT INTO issue_318_users (id) VALUES (1)'); "
                . "\$this->getConnection()->execute('INSERT INTO issue_318_missing VALUES (1)');",
        ]);
        $this->replaceInFile('1.1.0', 'issue_318_users', "'primary' => true, ", '');
        $this->replaceInFile('1.1.0', 'issue_318_users', "new Index('PRIMARY', ['id'], 'PRIMARY')", '');

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        Migration::getAdapter()->execute('INSERT INTO issue_318_users (id) VALUES (1)');

        [$output, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertStringContainsString('issue_318_missing', (string) $error?->getMessage());
        $this->assertStringContainsString(
            "The primary key of the table 'issue_318_users' did not come back: SQLSTATE[23",
            $output
        );
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The first step of the version drops the foreign key of issue_318_b_orders (#438). Then the
     * check of issue_318_c_items stops the version before a change of that table: the column note
     * has data, and the version drops it (the new column label has another type, so it is not a
     * rename). The foreign key comes back.
     */
    public function testStopAfterTheFirstStepPutsBackItsForeignKeys(): void
    {
        $this->writeTable('1.0.0', 'issue_318_a_users', ['id', 'code'], [], [], ['code']);
        $this->writeTable(
            '1.0.0',
            'issue_318_b_orders',
            ['id', 'user_code'],
            ['user_code' => ['issue_318_a_users', 'code']]
        );
        $this->writeTable('1.0.0', 'issue_318_c_items', ['id', 'note']);
        $this->writeTable('1.1.0', 'issue_318_a_users', ['id', 'code'], [], [], ['code']);
        $this->writeTable('1.1.0', 'issue_318_b_orders', ['id', 'user_code']);
        $this->writeTable('1.1.0', 'issue_318_c_items', ['id', 'label']);
        $this->replaceInFile(
            '1.1.0',
            'issue_318_c_items',
            "new Column('label', ['type' => Column::TYPE_INTEGER])",
            "new Column('label', ['type' => Column::TYPE_VARCHAR, 'size' => 10])"
        );

        $this->assertFailedVersionKeepsTheKeys(
            ['skip-transaction' => true],
            'issue_318_b_orders',
            'INSERT INTO issue_318_c_items (id, note) VALUES (1, 5)',
            MorphDropsColumnsWithData::class
        );
    }
}
