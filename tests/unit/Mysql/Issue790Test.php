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

use Phalcon\Migrations\Exception\FailedToDropIndex;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_values;
use function copy;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function preg_match_all;
use function sort;

/**
 * MySQL refuses the drop of a key that a foreign key or an AUTO_INCREMENT column needs, also when the next
 * statement adds another key for it: the morph then changes the keys in one statement
 *
 * @see https://github.com/phalcon/migrations/issues/790
 */
final class Issue790Test extends AbstractMysqlTestCase
{
    use VersionFilesTrait;

    /**
     * The keys of the table, the keys of the file, and the attributes of the column id
     *
     * @return array<string, array{0: string, 1: string, 2?: string}>
     */
    public static function keyProvider(): array
    {
        return [
            'another name'            => ['PRIMARY KEY (id), KEY a (x)', 'PRIMARY KEY (id), KEY b (x)'],
            'more columns'            => ['PRIMARY KEY (id), KEY a (x)', 'PRIMARY KEY (id), KEY a (x, v(4))'],
            'unique'                  => ['PRIMARY KEY (id), KEY a (x)', 'PRIMARY KEY (id), UNIQUE KEY a (x)'],
            'swapped names'           => [
                'PRIMARY KEY (id), KEY a (x), KEY b (y)',
                'PRIMARY KEY (id), KEY a (y), KEY b (x)',
            ],
            'a drop before'           => [
                'PRIMARY KEY (id), KEY a (y), KEY b (x), KEY c (v)',
                'PRIMARY KEY (id), KEY d (x), KEY e (y)',
            ],
            'primary key'             => ['PRIMARY KEY (x)', 'PRIMARY KEY (x, y)'],
            'primary key for index'   => ['PRIMARY KEY (id), KEY a (x)', 'PRIMARY KEY (x, y)'],
            'index for primary key'   => ['PRIMARY KEY (x)', 'PRIMARY KEY (id), KEY a (x)'],
            'auto increment'          => [
                'PRIMARY KEY (id), KEY a (x)',
                'PRIMARY KEY (id, y), KEY a (x)',
                'AUTO_INCREMENT',
            ],
            'auto increment in index' => [
                'PRIMARY KEY (id), KEY a (x)',
                'PRIMARY KEY (y), KEY a (x), KEY b (id)',
                'AUTO_INCREMENT',
            ],
        ];
    }

