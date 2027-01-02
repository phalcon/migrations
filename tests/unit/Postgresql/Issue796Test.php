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

use Phalcon\Migrations\Exception\FailedToDropColumn;
use Phalcon\Migrations\Exception\FailedToDropIndex;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function array_merge;
use function copy;
use function count;
use function file_get_contents;
use function mkdir;
use function ob_get_clean;
use function ob_start;
use function preg_match_all;
use function putenv;
use function substr_count;

/**
 * A migration file cannot have an EXCLUDE constraint: generate prints its SQL, and the morph keeps it
 *
 * @see https://github.com/phalcon/migrations/issues/796
 */
final class Issue796Test extends AbstractPostgresqlTestCase
{
    use VersionFilesTrait;

    private const ROLE = 'issue_796_role';

    /**
     * @return array<string, array{string}>
     */
    public static function constraintProvider(): array
    {
        return [
            'an expression'    => ['CONSTRAINT issue_796_ex EXCLUDE USING gist (int4range(a, b) WITH &&)'],
            'a column'         => ['CONSTRAINT issue_796_ex EXCLUDE USING btree (room WITH =)'],
            'a condition'      => ['CONSTRAINT issue_796_ex EXCLUDE USING btree (room WITH =) WHERE (a > 0)'],
            'a deferred check' => [
                'CONSTRAINT issue_796_ex EXCLUDE USING btree (room WITH =) DEFERRABLE INITIALLY DEFERRED',
            ],
            'a name in quotes' => ['CONSTRAINT "Issue ""796" EXCLUDE USING btree (room WITH =)'],
            'a number as name' => ['CONSTRAINT "796" EXCLUDE USING btree (room WITH =)'],
            'two constraints'  => [
                'CONSTRAINT issue_796_ex EXCLUDE USING btree (room WITH =),'
                . ' CONSTRAINT issue_796_ey EXCLUDE USING gist (int4range(a, b) WITH &&)',
            ],
        ];
    }

    /**
     * afterCreateTable() is the place for the SQL: it runs on a new database, not on a table that has the constraint
     */
    public function testAfterCreateTableAddsTheConstraint(): void
    {
        $this->createTable('CONSTRAINT issue_796_ex EXCLUDE USING btree (room WITH =)');
        $expected = $this->constraints();
        $this->writeTable('1.0.0', 'issue_796', ['id', 'a', 'b', 'room'], [], [
            'afterCreateTable' => '$this->getConnection()->execute('
                . "'ALTER TABLE \"issue_796\" ADD CONSTRAINT \"issue_796_ex\" EXCLUDE USING btree (room WITH =)');",
        ]);

        [, $first]  = $this->runVersions();
        $original   = $this->constraints();
        Migration::getAdapter()->execute('DROP TABLE issue_796, phalcon_migrations');
        [, $second] = $this->runVersions();

        $this->assertNull($first);
        $this->assertSame($expected, $original);
        $this->assertNull($second);
        $this->assertSame($expected, $this->constraints());
    }

    /**
     * A user with no right on the schema can read the catalog: generate works, as for the other parts of the table
     */
    public function testGenerateNeedsNoRightOnTheSchema(): void
    {
        $this->createTable('CONSTRAINT issue_796_ex EXCLUDE USING btree (room WITH =)');
        $this->dropRole();
        $db = $this->getPhalconDb();
        $db->execute('CREATE ROLE ' . self::ROLE . " LOGIN NOSUPERUSER PASSWORD '" . self::ROLE . "'");
        $db->execute('GRANT SELECT ON issue_796 TO ' . self::ROLE);

        try {
            $output = $this->generate('issue_796', ['username' => self::ROLE, 'password' => self::ROLE]);
        } finally {
            // Close the connection of the role before its drop
            Migration::setup(static::getMigrationsConfig());
            $this->dropRole();
        }

        $this->assertCount(1, $this->statements($output));
        $this->assertSame(['issue_796_pkey'], $this->indexNamesOfTheFile());
    }

    /**
     * PostgreSQL 11, and a later version with this setting, shows a number with only a part of its digits (#788)
     */
    public function testGeneratePrintsAllTheDigits(): void
    {
        $this->createTable(
            'CONSTRAINT issue_796_ex EXCLUDE USING btree (room WITH =)'
            . " WHERE (a::double precision > '0.30000000000000004'::double precision)"
        );

        putenv('PGOPTIONS=-c extra_float_digits=0');
        try {
            $output = $this->generate();
        } finally {
            putenv('PGOPTIONS');
        }

        // PostgreSQL 11 shows 0.300000000000000044, which is the same number
        $this->assertStringContainsString("> '0.30000000000000004", $this->statements($output)[0]);
    }

