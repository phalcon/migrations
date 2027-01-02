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
use Phalcon\Migrations\Tests\Issue767Trait;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * @see https://github.com/phalcon/migrations/issues/767
 */
final class Issue767Test extends AbstractPostgresqlTestCase
{
    use Issue767Trait;

    /**
     * The user sees no table, but the cause is not a database with no table (#782)
     */
    public function testGenerateStopsForAListWithNoRightOnATable(): void
    {
        $this->assertStops('issue_767_b');
    }

    /**
     * A table can have no column
     */
    #[TestWith(['ALTER TABLE issue_767_b DROP COLUMN id'])]
    #[TestWith(['DROP TABLE issue_767_b', 'CREATE TABLE issue_767_b (id INTEGER) PARTITION BY RANGE (id)'])]
    public function testGenerateStopsForEachKindOfTable(string ...$sql): void
    {
        $this->grant('issue_767_a');

        $this->assertStops('@', ...$sql);
    }

    /**
     * The catalog shows each table to each user. A sequence with the name of the dropped table is not a table.
     */
    #[TestWith([null])]
    #[TestWith(['CREATE SEQUENCE issue_767_b'])]
    #[TestWith(['CREATE VIEW issue_767_b AS SELECT 1 AS id'])]
    #[TestWith(['CREATE MATERIALIZED VIEW issue_767_b AS SELECT 1 AS id'])]
    public function testGenerateWritesTheDropFileOfADroppedTable(?string $sql): void
    {
        $this->grant('issue_767_a');

        $this->assertWritesTheDropFile($sql);
    }

    private function createUser(): void
    {
        $db = $this->getPhalconDb();
        $db->execute("CREATE ROLE issue_767 LOGIN NOSUPERUSER PASSWORD 'issue_767'");
        $db->execute('GRANT USAGE ON SCHEMA "' . $this->getDefaultSchema() . '" TO issue_767');
    }

    private function dropUser(): void
    {
        $db = $this->getPhalconDb();
        if ($db->fetchOne("SELECT 1 AS found FROM pg_catalog.pg_roles WHERE rolname = 'issue_767'") !== []) {
            $db->execute('DROP OWNED BY issue_767');
            $db->execute('DROP ROLE issue_767');
        }
    }

    private function grant(string $table): void
    {
        $this->getPhalconDb()->execute("GRANT SELECT ON {$table} TO issue_767");
    }
}
