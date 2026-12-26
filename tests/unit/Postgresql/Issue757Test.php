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

namespace Phalcon\Migrations\Tests\Unit\Postgresql;

use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Issue757Trait;

/**
 * @see https://github.com/phalcon/migrations/issues/757
 */
final class Issue757Test extends AbstractPostgresqlTestCase
{
    use Issue757Trait;

    /**
     * generate of all the tables leaves out a foreign table and a table of an extension (#279)
     */
    public function testGenerateOfAForeignTableStops(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE FOREIGN DATA WRAPPER issue_757_wrapper');
        try {
            $db->execute('CREATE SERVER issue_757_server FOREIGN DATA WRAPPER issue_757_wrapper');
            $db->execute('CREATE FOREIGN TABLE issue_757_foreign (id INTEGER) SERVER issue_757_server');

            $this->assertStops('issue_757_foreign', 'issue_757_foreign');
        } finally {
            $db->execute('DROP FOREIGN DATA WRAPPER issue_757_wrapper CASCADE');
        }
    }

    public function testGenerateOfAPartitionedTableAndAPartitionWritesTheirFiles(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_757_p (id INTEGER NOT NULL) PARTITION BY RANGE (id)');
        $db->execute('CREATE TABLE issue_757_p1 PARTITION OF issue_757_p FOR VALUES FROM (0) TO (100)');
        $dir = $this->getOutputDir('issue-757');

        $this->generate($dir, 'issue_757_p,issue_757_p1');

        $this->assertSame('issue_757_p.php issue_757_p1.php', $this->fileNames($dir));
    }

    public function testGenerateOfATableOfAnExtensionStops(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_757_extension (id INTEGER)');
        $db->execute('ALTER EXTENSION plpgsql ADD TABLE issue_757_extension');
        try {
            $this->assertStops('issue_757_extension', 'issue_757_extension');
        } finally {
            // The schema of the test can be dropped only when no extension owns its tables
            $db->execute('ALTER EXTENSION plpgsql DROP TABLE issue_757_extension');
        }
    }
}
