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

use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Exception\DatabaseError;
use Phalcon\Migrations\Exception\IndexColumnNotInTable;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

use function array_column;
use function array_keys;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function sprintf;

/**
 * SQLite takes a name in double quotes that is not a column as a text. A direct call of addIndex()
 * has no check of the morph (#578): the index was made on the text, with no error.
 *
 * @see https://github.com/phalcon/migrations/issues/605
 */
final class Issue605Test extends AbstractSqliteTestCase
{
    private const MESSAGE = "The index 'idx_605' of the table 'issue_605' has the column '%s', which the table "
        . 'does not have.';
    private const TABLE   = 'issue_605';

    /**
     * @return array<string, array{0: Index}>
     */
    public static function indexProvider(): array
    {
        return [
            'a column'            => [new Index('idx_605', ['a'])],
            'a generated column'  => [new Index('idx_605', ['g'])],
            'an expression'       => [new Index('idx_605', [new IndexExpression('abs(a)')])],
            'another letter case' => [new Index('idx_605', ['A'], 'UNIQUE')],
        ];
    }

    #[DataProvider('indexProvider')]
    public function testAddIndexMakesTheIndex(Index $index): void
    {
        $this->createTable();

        $this->getPhalconDb()->addIndex(self::TABLE, '', $index);

        $this->assertSame(['idx_605'], $this->indexNames());
    }

    /**
     * With no table, SQLite gives the error, as before
     */
    public function testAddIndexOfAMissingTableGivesTheErrorOfSqlite(): void
    {
        $this->expectException(DatabaseError::class);
        $this->expectExceptionMessage('no such table: main.' . self::TABLE);

        $this->getPhalconDb()->addIndex(self::TABLE, '', new Index('idx_605', ['a']));
    }

    /**
     * An index on "rowid" is on the text too: its value is the same for each row
     */
    #[TestWith(['b'])]
    #[TestWith(['rowid'])]
    public function testAddIndexOfOneWrongColumnStops(string $column): void
    {
        $this->createTable();

        try {
            $this->getPhalconDb()->addIndex(self::TABLE, '', new Index('idx_605', ['a', $column]));
            $this->fail('addIndex() did not stop');
        } catch (IndexColumnNotInTable $exception) {
            $this->assertSame(sprintf(self::MESSAGE, $column), $exception->getMessage());
        }

        $this->assertSame([], $this->indexNames());
    }

    /**
     * SQLite looks for the table in temp first, then in main: the check reads the same table
     */
    public function testAddIndexReadsTheTemporaryTable(): void
    {
        $this->createTable();
        $db = $this->getPhalconDb();
        $db->execute('CREATE TEMPORARY TABLE ' . self::TABLE . ' (b INTEGER)');
        try {
            $db->addIndex(self::TABLE, '', new Index('idx_605', ['b']));
            $this->assertSame(
                ['b'],
                array_column($db->fetchAll("PRAGMA temp.index_info('idx_605')"), 'name')
            );

            $this->expectException(IndexColumnNotInTable::class);
            $db->addIndex(self::TABLE, '', new Index('idx_605_a', ['a']));
        } finally {
            $db->execute('DROP TABLE temp.' . self::TABLE);
        }
    }

    /**
     * The stop takes back the changes of the version: the new column c goes
     */
    public function testRunOfAFileWithAddIndexInUpStops(): void
    {
        $this->createTable();
        $dir = $this->getOutputDir(__FUNCTION__);
        mkdir($dir . '/1.0.0');
        file_put_contents(
            $dir . '/1.0.0/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n"
            . "            new Column('a', ['type' => Column::TYPE_INTEGER, 'notNull' => false]),\n"
            . "            new Column('g', ['type' => Column::TYPE_INTEGER, 'notNull' => false,\n"
            . "                'generated' => 'a * 2']),\n"
            . "            new Column('c', ['type' => Column::TYPE_INTEGER, 'notNull' => false]),\n"
            . "        ]]);\n    }\n\n"
            . "    public function up(): void\n    {\n"
            . "        \$this->getConnection()->addIndex('" . self::TABLE . "', '', new Index('idx_605', ['b']));\n"
            . "    }\n};\n"
        );

        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $dir,
                'migrationsInDb' => true,
            ]);
            $this->fail('The run did not stop');
        } catch (IndexColumnNotInTable $exception) {
            $this->assertSame(sprintf(self::MESSAGE, 'b'), $exception->getMessage());
        } finally {
            ob_end_clean();
        }

        $this->assertSame(['a', 'g'], array_keys($this->getPhalconDb()->listColumns('', self::TABLE)));
        $this->assertSame([], $this->indexNames());
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (a INTEGER, g INTEGER GENERATED ALWAYS AS (a * 2) VIRTUAL)'
        );
    }

    /**
     * @return string[]
     */
    private function indexNames(): array
    {
        return array_column(
            $this->getPhalconDb()->fetchAll(
                "SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = '" . self::TABLE . "'"
            ),
            'name'
        );
    }
}
