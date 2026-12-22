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
use function file_put_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_match;
use function preg_replace;
use function sprintf;

/**
 * A DECIMAL column with no size in the file: MySQL makes DECIMAL(10,0), so a run of the same file
 * changes no column.
 *
 * @see https://github.com/phalcon/migrations/issues/595
 */
final class Issue595Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_595';

    /**
     * The other direction: a file with no size is DECIMAL(10,0), so a DECIMAL(12,0) column changes.
     * The scale is the same, so only the size gives the change.
     */
    public function testRunOfAFileWithNoSizeChangesAColumnWithAnotherSize(): void
    {
        $this->createTable('DECIMAL(12,0)');
        $this->generate(__FUNCTION__);
        $this->removeDecimalSize(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringContainsString('CHANGE COLUMN', $output);
    }

    public function testRunOfAFileWithNoSizeChangesNoColumn(): void
    {
        $this->createTable('DECIMAL');
        $this->generate(__FUNCTION__);
        $this->removeDecimalSize(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
    }

    private function createTable(string $type): void
    {
        $this->getPhalconDb()->execute(
            sprintf('CREATE TABLE %s (id INT PRIMARY KEY, d %s NOT NULL)', self::TABLE, $type)
        );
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
     * Removes the size and the scale of the column d from the file of generate
     */
    private function removeDecimalSize(string $name): void
    {
        $file = $this->getOutputPath($name) . '/1.0.0/' . self::TABLE . '.php';
        $code = (string) file_get_contents($file);
        $code = (string) preg_replace("/('d',\s*\[[^\]]*?),\s*'size' => \d+/", '$1', $code, 1);
        $code = (string) preg_replace("/('d',\s*\[[^\]]*?),\s*'scale' => \d+/", '$1', $code, 1);
        $this->assertSame(1, preg_match("/'d',\s*\[\s*('type' => Column::TYPE_DECIMAL[^\]]*)\]/", $code, $matches));
        $this->assertStringNotContainsString("'size'", $matches[1]);
        $this->assertStringNotContainsString("'scale'", $matches[1]);
        file_put_contents($file, $code);
    }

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
}
