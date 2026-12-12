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
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Issue318Trait;
use Throwable;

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
            ]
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
            ]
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
            ]
        );
    }

    /**
     * Runs 1.0.0, then the insert, then 1.1.0: the version fails with the error class, with no
     * error line of the put-back, and the table has the keys
     *
     * @param class-string<Throwable> $errorClass
     * @param array<string, string>   $keys       As keysOf() gives them
     */
    private function assertFailedVersionGivesTheKeys(
        string $table,
        string $insert,
        string $errorClass,
        array $keys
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
    }
}
