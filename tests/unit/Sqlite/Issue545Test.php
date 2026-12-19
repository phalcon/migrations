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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;

use function file_get_contents;
use function ob_get_clean;
use function ob_start;

/**
 * The data of a table with a generated column: PRAGMA table_info does not give the generated
 * column, but SELECT * gives it. The data file has only the fields of batchInsert().
 *
 * @see https://github.com/phalcon/migrations/issues/545
 */
final class Issue545Test extends AbstractSqliteTestCase
{
    private const DIR = 'sqlite-test/issue-545';

    protected function setUp(): void
    {
        parent::setUp();

        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE "issue_545" ("id" INTEGER PRIMARY KEY, "a" INTEGER, "b" INTEGER AS ("a" * 2) VIRTUAL)'
        );
        $db->execute('INSERT INTO "issue_545" ("id", "a") VALUES (1, 5), (2, 7)');
    }

    public function testGenerateWritesNoDataOfAGeneratedColumn(): void
    {
        $this->generate();

        $this->assertSame(
            "1,5\n2,7\n",
            file_get_contents($this->getOutputPath(self::DIR . '/1.0.0/issue_545.dat'))
        );
    }

    /**
     * The table has its generated column and no rows: the run loads the data file
     */
    public function testRunLoadsTheDataIntoTheTable(): void
    {
        $this->generate();
        $db = $this->getPhalconDb();
        $db->execute('DELETE FROM "issue_545"');

        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => [$this->getOutputPath(self::DIR)],
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_get_clean();
        }

        $this->assertEquals(
            [['id' => 1, 'a' => 5, 'b' => 10], ['id' => 2, 'a' => 7, 'b' => 14]],
            $db->fetchAll('SELECT "id", "a", "b" FROM "issue_545" ORDER BY "id"')
        );
    }

    /**
     * Generate version 1.0.0 of the table, with the data
     */
    private function generate(): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$this->getOutputPath(self::DIR)],
                'tableName'     => 'issue_545',
                'version'       => '1.0.0',
                'exportData'    => 'always',
            ]);
        } finally {
            ob_get_clean();
            Migrations::resetStorage();
        }
    }
}
