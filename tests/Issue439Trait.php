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

use Phalcon\Migrations\Mvc\Model\Migration;

/**
 * The tests of the drop of a column with an index, on each database: the column and its index go,
 * and the table has the indexes of the file
 *
 * @see https://github.com/phalcon/migrations/issues/439
 */
trait Issue439Trait
{
    use VersionFilesTrait;

    /**
     * The index of the file has the other column of the index of the table
     */
    public function testVersionDropsAColumnOfAnIndexOfTwoColumns(): void
    {
        $this->writeTable('1.0.0', 'issue_439_users', ['id', 'code', 'note'], [], [], ['code']);
        $this->replaceInFile(
            '1.0.0',
            'issue_439_users',
            "new Index('issue_439_users_code', ['code'], 'UNIQUE')",
            "new Index('issue_439_users_pair', ['code', 'note'])"
        );
        $this->writeTable('1.1.0', 'issue_439_users', ['id', 'note'], [], [], ['code']);
        $this->replaceInFile(
            '1.1.0',
            'issue_439_users',
            "new Index('issue_439_users_code', ['code'], 'UNIQUE')",
            "new Index('issue_439_users_pair', ['note'])"
        );

        [, $error] = $this->runVersions();

        $indexes = Migration::getAdapter()->listIndexes((string) Migration::getSchema(), 'issue_439_users');

        $this->assertNull($error);
        $this->assertSame(['id', 'note'], $this->columnNames('issue_439_users'));
        $this->assertSame(['note'], $indexes['issue_439_users_pair']->getColumns());
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    public function testVersionDropsAColumnWithAPlainIndex(): void
    {
        $this->writeTable('1.0.0', 'issue_439_users', ['id', 'code'], [], [], ['code']);
        $this->replaceInFile('1.0.0', 'issue_439_users', "['code'], 'UNIQUE'", "['code'], ''");
        $this->writeTable('1.1.0', 'issue_439_users', ['id']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['id'], $this->columnNames('issue_439_users'));
        $this->assertNotContains('issue_439_users_code', $this->indexNames('issue_439_users'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    public function testVersionDropsAColumnWithAUniqueIndex(): void
    {
        $this->writeTable('1.0.0', 'issue_439_users', ['id', 'code'], [], [], ['code']);
        $this->writeTable('1.1.0', 'issue_439_users', ['id']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['id'], $this->columnNames('issue_439_users'));
        $this->assertNotContains('issue_439_users_code', $this->indexNames('issue_439_users'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }
}
