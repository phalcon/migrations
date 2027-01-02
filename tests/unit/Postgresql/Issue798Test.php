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
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

use function ob_end_clean;
use function ob_start;
use function str_contains;

/**
 * PDO replaces a ? with $1 in a statement that it prepares: the operator ? of JSONB stopped the run. Before PHP 8.4, it
 * also replaced a ? in a text that has \' before it, with no message.
 *
 * @see https://github.com/phalcon/migrations/issues/798
 */
final class Issue798Test extends AbstractPostgresqlTestCase
{
    use VersionFilesTrait;

    /**
     * A text in SQL: a\'s ? b :c ?? d
     */
    private const TEXT = "'a\\''s ? b :c ?? d'";

    /**
     * @return array<string, array{0: string, 1: string, 2?: string}> The column of each version, and the comment
     */
    public static function columnProvider(): array
    {
        $operator = "('{\"a\": 1}'::jsonb ? 'a')";

        return [
            'an expression with ?'     => [
                "BOOLEAN GENERATED ALWAYS AS (j ? 'a') STORED",
                "BOOLEAN GENERATED ALWAYS AS (j ? 'b') STORED",
            ],
            'an expression with ?|'    => [
                "BOOLEAN GENERATED ALWAYS AS (j ? 'a') STORED",
                "BOOLEAN GENERATED ALWAYS AS (j ?| ARRAY['a', 'b']) STORED",
            ],
            'an expression with ?&'    => [
                "BOOLEAN GENERATED ALWAYS AS (j ? 'a') STORED",
                "BOOLEAN GENERATED ALWAYS AS (j ?& ARRAY['a', 'b']) STORED",
            ],
            'an expression with a text' => [
                "TEXT GENERATED ALWAYS AS ('a') STORED",
                'TEXT GENERATED ALWAYS AS (' . self::TEXT . ') STORED',
            ],
            'a default with ?'         => ['BOOLEAN DEFAULT false', 'BOOLEAN DEFAULT ' . $operator],
            'a default with a text'    => ['TEXT', 'TEXT DEFAULT ' . self::TEXT],
            'a comment'                => ['TEXT', 'TEXT', self::TEXT],
        ];
    }

    /**
     * PostgreSQL 12 and later accepts an expression in a bound
     */
    public function testAttachPartitionKeepsTheOperatorOfTheBound(): void
    {
        $adapter = Migration::getAdapter();
        $adapter->execute('CREATE TABLE issue_798 (b BOOLEAN) PARTITION BY LIST (b)');
        $adapter->execute('CREATE TABLE issue_798_p (b BOOLEAN)');

        $adapter->attachPartition(
            'issue_798_p',
            (string) Migration::getSchema(),
            'issue_798',
            "FOR VALUES IN ('{\"a\": 1}'::jsonb ? 'a')"
        );

        $this->assertSame('FOR VALUES IN (true)', $this->bound());
    }

    public function testAttachPartitionKeepsTheTexts(): void
    {
        $adapter = Migration::getAdapter();
        $adapter->getConnection()->executeDdl(
            'CREATE TABLE issue_798 (v TEXT, k TEXT DEFAULT ' . self::TEXT
            . ", b BOOLEAN DEFAULT ('{\"a\": 1}'::jsonb ? 'a')) PARTITION BY LIST (v)"
        );
        $adapter->execute('CREATE TABLE issue_798_p (v TEXT, k TEXT, b BOOLEAN)');

        $adapter->attachPartition(
            'issue_798_p',
            (string) Migration::getSchema(),
            'issue_798',
            'FOR VALUES IN (' . self::TEXT . ')'
        );

        $this->assertSame($this->column('issue_798', 'k'), $this->column('issue_798_p', 'k'));
        $this->assertSame($this->column('issue_798', 'b'), $this->column('issue_798_p', 'b'));
        $this->assertSame('FOR VALUES IN (' . self::TEXT . ')', $this->bound());
    }

    /**
     * The next version adds the column
     */
    #[DataProvider('columnProvider')]
    public function testRunAddsTheColumn(string $first, string $column, string $comment = 'NULL'): void
    {
        $this->assertVersionsMakeTheTable('', ', k ' . $column, $comment);
    }

    /**
     * The next version changes the column
     */
    #[DataProvider('columnProvider')]
    public function testRunChangesTheColumn(string $first, string $column, string $comment = 'NULL'): void
    {
        $version = (int) Migration::getAdapter()->getConnection()->fetchValue('SHOW server_version_num');
        if ($version < 170000 && str_contains($column, 'GENERATED')) {
            $this->markTestSkipped('SET EXPRESSION needs PostgreSQL 17');
        }

        $this->assertVersionsMakeTheTable(', k ' . $first, ', k ' . $column, $comment);
    }

    /**
     * generate writes a file for each of the two states of the table, and a run of the two versions on a new database
     * makes the second one
     */
    private function assertVersionsMakeTheTable(string $first, string $second, string $comment): void
    {
        $this->createTable($first);
        $this->generate('1.0.0');
        Migration::getAdapter()->execute('DROP TABLE issue_798');
        $this->createTable($second);
        Migration::getAdapter()->getConnection()->executeDdl('COMMENT ON COLUMN issue_798.k IS ' . $comment);
        $this->generate('1.0.1');
        $expected = $this->column('issue_798', 'k');
        Migration::getAdapter()->execute('DROP TABLE issue_798');

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame($expected, $this->column('issue_798', 'k'));
    }

    private function bound(): string
    {
        return Migration::getAdapter()->fetchOne(
            "SELECT pg_get_expr(relpartbound, oid) AS bound FROM pg_class WHERE oid = 'issue_798_p'::regclass"
        )['bound'];
    }

    /**
     * The type, the default or the expression, and the comment of the column
     *
     * @return array<string, mixed>
     */
    private function column(string $table, string $column): array
    {
        return Migration::getAdapter()->fetchOne(
            'SELECT format_type(a.atttypid, a.atttypmod) AS type, a.attgenerated AS generated,'
            . ' pg_get_expr(d.adbin, d.adrelid) AS expression, col_description(a.attrelid, a.attnum) AS comment'
            . ' FROM pg_attribute a LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum'
            . ' WHERE a.attrelid = CAST(:table AS regclass) AND a.attname = :column',
            ['table' => $table, 'column' => $column]
        );
    }

    private function createTable(string $column): void
    {
        Migration::getAdapter()->getConnection()->executeDdl(
            'CREATE TABLE issue_798 (id INTEGER NOT NULL PRIMARY KEY, j JSONB' . $column . ')'
        );
    }

    private function generate(string $version): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->dir,
                'tableName'     => 'issue_798',
                'version'       => $version,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
