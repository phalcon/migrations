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

use function array_column;
use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;
use function str_replace;

/**
 * The ON UPDATE of an INVISIBLE or a NOT SECONDARY column: these words follow
 * it in the extra of the column
 *
 * @see https://github.com/phalcon/migrations/issues/510
 */
final class Issue510Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_510';

    public function testListColumnsKeepsTheOnUpdateOfAnInvisibleColumn(): void
    {
        $this->createTable();

        $columns = $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $this->assertSame('CURRENT_TIMESTAMP', $columns['hidden']->getOnUpdate());
        $this->assertSame('CURRENT_TIMESTAMP(3)', $columns['precise']->getOnUpdate());
        $this->assertSame('CURRENT_TIMESTAMP', $columns['no_second']->getOnUpdate());
        $this->assertSame('CURRENT_TIMESTAMP(3)', $columns['both_words']->getOnUpdate());
        $this->assertNull($columns['plain']->getOnUpdate());
    }

    public function testRunCreatesTableWithTheOnUpdate(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $this->getPhalconDb()->dropTable(self::TABLE, $_ENV['MYSQL_TEST_DB_DATABASE']);
        $this->runMigration(__FUNCTION__);

        $extra = $this->describeTable();
        $this->assertStringContainsString('on update CURRENT_TIMESTAMP', $extra['hidden']);
        $this->assertStringContainsString('on update CURRENT_TIMESTAMP(3)', $extra['precise']);
        $this->assertStringContainsString('on update CURRENT_TIMESTAMP', $extra['no_second']);
        $this->assertStringContainsString('on update CURRENT_TIMESTAMP(3)', $extra['both_words']);

        // The package does not support INVISIBLE and NOT SECONDARY (upgrade step 33)
        $this->assertStringNotContainsString('INVISIBLE', $extra['hidden']);
        $this->assertStringNotContainsString('NOT SECONDARY', $extra['no_second']);
    }

    /**
     * A file of an earlier version has no ON UPDATE for the column: the file
     * wins, and the column also loses INVISIBLE or NOT SECONDARY (upgrade step 33)
     */
    public function testRunOfAnOlderFileRemovesTheOnUpdate(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->writeOlderFile(__FUNCTION__);

        $this->runMigration(__FUNCTION__);

        $extra = $this->describeTable();
        $this->assertStringNotContainsString('on update', $extra['hidden']);
        $this->assertStringNotContainsString('INVISIBLE', $extra['hidden']);
        $this->assertStringNotContainsString('on update', $extra['no_second']);
        $this->assertStringNotContainsString('NOT SECONDARY', $extra['no_second']);
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            sprintf(
                'CREATE TABLE %s (
                    id         INT NOT NULL PRIMARY KEY,
                    hidden     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP INVISIBLE,
                    precise    TIMESTAMP(3) NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3) INVISIBLE,
                    no_second  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT SECONDARY,
                    both_words TIMESTAMP(3) NULL ON UPDATE CURRENT_TIMESTAMP(3) NOT SECONDARY INVISIBLE,
                    plain      INT NULL INVISIBLE
                )',
                self::TABLE
            )
        );
    }

    /**
     * The extra of each column, from the server
     *
     * @return array<string, string>
     */
    private function describeTable(): array
    {
        $rows = $this->getPhalconDb()->fetchAll(
            "SELECT column_name AS name, extra AS extra
             FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = '" . self::TABLE . "'"
        );

        return array_column($rows, 'extra', 'name');
    }

    private function generate(string $name): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($name),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The output of the run, with the SQL that it sends
     */
    private function runMigration(string $name): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath($name),
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * The columns hidden and no_second in the form of an earlier version: no
     * onUpdate key
     */
    private function writeOlderFile(string $name): void
    {
        $file = $this->getOutputPath($name) . '/1.0.0/' . self::TABLE . '.php';
        file_put_contents(
            $file,
            str_replace('\'onUpdate\' => "CURRENT_TIMESTAMP",', '', (string) file_get_contents($file))
        );
    }
}
