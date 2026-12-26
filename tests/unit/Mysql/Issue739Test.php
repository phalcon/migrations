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

namespace Phalcon\Migrations\Tests\Unit\Mysql;

use Phalcon\Migrations\Exception\IndexColumnNotInTable;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_keys;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * The names of the columns compare one letter at a time, as the server compares them
 *
 * @see https://github.com/phalcon/migrations/issues/739
 */
final class Issue739Test extends AbstractMysqlTestCase
{
    private const DIR   = 'mysql-test/issue-739';
    private const TABLE = 'issue_739';

    /**
     * The name of the column, and the name in the file: a sigma at the end of a word, and an I with a dot
     *
     * @return array<string, array{string, string}>
     */
    public static function nameProvider(): array
    {
        return [
            'upper case sigma' => ["\u{39F}\u{3A3}", "\u{3BF}\u{3C3}"],
            'lower case sigma' => ["\u{3BF}\u{3C3}", "\u{39F}\u{3A3}"],
            'an I with a dot'  => ["\u{130}D", 'id'],
        ];
    }

    /**
     * The load finds the type of the column: an empty field is the number 0
     */
    #[DataProvider('nameProvider')]
    public function testBatchInsertTakesTheColumnInAnotherCase(string $column, string $other): void
    {
        $dir = $this->getOutputDir(self::DIR) . '/';
        mkdir($dir . '1.0.0');
        file_put_contents($dir . '1.0.0/' . self::TABLE . '.dat', "1,\n");
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (n INT, `$column` TINYINT(1))");
        Migration::setup(static::getMigrationsConfig());
        Migration::setMigrationPath($dir);
        $migration = new MigrationFake();
        $migration->setVersion('1.0.0');

        $migration->batchInsert(self::TABLE, ['n', $other]);

        $rows = $this->getPhalconDb()->fetchAll('SELECT * FROM ' . self::TABLE);
        $this->assertEquals([['n' => 1, $column => 0]], $rows);
    }

    /**
     * The final sigma is another letter for the server
     */
    public function testRunStopsForAnotherLetter(): void
    {
        $this->expectException(IndexColumnNotInTable::class);

        $this->runMorph("\u{3BF}\u{3C3}", "\u{3BF}\u{3C2}");
    }

    #[DataProvider('nameProvider')]
    public function testRunTakesTheColumnInAnotherCase(string $column, string $other): void
    {
        $this->runMorph($column, $other);

        $indexes = $this->getPhalconDb()->listIndexes($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);
        $this->assertSame(['idx_n', 'PRIMARY'], array_keys($indexes));
    }

    /**
     * A primary key and an index have the other form of the name
     */
    private function runMorph(string $column, string $other): void
    {
        $dir = $this->getOutputDir(self::DIR);
        mkdir($dir . '/1.0.0');
        file_put_contents(
            $dir . '/1.0.0/' . self::TABLE . '.php',
            <<<PHP
                <?php

                use Phalcon\Migrations\Db\Column;
                use Phalcon\Migrations\Db\Index;
                use Phalcon\Migrations\Mvc\Model\Migration;

                return new class extends Migration {
                    public function morph(): void
                    {
                        \$this->morphTable('issue_739', [
                            'columns' => [
                                new Column('$column', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                                new Column('n', ['type' => Column::TYPE_INTEGER]),
                            ],
                            'indexes' => [
                                new Index('PRIMARY', ['$other'], 'PRIMARY'),
                                new Index('idx_n', ['n', '$other']),
                            ],
                        ]);
                    }
                };
                PHP
        );

        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $dir,
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
