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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function array_keys;
use function file_get_contents;
use function ob_end_clean;
use function ob_start;
use function substr_count;

/**
 * A foreign key to a partitioned table: generate writes it one time, and the morph does not see
 * the internal foreign keys that PostgreSQL adds for the partitions
 *
 * @see https://github.com/phalcon/migrations/issues/437
 */
final class Issue437Test extends AbstractPostgresqlTestCase
{
    protected function tearDown(): void
    {
        $this->removeDir($this->getOutputPath('issue-437'));

        parent::tearDown();
    }

    public function testGenerateWritesOneForeignKeyToAPartitionedTable(): void
    {
        $this->createPartitionedParent();
        $this->runFixture(['version' => '1.0.0']);

        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir('issue-437'),
                'tableName'     => 'issue_437_child',
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }

        $file = (string) file_get_contents($this->getOutputPath('issue-437') . '/1.0.0/issue_437_child.php');

        $this->assertSame(1, substr_count($file, 'new Reference('));
        $this->assertStringContainsString("'fk_issue_437_child_parent_id'", $file);
    }

    /**
     * The morph of 1.1.0 does not drop the internal foreign keys of the partitions
     */
    public function testLaterVersionKeepsAForeignKeyToAPartitionedTable(): void
    {
        $this->createPartitionedParent();
        $this->runFixture();

        $this->assertSame(
            ['fk_issue_437_child_parent_id'],
            array_keys($this->getPhalconDb()->listReferences($this->getDefaultSchema(), 'issue_437_child'))
        );
    }

    /**
     * The package does not make partitioned tables: SQL makes issue_437_parent with two
     * partitions
     */
    private function createPartitionedParent(): void
    {
        $schema = '"' . $this->getDefaultSchema() . '"';
        $db     = $this->getPhalconDb();

        $db->execute("CREATE TABLE {$schema}.issue_437_parent (id INT, PRIMARY KEY (id)) PARTITION BY RANGE (id)");
        $db->execute(
            "CREATE TABLE {$schema}.issue_437_parent_p1 PARTITION OF {$schema}.issue_437_parent"
            . ' FOR VALUES FROM (0) TO (100)'
        );
        $db->execute(
            "CREATE TABLE {$schema}.issue_437_parent_p2 PARTITION OF {$schema}.issue_437_parent"
            . ' FOR VALUES FROM (100) TO (200)'
        );
    }

    /**
     * Runs the versions of tests/_data/issues/437, with the database log
     */
    private function runFixture(array $options = []): void
    {
        ob_start();
        try {
            Migrations::run($options + [
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getDataDir('issues/437'),
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
