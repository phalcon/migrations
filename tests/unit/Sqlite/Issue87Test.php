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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection;

use function array_column;
use function array_keys;
use function array_merge;
use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function realpath;
use function sort;

use const DIRECTORY_SEPARATOR;

/**
 * A migration file can return an anonymous class (no class name). Files with
 * a class name (the old format) run as before.
 *
 * @see https://github.com/phalcon/migrations/issues/87
 */
final class Issue87Test extends AbstractTestCase
{
    private AdapterInterface $db;
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);

        $this->dir = $this->getOutputDir('issue-87');
        $this->db  = AdapterFactory::create(Connection::fromConfig($this->config()));
    }

    protected function tearDown(): void
    {
        Migrations::resetStorage();
        parent::tearDown();
    }

    public function testClassOfOtherFileStops(): void
    {
        $base  = $this->getOutputDir('issue-87-twice');
        $first = $this->writeMigrationFile($base . '/a', '1.0.0', 'issue_87_twice', ['id']);
        $this->writeMigrationFile($base . '/b', '1.0.0', 'issue_87_twice', ['id']);
        $this->runMigrations([$base . '/a']);
        Migrations::resetStorage();

        $message = null;
        try {
            $this->runMigrations([$base . '/b'], ['config' => $this->config('second.sqlite')]);
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
        }

        $this->assertSame(
            "The class 'Issue87TwiceMigration_100' of '" . $base . "/b/1.0.0/issue_87_twice.php' "
            . "is already declared in '" . realpath($first) . "'",
            $message
        );
    }

    public function testClassOfSameFileByOtherPathIsReused(): void
    {
        $dir = $this->getOutputDir('issue-87-path');
        $this->writeMigrationFile($dir, '1.0.0', 'issue_87_path', ['id']);
        $this->runMigrations([$dir]);
        Migrations::resetStorage();

        $second = $this->config('second.sqlite');
        $this->runMigrations([$dir . '/.'], ['config' => $second]);

        $db = AdapterFactory::create(Connection::fromConfig($second));
        $this->assertSame(['id'], array_keys($db->listColumns('', 'issue_87_path')));
    }

    public function testErrorOfNewFileNamesFile(): void
    {
        // SQLite cannot add a NOT NULL column with no default to a table with rows
        $this->db->execute('CREATE TABLE issue_87_error (id INTEGER NOT NULL PRIMARY KEY)');
        $this->db->execute('INSERT INTO issue_87_error (id) VALUES (1)');

        $dir  = $this->getOutputDir('issue-87-error');
        $file = $this->writeFile(
            $dir,
            '1.0.0',
            'issue_87_error',
            <<<'PHP'
            <?php

            use Phalcon\Migrations\Db\Column;
            use Phalcon\Migrations\Mvc\Model\Migration;

            return new class extends Migration {
                public function morph(): void
                {
                    $this->morphTable('issue_87_error', [
                        'columns' => [
                            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                            new Column('name', ['type' => Column::TYPE_TEXT, 'notNull' => true]),
                        ],
                    ]);
                }
            };
            PHP
        );

        $message = '';
        try {
            $this->runMigrations([$dir]);
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
        }

        $this->assertStringContainsString("In '" . realpath($file) . "' migration.", $message);
        $this->assertStringContainsString('1.0.0' . DIRECTORY_SEPARATOR . 'issue_87_error.php', $message);
        $this->assertStringNotContainsString("\0", $message);
        $this->assertStringNotContainsString('@anonymous', $message);
    }

    public function testExportNewFiles(): void
    {
        $this->db->execute('CREATE TABLE issue_87_export (id INTEGER NOT NULL PRIMARY KEY)');
        $dir = $this->getOutputDir('issue-87-export');
        $this->generate($dir, ['version' => '1.0.0']);

        ob_start();
        try {
            Migrations::export(['config' => $this->config(), 'migrationsDir' => [$dir], 'tableName' => '@']);
        } finally {
            $sql = (string) ob_get_clean();
        }

        $this->assertStringContainsString('CREATE TABLE "issue_87_export"', $sql);
    }

    public function testGenerateAndRunNewFiles(): void
    {
        $this->db->execute('CREATE TABLE "issue 87 space" (id INTEGER NOT NULL PRIMARY KEY, name TEXT)');
        $this->db->execute("INSERT INTO \"issue 87 space\" (id, name) VALUES (1, 'a'), (2, 'b')");
        $this->db->execute('CREATE TABLE "issue_87_o\'brien" (id INTEGER NOT NULL PRIMARY KEY)');
        $dir = $this->getOutputDir('issue-87-generate');

        $this->generate($dir, ['version' => '1.0.0', 'exportData' => 'always']);

        foreach (['issue 87 space', "issue_87_o'brien"] as $table) {
            $code = (string) file_get_contents($dir . '/1.0.0/' . $table . '.php');
            $this->assertStringContainsString('return new class extends Migration {', $code);
            $this->assertStringNotContainsString('Migration_', $code);
            $this->db->dropTable($table, '');
        }

        $this->runMigrations([$dir]);

        $this->assertSame(['id', 'name'], $this->columns('issue 87 space'));
        $this->assertSame(['id'], $this->columns("issue_87_o'brien"));
        $this->assertCount(2, $this->db->fetchAll('SELECT id FROM "issue 87 space"'));
    }

    public function testGenerateTwiceMakesNoNewVersion(): void
    {
        $this->db->execute('CREATE TABLE issue_87_twice_gen (id INTEGER NOT NULL PRIMARY KEY)');
        $dir = $this->getOutputDir('issue-87-twice-gen');
        $this->generate($dir, ['version' => '1.0.0']);

        $output = $this->generate($dir, []);

        $this->assertDirectoryDoesNotExist($dir . '/1.0.1');
        $this->assertStringContainsString('Nothing to generate: no table changed', $output);
    }

    public function testNewFileWithClassInCommentLoads(): void
    {
        $dir = $this->getOutputDir('issue-87-comment');
        $this->writeFile(
            $dir,
            '1.0.0',
            'issue_87_comment',
            <<<'PHP'
            <?php

            use Phalcon\Migrations\Db\Column;
            use Phalcon\Migrations\Mvc\Model\Migration;

            /**
             * Before, this file was: class Issue87CommentMigration_100 extends Migration
             */
            return new class extends Migration {
                public function morph(): void
                {
                    $this->morphTable('issue_87_comment', [
                        'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
                    ]);
                }
            };
            PHP
        );

        $this->runMigrations([$dir]);

        $this->assertSame(['id'], $this->columns('issue_87_comment'));
    }

    public function testNewFileWithNoReturnStops(): void
    {
        // The file makes the object, but does not return it
        $dir  = $this->getOutputDir('issue-87-no-return');
        $file = $this->writeFile(
            $dir,
            '1.0.0',
            'issue_87_no_return',
            <<<'PHP'
            <?php

            use Phalcon\Migrations\Mvc\Model\Migration;

            new class extends Migration {
            };
            PHP
        );

        $message = null;
        try {
            $this->runMigrations([$dir]);
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
        }
        $this->removeDir($dir);

        $this->assertSame("The migration file '" . $file . "' does not return a Migration object", $message);
        $this->assertSame([], $this->logged());
    }

    public function testNewFileWithTopLevelVariablesLoads(): void
    {
        // The variables of the file do not change the variables of the loader
        $dir = $this->getOutputDir('issue-87-scope');
        $this->writeFile(
            $dir,
            '1.0.0',
            'issue_87_scope',
            <<<'PHP'
            <?php

            use Phalcon\Migrations\Db\Column;
            use Phalcon\Migrations\Mvc\Model\Migration;

            $version   = 2;
            $tableName = 'other';
            $fileName  = '';

            return new class extends Migration {
                public function morph(): void
                {
                    $this->morphTable('issue_87_scope', [
                        'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
                    ]);
                }
            };
            PHP
        );

        $this->runMigrations([$dir]);

        $this->assertSame(['id'], $this->columns('issue_87_scope'));
    }

    public function testOldFileWithAnonymousClassInsideLoads(): void
    {
        $dir = $this->getOutputDir('issue-87-inner');
        $this->writeFile(
            $dir,
            '1.0.0',
            'issue_87_inner',
            <<<'PHP'
            <?php

            use Phalcon\Migrations\Db\Column;
            use Phalcon\Migrations\Mvc\Model\Migration;

            /**
             * A new file has "return new class extends Migration"; this file does not
             */
            class Issue87InnerMigration_100 extends Migration
            {
                public function helper(): object
                {
                    return new class {
                    };
                }

                public function morph(): void
                {
                    $this->morphTable('issue_87_inner', [
                        'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
                    ]);
                }
            }
            PHP
        );

        $this->runMigrations([$dir]);

        $this->assertSame(['id'], $this->columns('issue_87_inner'));
    }

    public function testOldFileWithOtherClassNameStops(): void
    {
        // The name of the class is not <Table>Migration_<stamp>
        $dir  = $this->getOutputDir('issue-87-other-name');
        $file = $this->writeFile(
            $dir,
            '1.0.0',
            'issue_87_other_name',
            <<<'PHP'
            <?php

            use Phalcon\Migrations\Mvc\Model\Migration;

            class Issue87RenamedMigration_100 extends Migration
            {
            }
            PHP
        );

        $message = null;
        try {
            $this->runMigrations([$dir]);
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
        }
        $this->removeDir($dir);

        $this->assertSame('Migration class cannot be found Issue87OtherNameMigration_100 at ' . $file, $message);
        $this->assertSame([], $this->logged());
    }

    public function testRunNewFiles(): void
    {
        $dir = $this->getOutputDir('issue-87-new');
        $this->writeMigrationFile($dir, '1.0.0', 'issue_87_new', ['id'], false);
        $this->writeMigrationFile($dir, '1.0.1', 'issue_87_new', ['id', 'name'], false);

        $this->runMigrations([$dir]);
        $this->assertSame(['id', 'name'], $this->columns('issue_87_new'));

        $this->runMigrations([$dir], ['version' => '1.0.0']);
        $this->assertSame(['id'], $this->columns('issue_87_new'));
    }

    public function testRunNewVersionAfterOldVersionWithSameStamp(): void
    {
        // The usual update: the old 1.0.10 ran, then generate makes a new 1.1.0
        $dir = $this->getOutputDir('issue-87-update');
        $this->writeMigrationFile($dir, '1.0.9', 'issue_87_update', ['id']);
        $this->writeMigrationFile($dir, '1.0.10', 'issue_87_update', ['id', 'b']);
        $this->runMigrations([$dir]);
        $this->writeMigrationFile($dir, '1.1.0', 'issue_87_update', ['id', 'b', 'c'], false);

        $this->runMigrations([$dir]);

        $this->assertSame(['id', 'b', 'c'], $this->columns('issue_87_update'));
    }

    public function testRunOldAndNewFileWithSameOldStamp(): void
    {
        // Both files have the old stamp 110; only the old file has a class name
        $dir = $this->getOutputDir('issue-87-mixed');
        $this->writeMigrationFile($dir, '1.0.10', 'issue_87_mixed', ['id', 'b']);
        $this->writeMigrationFile($dir, '1.1.0', 'issue_87_mixed', ['id', 'b', 'c'], false);

        $this->runMigrations([$dir]);

        $this->assertSame(['id', 'b', 'c'], $this->columns('issue_87_mixed'));
    }

    /**
     * An old file in a namespace (the "namespace" option before this
     * release) runs forward and back
     */
    public function testRunOldFileWithNamespace(): void
    {
        $dir = $this->getOutputDir('issue-87-namespace');
        $this->writeFile(
            $dir,
            '1.0.0',
            'issue_87_namespace',
            <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Old;

            use Phalcon\Migrations\Db\Column;
            use Phalcon\Migrations\Mvc\Model\Migration;

            class Issue87NamespaceMigration_100 extends Migration
            {
                public function morph(): void
                {
                    $this->morphTable('issue_87_namespace', [
                        'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])],
                    ]);
                }
            }
            PHP
        );
        $this->writeMigrationFile($dir, '1.0.1', 'issue_87_namespace', ['id', 'b'], false);

        $this->runMigrations([$dir]);
        $this->assertSame(['id', 'b'], $this->columns('issue_87_namespace'));

        $this->runMigrations([$dir], ['version' => '1.0.0']);
        $this->assertSame(['id'], $this->columns('issue_87_namespace'));
    }

    public function testRunOldThenNewFileOfOneTable(): void
    {
        $dir = $this->getOutputDir('issue-87-mix');
        $this->writeMigrationFile($dir, '1.0.0', 'issue_87_mix', ['id']);
        $this->writeMigrationFile($dir, '1.0.1', 'issue_87_mix', ['id', 'b'], false);

        $this->runMigrations([$dir]);
        $this->assertSame(['id', 'b'], $this->columns('issue_87_mix'));

        $this->runMigrations([$dir], ['version' => '1.0.0']);
        $this->assertSame(['id'], $this->columns('issue_87_mix'));
    }

    public function testRunSameOldStampInNewFormat(): void
    {
        $dir = $this->getOutputDir('issue-87-stamp');
        $this->writeMigrationFile($dir, '1.0.10', 'issue_87_stamp', ['id', 'b'], false);
        $this->writeMigrationFile($dir, '1.1.0', 'issue_87_stamp', ['id', 'b', 'c'], false);

        $this->runMigrations([$dir]);
        $this->assertSame(['id', 'b', 'c'], $this->columns('issue_87_stamp'));
        $this->assertSame(['1.0.10', '1.1.0'], $this->logged());

        $this->runMigrations([$dir], ['version' => '1.0.10']);
        $this->assertSame(['id', 'b'], $this->columns('issue_87_stamp'));
    }

    public function testRunStopsForOldVersionThatDidNotRun(): void
    {
        // The old order hid the old 1.0.10; 1.1.0 is in the log (now a new file)
        $dir = $this->getOutputDir('issue-87-hidden');
        $this->writeMigrationFile($dir, '1.0.9', 'issue_87_hidden', ['id']);
        $this->writeMigrationFile($dir, '1.1.0', 'issue_87_hidden', ['id', 'b', 'c'], false);
        $this->runMigrations([$dir]);
        $this->writeMigrationFile($dir, '1.0.10', 'issue_87_hidden', ['id', 'b']);

        $message = null;
        try {
            $this->runMigrations([$dir]);
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
        }

        $this->assertSame(
            "The versions '1.0.10' (in '" . $dir . "') and '1.1.0' (in '" . $dir . "') have the same old order "
            . 'number, so before this release only one of the two ran. '
            . "The version '1.0.10' is not in the log: it did not run on this database. "
            . 'Remove it, or generate it again.',
            $message
        );
        $this->assertSame(['id', 'b', 'c'], $this->columns('issue_87_hidden'));
    }

    /**
     * The column names of the table
     */
    private function columns(string $table): array
    {
        return array_keys($this->db->listColumns('', $table));
    }

    private function config(string $file = 'run.sqlite'): Config
    {
        return Config::fromArray([
            'database' => [
                'adapter' => 'sqlite',
                'dbname'  => $this->dir . '/' . $file,
            ],
        ]);
    }

    /**
     * Generates all the tables, and returns the output
     */
    private function generate(string $dir, array $options): string
    {
        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => $this->config(),
                'migrationsDir' => [$dir],
                'tableName'     => '@',
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * The versions in the log, sorted as strings
     */
    private function logged(): array
    {
        $versions = array_column($this->db->fetchAll('SELECT version FROM phalcon_migrations'), 'version');
        sort($versions);

        return $versions;
    }

    private function runMigrations(array $dirs, array $options = []): void
    {
        ob_start();
        try {
            Migrations::run(array_merge([
                'config'         => $this->config(),
                'migrationsDir'  => $dirs,
                'migrationsInDb' => true,
            ], $options));
        } finally {
            ob_end_clean();
        }
    }

    /**
     * Writes a migration file with the given code, and returns its path
     */
    private function writeFile(string $dir, string $version, string $table, string $code): string
    {
        mkdir($dir . '/' . $version, 0755, true);
        $fileName = $dir . '/' . $version . '/' . $table . '.php';
        file_put_contents($fileName, $code . "\n");

        return $fileName;
    }
}
