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

use function array_map;
use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_replace;
use function sprintf;

/**
 * An identity column is an auto increment column: the file has the flag, and a table that the run
 * makes has a sequence on the column
 *
 * @see https://github.com/phalcon/migrations/issues/535
 */
final class Issue535Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_535';

    public function testGenerateWritesTheAutoIncrement(): void
    {
        $this->createTable();

        $this->generate(__FUNCTION__);

        $code = (string) file_get_contents($this->getOutputPath(__FUNCTION__) . '/1.0.0/' . self::TABLE . '.php');
        $this->assertMatchesRegularExpression("/'id',\s*\[[^\]]*'autoIncrement' => true/", $code);
        $this->assertMatchesRegularExpression("/'n',\s*\[[^\]]*'autoIncrement' => true/", $code);
        $this->assertMatchesRegularExpression("/'s',\s*\[[^\]]*'autoIncrement' => true/", $code);
        $this->assertDoesNotMatchRegularExpression("/'p',\s*\[[^\]]*'autoIncrement'/", $code);
        $this->assertStringNotContainsString("'default' =>", $code);
    }

    public function testListColumnsGivesTheAutoIncrementOfAnIdentity(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::TABLE);

        $this->assertSame(
            [
                'id' => [true, null],
                'n'  => [true, null],
                's'  => [true, null],
                'p'  => [false, null],
                'v'  => [false, null],
            ],
            array_map(
                static fn(Column $column): array => [$column->isAutoIncrement(), $column->getDefault()],
                $columns
            )
        );
    }

    /**
     * A partitioned table with an identity key: the made tables have a sequence, and a row gets
     * the next value through the partitioned table and in the partition
     */
    public function testRunCreatesPartitionedTableWithASerialKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE issue_535_part (id INTEGER GENERATED ALWAYS AS IDENTITY, k INTEGER NOT NULL,'
            . ' PRIMARY KEY (id, k)) PARTITION BY RANGE (k)'
        );
        $db->execute('CREATE TABLE issue_535_part_1 PARTITION OF issue_535_part FOR VALUES FROM (0) TO (100)');
        $this->generate(__FUNCTION__, 'issue_535_part,issue_535_part_1');
        $db->execute('DROP TABLE issue_535_part');

        $first = $this->runMigration(__FUNCTION__);

        $this->assertStringContainsString('"id" SERIAL', $first);
        $db->execute('INSERT INTO issue_535_part (k) VALUES (1)');
        $db->execute('INSERT INTO issue_535_part_1 (k) VALUES (2)');
        $this->assertSame(
            [['id' => 1, 'k' => 1], ['id' => 2, 'k' => 2]],
            $db->fetchAll('SELECT id, k FROM issue_535_part ORDER BY id')
        );

        $db->execute('DELETE FROM phalcon_migrations');
        $this->assertStringNotContainsString('ALTER', $this->runMigration(__FUNCTION__));
    }

    /**
     * The serial column starts at 1: the options of the identity (START WITH 100 on n) are not
     * kept
     */
    public function testRunCreatesTableWithSerialColumns(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $db = $this->getPhalconDb();
        $db->dropTable(self::TABLE, $this->getDefaultSchema());

        $first = $this->runMigration(__FUNCTION__);

        $this->assertStringContainsString('"id" SERIAL', $first);
        $this->assertSame(
            [
                ['name' => 'id', 'type' => 'integer', 'nullable' => 'NO', 'identity' => 'NO', 'serial' => true],
                ['name' => 'n', 'type' => 'bigint', 'nullable' => 'NO', 'identity' => 'NO', 'serial' => true],
                ['name' => 's', 'type' => 'smallint', 'nullable' => 'NO', 'identity' => 'NO', 'serial' => true],
                ['name' => 'p', 'type' => 'integer', 'nullable' => 'YES', 'identity' => 'NO', 'serial' => false],
                ['name' => 'v', 'type' => 'text', 'nullable' => 'YES', 'identity' => 'NO', 'serial' => false],
            ],
            $this->describeTable()
        );
        $db->execute(sprintf("INSERT INTO %s (v) VALUES ('a')", self::TABLE));
        $this->assertSame(
            ['id' => 1, 'n' => 1, 's' => 1],
            $db->fetchOne(sprintf('SELECT id, n, s FROM %s', self::TABLE))
        );

        $db->execute('DELETE FROM phalcon_migrations');
        $this->assertStringNotContainsString('ALTER COLUMN', $this->runMigration(__FUNCTION__));
    }

    /**
     * A file of an earlier version has no autoIncrement on the live identity columns: the run
     * sends no SQL for them, and they stay identity columns
     */
    public function testRunOfAnOldFileChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $file = $this->getOutputPath(__FUNCTION__) . '/1.0.0/' . self::TABLE . '.php';
        $code = (string) preg_replace(
            "/\s*'autoIncrement' => true,/",
            '',
            (string) file_get_contents($file),
            -1,
            $count
        );
        $this->assertSame(3, $count);
        file_put_contents($file, $code);
        $expected = $this->describeTable();

        $first = $this->runMigration(__FUNCTION__);
        $this->getPhalconDb()->execute('DELETE FROM phalcon_migrations');
        $second = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER', $first);
        $this->assertStringNotContainsString('ALTER', $second);
        $this->assertSame($expected, $this->describeTable());
    }

    /**
     * A table that a run of an earlier version made from the file has plain columns: the morph
     * adds the sequences, as for a new table (#522)
     */
    public function testRunOfTheFileOnAPlainColumnAddsTheSequences(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $db = $this->getPhalconDb();
        $db->dropTable(self::TABLE, $this->getDefaultSchema());
        $db->execute(
            sprintf(
                'CREATE TABLE %s (id INTEGER NOT NULL PRIMARY KEY, n BIGINT NOT NULL, s SMALLINT NOT NULL,'
                . ' p INTEGER, v TEXT)',
                self::TABLE
            )
        );
        $db->execute(sprintf('INSERT INTO %s (id, n, s) VALUES (4, 100, 6)', self::TABLE));

        $this->runMigration(__FUNCTION__);

        $this->assertSame(
            [
                ['name' => 'id', 'type' => 'integer', 'nullable' => 'NO', 'identity' => 'NO', 'serial' => true],
                ['name' => 'n', 'type' => 'bigint', 'nullable' => 'NO', 'identity' => 'NO', 'serial' => true],
                ['name' => 's', 'type' => 'smallint', 'nullable' => 'NO', 'identity' => 'NO', 'serial' => true],
                ['name' => 'p', 'type' => 'integer', 'nullable' => 'YES', 'identity' => 'NO', 'serial' => false],
                ['name' => 'v', 'type' => 'text', 'nullable' => 'YES', 'identity' => 'NO', 'serial' => false],
            ],
            $this->describeTable()
        );
        $db->execute(sprintf("INSERT INTO %s (v) VALUES ('a')", self::TABLE));
        $this->assertSame(
            ['id' => 5, 'n' => 101, 's' => 7],
            $db->fetchOne(sprintf("SELECT id, n, s FROM %s WHERE v = 'a'", self::TABLE))
        );
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $expected = $this->describeTable();

        $first = $this->runMigration(__FUNCTION__);
        $this->getPhalconDb()->execute('DELETE FROM phalcon_migrations');
        $second = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER COLUMN', $first);
        $this->assertStringNotContainsString('ALTER COLUMN', $second);
        $this->assertSame($expected, $this->describeTable());
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            sprintf(
                <<<'SQL'
                CREATE TABLE %s (
                    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                    n  BIGINT GENERATED BY DEFAULT AS IDENTITY (START WITH 100),
                    s  SMALLINT GENERATED BY DEFAULT AS IDENTITY,
                    p  INTEGER,
                    v  TEXT
                )
                SQL,
                self::TABLE
            )
        );
    }

    /**
     * The type, the null flag, the identity and the serial default of each column, from the server
     */
    private function describeTable(): array
    {
        return $this->getPhalconDb()->fetchAll(
            sprintf(
                "SELECT column_name AS name, data_type AS type, is_nullable AS nullable,
                        is_identity AS identity,
                        COALESCE(column_default, '') LIKE 'nextval(%%' AS serial
                 FROM information_schema.columns
                 WHERE table_schema = '%s' AND table_name = '%s'
                 ORDER BY ordinal_position",
                $this->getDefaultSchema(),
                self::TABLE
            )
        );
    }

    private function generate(string $name, string $tables = self::TABLE): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($name),
                'tableName'     => $tables,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The output of the run, with the SQL that it sends
     */
    private function runMigration(string $name): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath($name),
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }
}
