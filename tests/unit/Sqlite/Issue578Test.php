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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Exception\IndexColumnNotInTable;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;

use function array_column;
use function array_keys;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;

/**
 * SQLite takes a name in double quotes that is not a column as a text: an index on a column that
 * the table does not have is made on the text, with no error. The morph stops before it changes
 * the table.
 *
 * @see https://github.com/phalcon/migrations/issues/578
 */
final class Issue578Test extends AbstractSqliteTestCase
{
    private const DIR     = 'sqlite-test/issue-578';
    private const MESSAGE = "The index 'idx_b' of the table 'issue_578' has the column 'b', which the table "
        . 'does not have.';
    private const TABLE   = 'issue_578';

    /**
     * The version 1.0.1 made the table, and its old file has an index on a text, which an earlier
     * run made. The rollback reads the file in the collect mode, which has no check: it drops the
     * table and does not stop.
     */
    public function testRollbackOfAVersionThatMadeTheTableDropsIt(): void
    {
        $dir = $this->getOutputDir(self::DIR);
        mkdir($dir . '/1.0.0');
        mkdir($dir . '/1.0.1');
        file_put_contents(
            $dir . '/1.0.0/issue_578_other.php',
            $this->fileCode('issue_578_other', "['columns' => [new Column('id', ['type' => Column::TYPE_INTEGER])]]")
        );
        file_put_contents(
            $dir . '/1.0.1/' . self::TABLE . '.php',
            $this->fileCode(self::TABLE, "['columns' => [new Column('a', ['type' => Column::TYPE_INTEGER])]]")
        );
        $this->runMigration();
        file_put_contents(
            $dir . '/1.0.1/' . self::TABLE . '.php',
            $this->fileCode(
                self::TABLE,
                "['columns' => [new Column('a', ['type' => Column::TYPE_INTEGER])], "
                . "'indexes' => [new Index('idx_b', ['b'])]]"
            )
        );
        $this->getPhalconDb()->execute('CREATE INDEX idx_b ON ' . self::TABLE . ' ("b")');

        $this->runMigration('1.0.0');

        $this->assertFalse($this->getPhalconDb()->tableExists(self::TABLE, ''));
        $this->assertTrue($this->getPhalconDb()->tableExists('issue_578_other', ''));
    }

    /**
     * A file with no columns key changes only the keys of a table that exists (#438): with no
     * table, the morph does nothing and does not stop
     */
    public function testRunOfAFileWithNoColumnsForNoTableChangesNothing(): void
    {
        $this->writeFile("['indexes' => [new Index('idx_b', ['b'])]]");

        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertFalse($this->getPhalconDb()->tableExists(self::TABLE, ''));
    }

    public function testRunOfAFileWithNoColumnsStops(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (a INTEGER)');
        $this->writeFile("['indexes' => [new Index('idx_b', ['b'])]]");

        $this->assertStop();

        $this->assertSame([], $this->indexNames());
    }

    /**
     * The file adds the column c: the morph stops before the add
     */
    public function testRunOfALiveTableStops(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (a INTEGER)');
        $this->writeFile(
            "['columns' => [new Column('a', ['type' => Column::TYPE_INTEGER]), "
            . "new Column('c', ['type' => Column::TYPE_INTEGER])], "
            . "'indexes' => [new Index('idx_b', ['b'])]]"
        );

        $this->assertStop();

        $this->assertSame(
            ['a'],
            array_keys($this->getPhalconDb()->listColumns('', self::TABLE))
        );
        $this->assertSame([], $this->indexNames());
    }

    public function testRunOfANewTableStops(): void
    {
        $this->writeFile(
            "['columns' => [new Column('a', ['type' => Column::TYPE_INTEGER])], "
            . "'indexes' => [new Index('idx_b', ['b'])]]"
        );

        $this->assertStop();

        $this->assertFalse($this->getPhalconDb()->tableExists(self::TABLE, ''));
    }

    /**
     * SQLite compares the names in any case: the index is on the column a
     */
    public function testRunOfAnIndexInAnotherCaseMakesTheIndex(): void
    {
        $this->writeFile(
            "['columns' => [new Column('a', ['type' => Column::TYPE_INTEGER])], "
            . "'indexes' => [new Index('idx_a', ['A'])]]"
        );

        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertSame(
            ['a'],
            array_column($this->getPhalconDb()->fetchAll("PRAGMA index_info('idx_a')"), 'name')
        );
    }

    public function testRunOfAnIndexOnAnExpressionMakesTheIndex(): void
    {
        $this->writeFile(
            "['columns' => [new Column('a', ['type' => Column::TYPE_INTEGER])], "
            . "'indexes' => [new Index('idx_e', [new IndexExpression('abs(a)')])]]"
        );

        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertSame(['idx_e'], $this->indexNames());
    }

    /**
     * SQLite compares the case of an ASCII letter only: "É" is not the column é, and SQLite makes
     * the index on the text
     */
    public function testRunOfAnIndexWithANonAsciiLetterInAnotherCaseStops(): void
    {
        $this->writeFile(
            "['columns' => [new Column('é', ['type' => Column::TYPE_INTEGER])], "
            . "'indexes' => [new Index('idx_e', ['É'])]]"
        );

        $this->assertStop(
            "The index 'idx_e' of the table 'issue_578' has the column 'É', which the table does not have."
        );

        $this->assertFalse($this->getPhalconDb()->tableExists(self::TABLE, ''));
    }

    /**
     * The table has an index on the text 'b', which an earlier run made: generate writes the part
     * as an expression, so a run of the file does not stop
     */
    public function testRunOfTheGeneratedFileMakesTheIndexOnTheText(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (a INTEGER)');
        $this->getPhalconDb()->execute('CREATE INDEX idx_b ON ' . self::TABLE . ' ("b")');
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir(self::DIR),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertSame(['idx_b'], $this->indexNames());
    }

    private function assertStop(string $message = self::MESSAGE): void
    {
        try {
            $this->runMigration();
            $this->fail('The run did not stop');
        } catch (IndexColumnNotInTable $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
    }

    /**
     * The code of a migration file with the definition of the table
     */
    private function fileCode(string $table, string $definition): string
    {
        return "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Db\\IndexExpression;\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . $table . "', " . $definition . ");\n    }\n};\n";
    }

    /**
     * The names of the indexes of the table, other than the indexes of SQLite
     *
     * @return string[]
     */
    private function indexNames(): array
    {
        return array_column(
            $this->getPhalconDb()->fetchAll(
                "SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = '" . self::TABLE
                . "' AND sql IS NOT NULL ORDER BY name"
            ),
            'name'
        );
    }

    /**
     * The output of the run, with the SQL that it sends
     */
    /**
     * The output of the run, with the SQL that it sends. A version gives a run to that version.
     */
    private function runMigration(?string $version = null): string
    {
        $options = [
            'config'         => static::getMigrationsConfig(),
            'migrationsDir'  => $this->getOutputPath(self::DIR),
            'migrationsInDb' => true,
            'verbose'        => true,
        ];
        if ($version !== null) {
            $options['version'] = $version;
        }

        ob_start();
        try {
            Migrations::run($options);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * The file of the version 1.0.0, with the definition of the table
     */
    private function writeFile(string $definition): void
    {
        $dir = $this->getOutputDir(self::DIR) . '/1.0.0';
        mkdir($dir);
        file_put_contents($dir . '/' . self::TABLE . '.php', $this->fileCode(self::TABLE, $definition));
    }
}
