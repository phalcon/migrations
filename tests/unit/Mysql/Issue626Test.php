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
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;

/**
 * MySQL: information_schema shows a BINARY or VARBINARY default only up to its first byte 0x00.
 * generate wrote 0x for 0x00FF, and a run of the file on a new database made the text 0x. Now
 * the read gets each byte with DEFAULT().
 *
 * @see https://github.com/phalcon/migrations/issues/626
 */
final class Issue626Test extends AbstractMysqlTestCase
{
    private const DIR   = 'mysql-test/issue-626';
    private const TABLE = 'issue_626';

    public function testGenerateWritesEachByte(): void
    {
        $this->createTable();

        $this->generate();
        $code = (string) file_get_contents($this->getOutputPath(self::DIR) . '/1.0.0/' . self::TABLE . '.php');

        $this->assertMatchesRegularExpression("/'a',\s*\[[^\]]*'default' => \"0x00FF\"/", $code);
        $this->assertMatchesRegularExpression("/'b',\s*\[[^\]]*'default' => \"0x6100FF\"/", $code);
        $this->assertMatchesRegularExpression("/'e',\s*\[[^\]]*'default' => \"\"/", $code);
        $this->assertMatchesRegularExpression("/'n',\s*\[[^\]]*'default' => \"0x00FF\"/", $code);
    }

    public function testRunOfTheGeneratedFileMakesEachByte(): void
    {
        $this->createTable();
        $this->generate();
        $dir = $this->getOutputPath(self::DIR);
        mkdir($dir . '/1.0.1');
        copy($dir . '/1.0.0/' . self::TABLE . '.php', $dir . '/1.0.1/' . self::TABLE . '.php');
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration('1.0.0');
        $output = $this->runMigration();

        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
        $this->assertSame(['a' => '00FF', 'b' => '6100FF', 'e' => '000000', 'n' => '00FF'], $this->defaults());
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, a VARBINARY(4) DEFAULT 0x00FF,'
            . " b BINARY(3) DEFAULT 0x6100FF, e BINARY(3) DEFAULT '', n VARBINARY(4) NOT NULL DEFAULT 0x00FF)"
        );
    }

    /**
     * The bytes of the defaults, in a new row
     *
     * @return array<string, string>
     */
    private function defaults(): array
    {
        $db = $this->getPhalconDb();
        $db->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');
        $row = $db->fetchOne('SELECT HEX(a) AS a, HEX(b) AS b, HEX(e) AS e, HEX(n) AS n FROM ' . self::TABLE);

        return ['a' => $row['a'], 'b' => $row['b'], 'e' => $row['e'], 'n' => $row['n']];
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
}