    /**
     * The file, a run on a new database and the SQL of the line give the same table. The next version with the same
     * file changes nothing.
     */
    #[DataProvider('constraintProvider')]
    public function testGeneratePrintsTheSqlOfTheConstraint(string $constraint): void
    {
        $this->createTable($constraint);
        $expected = $this->constraints();

        $output = $this->generate();
        $this->assertSame(['issue_796_pkey'], $this->indexNamesOfTheFile());
        $statements = $this->statements($output);
        $this->assertCount(count($expected), $statements);
        $this->assertStringStartsWith('ALTER TABLE "issue_796" ADD CONSTRAINT "', $statements[0]);

        $adapter = Migration::getAdapter();
        $adapter->execute('DROP TABLE issue_796');
        [, $first] = $this->runVersions();
        $this->assertNull($first);
        $this->assertSame([], $this->constraints());
        foreach ($statements as $statement) {
            Migration::getAdapter()->execute($statement);
        }

        $this->assertSame($expected, $this->constraints());

        mkdir($this->dir . '/1.0.1');
        copy($this->dir . '/1.0.0/issue_796.php', $this->dir . '/1.0.1/issue_796.php');
        [$output, $second] = $this->runVersions(['verbose' => true]);
        // A new connection prints no statements
        Migration::setup(static::getMigrationsConfig());

        $this->assertNull($second);
        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('"issue_796"', $output);
        $this->assertSame($expected, $this->constraints());
    }

    /**
     * The constraint of a partition comes from its partitioned table: one line is sufficient
     */
    public function testGeneratePrintsTheSqlOfThePartitionedTable(): void
    {
        $adapter = Migration::getAdapter();
        if ((int) $adapter->getConnection()->fetchValue('SHOW server_version_num') < 170000) {
            $this->markTestSkipped('EXCLUDE on a partitioned table needs PostgreSQL 17');
        }

        $adapter->execute(
            'CREATE TABLE issue_796 (room INTEGER, CONSTRAINT issue_796_ex EXCLUDE USING btree (room WITH =))'
            . ' PARTITION BY RANGE (room)'
        );
        $adapter->execute('CREATE TABLE issue_796_p PARTITION OF issue_796 FOR VALUES FROM (1) TO (10)');
        $adapter->execute('ALTER TABLE issue_796_p ADD CONSTRAINT issue_796_own EXCLUDE USING btree (room WITH =)');
        $expected = $this->constraints();
        $names    = $this->indexNames('issue_796_p');

        $output     = $this->generate('issue_796,issue_796_p');
        $statements = $this->statements($output);
        $this->assertCount(2, $statements);
        $this->assertSame(2, substr_count($output, 'a migration file cannot have it'));

        $adapter->execute('DROP TABLE issue_796');
        [, $error] = $this->runVersions();
        $this->assertNull($error);
        foreach ($statements as $statement) {
            Migration::getAdapter()->execute($statement);
        }

        $this->assertSame($expected, $this->constraints());
        $this->assertSame($names, $this->indexNames('issue_796_p'));
    }

    /**
     * A usual index with the parts of the constraint stays in the file
     */
    public function testGenerateWritesAUsualIndex(): void
    {
        $this->createTable('CONSTRAINT issue_796_ex EXCLUDE USING btree (room WITH =)');
        Migration::getAdapter()->execute('CREATE INDEX issue_796_ix ON issue_796 (room)');

        $output = $this->generate();

        $this->assertSame(['issue_796_ix', 'issue_796_pkey'], $this->indexNamesOfTheFile());
        $this->assertCount(1, $this->statements($output));
    }

    /**
     * A UNIQUE constraint is an index in the file
     */
    public function testGenerateWritesNoLineForAUniqueConstraint(): void
    {
        $this->createTable('CONSTRAINT issue_796_un UNIQUE (room)');

        $output = $this->generate();

        $this->assertStringNotContainsString('a migration file cannot have it', $output);
        $this->assertSame(['issue_796_pkey', 'issue_796_un'], $this->indexNamesOfTheFile());
    }

    /**
     * PostgreSQL drops the constraint with its column
     */
    public function testRunDropsTheColumnOfTheConstraint(): void
    {
        $this->createTable('CONSTRAINT issue_796_ex EXCLUDE USING btree (room WITH =)');
        $this->writeTable('1.0.0', 'issue_796', ['id', 'a', 'b']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['id', 'a', 'b'], $this->columnNames('issue_796'));
        $this->assertSame([], $this->constraints());
    }

    /**
     * The file does not have the constraint: it stays, and the run prints no line. Another index goes, as before.
     */
    #[DataProvider('constraintProvider')]
    public function testRunKeepsTheConstraint(string $constraint): void
    {
        $this->createTable($constraint);
        $expected = $this->constraints();
        $names    = $this->indexNames('issue_796');
        Migration::getAdapter()->execute('CREATE INDEX issue_796_ix ON issue_796 (room)');
        $this->writeTable('1.0.0', 'issue_796', ['id', 'a', 'b', 'room']);

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertStringNotContainsString('the morph drops it', $output);
        $this->assertSame($expected, $this->constraints());
        $this->assertSame($names, $this->indexNames('issue_796'));
    }

