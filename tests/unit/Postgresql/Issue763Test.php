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
use Phalcon\Migrations\Tests\Issue763Trait;

/**
 * @see https://github.com/phalcon/migrations/issues/763
 */
final class Issue763Test extends AbstractPostgresqlTestCase
{
    use Issue763Trait;

    /**
     * The catalog keeps a dropped column: this is not a hidden column
     */
    public function testGenerateWritesAllTheColumnsForARightOnEachColumn(): void
    {
        $this->getPhalconDb()->execute('ALTER TABLE issue_763 ADD COLUMN old INTEGER');
        $this->getPhalconDb()->execute('ALTER TABLE issue_763 DROP COLUMN old');
        $this->grant('SELECT (id, name, note)');

        $this->assertSame(3, $this->generatedColumns());
    }

    public function testGenerateWritesATableThatHasMoreColumnsInAnotherSchema(): void
    {
        $this->getPhalconDb()->execute('CREATE SCHEMA issue_763_other');
        $this->getPhalconDb()->execute('CREATE TABLE issue_763_other.issue_763 (LIKE issue_763, more INTEGER)');
        $this->grant('SELECT');

        $this->assertSame(3, $this->generatedColumns());
    }

    private function createUser(): void
    {
        $db = $this->getPhalconDb();
        $db->execute("CREATE ROLE issue_763 LOGIN NOSUPERUSER PASSWORD 'issue_763'");
        $db->execute('GRANT USAGE ON SCHEMA "' . $this->getDefaultSchema() . '" TO issue_763');
    }

    private function dropUser(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('DROP SCHEMA IF EXISTS issue_763_other CASCADE');
        if ($db->fetchOne("SELECT 1 AS found FROM pg_catalog.pg_roles WHERE rolname = 'issue_763'") !== []) {
            $db->execute('DROP OWNED BY issue_763');
            $db->execute('DROP ROLE issue_763');
        }
    }

    private function grant(string $right): void
    {
        $this->getPhalconDb()->execute('GRANT ' . $right . ' ON issue_763 TO issue_763');
    }
}
