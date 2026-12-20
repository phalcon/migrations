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

use Phalcon\Migrations\Exception\TableNameNotAFileName;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;

use function ob_end_clean;
use function ob_start;

/**
 * Generate makes the name of a file from the name of a table: a name with "/" stops generate
 * before it writes a file
 *
 * @see https://github.com/phalcon/migrations/issues/558
 */
final class Issue558Test extends AbstractSqliteTestCase
{
    /**
     * The table issue_558 comes first in the list (ORDER BY name): generate writes its data file
     * when it does not stop before the first table
     */
    public function testGenerateStopsOnAPathInTheNameOfATable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE "issue_558" (id INTEGER PRIMARY KEY)');
        $db->execute('INSERT INTO "issue_558" (id) VALUES (1)');
        $db->execute('CREATE TABLE "issue_558/sub" (id INTEGER PRIMARY KEY)');
        $db->execute('INSERT INTO "issue_558/sub" (id) VALUES (1)');
        $dir = $this->getOutputDir('sqlite-test/issue-558');

        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
                'tableName'     => '@',
                'version'       => '1.0.0',
                'exportData'    => 'always',
            ]);
            $this->fail('Generate must stop');
        } catch (TableNameNotAFileName $exception) {
            $this->assertSame(
                "The name of the table 'issue_558/sub' cannot be a file name: it has '/', '\\' or a NUL "
                . "byte, or it is '.' or '..'. Rename the table, or leave it out of generate.",
                $exception->getMessage()
            );
        } finally {
            ob_end_clean();
        }

        $this->assertDirectoryDoesNotExist($dir . '/1.0.0');
    }
}
