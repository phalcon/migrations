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

use Phalcon\Migrations\Tests\AbstractMysqlTestCase;

use function sprintf;

/**
 * A generated column: its expression and its kind (VIRTUAL or STORED)
 *
 * @see https://github.com/phalcon/migrations/issues/525
 */
final class Issue525Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_525';

    public function testListColumnsReadsTheGeneratedColumns(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $this->assertSame('(`a` * 2)', $columns['b']->getGenerated());
        $this->assertFalse($columns['b']->isStored());

        $this->assertSame('(`a` + 1)', $columns['c']->getGenerated());
        $this->assertTrue($columns['c']->isStored());
        $this->assertTrue($columns['c']->isNotNull());
        $this->assertTrue($columns['c']->isUnsigned());
        $this->assertSame('kept', $columns['c']->getComment());

        // MySQL shows a backslash before each quote and each backslash, and each byte of a
        // character that is not ASCII as a character of ISO-8859-1
        $this->assertSame(
            <<<'SQL'
            concat(`s`,_utf8mb4'it\'s',_utf8mb4'\\',_utf8mb4'é')
            SQL,
            $columns['q']->getGenerated()
        );
        $this->assertFalse($columns['q']->isStored());

        $this->assertSame('(`a` * 3)', $columns['h']->getGenerated());
        $this->assertFalse($columns['h']->isStored());

        foreach (['a', 'd'] as $name) {
            $this->assertNull($columns[$name]->getGenerated());
            $this->assertFalse($columns[$name]->isStored());
        }

        // An expression default is not a generated column
        $this->assertSame('(`a` + 1)', $columns['d']->getDefault());
        $this->assertTrue($columns['d']->isDefaultExpression());
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            sprintf(
                <<<'SQL'
                CREATE TABLE %s (
                    id INT PRIMARY KEY,
                    a  INT,
                    s  VARCHAR(20),
                    b  INT AS (a * 2) VIRTUAL,
                    c  INT UNSIGNED AS (a + 1) STORED NOT NULL COMMENT 'kept',
                    q  VARCHAR(60) AS (concat(s, 'it''s', '\\', 'é')) VIRTUAL,
                    h  INT AS (a * 3) VIRTUAL INVISIBLE,
                    d  INT DEFAULT (a + 1)
                )
                SQL,
                self::TABLE
            )
        );
    }
}
