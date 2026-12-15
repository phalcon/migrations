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
use Phalcon\Migrations\Tests\Issue347Trait;

/**
 * @see https://github.com/phalcon/migrations/issues/347
 */
final class Issue347Test extends AbstractPostgresqlTestCase
{
    use Issue347Trait;

    /**
     * With no transaction, the put-back reads the referenced table of a foreign key in the schema
     * of the key: a key to a table of another schema comes back
     */
    public function testPutBackOfAKeyToATableOfAnotherSchemaAddsTheKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('DROP SCHEMA IF EXISTS "issue_347_other" CASCADE');
        $db->execute('CREATE SCHEMA "issue_347_other"');
        try {
            $db->execute('CREATE TABLE "issue_347_other"."issue_347_ref" ("id" INTEGER NOT NULL PRIMARY KEY)');
            $this->writeTable('1.0.0', 'issue_347_orders', ['id', 'ref_id'], ['ref_id' => ['issue_347_ref', 'id']]);
            $this->replaceInFile(
                '1.0.0',
                'issue_347_orders',
                "['referencedTable' =>",
                "['referencedSchema' => 'issue_347_other', 'referencedTable' =>"
            );
            $this->runVersions();
            $this->writeTable('1.1.0', 'issue_347_orders', ['id', 'ref_id']);
            $this->writeTable('1.1.0', 'issue_347_z', ['id'], [], ['up' => "throw new \\RuntimeException('No up');"]);

            [$output, $error] = $this->runVersions(['skip-transaction' => true]);

            $this->assertSame('No up', $error?->getMessage());
            $this->assertStringContainsString(
                "The foreign key 'fk_issue_347_orders_ref_id' of the table 'issue_347_orders' came back",
                $output
            );
        } finally {
            $db->execute('DROP SCHEMA IF EXISTS "issue_347_other" CASCADE');
        }
    }
}
