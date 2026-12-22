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

    public function testRunOfAFileWithNoSizeChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->removeDecimalSize(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            sprintf('CREATE TABLE %s (id INT PRIMARY KEY, d DECIMAL NOT NULL)', self::TABLE)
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

    private function removeDecimalSize(string $name): void
    {
        $file = $this->getOutputPath($name) . '/1.0.0/' . self::TABLE . '.php';
        $code = (string) file_get_contents($file);
        $code = (string) preg_replace("/,\s*'size' => 10/", '', $code, 1);
        $code = (string) preg_replace("/,\s*'scale' => 0/", '', $code, 1);
        $this->assertMatchesRegularExpression("/'d',\s*\[\s*'type' => Column::TYPE_DECIMAL/s", $code);
        $this->assertStringNotContainsString("'size' => 10", $code);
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
