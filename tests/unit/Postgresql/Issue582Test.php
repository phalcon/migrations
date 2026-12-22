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

use Phalcon\Migrations\Exception\Db\UnknownColumnTypeException;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;

/**
 * A column with a type that the package does not know, for example an array or INET, read as
 * VARCHAR: the file of generate made a VARCHAR column. Now generate stops. The read of a run does
 * not change: a file of an earlier version does not change such a column.
 *
 * @see https://github.com/phalcon/migrations/issues/582
 */
final class Issue582Test extends AbstractPostgresqlTestCase
{
    /**
     * A table with data, before the table with the array in the order of the names
     */
    private const DATA_TABLE = 'data_582';
    private const DIR        = 'pg-test/issue-582';
    private const MESSAGE    = 'Unrecognized data type "text[]" for column "tags" of the table "issue_582".';
    private const TABLE      = 'issue_582';

    /**
     * The stop removes the version folder that the run made, also with the data file of a table
     * before the table with the array
     */
    public function testGenerateOfAllTablesRemovesTheVersionFolder(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::DATA_TABLE . ' (id INTEGER)');
        $db->execute('INSERT INTO ' . self::DATA_TABLE . ' VALUES (7)');
        $this->createTable();

        $this->assertStop(['exportData' => 'always', 'tableName' => '@']);
    }

    public function testGenerateStopsOnAnArrayColumn(): void
    {
        $this->createTable();

        $this->assertStop([]);
    }

    /**
     * information_schema gives USER-DEFINED for an enum: the message has the name of the type
     */
    public function testGenerateStopsOnAnEnumColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute("CREATE TYPE issue_582_mood AS ENUM ('a', 'b')");
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER, m issue_582_mood)');

        $this->assertStop(
            [],
            'Unrecognized data type "issue_582_mood" for column "m" of the table "issue_582".'
        );
    }

    /**
     * A file of an earlier version has TYPE_VARCHAR for an INET column: the run sends no change
     */
    public function testRunOfAnOldFileChangesNothing(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, i INET)');
        $dir = $this->getOutputDir(self::DIR) . '/1.0.0';
        mkdir($dir);
        file_put_contents(
            $dir . '/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n"
            . "            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),\n"
            . "            new Column('i', ['type' => Column::TYPE_VARCHAR, 'notNull' => false]),\n"
            . "        ], 'indexes' => [new Index('" . self::TABLE . "_pkey', ['id'], 'PRIMARY KEY')]]);\n"
            . "    }\n};\n"
        );

        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath(self::DIR),
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertStringNotContainsString('ALTER', $output);
        $this->assertSame(
            'inet',
            $this->getPhalconDb()->fetchOne(
                sprintf(
                    "SELECT format_type(a.atttypid, a.atttypmod) AS t FROM pg_catalog.pg_attribute a
                     WHERE a.attrelid = '%s.%s'::regclass AND a.attname = 'i'",
                    $this->getDefaultSchema(),
                    self::TABLE
                )
            )['t']
        );
    }

    /**
     * generate stops with the name of the table, of the column and of the type, and the version
     * folder is removed
     *
     * @param array<string, mixed> $options
     */
    private function assertStop(array $options, string $message = self::MESSAGE): void
    {
        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir(self::DIR),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
            $this->fail('generate did not stop');
        } catch (UnknownColumnTypeException $exception) {
            $this->assertSame($message, $exception->getMessage());
        } finally {
            ob_end_clean();
        }

        $this->assertDirectoryDoesNotExist($this->getOutputPath(self::DIR) . '/1.0.0');
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER, tags TEXT[])');
    }
}
