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

use Phalcon\Migrations\Tests\AbstractSqliteTestCase;

/**
 * AUTOINCREMENT is read only when it is not in text, a quoted name or a comment.
 *
 * @see https://github.com/phalcon/migrations/issues/586
 */
final class Issue586Test extends AbstractSqliteTestCase
{
    public function testAutoIncrementWithQuoteInName(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_586_a ("it\'s" TEXT DEFAULT \'x\', id INTEGER PRIMARY KEY AUTOINCREMENT, y TEXT DEFAULT \'z\')'
        );

        $this->assertTrue($this->getPhalconDb()->listColumns('', 'issue_586_a')['id']->isAutoIncrement());
    }

    public function testAutoIncrementWithQuoteInComment(): void
    {
        $this->getPhalconDb()->execute(
            "CREATE TABLE issue_586_b (a TEXT, -- don't\n id INTEGER PRIMARY KEY AUTOINCREMENT, y TEXT DEFAULT 'z')"
        );

        $this->assertTrue($this->getPhalconDb()->listColumns('', 'issue_586_b')['id']->isAutoIncrement());
    }

    public function testAutoIncrementInBlockCommentDoesNotCount(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_586_c (id INTEGER PRIMARY KEY /* AUTOINCREMENT */, y TEXT)'
        );

        $this->assertFalse($this->getPhalconDb()->listColumns('', 'issue_586_c')['id']->isAutoIncrement());
    }

    public function testAutoIncrementInQuotedNameDoesNotCount(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_586_d (id INTEGER PRIMARY KEY, "AUTOINCREMENT" TEXT)'
        );

        $this->assertFalse($this->getPhalconDb()->listColumns('', 'issue_586_d')['id']->isAutoIncrement());
    }
}
