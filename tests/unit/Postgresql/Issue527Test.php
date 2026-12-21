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
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function array_filter;
use function array_values;
use function file_get_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;
use function str_starts_with;

/**
 * A REAL column is TYPE_FLOAT with the size 24: generate, run and the morph keep the type
 *
 * @see https://github.com/phalcon/migrations/issues/527
 */
final class Issue527Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_527';

    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());
    }

    /**
     * The column of a REAL column in a file of an earlier version
     *
     * @return array<string, array{array<string, string>}>
     */
    public static function olderFileProvider(): array
    {
        return [
            '5.x'                => [['type' => Column::TYPE_FLOAT]],
            '6.0 before the fix' => [['type' => Column::TYPE_DOUBLE]],
        ];
    }

    public function testGenerateWritesTheSizeOfAReal(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $code = (string) file_get_contents($this->getOutputPath(__FUNCTION__) . '/1.0.0/' . self::TABLE . '.php');

        $this->assertMatchesRegularExpression("/'r',\s*\[\s*'type' => Column::TYPE_FLOAT,[^\]]*'size' => 24,/", $code);
        $this->assertMatchesRegularExpression("/'n',\s*\[\s*'type' => Column::TYPE_FLOAT,[^\]]*'size' => 24,/", $code);
        $this->assertMatchesRegularExpression("/'d',\s*\[\s*'type' => Column::TYPE_DOUBLE,/", $code);
        $this->assertDoesNotMatchRegularExpression("/'d',\s*\[[^\]]*'size'/", $code);
    }

    /**
     * A file with TYPE_FLOAT and the size 24 (also as a text) makes REAL: in a new column and in
     * the change of a column. Each other FLOAT, and TYPE_DOUBLE with the size 24, is DOUBLE
     * PRECISION, as before. A second morph changes nothing.
     */
    public function testMorphMakesARealForTheSize24(): void
    {
        $this->getPhalconDb()->execute(
            sprintf('CREATE TABLE %s (id INTEGER PRIMARY KEY, c DOUBLE PRECISION)', self::TABLE)
        );
        $float   = ['type' => Column::TYPE_FLOAT, 'notNull' => false];
        $columns = [
            $this->idColumn(),
            new Column('c', $float + ['size' => 24, 'after' => 'id']),
            new Column('a', $float + ['size' => 24, 'after' => 'c']),
            new Column('b', $float + ['size' => 10, 'scale' => 2, 'after' => 'a']),
            new Column('e', $float + ['size' => 53, 'after' => 'b']),
            new Column('f', $float + ['size' => '24', 'after' => 'e']),
            new Column('g', ['type' => Column::TYPE_DOUBLE, 'notNull' => false, 'size' => 24, 'after' => 'f']),
        ];

        $this->morph($columns);

        $this->assertSame(
            [
                'id' => 'integer',
                'c'  => 'real',
                'a'  => 'real',
                'b'  => 'double precision',
                'e'  => 'double precision',
                'f'  => 'real',
                'g'  => 'double precision',
            ],
            $this->types()
        );
        $this->assertSame([], $this->morph($columns));
    }

    /**
     * A file of an earlier version has TYPE_FLOAT with no size (5.x) or TYPE_DOUBLE (6.0 before
     * the fix) for a REAL column: the morph changes the column to DOUBLE PRECISION one time
     * (upgrade step 53)
     *
     * @param array<string, string> $definition
     */
    #[DataProvider('olderFileProvider')]
    public function testMorphOfAnOlderFileWidensTheColumnOneTime(array $definition): void
    {
        $this->getPhalconDb()->execute(sprintf('CREATE TABLE %s (id INTEGER PRIMARY KEY, r REAL)', self::TABLE));
        $columns = [$this->idColumn(), new Column('r', $definition + ['notNull' => false, 'after' => 'id'])];

        $alter = $this->morph($columns);

        $this->assertCount(1, $alter);
        $this->assertStringContainsString('ALTER COLUMN "r" TYPE', $alter[0]);
        $this->assertSame(['id' => 'integer', 'r' => 'double precision'], $this->types());
        $this->assertSame([], $this->morph($columns));
    }

    /**
     * The rename of a REAL column in a file with the size 24 only renames the column
     */
    public function testMorphRenamesARealColumn(): void
    {
        $this->getPhalconDb()->execute(sprintf('CREATE TABLE %s (id INTEGER PRIMARY KEY, r REAL)', self::TABLE));

        $alter = $this->morph([
            $this->idColumn(),
            new Column('s', ['type' => Column::TYPE_FLOAT, 'notNull' => false, 'size' => 24, 'after' => 'id']),
        ]);

        $this->assertCount(1, $alter);
        $this->assertStringContainsString('RENAME COLUMN "r" TO "s"', $alter[0]);
        $this->assertSame(['id' => 'integer', 's' => 'real'], $this->types());
    }

    /**
     * The table that the run makes has the same types. A second run of the file changes nothing.
     */
    public function testRunCreatesTableWithTheSameTypes(): void
    {
        $this->createTable();
        $expected = $this->types();
        $this->generate(__FUNCTION__);

        $this->getPhalconDb()->dropTable(self::TABLE, $this->getDefaultSchema());
        $this->runMigration(__FUNCTION__);

        $this->assertSame(['id' => 'integer', 'r' => 'real', 'n' => 'real', 'd' => 'double precision'], $expected);
        $this->assertSame($expected, $this->types());

        $this->getPhalconDb()->execute('DELETE FROM phalcon_migrations');
        $this->assertStringNotContainsString('ALTER COLUMN', $this->runMigration(__FUNCTION__));
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER COLUMN', $output);
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            sprintf(
                "CREATE TABLE %s (id INTEGER PRIMARY KEY, r REAL NOT NULL DEFAULT 1.5, n REAL DEFAULT 'NaN',"
                . ' d DOUBLE PRECISION DEFAULT 2.5)',
                self::TABLE
            )
        );
    }

    private function generate(string $name): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($name),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    private function idColumn(): Column
    {
        return new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]);
    }

    /**
     * The ALTER statements that the morph of the columns sends
     *
     * @param list<Column> $columns
     *
     * @return list<string>
     */
    private function morph(array $columns): array
    {
        $logged = [];
        Migration::getAdapter()->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            (new MigrationFake())->morphTable(self::TABLE, ['columns' => $columns]);
        } finally {
            Migration::getAdapter()->getConnection()->setLogger(null);
        }

        return array_values(array_filter($logged, fn (string $sql): bool => str_starts_with($sql, 'ALTER')));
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

    /**
     * The type of each column, from the server
     *
     * @return array<string, string>
     */
    private function types(): array
    {
        $rows = $this->getPhalconDb()->fetchAll(
            'SELECT column_name, data_type FROM information_schema.columns'
            . ' WHERE table_schema = :schema AND table_name = :table ORDER BY ordinal_position',
            ['schema' => $this->getDefaultSchema(), 'table' => self::TABLE]
        );

        return array_column($rows, 'data_type', 'column_name');
    }
}
