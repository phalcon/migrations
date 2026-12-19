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
use Phalcon\Migrations\Exception\FailedToAddIndex;
use Phalcon\Migrations\Exception\FailedToAddPrimaryKey;
use Phalcon\Migrations\Exception\FailedToDropColumn;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Issue318Trait;
use Throwable;

use function count;
use function strlen;
use function strpos;
use function substr_count;

/**
 * MySQL has no transaction for a version: a failed version puts back the keys that it dropped
 *
 * @see https://github.com/phalcon/migrations/issues/318
 */
final class Issue318Test extends AbstractMysqlTestCase
{
    use Issue318Trait;

    /**
     * The new primary key passes; the add of the new index fails (the column b has two equal
     * values): the primary key keeps its new form, and the old index comes back
     */
    public function testChangedPrimaryKeyKeepsItsNewFormWhenAnIndexAddFails(): void
    {
        foreach (['1.0.0', '1.1.0'] as $version) {
            $this->writeTable($version, 'issue_318_users', ['id', 'code', 'a', 'b'], [], [], ['a']);
        }

        $this->replaceInFile(
            '1.1.0',
            'issue_318_users',
            "new Index('PRIMARY', ['id'], 'PRIMARY')",
            "new Index('PRIMARY', ['code'], 'PRIMARY')"
        );
        $this->replaceInFile(
            '1.1.0',
            'issue_318_users',
            "new Index('issue_318_users_a', ['a'], 'UNIQUE')",
            "new Index('issue_318_users_a', ['b'], 'UNIQUE')"
        );

        $this->assertFailedVersionGivesTheKeys(
            'issue_318_users',
            'INSERT INTO issue_318_users (id, code, a, b) VALUES (1, 10, 1, 7), (2, 20, 2, 7)',
            FailedToAddIndex::class,
            [
                'index PRIMARY'           => 'PRIMARY KEY (code)',
                'index issue_318_users_a' => 'UNIQUE (a)',
            ],
            "The index 'issue_318_users_a' of the table 'issue_318_users' came back"
        );
    }

    /**
     * The add of the first new index passes; the add of the second fails (the column d has two
     * equal values): the first index keeps its new form, and the second comes back
     */
    public function testFailedSecondIndexChangeKeepsTheFirstNewIndex(): void
    {
        foreach (['1.0.0', '1.1.0'] as $version) {
            $this->writeTable($version, 'issue_318_users', ['id', 'a', 'b', 'c', 'd'], [], [], ['a', 'c']);
        }

        $this->replaceInFile(
            '1.1.0',
            'issue_318_users',
            "new Index('issue_318_users_a', ['a'], 'UNIQUE')",
            "new Index('issue_318_users_a', ['b'], 'UNIQUE')"
        );
        $this->replaceInFile(
            '1.1.0',
            'issue_318_users',
            "new Index('issue_318_users_c', ['c'], 'UNIQUE')",
            "new Index('issue_318_users_c', ['d'], 'UNIQUE')"
        );

        $this->assertFailedVersionGivesTheKeys(
            'issue_318_users',
            'INSERT INTO issue_318_users (id, a, b, c, d) VALUES (1, 1, 1, 1, 7), (2, 2, 2, 2, 7)',
            FailedToAddIndex::class,
            [
                'index PRIMARY'           => 'PRIMARY KEY (id)',
                'index issue_318_users_a' => 'UNIQUE (b)',
                'index issue_318_users_c' => 'UNIQUE (c)',
            ],
            "The index 'issue_318_users_c' of the table 'issue_318_users' came back"
        );
    }

    /**
     * The add of the first changed foreign key passes; the add of the second fails (the column
     * other has no index): the first foreign key keeps its new form, and the second comes back
     */
    public function testFirstChangedForeignKeyKeepsItsNewFormWhenTheSecondFails(): void
    {
        foreach (['1.0.0', '1.1.0'] as $version) {
            $this->writeTable($version, 'issue_318_a_parent', ['id', 'code', 'other'], [], [], ['code']);
            $this->writeTable(
                $version,
                'issue_318_b_child',
                ['id', 'p1', 'p2'],
                ['p1' => ['issue_318_a_parent', 'id'], 'p2' => ['issue_318_a_parent', 'id']]
            );
        }

        $this->replaceInFile(
            '1.1.0',
            'issue_318_b_child',
            "'columns' => ['p1'], 'referencedColumns' => ['id']",
            "'columns' => ['p1'], 'referencedColumns' => ['code']"
        );
        $this->replaceInFile(
            '1.1.0',
            'issue_318_b_child',
            "'columns' => ['p2'], 'referencedColumns' => ['id']",
            "'columns' => ['p2'], 'referencedColumns' => ['other']"
        );

        $this->assertFailedVersionGivesTheKeys(
            'issue_318_b_child',
            '',
            FailedToAddForeignKey::class,
            [
                'foreign key fk_issue_318_b_child_p1' => '(p1) -> issue_318_a_parent (code)',
                'foreign key fk_issue_318_b_child_p2' => '(p2) -> issue_318_a_parent (id)',
                'index PRIMARY'                       => 'PRIMARY KEY (id)',
                'index fk_issue_318_b_child_p1'       => ' (p1)',
                'index fk_issue_318_b_child_p2'       => ' (p2)',
            ],
            "The index 'fk_issue_318_b_child_p2' of the table 'issue_318_b_child' came back",
            "The foreign key 'fk_issue_318_b_child_p2' of the table 'issue_318_b_child' came back"
        );
    }

