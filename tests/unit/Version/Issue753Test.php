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

namespace Phalcon\Migrations\Tests\Unit\Version;

use DirectoryIterator;
use PDO;
use Phalcon\Migrations\Exception\CannotWriteFile;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection;

use function array_keys;
use function chmod;
use function file_get_contents;
use function function_exists;
use function is_link;
use function ksort;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function posix_geteuid;
use function rename;
use function str_repeat;
use function symlink;
use function unlink;

/**
 * generate stops when it cannot write a migration file, and the version folder stays as it was
 *
 * @see https://github.com/phalcon/migrations/issues/753
 */
final class Issue753Test extends AbstractTestCase
{
    private string $dir = '';

    /**
     * The name of a table that is too long for the name of a file
     */
    private string $longName = '';

    private ?PDO $pdo = null;

    protected function setUp(): void
    {
        parent::setUp();

        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
        Migrations::resetStorage();
        $this->dir      = $this->getOutputDir('issue-753');
        $this->longName = str_repeat('x', 255);
        mkdir($this->dir . '/migrations');
        $this->pdo = new PDO('sqlite:' . $this->dir . '/db');
        $this->pdo->exec('CREATE TABLE a (id INTEGER)');
        $this->pdo->exec('INSERT INTO a VALUES (7)');
    }

    protected function tearDown(): void
    {
        // removeDir() of the next test cannot remove a link that has no target
        $file = $this->dir . '/migrations/1.0.0/a.php';
        if (is_link($file)) {
            unlink($file);
        }

        $this->pdo = null;
        Migrations::resetStorage();

        parent::tearDown();
    }

    /**
     * The data file of the table "a" has no error, and the migration file of the other table has one
     */
    public function testAFileThatCannotBeWrittenKeepsTheFilesOfTheVersion(): void
    {
        $this->generate(['exportDataFromTables' => ['a']]);
        $old = $this->files();
        $this->changeTable();
        $this->createLongTable();

        $this->assertStop(
            ['exportDataFromTables' => ['a'], 'force' => true],
            $this->dir . '/migrations/.generate-1.0.0/1.0.0/' . $this->longName . '.php',
            'File name too long'
        );

        $this->assertSame(['a.dat', 'a.php'], array_keys($old));
        $this->assertSame($old, $this->files());
        $this->assertSame(['1.0.0'], $this->names($this->dir . '/migrations'));
    }

    public function testAFileThatCannotBeWrittenLeavesNoVersion(): void
    {
        $this->createLongTable();

        $this->assertStop(
            [],
            $this->dir . '/migrations/.generate-1.0.0/1.0.0/' . $this->longName . '.php',
            'File name too long'
        );

        $this->assertSame([], $this->names($this->dir . '/migrations'));
    }

    /**
     * As a data file (#663)
     */
    public function testForceReplacesAFileThatIsNotWritable(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('The root user can write each file');
        }

        $this->generate();
        chmod($this->dir . '/migrations/1.0.0/a.php', 0444);
        $this->changeTable();

        $this->generate(['force' => true]);

        $this->assertStringContainsString("'v'", $this->files()['a.php']);
        $this->assertSame(['1.0.0'], $this->names($this->dir . '/migrations'));
    }

    public function testForceReplacesALinkAndNotItsTarget(): void
    {
        $file   = $this->dir . '/migrations/1.0.0/a.php';
        $target = $this->dir . '/target.php';
        $this->generate();
        rename($file, $target);
        symlink($target, $file);
        $old = file_get_contents($target);
        $this->changeTable();

        $this->generate(['force' => true]);

        $this->assertFalse(is_link($file));
        $this->assertStringContainsString("'v'", $this->files()['a.php']);
        $this->assertStringEqualsFile($target, $old);
    }

    public function testForceStopsForAFolderWithTheNameOfTheFile(): void
    {
        $file = $this->dir . '/migrations/1.0.0/a.php';
        $this->generate();
        unlink($file);
        mkdir($file);

        $this->assertStop(['exportData' => 'always', 'force' => true], $file, 'Is a directory');

        $this->assertSame(['1.0.0'], $this->names($this->dir . '/migrations'));
    }

    private function assertStop(array $options, string $file, string $reason): void
    {
        try {
            $this->generate($options);
            $this->fail('generate did not stop');
        } catch (CannotWriteFile $error) {
            $this->assertSame("Unable to write '$file' file. $reason", $error->getMessage());
        }
    }

    private function changeTable(): void
    {
        $this->pdo->exec('ALTER TABLE a ADD COLUMN v VARCHAR(10)');
        $this->pdo->exec("INSERT INTO a VALUES (8, 'x')");
    }

    private function createLongTable(): void
    {
        $this->pdo->exec('CREATE TABLE ' . $this->longName . ' (id INTEGER)');
    }

    /**
     * @return array<string, string> The text of each file of the version, by its name
     */
    private function files(): array
    {
        $files = [];
        foreach ($this->names($this->dir . '/migrations/1.0.0') as $name) {
            $files[$name] = (string) file_get_contents($this->dir . '/migrations/1.0.0/' . $name);
        }

        ksort($files);

        return $files;
    }

    private function generate(array $options = []): void
    {
        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => Config::fromArray([
                    'database' => ['adapter' => 'sqlite', 'dbname' => $this->dir . '/db'],
                ]),
                'migrationsDir' => $this->dir . '/migrations',
                'tableName'     => '@',
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * @return list<string> Also the hidden folders
     */
    private function names(string $folder): array
    {
        $names = [];
        foreach (new DirectoryIterator($folder) as $file) {
            if (!$file->isDot()) {
                $names[] = $file->getFilename();
            }
        }

        return $names;
    }
}
