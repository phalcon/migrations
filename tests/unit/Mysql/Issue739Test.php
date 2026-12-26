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
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use PHPUnit\Framework\Attributes\TestWith;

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
     * The final sigma is another letter for the server
     */
    public function testRunStopsForAnotherLetter(): void
    {
        $this->expectException(IndexColumnNotInTable::class);

        $this->runMorph("\u{3BF}\u{3C3}", "\u{3BF}\u{3C2}");
    }

    /**
     * A sigma at the end of a word, and an I with a dot
     */
    #[TestWith(["\u{39F}\u{3A3}", "\u{3BF}\u{3C3}"])]
    #[TestWith(["\u{3BF}\u{3C3}", "\u{39F}\u{3A3}"])]
    #[TestWith(["\u{130}D", 'id'])]
    public function testRunTakesTheColumnInAnotherCase(string $column, string $other): void
    {
        $this->runMorph($column, $other);

        $indexes = $this->getPhalconDb()->listIndexes($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);
        $keys    = $this->getPhalconDb()->listReferences($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);
        $this->assertSame(['idx_parent', 'PRIMARY'], array_keys($indexes));
        $this->assertSame(['fk_parent'], array_keys($keys));
    }

    /**
     * A primary key, an index and a foreign key have the other form of the name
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
                use Phalcon\Migrations\Db\Reference;
                use Phalcon\Migrations\Mvc\Model\Migration;

                return new class extends Migration {
                    public function morph(): void
                    {
                        \$this->morphTable('issue_739', [
                            'columns'    => [
                                new Column('$column', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                                new Column('parent', ['type' => Column::TYPE_INTEGER]),
                            ],
                            'indexes'    => [
                                new Index('PRIMARY', ['$other'], 'PRIMARY'),
                                new Index('idx_parent', ['parent', '$other']),
                            ],
                            'references' => [
                                new Reference('fk_parent', [
                                    'referencedTable'   => 'issue_739',
                                    'columns'           => ['parent'],
                                    'referencedColumns' => ['$other'],
                                ]),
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