    /**
     * PostgreSQL refuses the drop of a column that an expression of the constraint uses: the error names the constraint
     */
    public function testRunStopsForAColumnInAnExpressionOfTheConstraint(): void
    {
        $this->createTable('CONSTRAINT issue_796_ex EXCLUDE USING gist (int4range(a, b) WITH &&)');
        $expected = $this->constraints();
        $this->writeTable('1.0.0', 'issue_796', ['id', 'a', 'room']);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropColumn::class, $error);
        $this->assertStringContainsString('constraint issue_796_ex on table issue_796', $error->getMessage());
        $this->assertSame($expected, $this->constraints());
    }

    /**
     * The file has another index with the name of the constraint: PostgreSQL refuses the drop of its index
     */
    public function testRunStopsForAnIndexWithTheNameOfTheConstraint(): void
    {
        $this->createTable('CONSTRAINT issue_796_ex EXCLUDE USING btree (room WITH =)');
        $expected = $this->constraints();
        $this->writeTable('1.0.0', 'issue_796', ['id', 'a', 'b', 'room']);
        $this->replaceInFile(
            '1.0.0',
            'issue_796',
            "'PRIMARY')]",
            "'PRIMARY'), new Index('issue_796_ex', ['room', 'a'])]"
        );

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropIndex::class, $error);
        $this->assertSame($expected, $this->constraints());
    }

    /**
     * When an earlier version makes the table with the plain index of an old file, up() of the new version adds the
     * constraint: on a new database and on a database that has the constraint
     */
    public function testUpAddsTheConstraintInALaterVersion(): void
    {
        $this->createTable('CONSTRAINT issue_796_ex EXCLUDE USING btree (room WITH =)');
        $expected = $this->constraints();
        $columns  = ['id', 'a', 'b', 'room'];
        $this->writeTable('1.0.0', 'issue_796', $columns);
        $this->replaceInFile(
            '1.0.0',
            'issue_796',
            "'PRIMARY')]",
            "'PRIMARY'), new Index('issue_796_ex', ['room'])]"
        );
        $this->writeTable('1.0.1', 'issue_796', $columns, [], [
            'up' => "\$this->getConnection()->execute('ALTER TABLE issue_796 DROP CONSTRAINT IF EXISTS issue_796_ex');"
                . " \$this->getConnection()->execute('ALTER TABLE issue_796"
                . " ADD CONSTRAINT issue_796_ex EXCLUDE USING btree (room WITH =)');",
        ]);

        [, $first]  = $this->runVersions();
        $original   = $this->constraints();
        Migration::getAdapter()->execute('DROP TABLE issue_796, phalcon_migrations');
        [, $second] = $this->runVersions();

        $this->assertNull($first);
        $this->assertSame($expected, $original);
        $this->assertNull($second);
        $this->assertSame($expected, $this->constraints());
    }

    /**
     * The EXCLUDE constraints of the schema
     *
     * @return string[]
     */
    private function constraints(): array
    {
        return array_column(Migration::getAdapter()->fetchAll(
            "SELECT c.conrelid::regclass || ' ' || c.conname || ' ' || pg_get_constraintdef(c.oid) AS value"
            . " FROM pg_constraint c WHERE c.contype = 'x'"
            . " AND c.connamespace = '" . Migration::getSchema() . "'::regnamespace ORDER BY 1"
        ), 'value');
    }

    private function createTable(string $constraint): void
    {
        Migration::getAdapter()->execute(
            'CREATE TABLE issue_796 (id INTEGER NOT NULL, a INTEGER, b INTEGER, room INTEGER, PRIMARY KEY (id), '
            . $constraint . ')'
        );
    }

    private function dropRole(): void
    {
        $db   = $this->getPhalconDb();
        $role = self::ROLE;
        if ($db->fetchOne("SELECT 1 AS found FROM pg_catalog.pg_roles WHERE rolname = '{$role}'") !== []) {
            $db->execute("DROP OWNED BY {$role}");
            $db->execute("DROP ROLE {$role}");
        }
    }

    /**
     * @param array<string, string> $options Other options of the connection
     */
    private function generate(string $tables = 'issue_796', array $options = []): string
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => Config::fromArray([
                    'database' => array_merge(static::getMigrationsConfig()->toArray(), $options),
                ]),
                'migrationsDir' => $this->dir,
                'tableName'     => $tables,
                'version'       => '1.0.0',
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * @return string[]
     */
    private function indexNamesOfTheFile(): array
    {
        preg_match_all(
            "/new Index\('([^']+)'/",
            (string) file_get_contents($this->dir . '/1.0.0/issue_796.php'),
            $matches
        );

        return $matches[1];
    }

    /**
     * The SQL of each line about a constraint
     *
     * @return string[]
     */
    private function statements(string $output): array
    {
        preg_match_all(
            '/The table \S+ has the constraint .+, and a migration file cannot have it\.'
            . ' Add it with SQL: (ALTER [^\e\n]+)/',
            $output,
            $matches
        );

        return $matches[1];
    }
}
