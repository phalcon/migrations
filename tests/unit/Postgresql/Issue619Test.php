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
use function ob_start;

/**
 * A migration file of an earlier version with the column class of Phalcon and a type from 30 to
 * 47: the bridge gave TYPE_VARCHAR, so the run made a CHARACTER VARYING column, and changed a live
 * column of such a type to it. Now TYPE_BYTEA (30) is a BYTEA column, and the run stops on a type
 * that the package does not have, before it changes the table.
 *
 * @see https://github.com/phalcon/migrations/issues/619
 */
final class Issue619Test extends AbstractPostgresqlTestCase
{
    private const DIR   = 'pg-test/issue-619';
    private const FIRST = 'first_619';
    private const TABLE = 'issue_619';

    /**
     * The database has another table, but not the table of the file: generate reads the file for a
     * drop, stops, and makes no version folder
     */
    public function testGenerateStopsAndMakesNoVersionFolder(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::FIRST . ' (id INTEGER NOT NULL PRIMARY KEY)');
        $dir = $this->writeFiles([self::TABLE => "new Column('b', ['type' => Column::TYPE_INET])"]);

        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$dir],
                'tableName'     => '@',
                'version'       => '1.0.1',
                'exportData'    => 'always',
            ]);
            $this->fail('Generate did not stop');
        } catch (UnknownColumnTypeException $exception) {
            $this->assertSame(
                'Unrecognized data type "31" for column "b" of the table "' . self::TABLE . '".',
                $exception->getMessage()
            );
        } finally {
            ob_end_clean();
        }

        $this->assertDirectoryDoesNotExist($dir . '/1.0.1');
    }

    /**
     * A run of an earlier version changed a live BYTEA column to CHARACTER VARYING, and the bytes
     * became a text. The run changes the column back with USING: the text of the bytes gives back
     * the bytes, and each other text is kept as its bytes (#622).
     */
    public function testRunChangesALiveVarcharColumnBackToBytea(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, b CHARACTER VARYING)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (1, '\\xdeadbeef'), (2, 'abc')");

        $this->runFile('TYPE_BYTEA');

        $this->assertSame('bytea', $this->dataType());
        $this->assertSame(
            [['id' => 1, 'b' => 'deadbeef'], ['id' => 2, 'b' => '616263']],
            $db->fetchAll("SELECT id, encode(b, 'hex') AS b FROM " . self::TABLE . ' ORDER BY id')
        );
    }

    public function testRunKeepsALiveByteaColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, b BYTEA)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (1, '\\xDEADBEEF')");

        $this->runFile('TYPE_BYTEA');

        $this->assertSame('bytea', $this->dataType());
        $this->assertSame(
            [['id' => 1, 'b' => 'deadbeef']],
            $db->fetchAll("SELECT id, encode(b, 'hex') AS b FROM " . self::TABLE)
        );
    }

    public function testRunMakesAByteaColumn(): void
    {
        $this->runFile('TYPE_BYTEA');

        $this->assertSame('bytea', $this->dataType());
    }

    /**
     * The run reads each file of the version before it changes a table: with no transaction, the
     * stop on the second table leaves no change of the first table, and the version is not in the
     * log
     */
    public function testRunStopsBeforeItChangesAnotherTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::FIRST . ' (id INTEGER NOT NULL PRIMARY KEY)');

        try {
            $this->runFiles(
                [
                    self::FIRST => "new Column('c', ['type' => Column::TYPE_INTEGER])",
                    self::TABLE => "new Column('b', ['type' => Column::TYPE_INET])",
                ],
                ['skip-transaction' => true]
            );
            $this->fail('The run did not stop');
        } catch (UnknownColumnTypeException $exception) {
            $this->assertStringContainsString('of the table "' . self::TABLE . '"', $exception->getMessage());
        }

        $this->assertSame(
            [['column_name' => 'id']],
            $db->fetchAll(
                'SELECT column_name FROM information_schema.columns WHERE table_schema = current_schema()'
                . " AND table_name = '" . self::FIRST . "'"
            )
        );
        $this->assertSame([], $this->grabColumnFromDatabase(Migrations::MIGRATION_LOG_TABLE, 'version'));
    }

    public function testRunStopsOnATypeWithNoPackageType(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, b INET)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (1, '192.168.0.1')");

        try {
            $this->runFile('TYPE_INET');
            $this->fail('The run did not stop');
        } catch (UnknownColumnTypeException $exception) {
            $this->assertSame(
                'Unrecognized data type "31" for column "b" of the table "' . self::TABLE . '".',
                $exception->getMessage()
            );
        }

        $this->assertSame('inet', $this->dataType());
        $this->assertSame(
            [['id' => 1, 'b' => '192.168.0.1']],
            $db->fetchAll('SELECT id, host(b) AS b FROM ' . self::TABLE)
        );
    }

    private function dataType(): string
    {
        $row = $this->getPhalconDb()->fetchOne(
            "SELECT data_type FROM information_schema.columns WHERE table_schema = current_schema()"
            . " AND table_name = '" . self::TABLE . "' AND column_name = 'b'"
        );

        return (string) ($row['data_type'] ?? '');
    }

    /**
     * Runs the migration file of the issue with the column b of the type
     */
    private function runFile(string $type): void
    {
        $this->runFiles([self::TABLE => "new Column('b', ['type' => Column::" . $type . "])"]);
    }

    /**
     * Runs the version 1.0.0 of the files
     *
     * @param array<string, string> $columns The table and the PHP code of its second column
     */
    private function runFiles(array $columns, array $options = []): void
    {
        $dir = $this->writeFiles($columns);

        ob_start();
        try {
            Migrations::run($options + [
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $dir,
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * Writes a migration file of the version 1.0.0 for each table: it uses the column class of
     * Phalcon (the test shim), with the column id and the second column. Gives the folder.
     *
     * @param array<string, string> $columns The table and the PHP code of its second column
     */
    private function writeFiles(array $columns): string
    {
        $dir = $this->getOutputDir(self::DIR);
        mkdir($dir . '/1.0.0');
        foreach ($columns as $table => $column) {
            file_put_contents(
                $dir . '/1.0.0/' . $table . '.php',
                "<?php\n\nuse Phalcon\\Db\\Column;\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
                . "return new class extends Migration {\n    public function morph(): void\n    {\n"
                . "        \$this->morphTable('" . $table . "', ['columns' => [\n"
                . "            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true,"
                . " 'primary' => true]),\n"
                . '            ' . $column . ",\n"
                . "        ]]);\n    }\n};\n"
            );
        }

        return $dir;
    }
}
