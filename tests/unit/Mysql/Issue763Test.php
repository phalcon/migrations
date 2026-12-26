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

use PDOException;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Issue763Trait;

use function str_repeat;

/**
 * @see https://github.com/phalcon/migrations/issues/763
 */
final class Issue763Test extends AbstractMysqlTestCase
{
    use Issue763Trait;

    /**
     * Only the error for a missing right is a hidden column, for example not the error for a name that is too
     * long
     */
    public function testAnotherErrorGoesOn(): void
    {
        $this->expectException(PDOException::class);
        $this->expectExceptionMessageMatches('/1059|1103/');

        $this->getPhalconDb()->hidesColumns($_ENV['MYSQL_TEST_DB_DATABASE'], str_repeat('a', 65), 1);
    }

    /**
     * The server does not tell that the user sees all the columns
     */
    public function testGenerateStopsForARightOnEachColumn(): void
    {
        $this->grant('SELECT (id, name, note)');

        $this->assertStops('issue_763');
    }

    /**
     * The second line of the name looks like a column in the text of SHOW CREATE TABLE, also in the line of the
     * index
     */
    public function testGenerateWritesAColumnWithTwoLinesInItsName(): void
    {
        $this->getPhalconDb()->execute(
            "ALTER TABLE issue_763 ADD COLUMN `a\n  ```` b` INTEGER, ADD INDEX issue_763_b (`a\n  ```` b`)"
        );
        $this->grant('SELECT');

        $this->assertSame(4, $this->generatedColumns());
    }

    private function createUser(): void
    {
        $this->getPhalconDb()->execute("CREATE USER 'issue_763'@'%' IDENTIFIED BY 'issue_763'");
    }

    private function dropUser(): void
    {
        $this->getPhalconDb()->execute("DROP USER IF EXISTS 'issue_763'@'%'");
    }

    private function grant(string $right): void
    {
        $this->getPhalconDb()->execute(
            'GRANT ' . $right . ' ON `' . $_ENV['MYSQL_TEST_DB_DATABASE'] . "`.issue_763 TO 'issue_763'@'%'"
        );
    }
}
