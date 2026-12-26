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
use Phalcon\Migrations\Tests\Issue661Trait;

use function file_get_contents;

/**
 * @see https://github.com/phalcon/migrations/issues/661
 */
final class Issue661Test extends AbstractSqliteTestCase
{
    use Issue661Trait;

    /**
     * SQLite finds the table with a name in another letter case: generate does not stop, and the file has the
     * name of the database (#729)
     */
    public function testGenerateOfANameInAnotherCaseWritesItsFile(): void
    {
        $this->createTables('issue_661_a');
        $dir = $this->getOutputDir(__FUNCTION__);

        $this->generate($dir, '1.0.0', 'ISSUE_661_A');

        $this->assertStringContainsString("'columns'", (string) file_get_contents($dir . '/1.0.0/issue_661_a.php'));
    }
}
