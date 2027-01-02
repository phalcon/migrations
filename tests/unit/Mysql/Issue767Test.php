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
use PHPUnit\Framework\Attributes\TestWith;

/**
 * @see https://github.com/phalcon/migrations/issues/767
 */
final class Issue767Test extends AbstractMysqlTestCase
{
    use Issue767Trait;

    /**
     * The server refuses such a name, also for a user with all the rights: the table cannot exist
     */
    #[TestWith(['issue_767 '])]
    #[TestWith(['issue_767_a_name_of_more_than_64_characters_that_the_server_does_not_permit'])]
    public function testATableWithANameThatTheServerDoesNotPermitIsNotHidden(string $table): void
    {
        $this->assertFalse($this->getPhalconDb()->hidesColumns($_ENV['MYSQL_TEST_DB_DATABASE'], $table, 0));
    }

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

    /**
     * The user sees no table, but the cause is not a database with no table (#782)
     */
    public function testGenerateStopsForAListWithNoRightOnATable(): void
    {
        $this->getPhalconDb()->execute(
            'GRANT EXECUTE ON `' . $_ENV['MYSQL_TEST_DB_DATABASE'] . "`.* TO 'issue_767'@'%'"
        );

        $this->assertStops('issue_767_b');
    }

    /**
     * The view has the name of the dropped table
     */
    public function testGenerateWritesTheDropFileForAViewThatTheUserSees(): void
    {
        $this->grant('*');

        try {
            $this->assertWritesTheDropFile('CREATE VIEW issue_767_b AS SELECT 1 AS id');
        } finally {
            $this->getPhalconDb()->execute('DROP VIEW IF EXISTS issue_767_b');
        }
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