    /**
     * The file of 1.1.0 drops the column parent_id and has no references: morphTable() drops the
     * foreign key of the column before the column. A check constraint uses parent_id and id, so the
     * drop of the column fails (MySQL error 3959): the column stays, and its foreign key comes back.
     */
    public function testForeignKeyOfAColumnThatStaysComesBack(): void
    {
        $this->writeTable('1.0.0', 'issue_318_a_parent', ['id']);
        $this->writeTable(
            '1.0.0',
            'issue_318_b_child',
            ['id', 'parent_id'],
            ['parent_id' => ['issue_318_a_parent', 'id']]
        );
        $this->writeTable('1.1.0', 'issue_318_a_parent', ['id']);
        $this->writeTable('1.1.0', 'issue_318_b_child', ['id']);
        $this->removeDefinitionKey('1.1.0', 'issue_318_b_child', 'references');

        $this->assertFailedVersionGivesTheKeys(
            'issue_318_b_child',
            'ALTER TABLE issue_318_b_child ADD CONSTRAINT issue_318_b_child_c CHECK (parent_id + id > 0)',
            FailedToDropColumn::class,
            [
                'foreign key fk_issue_318_b_child_parent_id' => '(parent_id) -> issue_318_a_parent (id)',
                'index PRIMARY'                              => 'PRIMARY KEY (id)',
                'index fk_issue_318_b_child_parent_id'       => ' (parent_id)',
            ],
            "The foreign key 'fk_issue_318_b_child_parent_id' of the table 'issue_318_b_child' came back"
        );
    }

