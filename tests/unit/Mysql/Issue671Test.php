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

use Phalcon\Migrations\Db\Adapter\Mysql;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function file_get_contents;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function str_replace;

/**
 * MySQL shows the text default 'NULL' as NULL, and MariaDB shows no default as NULL. The read took
 * each of them as no default, so generate lost the text default on MySQL.
 *
 * @see https://github.com/phalcon/migrations/issues/671
 */
final class Issue671Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_671';

    /**
     * @return array<string, array{0: string, 1: string|null}> The column, and its default
     */
    public static function columnProvider(): array
    {
        return [
            'char'            => ["CHAR(4) DEFAULT 'NULL'", 'NULL'],
            'default null'    => ['VARCHAR(10) DEFAULT NULL', null],
            'enum'            => ["ENUM('NULL', 'x') DEFAULT 'NULL'", 'NULL'],
            'expression null' => ['VARCHAR(10) DEFAULT (NULL)', null],
            'no default'      => ['VARCHAR(10)', null],
            'not null'        => ["VARCHAR(10) NOT NULL DEFAULT 'NULL'", 'NULL'],
            'set'             => ["SET('NULL', 'x') DEFAULT 'NULL'", 'NULL'],
            'small letters'   => ["VARCHAR(10) DEFAULT 'null'", 'null'],
            'space at end'    => ["VARCHAR(10) DEFAULT 'NULL '", 'NULL '],
            'varchar'         => ["VARCHAR(10) DEFAULT 'NULL'", 'NULL'],
        ];
    }

    public function testGenerateAndRunKeepTheDefault(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY,'
            . " state VARCHAR(10) NOT NULL DEFAULT 'NULL')"
        );
        $dir = $this->getOutputDir('issue-671');

        ob_start();
        Migrations::generate([
            'config'        => static::getMigrationsConfig(),
            'migrationsDir' => $dir,
            'tableName'     => self::TABLE,
            'version'       => '1.0.0',
        ]);
        ob_end_clean();

        $this->assertMatchesRegularExpression(
            "/'state',\s*\[[^\]]*'default' => \"NULL\",/",
            (string) file_get_contents($dir . '/1.0.0/' . self::TABLE . '.php')
        );

        $this->assertStringNotContainsString('CHANGE COLUMN', $this->runFiles($dir));

        $db->execute('DROP TABLE ' . self::TABLE);
        $db->execute('DROP TABLE phalcon_migrations');
        $this->runFiles($dir);
        $db->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');

        $this->assertSame([['state' => 'NULL']], $db->fetchAll('SELECT state FROM ' . self::TABLE));
    }

    /**
     * The CI has no MariaDB server. MySQL shows this text default as MariaDB shows no default, so
     * the version of the query decides.
     */
    public function testReadAsMariadbTakesTheTextAsNoDefault(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (a VARCHAR(10) DEFAULT 'NULL')");
        $adapter = new class (Connection::fromConfig(static::getMigrationsConfig())) extends Mysql {
            protected function getListColumnSql(): string
            {
                return str_replace('VERSION()', "'11.4.14-MariaDB'", parent::getListColumnSql());
            }
        };

        $column = $adapter->listColumns($adapter->getCurrentSchema(), self::TABLE)['a'];

        $this->assertNull($column->getDefault());
        $this->assertFalse($column->hasDefault());
    }

    #[DataProvider('columnProvider')]
    public function testReadOfTheDefault(string $definition, ?string $default): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . " (a {$definition})");

        $column = $db->listColumns($db->getCurrentSchema(), self::TABLE)['a'];

        $this->assertSame($default, $column->getDefault());
        $this->assertSame($default !== null, $column->hasDefault());
        $this->assertFalse($column->isDefaultExpression());
    }

    private function runFiles(string $dir): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $dir,
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }
}
