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
use Phalcon\Migrations\Tests\Issue757Trait;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * @see https://github.com/phalcon/migrations/issues/757
 */
final class Issue757Test extends AbstractSqliteTestCase
{
    use Issue757Trait;

    /**
     * A virtual table is in the list of the tables
     */
    public function testGenerateOfAVirtualTableWritesItsFile(): void
    {
        $this->getPhalconDb()->execute('CREATE VIRTUAL TABLE issue_757_text USING fts5(note)');
        $dir = $this->getOutputDir('issue-757');

        $this->generate($dir, 'issue_757_text');

        $this->assertSame('issue_757_text.php', $this->fileNames($dir));
    }

    /**
     * SQLite finds a view with a name in another letter case. Its internal tables are not tables of the user.
     */
    #[TestWith(['ISSUE_757_VIEW'])]
    #[TestWith(['sqlite_master'])]
    public function testGenerateOfAnotherNameThatIsNoTableStops(string $name): void
    {
        $this->assertStops($name, $name);
    }
}