    /**
     * The version changes the expression of a unique index. The morph drops the old index before
     * the column changes; the add of the new index fails (the column b has two equal values), and
     * the old index comes back with its expression (#410).
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testIndexOnAnExpressionComesBack(): void
    {
        $this->writeTable('1.0.0', 'issue_318_users', ['id', 'a', 'b'], [], [], ['a']);
        $this->writeTable('1.1.0', 'issue_318_users', ['id', 'a', 'b'], [], [], ['a']);
        $this->replaceInFile(
            '1.0.0',
            'issue_318_users',
            "['a'], 'UNIQUE'",
            "[new \\Phalcon\\Migrations\\Db\\IndexExpression('abs(`a`)')], 'UNIQUE'"
        );
        $this->replaceInFile(
            '1.1.0',
            'issue_318_users',
            "['a'], 'UNIQUE'",
            "[new \\Phalcon\\Migrations\\Db\\IndexExpression('abs(`b`)')], 'UNIQUE'"
        );

        $this->assertFailedVersionGivesTheKeys(
            'issue_318_users',
            'INSERT INTO issue_318_users (id, a, b) VALUES (1, 1, 7), (2, 2, 7)',
            FailedToAddIndex::class,
            [
                'index PRIMARY'           => 'PRIMARY KEY (id)',
                'index issue_318_users_a' => 'UNIQUE ((abs(`a`)))',
            ],
            "The index 'issue_318_users_a' of the table 'issue_318_users' came back"
        );
    }

    /**
     * The version drops the column parent_id and the two foreign keys of issue_318_b_child, then
     * the up() of issue_318_c_items fails. The foreign key of parent_id and its index cannot come
     * back: their error lines do not stop the put-back of the foreign key of owner_id, and the
     * caller gets the first error.
     */
    public function testKeyThatCannotComeBackPrintsAnErrorLine(): void
    {
        $this->writeTable('1.0.0', 'issue_318_a_parent', ['id']);
        $this->writeTable(
            '1.0.0',
            'issue_318_b_child',
            ['id', 'parent_id', 'owner_id'],
            ['parent_id' => ['issue_318_a_parent', 'id'], 'owner_id' => ['issue_318_a_parent', 'id']]
        );
        $this->writeTable('1.1.0', 'issue_318_a_parent', ['id']);
        $this->writeTable('1.1.0', 'issue_318_b_child', ['id', 'owner_id']);
        $this->writeTable('1.1.0', 'issue_318_c_items', ['id'], [], [
            'up' => "\$this->getConnection()->execute('INSERT INTO issue_318_missing VALUES (1)');",
        ]);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        [$output, $error] = $this->runVersions();

        $this->assertStringContainsString('issue_318_missing', (string) $error?->getMessage());
        $this->assertStringContainsString(
            "The foreign key 'fk_issue_318_b_child_parent_id' of the table 'issue_318_b_child' did not come back:",
            $output
        );
        $this->assertStringContainsString(
            "The index 'fk_issue_318_b_child_parent_id' of the table 'issue_318_b_child' did not come back: "
                . 'SQLSTATE[42000]',
            $output
        );
        $this->assertSame(['issue_318_a_parent'], $this->referencedTables('issue_318_b_child'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The version drops the unique index of the column a. Then up() begins a transaction, adds a
     * row and fails with the transaction open. The put-back ends that transaction with a rollback
     * first: an ALTER TABLE of MySQL commits an open transaction, and the row must not stay.
     */
    public function testOpenTransactionOfAFailedMethodEndsBeforeThePutBack(): void
    {
        $this->writeTable('1.0.0', 'issue_318_users', ['id', 'a'], [], [], ['a']);
        $this->writeTable('1.1.0', 'issue_318_users', ['id', 'a'], [], [
            'up' => "\$this->getConnection()->begin(); "
                . "\$this->getConnection()->execute('INSERT INTO issue_318_users (id, a) VALUES (10, 10)'); "
                . "throw new \\RuntimeException('stop');",
        ]);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        $before = $this->keysOf('issue_318_users');

        [, $error] = $this->runVersions();

        $this->assertSame('stop', $error?->getMessage());
        $this->assertSame([], $this->getPhalconDb()->fetchAll('SELECT id FROM issue_318_users'));
        $this->assertSame($before, $this->keysOf('issue_318_users'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The version drops the index a and then the primary key; the add of the new primary key fails
     * (the column b has two equal values). The primary key comes back first, then the index.
     */
    public function testPrimaryKeyComesBackBeforeTheIndex(): void
    {
        foreach (['1.0.0', '1.1.0'] as $version) {
            $this->writeTable($version, 'issue_318_users', ['id', 'a', 'b', 'c'], [], [], ['a']);
        }

        $this->replaceInFile(
            '1.1.0',
            'issue_318_users',
            "new Index('PRIMARY', ['id'], 'PRIMARY')",
            "new Index('PRIMARY', ['b'], 'PRIMARY')"
        );
        $this->replaceInFile(
            '1.1.0',
            'issue_318_users',
            "new Index('issue_318_users_a', ['a'], 'UNIQUE')",
            "new Index('issue_318_users_a', ['c'], 'UNIQUE')"
        );

        $this->assertFailedVersionGivesTheKeys(
            'issue_318_users',
            'INSERT INTO issue_318_users (id, a, b, c) VALUES (1, 1, 7, 1), (2, 2, 7, 2)',
            FailedToAddPrimaryKey::class,
            [
                'index PRIMARY'           => 'PRIMARY KEY (id)',
                'index issue_318_users_a' => 'UNIQUE (a)',
            ],
            "The primary key of the table 'issue_318_users' came back",
            "The index 'issue_318_users_a' of the table 'issue_318_users' came back"
        );
    }

    /**
     * Runs 1.0.0, then the insert, then 1.1.0: the version fails with the error class, with no
     * error line of the put-back, and the table has the keys. The output has the info line of
     * each key that came back, in the order of the put-back, and no other.
     *
     * @param class-string<Throwable> $errorClass
     * @param array<string, string>   $keys       As keysOf() gives them
     */
    private function assertFailedVersionGivesTheKeys(
        string $table,
        string $insert,
        string $errorClass,
        array $keys,
        string ...$cameBack
    ): void {
        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        if ($insert !== '') {
            Migration::getAdapter()->execute($insert);
        }

        [$output, $error] = $this->runVersions();

        $this->assertInstanceOf($errorClass, $error);
        $this->assertSame($keys, $this->keysOf($table));
        $this->assertSame(['1.0.0'], $this->logged());
        $this->assertStringNotContainsString('did not come back', $output);
        $this->assertSame(count($cameBack), substr_count($output, ' came back'));
        $offset = 0;
        foreach ($cameBack as $line) {
            $position = strpos($output, $line, $offset);
            $this->assertNotFalse($position, $line);
            $offset = $position + strlen($line);
        }
    }
}
