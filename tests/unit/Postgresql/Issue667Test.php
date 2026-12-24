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
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function putenv;

/**
 * generate wrote TYPE_TIMESTAMP for a TIMESTAMPTZ column, so a run of the file made a column with no
 * time zone. Now the file has TYPE_TIMESTAMPTZ, and a file of an earlier version keeps the time zone
 * of a live column.
 *
 * @see https://github.com/phalcon/migrations/issues/667
 */
final class Issue667Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_667';

    /**
     * @return array<string, array{0: string, 1: string, 2: string}> The column of the file: its name,
     *                                                               its type and its notNull
     */
    public static function fileProvider(): array
    {
        return [
            'DATETIME, no change'  => ['t', 'TYPE_DATETIME', 'false'],
            'TIMESTAMP, a rename'  => ['n', 'TYPE_TIMESTAMP', 'false'],
            'TIMESTAMP, no change' => ['t', 'TYPE_TIMESTAMP', 'false'],
            'TIMESTAMP, not null'  => ['t', 'TYPE_TIMESTAMP', 'true'],
            'the type, a rename'   => ['n', 'TYPE_TIMESTAMPTZ', 'false'],
        ];
    }

    /**
     * The export has a session in New York, and the load has the session of the server: the data file
     * has the offset of each value
     */
    public function testGenerateAndRunKeepTheTimeZone(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, t TIMESTAMPTZ,'
            . ' p TIMESTAMPTZ(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3))'
        );
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, '2026-01-01 12:00:00+05', '2026-07-01 12:00:00.123+00')"
        );
        $dir  = $this->getOutputDir('issue-667');
        $zone = getenv('PGTZ');

        putenv('PGTZ=America/New_York');
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
                'exportData'    => 'always',
            ]);
        } finally {
            ob_end_clean();
            putenv($zone === false ? 'PGTZ' : 'PGTZ=' . $zone);
        }

        $this->assertStringContainsString(
            '"2026-01-01 02:00:00-05","2026-07-01 08:00:00.123-04"',
            (string) file_get_contents($dir . '/1.0.0/' . self::TABLE . '.dat')
        );
        $code = (string) file_get_contents($dir . '/1.0.0/' . self::TABLE . '.php');
        $this->assertMatchesRegularExpression(
            "/'t',\s*\[\s*'type' => Column::TYPE_TIMESTAMPTZ,(?![^\]]*'size')/",
            $code
        );
        $this->assertMatchesRegularExpression(
            "/'p',\s*\[\s*'type' => Column::TYPE_TIMESTAMPTZ,[^\]]*'size' => 3,/",
            $code
        );

        $db->execute('DROP TABLE ' . self::TABLE);
        $this->runFiles($dir);

        $this->assertSame(
            ['id' => 'integer', 't' => 'timestamp with time zone', 'p' => 'timestamp(3) with time zone'],
            $this->types()
        );
        $this->assertSame(
            [['t' => '2026-01-01 07:00:00', 'p' => '2026-07-01 12:00:00.123']],
            $db->fetchAll(
                "SELECT CAST(t AT TIME ZONE 'UTC' AS text) AS t, CAST(p AT TIME ZONE 'UTC' AS text) AS p FROM "
                . self::TABLE
            )
        );
    }

    /**
     * The file has the new type, and the live column is from a file of an earlier version. PostgreSQL
     * reads the values in the time zone of the session.
     */
    public function testRunChangesATimestampColumn(): void
    {
        $this->createTable('TIMESTAMP');

        $output = $this->runColumn("new Column('t', ['type' => Column::TYPE_TIMESTAMPTZ, 'notNull' => false])");

        $this->assertStringContainsString('ALTER COLUMN "t" TYPE TIMESTAMPTZ USING "t"::TIMESTAMPTZ', $output);
        $this->assertSame(['id' => 'integer', 't' => 'timestamp with time zone'], $this->types());
    }

    /**
     * A file of an earlier version with another precision changes only the precision
     */
    public function testRunChangesOnlyThePrecision(): void
    {
        $this->createTable('TIMESTAMPTZ');

        $this->runColumn("new Column('t', ['type' => Column::TYPE_TIMESTAMP, 'notNull' => false, 'size' => 3])");

        $this->assertSame(['id' => 'integer', 't' => 'timestamp(3) with time zone'], $this->types());
    }

    /**
     * The default of the file is the default of the table: the run sends no change
     */
    public function testRunKeepsTheDefault(): void
    {
        $this->createTable('TIMESTAMPTZ DEFAULT now()');

        $output = $this->runColumn(
            "new Column('t', ['type' => Column::TYPE_TIMESTAMP, 'notNull' => false, 'default' => 'now()'])"
        );

        $this->assertStringNotContainsString('ALTER TABLE', $output);
        $this->assertSame(['id' => 'integer', 't' => 'timestamp with time zone'], $this->types());
    }

    #[DataProvider('fileProvider')]
    public function testRunKeepsTheTimeZone(string $name, string $type, string $notNull): void
    {
        $this->createTable('TIMESTAMPTZ');

        $output = $this->runColumn("new Column('{$name}', ['type' => Column::{$type}, 'notNull' => {$notNull}])");

        $this->assertStringNotContainsString(' TYPE ', $output);
        $this->assertSame(['id' => 'integer', $name => 'timestamp with time zone'], $this->types());
        $this->assertSame(
            [['v' => '2026-01-01 07:00:00']],
            $this->getPhalconDb()->fetchAll(
                "SELECT CAST({$name} AT TIME ZONE 'UTC' AS text) AS v FROM " . self::TABLE
            )
        );
    }

    private function createTable(string $type): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . " (id INTEGER NOT NULL PRIMARY KEY, t {$type})");
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (1, '2026-01-01 12:00:00+05')");
    }

    /**
     * Runs a migration file of the table with the column id and this column
     */
    private function runColumn(string $column): string
    {
        $dir = $this->getOutputDir('issue-667');
        mkdir($dir . '/1.0.0');
        file_put_contents(
            $dir . '/1.0.0/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n"
            . "            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),\n"
            . "            {$column},\n"
            . "        ], 'indexes' => [new Index('" . self::TABLE . "_pkey', ['id'], 'PRIMARY KEY')]]);\n"
            . "    }\n};\n"
        );

        return $this->runFiles($dir);
    }

    private function runFiles(string $dir): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $dir,
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * @return array<string, string> The type of each column, with its precision, by name
     */
    private function types(): array
    {
        return array_column(
            $this->getPhalconDb()->fetchAll(
                'SELECT attname AS name, format_type(atttypid, atttypmod) AS type FROM pg_catalog.pg_attribute'
                . " WHERE attrelid = CAST('" . self::TABLE . "' AS regclass) AND attnum > 0 AND NOT attisdropped"
                . ' ORDER BY attnum'
            ),
            'type',
            'name'
        );
    }
}
