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

use function array_map;
use function basename;
use function file_get_contents;
use function glob;
use function is_dir;
use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * PostgreSQL partitioned tables in generate and run
 *
 * @see https://github.com/phalcon/migrations/issues/443
 */
final class Issue443Test extends AbstractPostgresqlTestCase
{
    protected function tearDown(): void
    {
        $this->removeDir($this->getOutputPath('issue-443'));

        parent::tearDown();
    }

    /**
     * The name of a partitioned table in export-data-from-tables exports the data of its partitions
     */
    public function testExportDataFromAPartitionedTableWritesTheDataOfItsPartitions(): void
    {
        $this->createSchema();

        $dir = $this->generateAll('1.0.0', ['exportDataFromTables' => ['issue_443_orders']]);

        $this->assertSame(
            ['issue_443_a_orders_p1.dat', 'issue_443_orders_def.dat', 'issue_443_orders_p2a.dat'],
            $this->dataFiles($dir . '/1.0.0')
        );
    }

    /**
     * A partitioned table has no rows of its own: its partitions have them
     */
    public function testGenerateWritesNoDataForAPartitionedTable(): void
    {
        $this->createSchema();

        $dir = $this->generateAll('1.0.0', ['exportData' => 'oncreate']);

        $this->assertSame(
            [
                'issue_443_a_orders_p1.dat',
                'issue_443_customers.dat',
                'issue_443_events_a.dat',
                'issue_443_orders_def.dat',
                'issue_443_orders_p2a.dat',
                'issue_443_payments.dat',
            ],
            $this->dataFiles($dir . '/1.0.0')
        );
        $this->assertStringNotContainsString(
            'batchInsert',
            (string) file_get_contents($dir . '/1.0.0/issue_443_orders.php')
        );
    }

    public function testGenerateWritesThePartitionOptions(): void
    {
        $this->createSchema();

        $dir = $this->generateAll('1.0.0');

        $orders = (string) file_get_contents($dir . '/1.0.0/issue_443_orders.php');
        $this->assertStringContainsString("'PARTITION_BY' => 'RANGE (id)'", $orders);
        $this->assertStringContainsString("'issue_443_orders_pkey'", $orders);
        $this->assertStringContainsString("'issue_443_orders_customer_idx'", $orders);

        $partition = (string) file_get_contents($dir . '/1.0.0/issue_443_a_orders_p1.php');
        $this->assertStringContainsString("'PARTITION_OF' => 'issue_443_orders'", $partition);
        $this->assertStringContainsString("'PARTITION_BOUND' => 'FOR VALUES FROM (0) TO (100)'", $partition);

        $this->assertStringNotContainsString(
            'PARTITION',
            (string) file_get_contents($dir . '/1.0.0/issue_443_customers.php')
        );
    }

    /**
     * A partitioned table with a partition name before its own name, a
     * sub-partition, a DEFAULT partition, a LIST partition with a quote, and a
     * foreign key to the partitioned table
     */
    private function createSchema(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_443_customers (id INT PRIMARY KEY)');
        $db->execute(
            'CREATE TABLE issue_443_orders (id INT, customer_id INT, PRIMARY KEY (id),'
            . ' CONSTRAINT fk_issue_443_orders_customer FOREIGN KEY (customer_id)'
            . ' REFERENCES issue_443_customers (id)) PARTITION BY RANGE (id)'
        );
        $db->execute('CREATE INDEX issue_443_orders_customer_idx ON issue_443_orders (customer_id)');
        $db->execute(
            'CREATE TABLE issue_443_a_orders_p1 PARTITION OF issue_443_orders FOR VALUES FROM (0) TO (100)'
        );
        $db->execute(
            'CREATE TABLE issue_443_orders_p2 PARTITION OF issue_443_orders'
            . ' FOR VALUES FROM (100) TO (200) PARTITION BY HASH (id)'
        );
        $db->execute(
            'CREATE TABLE issue_443_orders_p2a PARTITION OF issue_443_orders_p2'
            . ' FOR VALUES WITH (MODULUS 1, REMAINDER 0)'
        );
        $db->execute('CREATE TABLE issue_443_orders_def PARTITION OF issue_443_orders DEFAULT');
        $db->execute('CREATE TABLE issue_443_events (id INT, kind TEXT) PARTITION BY LIST (kind)');
        $db->execute(
            "CREATE TABLE issue_443_events_a PARTITION OF issue_443_events FOR VALUES IN ('a', 'it''s')"
        );
        $db->execute(
            'CREATE TABLE issue_443_payments (id INT PRIMARY KEY, order_id INT,'
            . ' CONSTRAINT fk_issue_443_payments_order FOREIGN KEY (order_id)'
            . ' REFERENCES issue_443_orders (id))'
        );

        $db->execute('INSERT INTO issue_443_customers VALUES (1)');
        $db->execute('INSERT INTO issue_443_orders VALUES (5, 1), (150, 1), (500, 1)');
        $db->execute("INSERT INTO issue_443_events VALUES (1, 'a'), (2, 'it''s')");
        $db->execute('INSERT INTO issue_443_payments VALUES (1, 5)');
    }

    /**
     * @return string[]
     */
    private function dataFiles(string $dir): array
    {
        return array_map(
            static fn (string $file): string => basename($file),
            glob($dir . '/*.dat') ?: []
        );
    }

    /**
     * Generate all the tables into the output folder of the test. A second
     * version goes into the same folder.
     */
    private function generateAll(string $version, array $options = []): string
    {
        $dir = $this->getOutputPath('issue-443');
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
                'tableName'     => '@',
                'version'       => $version,
            ]);
        } finally {
            ob_end_clean();
        }

        return $dir;
    }
}
