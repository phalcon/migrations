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

use Phalcon\Migrations\Exception\ReferencedColumnNotInTable;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Version\IncrementalItem;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function array_slice;
use function count;
use function file_put_contents;
use function implode;
use function is_dir;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function sprintf;

/**
 * SQLite does not examine the columns of the other table when it makes a foreign key: a run made a
 * foreign key to a column that the other table does not have, with no error.
 *
 * @see https://github.com/phalcon/migrations/issues/606
 */
final class Issue606Test extends AbstractSqliteTestCase
{
    private const MESSAGE = "The foreign key 'issue_606_fk' of the table 'issue_606' refers to the column '%s', "
        . "which the table '%s' does not have.";
    private const OTHER   = 'issue_606_other';
    private const TABLE   = 'issue_606';

    /**
     * @return array<string, array{0: list<string>, 1: string, 2: list<string>}>
     */
    public static function wrongReferenceProvider(): array
    {
        return [
            'one wrong column of two' => [['1.0.0'], self::OTHER, ['id', 'nope']],
            'the other table is new'  => [['1.0.1'], self::OTHER, ['nope']],
            'the other table is live' => [['1.0.0'], self::OTHER, ['nope']],
            'the table itself'        => [[], self::TABLE, ['nope']],
        ];
    }

    /**
     * A direct call of migrate() has no transaction: the new table does not stay
     */
    public function testMigrateStops(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::OTHER . ' (id INTEGER)');
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::TABLE, ['id'], self::OTHER, ['nope']);
        Migration::setup(static::getMigrationsConfig());
        Migration::setMigrationPath($dir);

        try {
            Migration::migrate(self::TABLE, new IncrementalItem('0.0.0'), new IncrementalItem('1.0.0'));
            $this->fail('migrate() did not stop');
        } catch (ReferencedColumnNotInTable $exception) {
            $this->assertSame(sprintf(self::MESSAGE, 'nope', self::OTHER), $exception->getMessage());
        }

        $this->assertFalse($this->getPhalconDb()->tableExists(self::TABLE));
    }

    /**
     * The version 1.0.1 dropped the table: the rollback makes it again from the file of 1.0.0
     */
    public function testRollbackThatMakesTheTableAgainStops(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::OTHER, ['id']);
        $this->writeTable($dir, '1.0.0', self::TABLE, ['id'], self::OTHER, ['id']);
        $this->writeFile($dir, '1.0.1', self::TABLE, "\$this->dropTable('" . self::TABLE . "');");
        $this->runMigration($dir);
        $this->writeTable($dir, '1.0.0', self::TABLE, ['id'], self::OTHER, ['nope']);

        try {
            $this->runMigration($dir, '1.0.0');
            $this->fail('The rollback did not stop');
        } catch (ReferencedColumnNotInTable) {
            $this->assertFalse($this->getPhalconDb()->tableExists(self::TABLE));
        }
    }

    /**
     * The file of the other table comes later in the version and adds the column
     */
    public function testRunOfAColumnThatALaterFileAddsMakesTheForeignKey(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::OTHER, ['id']);
        $this->writeTable($dir, '1.0.1', self::OTHER, ['id', 'code']);
        $this->writeTable($dir, '1.0.1', self::TABLE, ['id'], self::OTHER, ['code']);

        $this->runMigration($dir);

        $this->assertSame(['code'], $this->referencedColumns());
    }

    /**
     * SQLite compares the names of the tables and of the columns in any case
     */
    public function testRunOfAnotherLetterCaseMakesTheForeignKey(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::OTHER, ['id']);
        $this->writeTable($dir, '1.0.0', self::TABLE, ['id'], 'Issue_606_Other', ['ID']);

        $this->runMigration($dir);

        $this->assertSame(['ID'], $this->referencedColumns());
    }

    /**
     * @param list<string> $versions The versions with a file of the other table
     * @param list<string> $columns
     */
    #[DataProvider('wrongReferenceProvider')]
    public function testRunStops(array $versions, string $referencedTable, array $columns): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        foreach ($versions as $version) {
            $this->writeTable($dir, $version, self::OTHER, ['id']);
        }
        $this->writeTable($dir, '1.0.1', self::TABLE, ['id', 'a'], $referencedTable, $columns);

        try {
            $this->runMigration($dir);
            $this->fail('The run did not stop');
        } catch (ReferencedColumnNotInTable $exception) {
            $this->assertSame(sprintf(self::MESSAGE, 'nope', $referencedTable), $exception->getMessage());
        }

        $this->assertFalse($this->getPhalconDb()->tableExists(self::TABLE));
    }

    public function testRunWithNoOtherTableMakesTheForeignKey(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->writeTable($dir, '1.0.0', self::TABLE, ['id'], self::OTHER, ['nope']);

        $this->runMigration($dir);

        $this->assertSame(['nope'], $this->referencedColumns());
    }

    /**
     * The columns that the foreign key of the table refers to
     *
     * @return string[]
     */
    private function referencedColumns(): array
    {
        return array_column(
            $this->getPhalconDb()->fetchAll('PRAGMA foreign_key_list(' . self::TABLE . ')'),
            'to'
        );
    }

    private function runMigration(string $dir, ?string $version = null): void
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $dir,
                'migrationsInDb' => true,
            ] + ($version === null ? [] : ['version' => $version]));
        } finally {
            ob_end_clean();
        }
    }

    private function writeFile(string $dir, string $version, string $table, string $morph): void
    {
        if (!is_dir($dir . '/' . $version)) {
            mkdir($dir . '/' . $version);
        }
        file_put_contents(
            $dir . '/' . $version . '/' . $table . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Reference;\n"
            . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . '        ' . $morph . "\n    }\n};\n"
        );
    }

    /**
     * A file with integer columns, and a foreign key of its first columns
     *
     * @param list<string> $columns
     * @param list<string> $referencedColumns
     */
    private function writeTable(
        string $dir,
        string $version,
        string $table,
        array $columns,
        string $referencedTable = '',
        array $referencedColumns = []
    ): void {
        $code = [];
        foreach ($columns as $column) {
            $code[] = "new Column('" . $column . "', ['type' => Column::TYPE_INTEGER, 'notNull' => false])";
        }
        $references = $referencedTable === '' ? '' : sprintf(
            "new Reference('issue_606_fk', ['referencedTable' => '%s', 'columns' => ['%s'],"
            . " 'referencedColumns' => ['%s']])",
            $referencedTable,
            implode("', '", array_slice($columns, 0, count($referencedColumns))),
            implode("', '", $referencedColumns)
        );

        $this->writeFile(
            $dir,
            $version,
            $table,
            "\$this->morphTable('" . $table . "', ['columns' => [" . implode(', ', $code)
            . "], 'references' => [" . $references . ']]);'
        );
    }
}
