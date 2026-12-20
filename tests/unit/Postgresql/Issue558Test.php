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

namespace Phalcon\Migrations\Tests\Unit\Postgresql;

use FilesystemIterator;
use Phalcon\Migrations\Exception\TableNameNotAFileName;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Version\ItemCollection as VersionCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function dirname;
use function ob_end_clean;
use function ob_start;
use function sort;
use function strlen;
use function substr;

/**
 * Generate makes the name of a file from the name of a table: a name with "/", "\" or a NUL byte,
 * or the name "." or "..", stops generate before it writes a file
 *
 * @see https://github.com/phalcon/migrations/issues/558
 */
final class Issue558Test extends AbstractPostgresqlTestCase
{
    private const DIR = 'issue-558';

    /**
     * @return array<string, array{string}>
     */
    public static function pathNameProvider(): array
    {
        return [
            'two parent folders' => ['../../issue_558_out'],
            'a slash'            => ['issue_558/sub'],
            'a backslash'        => ['issue_558\sub'],
            'a dot'              => ['.'],
            'two dots'           => ['..'],
        ];
    }

    /**
     * Generate makes no file for the log table: a path in its name does not stop generate
     */
    public function testGenerateLeavesOutTheLogTableWithAPathInTheName(): void
    {
        $this->createTable('issue_558_a');
        $this->createTable('issue_558/log');

        $root = $this->generate(__FUNCTION__, '@', ['log-table' => 'issue_558/log']);

        $this->assertSame(['/m/1.0.0/issue_558_a.dat', '/m/1.0.0/issue_558_a.php'], $this->files($root));
    }

    public function testGenerateOfADryRunStopsOnAPathInTheName(): void
    {
        $this->createTable('issue_558_a');
        $this->createTable('../../issue_558_out');

        $this->assertGenerateStops(__FUNCTION__, '@', '../../issue_558_out', ['dry' => true]);
    }

    public function testGenerateOfAListStopsBeforeTheFileOfTheFirstTable(): void
    {
        $this->createTable('issue_558_a');
        $this->createTable('../../issue_558_out');

        $this->assertGenerateStops(__FUNCTION__, 'issue_558_a,../../issue_558_out', '../../issue_558_out');
    }

    public function testGenerateOfAllTablesStopsBeforeAnyFile(): void
    {
        $this->createTable('issue_558_a');
        $this->createTable('../../issue_558_out');

        $this->assertGenerateStops(__FUNCTION__, '@', '../../issue_558_out');
    }

    public function testGenerateOfAPrefixStopsOnAPathInTheName(): void
    {
        $this->createTable('issue_558_a');
        $this->createTable('issue_558/sub');

        $this->assertGenerateStops(__FUNCTION__, 'issue_558*', 'issue_558/sub');
    }

    /**
     * A direct call of the generate of one table writes the data file of the table
     */
    public function testGenerateOfOneTableStopsBeforeTheDataFile(): void
    {
        $this->createTable('../../issue_558_out');
        $root = $this->getOutputDir(self::DIR . '/' . __FUNCTION__);
        $this->getOutputDir(self::DIR . '/' . __FUNCTION__ . '/m/1.0.0');
        Migration::setup(static::getMigrationsConfig());
        Migration::setMigrationPath($root . '/m');

        try {
            Migration::generate(VersionCollection::createItem('1.0.0'), '../../issue_558_out', 'always');
            $this->fail('Generate must stop');
        } catch (TableNameNotAFileName $exception) {
            $this->assertStringContainsString("'../../issue_558_out'", $exception->getMessage());
        }

        $this->assertSame([], $this->files($root));
    }

    #[DataProvider('pathNameProvider')]
    public function testGenerateStopsOnAPathInTheNameOfAListedTable(string $table): void
    {
        $this->createTable($table);

        $this->assertGenerateStops(__FUNCTION__, $table, $table);
    }

    /**
     * With force, the version folder can exist before generate: it stays after the stop
     */
    public function testGenerateWithForceKeepsTheVersionFolderThatExists(): void
    {
        $this->createTable('../../issue_558_out');
        $version = $this->getOutputDir(self::DIR . '/' . __FUNCTION__ . '/m/1.0.0');

        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => dirname($version),
                'tableName'     => '@',
                'version'       => '1.0.0',
                'exportData'    => 'always',
                'force'         => true,
            ]);
            $this->fail('Generate must stop');
        } catch (TableNameNotAFileName $exception) {
            $this->assertStringContainsString("'../../issue_558_out'", $exception->getMessage());
        } finally {
            ob_end_clean();
        }

        $this->assertDirectoryExists($version);
    }

    /**
     * With no data, generate makes the version folder only when it writes the files
     */
    public function testGenerateWithNoDataStopsBeforeTheVersionFolder(): void
    {
        $this->createTable('issue_558_a');
        $this->createTable('../../issue_558_out');

        $this->assertGenerateStops(
            __FUNCTION__,
            'issue_558_a,../../issue_558_out',
            '../../issue_558_out',
            ['exportData' => null]
        );
    }

    /**
     * A dot in a name that is not "." or ".." is a part of the file name
     */
    public function testGenerateWritesATableWithADotInTheName(): void
    {
        $this->createTable('issue_558.a');
        $this->createTable('..issue_558');

        $root = $this->generate(__FUNCTION__, 'issue_558.a,..issue_558');

        $this->assertSame(
            [
                '/m/1.0.0/..issue_558.dat',
                '/m/1.0.0/..issue_558.php',
                '/m/1.0.0/issue_558.a.dat',
                '/m/1.0.0/issue_558.a.php',
            ],
            $this->files($root)
        );
    }

    /**
     * Generate stops on the table $stop, the folder of the test has no file, and the version folder
     * does not exist: the migrations folder is <folder of the test>/m, so a name with ../../ writes
     * to the folder of the test
     *
     * @param array<string, mixed> $options
     */
    private function assertGenerateStops(string $name, string $tables, string $stop, array $options = []): void
    {
        try {
            $this->generate($name, $tables, $options);
            $this->fail('Generate must stop');
        } catch (TableNameNotAFileName $exception) {
            $this->assertSame(
                "The name of the table '" . $stop . "' cannot be a file name: it has '/', '\\' or a NUL "
                . "byte, or it is '.' or '..'. Rename the table, or leave it out of generate.",
                $exception->getMessage()
            );
        }

        $this->assertSame([], $this->files($this->getOutputPath(self::DIR . '/' . $name)));
        $this->assertDirectoryDoesNotExist($this->getOutputPath(self::DIR . '/' . $name . '/m/1.0.0'));
    }

    /**
     * A table with a row
     */
    private function createTable(string $table): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE "' . $table . '" (id INT PRIMARY KEY)');
        $db->execute('INSERT INTO "' . $table . '" (id) VALUES (1)');
    }

    /**
     * The files in the folder and in its folders, sorted
     *
     * @return list<string>
     */
    private function files(string $dir): array
    {
        $files    = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $files[] = substr((string) $file, strlen($dir));
        }
        sort($files);

        return $files;
    }

    /**
     * Generate version 1.0.0 of the tables with their data into <folder of the test>/m; the
     * folder of the test. The options replace the defaults.
     *
     * @param array<string, mixed> $options
     */
    private function generate(string $name, string $tables, array $options = []): string
    {
        $root = $this->getOutputDir(self::DIR . '/' . $name);
        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir(self::DIR . '/' . $name . '/m'),
                'tableName'     => $tables,
                'version'       => '1.0.0',
                'exportData'    => 'always',
            ]);
        } finally {
            ob_end_clean();
        }

        return $root;
    }
}
