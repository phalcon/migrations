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

namespace Phalcon\Migrations\Db\Adapter;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Reference;

interface AdapterInterface
{
    public function addColumn(string $table, string $schema, Column $column): void;

    public function addForeignKey(string $table, string $schema, Reference $reference): void;

    public function addIndex(string $table, string $schema, Index $index): void;

    public function addPrimaryKey(string $table, string $schema, Index $index): void;

    /**
     * Attach the table to the partitioned table $parent, with the bound of
     * the partition, for example "FOR VALUES FROM (0) TO (100)" or "DEFAULT"
     * (#443)
     */
    public function attachPartition(string $table, string $schema, string $parent, string $bound): void;

    public function begin(): void;

    public function commit(): void;

    public function createTable(string $table, string $schema, array $definition): void;

    public function dropColumn(string $table, string $schema, string $column): void;

    public function dropForeignKey(string $table, string $schema, string $name): void;

    public function dropIndex(string $table, string $schema, string $name): void;

    public function dropPrimaryKey(string $table, string $schema): void;

    public function dropTable(string $table, string $schema = ''): void;

    /**
     * Drops the tables, also when they refer to each other
     */
    public function dropTables(array $tables, string $schema = ''): void;

    /**
     * Deletes all the rows of the tables, also when they refer to each other
     */
    public function emptyTables(array $tables, string $schema = ''): void;

    public function execute(string $sql, array $values = []): void;

    public function fetchAll(string $sql, array $values = []): array;

    public function fetchOne(string $sql, array $values = []): array;
    public function getConnection(): Connection;

    /**
     * The SQL of a new table, with no change to the database: "tables" (the
     * CREATE TABLE), "indexes" (the other statements of the table) and
     * "references" (the foreign keys), so that a schema can be created in
     * the order tables, then indexes, then foreign keys. PostgreSQL also gives
     * "partitions" (the attach of a partition, before the foreign keys, #443).
     *
     * @return array{tables: string[], indexes: string[], references: string[], partitions?: string[]}
     */
    public function getCreateTableSql(string $table, string $schema, array $definition): array;

    public function getCurrentSchema(): string;

    public function getTableOptions(string $schema, string $table): array;

    /**
     * True when the table can have more columns than the visible ones: the database does not show a column on
     * which the user has no right (#763). With no visible column, true when the table can exist (#767).
     *
     * @param int $visible The number of the columns of listColumns()
     */
    public function hidesColumns(string $schema, string $table, int $visible): bool;

    /** @return Column[] */
    public function listColumns(string $schema, string $table): array;

    /** @return Index[] */
    public function listIndexes(string $schema, string $table): array;

    /**
     * Each table of the schema that is a partition, with the name of its
     * partitioned table, in the order of the partition names (#443)
     *
     * @return array<string, string>
     */
    public function listPartitions(string $schema): array;

    /** @return Reference[] */
    public function listReferences(string $schema, string $table): array;

    /** @return string[] */
    public function listTables(string $schema): array;

    public function modifyColumn(string $table, string $schema, Column $new, Column $current): void;

    public function quote(string $value): string;

    public function rollback(): void;

    public function tableExists(string $table, string $schema = ''): bool;
}
