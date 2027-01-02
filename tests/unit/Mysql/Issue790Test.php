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

use PDOException;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Adapter\Mysql;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\FailedToDropIndex;
use Phalcon\Migrations\Exception\FailedToDropPrimaryKey;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Throwable;

use function array_filter;
use function array_values;
use function copy;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function preg_match_all;
use function sort;
use function str_replace;
use function str_starts_with;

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
     * What another connection does before the drop of the index, and the text of the error
     *
     * @return array<string, array{string, string}>
     */
    public static function causeProvider(): array
    {
        return [
            'a lost connection' => ['KILL <id>', 'gone away'],
            'no table'          => ['DROP TABLE issue_790', "doesn't exist"],
        ];
    }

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
            'expression, other name'  => [
                'PRIMARY KEY (id), KEY a (x, (lower(v)))',
                'PRIMARY KEY (id), KEY b (x, (lower(v)))',
            ],
            'other expression'        => [
                'PRIMARY KEY (id), KEY a (x, (lower(v)))',
                'PRIMARY KEY (id), KEY a (x, (upper(v)))',
            ],
            'expression for a column' => [
                'PRIMARY KEY (id), KEY a (x, v)',
                'PRIMARY KEY (id), KEY a (x, (lower(v)))',
            ],
            'column for expression'   => [
                'PRIMARY KEY (id), KEY a (x, (lower(v)))',
                'PRIMARY KEY (id), KEY a (x, v)',
            ],
        ];
    }

    /**
     * @return array<string, array{bool, string}>
     */
    public static function serverProvider(): array
    {
        return [
            'MariaDB' => [true, ', ALGORITHM=COPY'],
            'MySQL'   => [false, ''],
        ];
    }

    /**
     * The server accepts the drop: the statements are the same as before
     */
    public function testChangeOfAnIndexThatNoKeyNeedsHasItsOwnStatements(): void
    {
        $this->createTables('PRIMARY KEY (id), KEY a (y), KEY c (x)');

        [$sql, $error] = $this->morph($this->getPhalconDb(), [new Index('b', ['y']), new Index('c', ['x'])]);

        $this->assertNull($error);
        $this->assertSame(
            ['ALTER TABLE `issue_790` DROP INDEX `a`', 'ALTER TABLE `issue_790` ADD INDEX `b` (`y`)'],
            $sql
        );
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
     * The same for a primary key that the foreign key needs
     */
    public function testDuplicateValueKeepsTheOldPrimaryKey(): void
    {
        $this->writeVersion('1.0.0', 'PRIMARY KEY (y), KEY a (x)');
        $this->createTables('PRIMARY KEY (x, id)');
        $this->getPhalconDb()->execute('INSERT INTO issue_790 VALUES (1, 1, 1, NULL), (2, 1, 1, NULL)');
        $keys = $this->keys();

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropPrimaryKey::class, $error);
        $this->assertStringContainsString('Duplicate entry', $error->getMessage());
        $this->assertSame($keys, $this->keys());
    }

    /**
     * The error has the name of the refused index, and the index that the morph dropped before it comes back
     */
    public function testErrorAfterADropGivesTheDroppedIndexBack(): void
    {
        $this->writeVersion('1.0.0', 'PRIMARY KEY (id), KEY a (y, id), UNIQUE KEY b (x)');
        $this->createTables('PRIMARY KEY (id), KEY a (y), KEY b (x)');
        $this->getPhalconDb()->execute('INSERT INTO issue_790 VALUES (1, 1, 1, NULL), (2, 1, 2, NULL)');
        $keys = $this->keys();

        [$output, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropIndex::class, $error);
        $this->assertStringContainsString("Failed to drop index 'b' in 'issue_790'", $error->getMessage());
        $this->assertStringContainsString("The index 'a' of the table 'issue_790' came back", $output);
        $this->assertSame($keys, $this->keys());
    }

    /**
     * The second try cannot read or find the index: the error of the drop is the cause
     */
    #[DataProvider('causeProvider')]
    public function testErrorOfTheDropStaysTheCause(string $sql, string $text): void
    {
        $this->createTables('PRIMARY KEY (id), KEY a (x)');
        $connection = Connection::fromConfig(static::getMigrationsConfig());
        $adapter    = new class ($connection, $this->getPhalconDb(), $sql) extends Mysql {
            public function __construct(
                Connection $connection,
                private readonly AdapterInterface $other,
                private readonly string $sql
            ) {
                parent::__construct($connection);
            }

            public function dropIndex(string $table, string $schema, string $name): void
            {
                $id = (string) $this->fetchOne('SELECT CONNECTION_ID() AS id')['id'];
                $this->other->execute(str_replace('<id>', $id, $this->sql));
                parent::dropIndex($table, $schema, $name);
            }
        };

        [, $error] = $this->morph($adapter, [new Index('b', ['x'])]);

        $this->assertInstanceOf(FailedToDropIndex::class, $error);
        $this->assertStringContainsString("Failed to drop index 'a' in 'issue_790'", $error->getMessage());
        $this->assertStringContainsString($text, $error->getMessage());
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
        $this->assertSame(['KEY `a` (`x`)', 'KEY `b` (`x`)', 'PRIMARY KEY (`id`)'], $this->keys());
    }

    /**
     * The same for a primary key that the file does not have
     */
    public function testFailedVersionGivesTheOldPrimaryKeyBack(): void
    {
        $this->writeVersion('1.0.0', 'KEY a (x)');
        $this->writeTable('1.0.0', 'issue_790_z', ['id'], [], ['up' => "throw new \\RuntimeException('The stop');"]);
        $this->createTables('PRIMARY KEY (x)');

        [$output, $error] = $this->runVersions();

        $this->assertSame('The stop', $error?->getMessage());
        $this->assertStringContainsString("The primary key of the table 'issue_790'", $output);
        $this->assertContains('PRIMARY KEY (`x`)', $this->keys());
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
     * Two foreign keys use one index, which has the name of the first one. The foreign key and its index go, and
     * the second foreign key gets another index.
     */
    public function testFilesOfGenerateWithOneForeignKeyLessMakeANewDatabase(): void
    {
        $db = $this->getPhalconDb();
        $this->createTables('PRIMARY KEY (id), KEY fk_first (x)');
        $db->execute('ALTER TABLE issue_790 ADD CONSTRAINT fk_first FOREIGN KEY (x) REFERENCES issue_790_p (id)');
        $this->generate('1.0.0');
        $db->execute('ALTER TABLE issue_790 DROP FOREIGN KEY fk_first, DROP INDEX fk_first, ADD INDEX b (x)');
        $this->generate('1.0.1');
        $keys = $this->keys();
        $db->execute('DROP TABLE issue_790');

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame($keys, $this->keys());
        $this->assertSame(['issue_790_p'], $this->referencedTables('issue_790'));
    }

    /**
     * The same for a morph with no run(), which drops the foreign key and its index itself
     */
    public function testMorphWithOneForeignKeyLessReplacesItsIndex(): void
    {
        $this->createTables('PRIMARY KEY (id), KEY fk_first (x)');
        $this->getPhalconDb()->execute(
            'ALTER TABLE issue_790 ADD CONSTRAINT fk_first FOREIGN KEY (x) REFERENCES issue_790_p (id)'
        );

        [$sql, $error] = $this->morph($this->getPhalconDb(), [new Index('b', ['x'])], [
            new Reference('fk_790', [
                'referencedTable'   => 'issue_790_p',
                'columns'           => ['x'],
                'referencedColumns' => ['id'],
                'onUpdate'          => 'RESTRICT',
                'onDelete'          => 'RESTRICT',
            ]),
        ]);

        $this->assertNull($error);
        $this->assertSame(
            [
                'ALTER TABLE `issue_790` DROP FOREIGN KEY `fk_first`',
                'ALTER TABLE `issue_790` DROP INDEX `fk_first`',
                'ALTER TABLE `issue_790` DROP INDEX `fk_first`, ADD INDEX `b` (`x`)',
            ],
            $sql
        );
    }

    /**
     * Only a copy of the table makes MariaDB check the foreign keys: else it accepts a statement that leaves a
     * foreign key with no index
     */
    #[DataProvider('serverProvider')]
    public function testOneStatementCopiesTheTableOnMariadb(bool $mariadb, string $end): void
    {
        $this->createTables('PRIMARY KEY (id), KEY a (x)');

        [$sql, $error] = $this->morph($this->adapter($mariadb), [new Index('b', ['x'])]);

        $this->assertNull($error);
        $this->assertSame(
            [
                'ALTER TABLE `issue_790` DROP INDEX `a`',
                'ALTER TABLE `issue_790` DROP INDEX `a`, ADD INDEX `b` (`x`)' . $end,
            ],
            $sql
        );
    }

    /**
     * The foreign key of another table refers to the column of the primary key
     */
    public function testPrimaryKeyThatAnotherTableNeedsStaysRefused(): void
    {
        $this->writeVersion('1.0.0', 'PRIMARY KEY (y), KEY a (x)');
        $this->createTables('PRIMARY KEY (id), KEY a (x)');
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_790_c (o INT, FOREIGN KEY (o) REFERENCES issue_790 (id))'
        );
        $keys = $this->keys();

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropPrimaryKey::class, $error);
        $this->assertSame($keys, $this->keys());
    }

    /**
     * MariaDB refuses the copy with a number that does not tell the cause: the error of the drop does
     */
    public function testRefusedCopyGivesTheErrorOfTheDrop(): void
    {
        $this->createTables('PRIMARY KEY (id), KEY a (x)');
        $adapter = $this->adapter(true, 'Error on rename (errno: 150 "Foreign key constraint is incorrectly formed")');

        [, $error] = $this->morph($adapter, [new Index('b', ['y'])]);

        $this->assertInstanceOf(FailedToDropIndex::class, $error);
        $this->assertStringContainsString("Cannot drop index 'a': needed in a foreign key", $error->getMessage());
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

    /**
     * The file adds no key: there is no second try
     */
    public function testRemovedIndexWithNoNewKeyHasOneStatement(): void
    {
        $this->createTables('PRIMARY KEY (id), KEY a (x)');

        [$sql, $error] = $this->morph($this->getPhalconDb(), []);

        $this->assertInstanceOf(FailedToDropIndex::class, $error);
        $this->assertSame(['ALTER TABLE `issue_790` DROP INDEX `a`'], $sql);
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

    /**
     * An adapter that is MariaDB or not. With a text, its one statement gives this error.
     */
    private function adapter(bool $mariadb, string $error = ''): Mysql
    {
        $connection = Connection::fromConfig(static::getMigrationsConfig());

        return new class ($connection, $mariadb, $error) extends Mysql {
            public function __construct(
                Connection $connection,
                private readonly bool $server,
                private readonly string $error
            ) {
                parent::__construct($connection);
            }

            public function isMariadb(): bool
            {
                return $this->server;
            }

            public function replaceKeys(
                string $table,
                string $schema,
                array $dropIndexes,
                bool $dropPrimaryKey,
                ?Index $addPrimaryKey,
                array $addIndexes
            ): void {
                if ($this->error !== '') {
                    throw new PDOException($this->error);
                }

                parent::replaceKeys($table, $schema, $dropIndexes, $dropPrimaryKey, $addPrimaryKey, $addIndexes);
            }
        };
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
     * Morphs the table to the primary key and these indexes with this adapter. With no references, the foreign
     * keys do not change.
     *
     * @param Index[]          $indexes
     * @param Reference[]|null $references
     *
     * @return array{0: string[], 1: Throwable|null} The changes of the table and the error
     */
    private function morph(AdapterInterface $adapter, array $indexes, ?array $references = null): array
    {
        $database = new Database($adapter, static::getMigrationsConfig());
        (new ReflectionProperty(Migration::class, 'database'))->setValue(null, $database);
        $logged = [];
        $error  = null;
        $adapter->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = str_replace('`' . $_ENV['MYSQL_TEST_DB_DATABASE'] . '`.', '', $sql);
        });
        try {
            (new MigrationFake())->morphTable('issue_790', [
                'indexes' => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY), ...$indexes],
            ] + ($references === null ? [] : ['references' => $references]));
        } catch (Throwable $exception) {
            $error = $exception;
        } finally {
            $adapter->getConnection()->setLogger(null);
            Migration::setup(static::getMigrationsConfig());
        }

        $changes = array_filter($logged, static fn (string $sql): bool => str_starts_with($sql, 'ALTER'));

        return [array_values($changes), $error];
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