    /**
     * The error of the one statement is the cause, and the table keeps its keys
     */
    public function testDuplicateValueKeepsTheOldIndex(): void
    {
        $this->writeVersion('1.0.0', 'PRIMARY KEY (id), UNIQUE KEY a (x)');
        $this->createTables('PRIMARY KEY (id), KEY a (x)');
        $this->getPhalconDb()->execute('INSERT INTO issue_790 VALUES (1, 1, 1, NULL), (2, 1, 2, NULL)');
        $keys = $this->keys();

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropIndex::class, $error);
        $this->assertStringContainsString("Failed to drop index 'a' in 'issue_790'", $error->getMessage());
        $this->assertStringContainsString('Duplicate entry', $error->getMessage());
        $this->assertSame($keys, $this->keys());
    }

    /**
     * A later error of the version gives the old index back, as for a drop in its own statement (#318)
     */
    public function testFailedVersionGivesTheOldIndexBack(): void
    {
        $this->writeVersion('1.0.0', 'PRIMARY KEY (id), KEY b (x)');
        $this->writeTable('1.0.0', 'issue_790_z', ['id'], [], ['up' => "throw new \\RuntimeException('The stop');"]);
        $this->createTables('PRIMARY KEY (id), KEY a (x)');

        [$output, $error] = $this->runVersions();

        $this->assertSame('The stop', $error?->getMessage());
        $this->assertStringContainsString("The index 'a' of the table 'issue_790'", $output);
        $this->assertContains('a', $this->indexNames('issue_790'));
    }

    /**
     * A changed rule of a foreign key: the server replaces its own index, and the next generate writes the new
     * name. The files make a new database.
     */
    public function testFilesOfGenerateMakeANewDatabase(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_790_p (id INT NOT NULL PRIMARY KEY)');
        $db->execute(
            'CREATE TABLE issue_790 (id INT NOT NULL PRIMARY KEY, x INT,'
            . ' FOREIGN KEY (x) REFERENCES issue_790_p (id) ON UPDATE RESTRICT ON DELETE RESTRICT)'
        );
        $this->generate('1.0.0');
        [, $first] = $this->runVersions();
        mkdir($this->dir . '/1.0.1');
        copy($this->dir . '/1.0.0/issue_790.php', $this->dir . '/1.0.1/issue_790.php');
        $this->replaceInFile('1.0.1', 'issue_790', "'onDelete' => 'RESTRICT'", "'onDelete' => 'CASCADE'");
        [, $second] = $this->runVersions();
        $this->generate('1.0.2');
        $keys = $this->keys();
        $db->execute('DROP TABLE issue_790, phalcon_migrations');

        [, $error] = $this->runVersions();

        $this->assertSame([null, null], [$first, $second]);
        $this->assertContains('KEY `issue_790_ibfk_1` (`x`)', $keys);
        $this->assertNull($error);
        $this->assertSame($keys, $this->keys());
    }

    /**
     * The index goes away and no other key takes its place: the server refuses this also in one statement
     */
    public function testRemovedIndexStaysRefused(): void
    {
        $this->writeVersion('1.0.0', 'PRIMARY KEY (id), KEY a (x)');
        $this->replaceInFile('1.0.0', 'issue_790', "new Index('a', ['x'], '')", "new Index('b', ['y'], '')");
        $this->createTables('PRIMARY KEY (id), KEY a (x)');
        $keys = $this->keys();

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropIndex::class, $error);
        $this->assertStringContainsString("Cannot drop index 'a'", $error->getMessage());
        $this->assertSame($keys, $this->keys());
    }

    public function testRollbackMakesTheOldIndex(): void
    {
        $this->writeVersion('1.0.0', 'PRIMARY KEY (id), KEY a (x)');
        $this->writeVersion('1.0.1', 'PRIMARY KEY (id), KEY b (x)');
        $this->createTables('PRIMARY KEY (id), KEY a (x)');
        $keys = $this->keys();

        [, $error] = $this->runVersions();
        $names     = $this->indexNames('issue_790');
        [, $back]  = $this->runVersions(['version' => '1.0.0']);

        $this->assertSame([null, null], [$error, $back]);
        $this->assertEqualsCanonicalizing(['PRIMARY', 'b'], $names);
        $this->assertSame($keys, $this->keys());
    }

    #[DataProvider('keyProvider')]
    public function testRunChangesAKeyThatTheTableNeeds(string $before, string $after, string $id = ''): void
    {
        $expected = $this->writeVersion('1.0.0', $after, $id);
        $this->createTables($before, $id);
        $db = $this->getPhalconDb();
        $db->execute("INSERT INTO issue_790 VALUES (1, 1, 1, 'text')");

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame($expected, $this->keys());
        $this->assertSame([1], $this->ids('issue_790'));
    }

    /**
     * The foreign key of another table needs the unique index
     */
    public function testRunChangesAnIndexThatAnotherTableNeeds(): void
    {
        $db     = $this->getPhalconDb();
        $create = static function (string $name) use ($db): void {
            $db->execute("CREATE TABLE issue_790 (id INT NOT NULL PRIMARY KEY, u INT NOT NULL, UNIQUE KEY $name (u))");
        };
        $create('b');
        $this->generate('1.0.0');
        $expected = $this->keys();
        $db->execute('DROP TABLE issue_790');
        $create('a');
        $db->execute('CREATE TABLE issue_790_c (x INT, FOREIGN KEY (x) REFERENCES issue_790 (u))');

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame($expected, $this->keys());
    }

    private function createTables(string $keys, string $id = ''): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE IF NOT EXISTS issue_790_p (id INT NOT NULL PRIMARY KEY)');
        $db->execute('INSERT IGNORE INTO issue_790_p VALUES (1)');
        $db->execute(
            "CREATE TABLE issue_790 (id INT NOT NULL {$id}, x INT NOT NULL, y INT NOT NULL, v VARCHAR(20), {$keys},"
            . ' CONSTRAINT fk_790 FOREIGN KEY (x) REFERENCES issue_790_p (id) ON UPDATE RESTRICT ON DELETE RESTRICT)'
        );
    }

    private function generate(string $version): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$this->dir],
                'tableName'     => 'issue_790',
                'version'       => $version,
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The lines of the keys in the SHOW CREATE TABLE
     *
     * @return string[]
     */
    private function keys(): array
    {
        $row = array_values($this->getPhalconDb()->fetchOne('SHOW CREATE TABLE issue_790'));
        preg_match_all('/^  ((?:PRIMARY |UNIQUE )?KEY .*?),?$/m', (string) $row[1], $match);
        sort($match[1]);

        return $match[1];
    }

    /**
     * Writes the file of a table with these keys, and drops the table
     *
     * @return string[] The keys of the table
     */
    private function writeVersion(string $version, string $keys, string $id = ''): array
    {
        $this->createTables($keys, $id);
        $this->generate($version);
        $lines = $this->keys();
        $this->getPhalconDb()->execute('DROP TABLE issue_790');

        return $lines;
    }
}
