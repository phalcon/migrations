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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;

use function file_get_contents;
use function ob_end_clean;
use function ob_start;
use function sprintf;

/**
 * MySQL 8.0 keeps a cache of the statistics of information_schema.tables
 * (also auto_increment). The migration has the live value.
 *
 * @see https://github.com/phalcon/migrations/issues/275
 */
final class Issue275Test extends AbstractMysqlTestCase
{
    public function testGenerateWritesTheLiveAutoIncrement(): void
    {
        $table = 'issue_275_generate';
        $this->createTableWithRows($table);

        $migrationsDir = $this->getOutputDir($table);
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $migrationsDir,
                'tableName'     => $table,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }

        $this->assertStringContainsString(
            "'AUTO_INCREMENT' => '4'",
            (string) file_get_contents($migrationsDir . '/1.0.0/' . $table . '.php')
        );
    }

    public function testGetTableOptionsGivesTheLiveAutoIncrement(): void
    {
        $table = 'issue_275_options';
        $this->createTableWithRows($table);

        $options = $this->getPhalconDb()->getTableOptions($_ENV['MYSQL_TEST_DB_DATABASE'], $table);

        $this->assertSame('4', (string) $options['auto_increment']);
    }

    /**
     * A new table with an auto increment column and three rows: the next
     * value is 4. A read of the statistics before the inserts (for example an
     * earlier generate) fills the cache of MySQL 8.0 with the value of the
     * empty table.
     */
    private function createTableWithRows(string $table): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            sprintf('CREATE TABLE `%s` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `v` INT)', $table)
        );
        $db->fetchOne(
            'SELECT auto_increment FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = :table',
            ['table' => $table]
        );
        $db->execute(sprintf('INSERT INTO `%s` (`v`) VALUES (1), (2), (3)', $table));
    }
}
