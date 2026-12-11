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
use Phalcon\Migrations\Tests\Issue438Trait;

/**
 * PostgreSQL drops the foreign keys of a version before the tables of the version, in the
 * version transaction
 *
 * @see https://github.com/phalcon/migrations/issues/438
 */
final class Issue438Test extends AbstractPostgresqlTestCase
{
    use Issue438Trait;

    /**
     * A foreign key to a table of another schema keeps its columns: the column renames of the
     * table with the same name in the version do not change it
     */
    public function testRenameDoesNotChangeAForeignKeyToAnotherSchema(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('DROP SCHEMA IF EXISTS "issue_438_other" CASCADE');
        $db->execute('CREATE SCHEMA "issue_438_other"');
        try {
            $db->execute(
                'CREATE TABLE "issue_438_other"."issue_438_a_users" '
                . '("id" INTEGER NOT NULL PRIMARY KEY, "code" INTEGER UNIQUE)'
            );
            $this->writeTable('1.0.0', 'issue_438_a_users', ['id', 'code'], [], [], ['code']);
            $this->writeTable('1.1.0', 'issue_438_a_users', ['id', 'ref_code'], [], [], ['ref_code']);
            $this->replaceInFile(
                '1.1.0',
                'issue_438_a_users',
                "'issue_438_a_users_ref_code'",
                "'issue_438_a_users_code'"
            );
            foreach (['1.0.0', '1.1.0'] as $version) {
                $this->writeTable(
                    $version,
                    'issue_438_b_orders',
                    ['id', 'user_code'],
                    ['user_code' => ['issue_438_a_users', 'code']]
                );
                $this->replaceInFile(
                    $version,
                    'issue_438_b_orders',
                    "['referencedTable' =>",
                    "['referencedSchema' => 'issue_438_other', 'referencedTable' =>"
                );
            }

            [, $error] = $this->runVersions(['version' => '1.0.0']);

            $this->assertNull($error);

            [$output, $error] = $this->runVersions(['verbose' => true]);

            $this->assertNull($error);
            $this->assertStringNotContainsString('fk_issue_438_b_orders_user_code', $output);
        } finally {
            $db->execute('DROP SCHEMA IF EXISTS "issue_438_other" CASCADE');
        }
    }
}
