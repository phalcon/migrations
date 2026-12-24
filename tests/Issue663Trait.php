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

namespace Phalcon\Migrations\Tests;

use DirectoryIterator;
use Phalcon\Migrations\Exception\DatabaseError;
use Phalcon\Migrations\Exception\DatabaseTableNotFound;
use Phalcon\Migrations\Migrations;

use function array_keys;
use function array_map;
use function file_get_contents;
use function file_put_contents;
use function ksort;
use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * A stop of generate with data replaced the data files of a version folder that was there, and an
 * SQL error left a new folder. Now the data files go into the version folder only with no stop.
 *
 * @see https://github.com/phalcon/migrations/issues/663
 */
trait Issue663Trait
{
    /**
     * With no stop, the new files replace the old ones. Another file of the folder stays.
     */
    public function testGenerateWithForceReplacesTheFiles(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->createTable('issue_663_a');
        $this->generate($dir, 'issue_663_a');
        file_put_contents($dir . '/1.0.0/issue_663_old.dat', 'a table of an earlier run');
        $old = $this->files($dir . '/1.0.0');
        $this->changeTable('issue_663_a');

        $this->generate($dir, 'issue_663_a', ['force' => true]);

        $new = $this->files($dir . '/1.0.0');
        $this->assertSame(['issue_663_a.dat', 'issue_663_a.php', 'issue_663_old.dat'], array_keys($new));
        $this->assertSame("7,NULL\n8,x\n", $new['issue_663_a.dat']);
        $this->assertNotSame($old['issue_663_a.php'], $new['issue_663_a.php']);
        $this->assertSame('a table of an earlier run', $new['issue_663_old.dat']);
        $this->assertSame(['1.0.0'], $this->folders($dir));
    }

    /**
     * A generate that was killed leaves its hidden folder: the next one does not use its files
     */
    public function testGenerateRemovesTheFolderOfAKilledGenerate(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->createTable('issue_663_a');
        $this->createTable('issue_663_b');
        mkdir($dir . '/.generate-1.0.0/1.0.0', 0777, true);
        file_put_contents($dir . '/.generate-1.0.0/1.0.0/issue_663_a.dat', 'data of the killed run');

        $this->generate($dir, 'issue_663_a,issue_663_b', [
            'exportData'           => null,
            'exportDataFromTables' => ['issue_663_b'],
        ]);

        $this->assertSame(
            ['issue_663_a.php', 'issue_663_b.dat', 'issue_663_b.php'],
            array_keys($this->files($dir . '/1.0.0'))
        );
        $this->assertSame(['1.0.0'], $this->folders($dir));
    }

    /**
     * The name of a table can have only digits, and the path of the migrations folder can have the
     * characters of a pattern
     */
    public function testGenerateWritesTheDataOfATableWithDigits(): void
    {
        $dir   = $this->getOutputDir(__FUNCTION__ . '[1] x') . '/';
        $quote = $this->getPhalconDb()->getConnection()->quoteIdentifier('663');
        $this->createTable($quote);

        $this->generate($dir, '663');

        $this->assertSame(['663.dat', '663.php'], array_map('strval', array_keys($this->files($dir . '1.0.0'))));
        $this->assertSame("7\n", $this->files($dir . '1.0.0')['663.dat']);
        $this->assertSame(['1.0.0'], $this->folders($dir));
    }

    /**
     * The database stops the export of the second name: the new folder does not stay
     */
    public function testSqlErrorOfTheExportLeavesNoFolder(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->createTable('issue_663_a');
        $this->getPhalconDb()->execute('CREATE VIEW issue_663_view AS ' . self::QUERY_WITH_ERROR);

        try {
            $this->generate($dir, 'issue_663_a,issue_663_view');
            $this->fail('generate did not stop');
        } catch (DatabaseError) {
            $this->assertSame([], $this->folders($dir));
        } finally {
            $this->getPhalconDb()->execute('DROP VIEW issue_663_view');
        }
    }

    /**
     * The stop comes after the export of the first table
     */
    public function testStopWithForceKeepsTheFiles(): void
    {
        $dir = $this->getOutputDir(__FUNCTION__);
        $this->createTable('issue_663_a');
        $this->generate($dir, 'issue_663_a');
        $old = $this->files($dir . '/1.0.0');
        $this->changeTable('issue_663_a');

        try {
            $this->generate($dir, 'issue_663_a,issue_663_missing', ['force' => true]);
            $this->fail('generate did not stop');
        } catch (DatabaseTableNotFound) {
            $this->assertSame($old, $this->files($dir . '/1.0.0'));
            $this->assertSame(['1.0.0'], $this->folders($dir));
        }
    }

    private function changeTable(string $table): void
    {
        $this->getPhalconDb()->execute("ALTER TABLE {$table} ADD COLUMN v VARCHAR(10)");
        $this->getPhalconDb()->execute("INSERT INTO {$table} VALUES (8, 'x')");
    }

    private function createTable(string $table): void
    {
        $this->getPhalconDb()->execute("CREATE TABLE {$table} (id INTEGER NOT NULL PRIMARY KEY)");
        $this->getPhalconDb()->execute("INSERT INTO {$table} VALUES (7)");
    }

    /**
     * @return array<array-key, string> The name of each file to its text
     */
    private function files(string $folder): array
    {
        $files = [];
        foreach (new DirectoryIterator($folder) as $file) {
            if ($file->isFile()) {
                $files[$file->getFilename()] = (string) file_get_contents($file->getPathname());
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * @return list<string> Also the hidden folders
     */
    private function folders(string $dir): array
    {
        $folders = [];
        foreach (new DirectoryIterator($dir) as $file) {
            if ($file->isDir() && !$file->isDot()) {
                $folders[] = $file->getFilename();
            }
        }

        return $folders;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function generate(string $dir, string $tables, array $options = []): void
    {
        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
                'tableName'     => $tables,
                'version'       => '1.0.0',
                'exportData'    => 'always',
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
