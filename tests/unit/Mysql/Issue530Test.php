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
 * A DECIMAL column with the scale 0: a run of the file changes no column
 *
 * @see https://github.com/phalcon/migrations/issues/530
 */
final class Issue530Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_530';

    public function testRunOfAFileWithAnotherScaleChangesTheColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->setScale(__FUNCTION__, 2);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringContainsString('CHANGE COLUMN `d` `d` DECIMAL(10,2)', $output);
        $row = $this->getPhalconDb()->fetchOne(
            "SELECT numeric_scale AS scale FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = '" . self::TABLE . "' AND column_name = 'd'"
        );
        $this->assertSame(2, (int) $row['scale']);
    }

    public function testRunOfAFileWithScaleZeroChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $this->setScale(__FUNCTION__, 0);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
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
                'CREATE TABLE %s (id INT PRIMARY KEY, d DECIMAL(10,0) DEFAULT 5, e DECIMAL(10,2) DEFAULT 5)',
                self::TABLE
            )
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
     * A scale for the column d in the file, as a person writes it
     */
    private function setScale(string $name, int $scale): void
    {
        $file = $this->getOutputPath($name) . '/1.0.0/' . self::TABLE . '.php';
        file_put_contents(
            $file,
            (string) preg_replace(
                "/('d',\s*\[.*?'size' => 10)/s",
                '$1, \'scale\' => ' . $scale,
                (string) file_get_contents($file),
                1
            )
        );
    }
}
