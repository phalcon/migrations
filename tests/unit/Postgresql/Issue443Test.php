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
use Phalcon\Migrations\Exception\FailedToAddForeignKey;
use Phalcon\Migrations\Exception\FailedToAttachPartition;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Throwable;

use function array_keys;
use function array_map;
use function basename;
use function file_get_contents;
use function glob;
use function is_dir;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_match_all;
use function str_starts_with;
use function strpos;
use function strrpos;
use function unlink;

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
     * A partition runs after the nearest of its partitioned tables in the version, also on 3
     * levels and through a partitioned table with no file in the version, and only once. The
     * other tables keep the name order.
     */
    public function testAPartitionRunsAfterItsPartitionedTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_443_ord_m (id INT NOT NULL)');
        $db->execute('CREATE TABLE issue_443_ord_z (id INT NOT NULL) PARTITION BY RANGE (id)');
        $db->execute(
            'CREATE TABLE issue_443_ord_a PARTITION OF issue_443_ord_z FOR VALUES FROM (0) TO (100)'
            . ' PARTITION BY RANGE (id)'
        );
        $db->execute('CREATE TABLE issue_443_ord_0 PARTITION OF issue_443_ord_a FOR VALUES FROM (0) TO (50)');
        $db->execute(
            'CREATE TABLE issue_443_ord_y PARTITION OF issue_443_ord_z FOR VALUES FROM (100) TO (200)'
            . ' PARTITION BY RANGE (id)'
        );
        $db->execute('CREATE TABLE issue_443_ord_b PARTITION OF issue_443_ord_y FOR VALUES FROM (100) TO (150)');

        [$output, $error] = $this->runDir($this->getDataDir('issues/443/order'));

        $this->assertNull($error);
        preg_match_all('/up of (issue_443_ord_\w);/', $output, $matches);
        $this->assertSame(
            ['issue_443_ord_m', 'issue_443_ord_z', 'issue_443_ord_a', 'issue_443_ord_0', 'issue_443_ord_b'],
            $matches[1]
        );
    }

    /**
     * The partitioned table of a new partition does not exist: the version stops, and the
     * rollback of the transaction removes the new table
     */
    public function testAttachToAMissingTableStops(): void
    {
        [, $error] = $this->runDir($this->getDataDir('issues/443/missing'));

        $this->assertInstanceOf(FailedToAttachPartition::class, $error);
        $this->assertNotContains('issue_443_orphan', $this->tables());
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
     * The SQL export prints the attaches after the indexes and before the foreign keys
     */
    public function testExportPrintsTheAttachBetweenTheIndexesAndTheForeignKeys(): void
    {
        $this->createSchema();
        $dir = $this->generateAll('1.0.0');

        ob_start();
        try {
            Migrations::export([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$dir],
                'tableName'     => '@',
                'version'       => '1.0.0',
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        $lastIndex   = strrpos($output, 'CREATE INDEX');
        $firstAttach = strpos($output, 'ATTACH PARTITION');
        $firstKey    = strpos($output, 'FOREIGN KEY');
        $this->assertNotFalse($lastIndex);
        $this->assertNotFalse($firstAttach);
        $this->assertNotFalse($firstKey);
        $this->assertLessThan($firstAttach, $lastIndex);
        $this->assertLessThan($firstKey, $firstAttach);
    }

    /**
     * The list of the partitions is read only when export-data-from-tables has tables
     */
    public function testGenerateListsThePartitionsOnlyForExportDataFromTables(): void
    {
        $this->createSchema();

        $plain  = $this->generateVerbose('1.0.0', []);
        $export = $this->generateVerbose('1.1.0', ['exportDataFromTables' => ['issue_443_orders']]);

        $this->assertStringNotContainsString('partition_name', $plain);
        $this->assertStringContainsString('partition_name', $export);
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
     * A later version with only a new partition file creates the partition and attaches it to
     * the partitioned table that exists
     */
    public function testLaterVersionAttachesANewPartition(): void
    {
        $this->createSchema();
        $dir = $this->generateAll('1.0.0');

        // The DEFAULT partition has only the row 500
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_443_orders_p3 PARTITION OF issue_443_orders FOR VALUES FROM (200) TO (300)'
        );
        $after = $this->snapshot();
        $this->generateAll('1.1.0');
        foreach (glob($dir . '/1.1.0/*') ?: [] as $file) {
            if (basename($file) !== 'issue_443_orders_p3.php') {
                unlink($file);
            }
        }

        $this->dropSchema();
        [, $first] = $this->runDir($dir, ['version' => '1.0.0']);
        [, $error] = $this->runDir($dir);

        $this->assertNull($first);
        $this->assertNull($error);
        $this->assertSame($after, $this->snapshot());
    }

    /**
     * A later version adds a column, an index and a primary key to a partitioned table. The
     * name of a partition comes before the name of the partitioned table.
     */
    public function testLaterVersionChangesAPartitionedTableInAnyNameOrder(): void
    {
        $dir   = $this->generateTwoVersions();
        $after = $this->snapshot();

        $this->dropSchema();
        [, $first] = $this->runDir($dir, ['version' => '1.0.0']);
        [, $error] = $this->runDir($dir);

        $this->assertNull($first);
        $this->assertNull($error);
        $this->assertSame($after, $this->snapshot());
    }

    /**
     * A morph with no version of run() attaches each new partition at once
     */
    public function testMorphTableWithNoVersionAttachesANewPartitionAtOnce(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_443_alone (id INT NOT NULL) PARTITION BY RANGE (id)');
        Migration::setup(static::getMigrationsConfig());

        $ranges = ['issue_443_alone_p1' => '(0) TO (100)', 'issue_443_alone_p2' => '(100) TO (200)'];
        foreach ($ranges as $table => $range) {
            (new MigrationFake())->morphTable($table, [
                'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
                'options' => [
                    'PARTITION_OF'    => 'issue_443_alone',
                    'PARTITION_BOUND' => 'FOR VALUES FROM ' . $range,
                ],
            ]);
        }

        $this->assertSame(
            ['issue_443_alone_p1' => 'issue_443_alone', 'issue_443_alone_p2' => 'issue_443_alone'],
            $db->listPartitions($this->getDefaultSchema())
        );
    }

    /**
     * An old file of a partitioned table has no indexes and no column comments: the morph now sees
     * the indexes and the comments of the table, and drops the indexes that are not the primary
     * key, and the comments
     */
    public function testOldFileOfAPartitionedTableDropsItsIndexAndItsComment(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_443_old (id INT, code INT, PRIMARY KEY (id)) PARTITION BY RANGE (id)');
        $db->execute('CREATE INDEX issue_443_old_code_idx ON issue_443_old (code)');
        $db->execute("COMMENT ON COLUMN issue_443_old.code IS 'The code'");

        [, $error] = $this->runDir($this->getDataDir('issues/443/old'));

        $this->assertNull($error);
        $this->assertSame(
            ['issue_443_old_pkey'],
            array_keys($db->listIndexes($this->getDefaultSchema(), 'issue_443_old'))
        );
        $this->assertNull(
            $db->fetchOne(
                "SELECT col_description(attrelid, attnum) AS comment FROM pg_catalog.pg_attribute
                 WHERE attrelid = 'issue_443_old'::regclass AND attname = 'code'"
            )['comment']
        );
    }

    /**
     * A partition of a partitioned table in export-data-from-tables gets the code of always, also
     * with oncreate: on one level and on two levels (#493)
     */
    public function testOncreateWritesTheAlwaysCodeForAPartitionOfAListedTable(): void
    {
        $this->createSchema();

        $dir = $this->generateAll('1.0.0', [
            'exportData'           => 'oncreate',
            'exportDataFromTables' => ['issue_443_orders'],
        ]);
        $this->generateAll('1.1.0', ['exportData' => 'always']);

        foreach (['issue_443_a_orders_p1', 'issue_443_orders_p2a'] as $partition) {
            $this->assertSame(
                (string) file_get_contents($dir . '/1.1.0/' . $partition . '.php'),
                (string) file_get_contents($dir . '/1.0.0/' . $partition . '.php')
            );
        }
    }

    /**
     * The rollback of the later version runs the partitioned table before its partitions too
     */
    public function testRollbackOfALaterVersionWorksInAnyNameOrder(): void
    {
        $dir = $this->generateTwoVersions();

        $this->dropSchema();
        [, $initial] = $this->runDir($dir, ['version' => '1.0.0']);
        $first       = $this->snapshot();
        [, $forward] = $this->runDir($dir);
        $second      = $this->snapshot();
        [, $error]   = $this->runDir($dir, ['version' => '1.0.0']);

        $this->assertNull($initial);
        $this->assertNull($forward);
        $this->assertNotSame($first, $second);
        $this->assertNull($error);
        $this->assertSame($first, $this->snapshot());
    }

    /**
     * On a database without the tables, the run creates the partitioned tables, attaches the
     * partitions and loads the rows of the partitions
     */
    public function testRunOnADatabaseWithoutTheTablesMakesThePartitions(): void
    {
        $this->createSchema();
        $before = $this->snapshot();
        $dir    = $this->generateAll('1.0.0', ['exportData' => 'oncreate']);

        $this->dropSchema();
        [, $error] = $this->runDir($dir);

        $this->assertNull($error);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(3, $this->rowCount('issue_443_orders'));
        $this->assertSame(2, $this->rowCount('issue_443_events'));
    }

    public function testRunOnTheSameDatabaseChangesNothing(): void
    {
        $this->createSchema();
        $before = $this->snapshot();
        $dir    = $this->generateAll('1.0.0');

        [, $error] = $this->runDir($dir);

        $this->assertNull($error);
        $this->assertSame($before, $this->snapshot());
    }

    /**
     * With no transaction, the new partition that is not attached goes, so that the next run
     * creates and attaches it again
     */
    public function testSkipTransactionDropsANewPartitionThatIsNotAttached(): void
    {
        $dir = $this->getDataDir('issues/443/missing');

        [, $error] = $this->runDir($dir, ['skip-transaction' => true]);

        $this->assertInstanceOf(FailedToAttachPartition::class, $error);
        $this->assertNotContains('issue_443_orphan', $this->tables());

        $this->getPhalconDb()->execute('CREATE TABLE issue_443_missing (id INT NOT NULL) PARTITION BY RANGE (id)');
        [, $error] = $this->runDir($dir, ['skip-transaction' => true]);

        $this->assertNull($error);
        $this->assertSame(
            ['issue_443_orphan' => 'issue_443_missing'],
            $this->getPhalconDb()->listPartitions($this->getDefaultSchema())
        );
    }

    /**
     * With no transaction, a partition that is attached stays when a foreign key stops the
     * version later
     */
    public function testSkipTransactionKeepsAnAttachedPartitionAfterALaterError(): void
    {
        [, $error] = $this->runDir($this->getDataDir('issues/443/attached'), ['skip-transaction' => true]);

        $this->assertInstanceOf(FailedToAddForeignKey::class, $error);
        $this->assertSame(
            ['issue_443_fk_orders_p1' => 'issue_443_fk_orders'],
            $this->getPhalconDb()->listPartitions($this->getDefaultSchema())
        );
    }

    /**
     * A partitioned table with a serial key, a column comment, a partition name before its own
     * name, a sub-partition, a DEFAULT partition, a LIST partition with a quote, and a foreign
     * key to the partitioned table
     */
    private function createSchema(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_443_customers (id INT PRIMARY KEY)');
        $db->execute(
            'CREATE TABLE issue_443_orders (id SERIAL, customer_id INT, PRIMARY KEY (id),'
            . ' CONSTRAINT fk_issue_443_orders_customer FOREIGN KEY (customer_id)'
            . ' REFERENCES issue_443_customers (id)) PARTITION BY RANGE (id)'
        );
        $db->execute('CREATE INDEX issue_443_orders_customer_idx ON issue_443_orders (customer_id)');
        $db->execute("COMMENT ON COLUMN issue_443_orders.customer_id IS 'The customer'");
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

    private function dropSchema(): void
    {
        foreach ($this->tables() as $table) {
            if (str_starts_with($table, 'issue_443_')) {
                $this->getPhalconDb()->execute('DROP TABLE IF EXISTS "' . $table . '" CASCADE');
            }
        }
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

    /**
     * Version 1.0.0: a partitioned table with no primary key and two partitions, the first
     * name before the name of the partitioned table. Version 1.1.0: a new column, an index
     * and a primary key on the partitioned table.
     */
    private function generateTwoVersions(): string
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_443_orders (id INT NOT NULL, customer_id INT) PARTITION BY RANGE (id)');
        $db->execute(
            'CREATE TABLE issue_443_a_orders_p1 PARTITION OF issue_443_orders FOR VALUES FROM (0) TO (100)'
        );
        $db->execute(
            'CREATE TABLE issue_443_orders_p2 PARTITION OF issue_443_orders FOR VALUES FROM (100) TO (200)'
        );
        $dir = $this->generateAll('1.0.0');

        $db->execute('ALTER TABLE issue_443_orders ADD COLUMN status INT');
        $db->execute('CREATE INDEX issue_443_orders_status_idx ON issue_443_orders (status)');
        $db->execute('ALTER TABLE issue_443_orders ADD PRIMARY KEY (id)');
        $this->generateAll('1.1.0');

        return $dir;
    }

    /**
     * The output of generate with the SQL that it sends
     */
    private function generateVerbose(string $version, array $options): string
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
                'verbose'       => true,
                'version'       => $version,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    private function rowCount(string $table): int
    {
        return (int) $this->getPhalconDb()->fetchOne('SELECT COUNT(*) AS n FROM "' . $table . '"')['n'];
    }

    /**
     * @return array{0: string, 1: ?Throwable}
     */
    private function runDir(string $dir, array $options = []): array
    {
        $error = null;
        ob_start();
        try {
            Migrations::run($options + [
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => [$dir],
                'migrationsInDb' => true,
            ]);
        } catch (Throwable $exception) {
            $error = $exception;
        } finally {
            $output = (string) ob_get_clean();
        }

        return [$output, $error];
    }

    /**
     * The tables of the test: the kind, the partitioned table, the bound, the columns, the
     * indexes and the foreign keys of the user
     */
    private function snapshot(): array
    {
        $db     = $this->getPhalconDb();
        $schema = ['schema' => $this->getDefaultSchema()];

        return [
            'tables'  => $db->fetchAll(
                "SELECT c.relname, c.relkind, p.relname AS parent, pg_get_expr(c.relpartbound, c.oid) AS bound
                 FROM   pg_catalog.pg_class c
                 JOIN   pg_catalog.pg_namespace n ON n.oid = c.relnamespace
                 LEFT JOIN pg_catalog.pg_inherits i ON i.inhrelid = c.oid AND c.relispartition
                 LEFT JOIN pg_catalog.pg_class p    ON p.oid = i.inhparent
                 WHERE  n.nspname = :schema
                 AND    c.relkind IN ('r', 'p')
                 AND    c.relname LIKE 'issue\\_443\\_%'
                 ORDER BY c.relname",
                $schema
            ),
            'columns' => $db->fetchAll(
                "SELECT table_name, column_name, data_type, is_nullable, column_default,
                        col_description(format('%I.%I', table_schema, table_name)::regclass, ordinal_position::int)
                        AS comment
                 FROM   information_schema.columns
                 WHERE  table_schema = :schema
                 AND    table_name LIKE 'issue\\_443\\_%'
                 ORDER BY table_name, ordinal_position",
                $schema
            ),
            'indexes' => $db->fetchAll(
                "SELECT t.relname AS table_name, i.relname AS index_name
                 FROM   pg_catalog.pg_index ix
                 JOIN   pg_catalog.pg_class i     ON i.oid = ix.indexrelid
                 JOIN   pg_catalog.pg_class t     ON t.oid = ix.indrelid
                 JOIN   pg_catalog.pg_namespace n ON n.oid = t.relnamespace
                 WHERE  n.nspname = :schema
                 AND    t.relname LIKE 'issue\\_443\\_%'
                 ORDER BY 1, 2",
                $schema
            ),
            'keys'    => $db->fetchAll(
                "SELECT t.relname AS table_name, con.conname
                 FROM   pg_catalog.pg_constraint con
                 JOIN   pg_catalog.pg_class t     ON t.oid = con.conrelid
                 JOIN   pg_catalog.pg_namespace n ON n.oid = t.relnamespace
                 WHERE  n.nspname = :schema
                 AND    con.contype = 'f'
                 AND    con.conparentid = 0
                 AND    t.relname LIKE 'issue\\_443\\_%'
                 ORDER BY 1, 2",
                $schema
            ),
        ];
    }

    /**
     * @return string[]
     */
    private function tables(): array
    {
        return $this->getPhalconDb()->listTables($this->getDefaultSchema());
    }
}
