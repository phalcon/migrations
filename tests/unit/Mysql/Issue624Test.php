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

use function copy;
use function file_get_contents;
use function file_put_contents;
use function ksort;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;

/**
 * MySQL: the prefix length of an index part (KEY k (v(4))). generate wrote the index on the full
 * column: a run of the file made a full index, or stopped on a TEXT column (1170). Now the read,
 * the file, the SQL and the compare keep the prefix length.
 *
 * @see https://github.com/phalcon/migrations/issues/624
 */
final class Issue624Test extends AbstractMysqlTestCase
{
    private const DIR   = 'mysql-test/issue-624';
    private const TABLE = 'issue_624';

    public function testGenerateWritesThePrefixLengths(): void
    {
        $this->createTable();

        $this->generate();
        $code = (string) file_get_contents($this->getOutputPath(self::DIR) . '/1.0.0/' . self::TABLE . '.php');

        $this->assertStringContainsString("new Index('k', ['v'], '', ['v' => 4])", $code);
        $this->assertStringContainsString("new Index('kt', ['t'], '', ['t' => 10])", $code);
        $this->assertStringContainsString("new Index('ku', ['u', 'w'], 'UNIQUE', ['u' => 5])", $code);
        $this->assertStringContainsString("new Index('PRIMARY', ['v'], 'PRIMARY KEY', ['v' => 8])", $code);
    }

    public function testRunChangesThePrefixLength(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, v VARCHAR(100), KEY k (v(4)))'
        );
        $this->writeFile("new Index('k', ['v'], '', ['v' => 6])");

        $output = $this->runMigration();

        $this->assertSame(['PRIMARY.id' => null, 'k.v' => 6], $this->subParts());
        $this->assertStringContainsString('DROP INDEX', $output);
        $this->assertStringContainsString('ADD INDEX', $output);
    }

    /**
     * MySQL makes a full index for a prefix length that is the length of the column
     */
    public function testRunOfAFullPrefixLengthMakesAFullIndex(): void
    {
        $this->writeFile("new Index('k', ['v'], '', ['v' => 100])");

        $this->runMigration();

        $this->assertSame(['PRIMARY.id' => null, 'k.v' => null], $this->subParts());
    }

    /**
     * A file of an earlier version has no prefix length: the run makes the index on the full
     * column (the owner decision of #624)
     */
    public function testRunOfAnOldFileMakesAFullIndex(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, v VARCHAR(100), KEY k (v(4)))'
        );
        $this->writeFile("new Index('k', ['v'], '')");

        $this->runMigration();

        $this->assertSame(['PRIMARY.id' => null, 'k.v' => null], $this->subParts());
    }

    /**
     * The file of generate makes the prefix lengths on a new database, and the next run of the
     * same file changes no index
     */
    public function testRunOfTheGeneratedFileMakesThePrefixLengths(): void
    {
        $this->createTable();
        $expected = $this->subParts();
        $this->generate();
        $dir = $this->getOutputPath(self::DIR);
        mkdir($dir . '/1.0.1');
        copy($dir . '/1.0.0/' . self::TABLE . '.php', $dir . '/1.0.1/' . self::TABLE . '.php');
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration('1.0.0');
        $made   = $this->subParts();
        $output = $this->runMigration();

        $this->assertSame(['PRIMARY.v' => 8, 'k.v' => 4, 'kt.t' => 10, 'ku.u' => 5, 'ku.w' => null], $expected);
        $this->assertSame($expected, $made);
        // The output has each statement, also the reads: look for the statements of a change
        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        foreach (['DROP INDEX', 'ADD INDEX', 'ADD UNIQUE INDEX', 'DROP PRIMARY KEY', 'ADD PRIMARY KEY'] as $change) {
            $this->assertStringNotContainsString($change, $output);
        }
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (v VARCHAR(100) NOT NULL, t TEXT, u VARCHAR(20), w VARCHAR(10),'
            . ' PRIMARY KEY (v(8)), KEY k (v(4)), KEY kt (t(10)), UNIQUE KEY ku (u(5), w))'
        );
    }

    private function generate(): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir(self::DIR),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    private function runMigration(?string $version = null): string
    {
        $options = [
            'config'         => static::getMigrationsConfig(),
            'migrationsDir'  => $this->getOutputPath(self::DIR),
            'migrationsInDb' => true,
            'verbose'        => true,
        ];
        if ($version !== null) {
            $options['version'] = $version;
        }

        ob_start();
        try {
            Migrations::run($options);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * The prefix length of each index part, as <index>.<column>, sorted by the key in PHP (the
     * order of MySQL does not count the case of the letters)
     *
     * @return array<string, int|null>
     */
    private function subParts(): array
    {
        $parts = [];
        $rows  = $this->getPhalconDb()->fetchAll(
            'SELECT INDEX_NAME AS i, COLUMN_NAME AS c, SUB_PART AS s FROM information_schema.STATISTICS'
            . " WHERE TABLE_SCHEMA = '" . $_ENV['MYSQL_TEST_DB_DATABASE'] . "'"
            . " AND TABLE_NAME = '" . self::TABLE . "'"
        );
        foreach ($rows as $row) {
            $parts[$row['i'] . '.' . $row['c']] = $row['s'] === null ? null : (int) $row['s'];
        }

        ksort($parts);

        return $parts;
    }

    /**
     * The file of the version 1.0.0: the table with the columns id and v, and one more index
     */
    private function writeFile(string $index): void
    {
        $dir = $this->getOutputDir(self::DIR);
        mkdir($dir . '/1.0.0');
        file_put_contents(
            $dir . '/1.0.0/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n"
            . "            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),\n"
            . "            new Column('v', ['type' => Column::TYPE_VARCHAR, 'size' => 100, 'notNull' => false]),\n"
            . "        ], 'indexes' => [new Index('PRIMARY', ['id'], 'PRIMARY'), " . $index . "]]);\n    }\n};\n"
        );
    }
}
