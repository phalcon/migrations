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
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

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

    #[DataProvider('pathNameProvider')]
    public function testGenerateStopsOnAPathInTheNameOfAListedTable(string $table): void
    {
        $this->createTable($table);

        $this->assertGenerateStops(__FUNCTION__, $table, $table);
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
     * Generate stops on the table $stop, and the folder of the test has no file: the migrations
     * folder is <folder of the test>/m, so a name with ../../ writes to the folder of the test
     */
    private function assertGenerateStops(string $name, string $tables, string $stop): void
    {
        try {
            $this->generate($name, $tables);
            $this->fail('Generate must stop');
        } catch (TableNameNotAFileName $exception) {
            $this->assertSame(
                "The name of the table '" . $stop . "' cannot be a file name: it has '/', '\\' or a NUL "
                . "byte, or it is '.' or '..'. Rename the table, or leave it out of generate.",
                $exception->getMessage()
            );
        }

        $this->assertSame([], $this->files($this->getOutputPath(self::DIR . '/' . $name)));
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
     * folder of the test
     */
    private function generate(string $name, string $tables): string
    {
        $root = $this->getOutputDir(self::DIR . '/' . $name);
        ob_start();
        try {
            Migrations::generate([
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
