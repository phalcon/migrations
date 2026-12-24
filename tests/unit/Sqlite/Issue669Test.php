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

use ArrayObject;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Exception\IndexColumnNotInTable;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_column;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function sprintf;

/**
 * SQLite takes a name in double quotes that is not a column as a text. A direct call of createTable()
 * had no check, as addIndex() has (#605): the index was made on the text, with no error.
 *
 * @see https://github.com/phalcon/migrations/issues/669
 */
final class Issue669Test extends AbstractSqliteTestCase
{
    private const MESSAGE = "The index '%s' of the table 'issue_669' has the column '%s', which the table does not "
        . 'have.';
    private const TABLE   = 'issue_669';

    /**
     * @return array<string, array{0: Index}>
     */
    public static function indexProvider(): array
    {
        return [
            'a capital letter'    => [new Index('idx_669', ['Total'])],
            'a column'            => [new Index('idx_669', ['a'])],
            'a generated column'  => [new Index('idx_669', ['g'])],
            'a small letter'      => [new Index('idx_669', ['total'])],
            'an expression'       => [new Index('idx_669', [new IndexExpression('abs(a)')])],
            'another letter case' => [new Index('idx_669', ['A'], 'UNIQUE')],
        ];
    }

    /**
     * @return array<string, array{0: Index[], 1: string, 2: string}> The indexes, then the index and the
     *                                                                column of the message
     */
    public static function wrongIndexProvider(): array
    {
        return [
            'a primary key'  => [[new Index('PRIMARY', ['b'], 'PRIMARY')], 'PRIMARY', 'b'],
            'one column'     => [[new Index('idx_669', ['b'])], 'idx_669', 'b'],
            'rowid'          => [[new Index('idx_669', ['rowid'])], 'idx_669', 'rowid'],
            'the column two' => [[new Index('idx_669', ['a', 'b'], 'UNIQUE')], 'idx_669', 'b'],
            'the index two'  => [[new Index('idx_a', ['a']), new Index('idx_669', ['b'])], 'idx_669', 'b'],
        ];
    }

    #[DataProvider('indexProvider')]
    public function testCreateTableMakesTheIndex(Index $index): void
    {
        $this->createTable([$index]);

        $this->assertSame(['issue_669', 'idx_669'], $this->names());
    }

    public function testCreateTableMakesThePrimaryKey(): void
    {
        $this->createTable([new Index('PRIMARY', ['A'], 'PRIMARY')]);

        $this->assertTrue($this->getPhalconDb()->listColumns('', self::TABLE)['a']->isPrimary());
    }

    /**
     * @param Index[] $indexes
     */
    #[DataProvider('wrongIndexProvider')]
    public function testCreateTableOfAWrongColumnStops(array $indexes, string $index, string $column): void
    {
        try {
            $this->createTable($indexes);
            $this->fail('createTable() did not stop');
        } catch (IndexColumnNotInTable $exception) {
            $this->assertSame(sprintf(self::MESSAGE, $index, $column), $exception->getMessage());
        }

        $this->assertSame([], $this->names());
    }

    /**
     * A definition can give the columns and the indexes in a Traversable (#501)
     */
    public function testCreateTableTakesTraversables(): void
    {
        $columns = new ArrayObject([new Column('a', ['type' => Column::TYPE_INTEGER])]);
        $db      = $this->getPhalconDb();

        $db->createTable(self::TABLE, '', [
            'columns' => $columns,
            'indexes' => new ArrayObject([new Index('idx_669', ['a'])]),
        ]);

        $this->assertSame(['issue_669', 'idx_669'], $this->names());

        $this->expectException(IndexColumnNotInTable::class);
        $db->createTable('issue_669_wrong', '', [
            'columns' => $columns,
            'indexes' => new ArrayObject([new Index('idx_669', ['b'])]),
        ]);
    }

    public function testRunOfAFileWithCreateTableInUpStops(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        mkdir($dir . '/1.0.0');
        file_put_contents(
            $dir . '/1.0.0/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function up(): void\n    {\n"
            . "        \$this->getConnection()->createTable('" . self::TABLE . "', '', [\n"
            . "            'columns' => [new Column('email', ['type' => Column::TYPE_VARCHAR, 'size' => 50])],\n"
            . "            'indexes' => [new Index('idx_669', ['emial'], 'UNIQUE')],\n"
            . "        ]);\n    }\n};\n"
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
            $this->assertSame(sprintf(self::MESSAGE, 'idx_669', 'emial'), $exception->getMessage());
        } finally {
            ob_end_clean();
        }

        $this->assertSame([], $this->names());
    }

    /**
     * @param Index[] $indexes
     */
    private function createTable(array $indexes): void
    {
        $this->getPhalconDb()->createTable(self::TABLE, '', [
            'columns' => [
                new Column('a', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                new Column('g', ['type' => Column::TYPE_INTEGER, 'notNull' => false, 'generated' => 'a * 2']),
                new Column('Total', ['type' => Column::TYPE_INTEGER, 'notNull' => false]),
            ],
            'indexes' => $indexes,
        ]);
    }

    /**
     * @return string[] The names of the table and of its indexes, the table first
     */
    private function names(): array
    {
        return array_column(
            $this->getPhalconDb()->fetchAll(
                "SELECT name FROM sqlite_master WHERE tbl_name = '" . self::TABLE . "' ORDER BY type DESC, name"
            ),
            'name'
        );
    }
}
