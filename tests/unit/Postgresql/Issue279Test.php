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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function ob_end_clean;
use function ob_start;
use function sprintf;

/**
 * The tables of an extension (for example spatial_ref_sys of PostGIS) are not
 * tables of the user. The test adds a table to the extension plpgsql.
 *
 * @see https://github.com/phalcon/migrations/issues/279
 */
final class Issue279Test extends AbstractPostgresqlTestCase
{
    public function testCleanKeepsTheTablesOfAnExtension(): void
    {
        $this->createTables();
        try {
            ob_start();
            try {
                Migrations::clean([
                    'config'         => static::getMigrationsConfig(),
                    'directory'      => $this->getOutputDir('issue-279-pg'),
                    'migrationsInDb' => true,
                ]);
            } finally {
                ob_end_clean();
            }

            $tables = $this->getPhalconDb()->listTables($this->getDefaultSchema());
            $this->assertNotContains('issue_279_user', $tables);
            $this->assertTrue($this->getPhalconDb()->tableExists('issue_279_extension', $this->getDefaultSchema()));
        } finally {
            $this->releaseExtensionTable();
        }
    }

    public function testListTablesLeavesOutTheTablesOfAnExtension(): void
    {
        $this->createTables();
        try {
            $tables = $this->getPhalconDb()->listTables($this->getDefaultSchema());
        } finally {
            $this->releaseExtensionTable();
        }

        $this->assertSame(['issue_279_user'], $tables);
    }

    /**
     * A table of the user, and a table of the extension plpgsql
     */
    private function createTables(): void
    {
        $db     = $this->getPhalconDb();
        $schema = $this->getDefaultSchema();
        foreach (['issue_279_user', 'issue_279_extension'] as $table) {
            $db->createTable($table, $schema, [
                'columns' => [
                    new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                ],
            ]);
        }

        $db->execute(sprintf('ALTER EXTENSION plpgsql ADD TABLE "%s"."issue_279_extension"', $schema));
    }

    /**
     * The schema of the test can be dropped only when no extension owns its tables
     */
    private function releaseExtensionTable(): void
    {
        $this->getPhalconDb()->execute(
            sprintf('ALTER EXTENSION plpgsql DROP TABLE "%s"."issue_279_extension"', $this->getDefaultSchema())
        );
    }
}
