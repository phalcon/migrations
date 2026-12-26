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

use Phalcon\Migrations\Exception\DatabaseTableNotVisible;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Issue767Trait;

/**
 * @see https://github.com/phalcon/migrations/issues/767
 */
final class Issue767Test extends AbstractMysqlTestCase
{
    use Issue767Trait;

    /**
     * The server does not tell such a user if a table exists
     */
    public function testGenerateStopsForADroppedTableWithARightOnTheOtherTable(): void
    {
        $this->grant('issue_767_a');
        $dir = $this->filesOfTheOwner();
        $this->getPhalconDb()->execute('DROP TABLE issue_767_b');

        $this->expectException(DatabaseTableNotVisible::class);

        $this->generate($dir, '1.0.1', '@', 'issue_767');
    }

    public function testGenerateWritesTheDropFileWithARightOnTheDatabase(): void
    {
        $this->grant('*');

        $this->assertWritesTheDropFile();
    }

    private function createUser(): void
    {
        $this->getPhalconDb()->execute("CREATE USER 'issue_767'@'%' IDENTIFIED BY 'issue_767'");
    }

    private function dropUser(): void
    {
        $this->getPhalconDb()->execute("DROP USER IF EXISTS 'issue_767'@'%'");
    }

    private function grant(string $table): void
    {
        $this->getPhalconDb()->execute(
            'GRANT SELECT ON `' . $_ENV['MYSQL_TEST_DB_DATABASE'] . "`.{$table} TO 'issue_767'@'%'"
        );
    }
}
