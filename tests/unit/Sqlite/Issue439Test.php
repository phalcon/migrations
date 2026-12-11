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
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Issue439Trait;

use function strpos;

/**
 * SQLite cannot drop a column that an index has: the package drops the indexes of the column
 * first, and the morph adds again the indexes of the file
 *
 * @see https://github.com/phalcon/migrations/issues/439
 */
final class Issue439Test extends AbstractSqliteTestCase
{
    use Issue439Trait;

    /**
     * An index with a part on an expression stays (#391): the drop of its column fails as before
     */
    public function testIndexWithAnExpressionStopsTheDropOfItsColumn(): void
    {
        $this->writeTable('1.0.0', 'issue_439_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_439_users', ['id']);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        Migration::getAdapter()->execute('CREATE INDEX issue_439_users_expr ON issue_439_users (code, abs(id))');

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropColumn::class, $error);
        $this->assertSame(['id', 'code'], $this->columnNames('issue_439_users'));
        $this->assertContains('issue_439_users_expr', $this->indexNames('issue_439_users'));
        $this->assertSame(['1.0.0'], $this->logged());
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
    }
}
