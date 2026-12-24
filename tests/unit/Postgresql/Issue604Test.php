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

use Phalcon\Migrations\Exception\Db\UnknownColumnTypeException;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;

use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;

/**
 * information_schema gives the base type for a column of a domain: the file of generate made a
 * column with no domain, so the CHECK of the domain was lost. Now generate stops.
 *
 * @see https://github.com/phalcon/migrations/issues/604
 */
final class Issue604Test extends AbstractPostgresqlTestCase
{
    /**
     * A table with data, before the table with the domain in the order of the names
     */
    private const DATA_TABLE   = 'data_604';
    private const OTHER_SCHEMA = 'issue_604_other';
    private const ROLE         = 'mig_issue_604';
    private const TABLE        = 'issue_604';

    /**
     * @return array<string, array{0: list<string>, 1: string}>
     */
    public static function domainProvider(): array
    {
        return [
            'over a numeric'       => [
                ['CREATE DOMAIN issue_604_price AS NUMERIC(10,2) CHECK (VALUE >= 0)'],
                'issue_604_price',
            ],
            'over an array'        => [['CREATE DOMAIN issue_604_tags AS TEXT[]'], 'issue_604_tags'],
            'over an enum'         => [
                ["CREATE TYPE issue_604_mood AS ENUM ('a', 'b')", 'CREATE DOMAIN issue_604_good AS issue_604_mood'],
                'issue_604_good',
            ],
            'over another domain'  => [
                ['CREATE DOMAIN issue_604_base AS INTEGER', 'CREATE DOMAIN issue_604_top AS issue_604_base'],
                'issue_604_top',
            ],
            'capitals and a space' => [['CREATE DOMAIN "Issue 604" AS INTEGER'], 'Issue 604'],
            'name of a known type' => [['CREATE DOMAIN "text" AS VARCHAR(10)'], 'text'],
        ];
    }

    /**
     * The stop removes the version folder that the run made, also with the data file of a table
     * before the table with the domain
     */
    public function testGenerateOfAllTablesWritesNoFile(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::DATA_TABLE . ' (id INTEGER)');
        $db->execute('INSERT INTO ' . self::DATA_TABLE . ' VALUES (7)');
        $db->execute('CREATE DOMAIN issue_604_price AS NUMERIC(10,2) CHECK (VALUE >= 0)');
        $this->createTable('issue_604_price');

        $this->assertStop(__FUNCTION__, 'issue_604_price', ['exportData' => 'always', 'tableName' => '@']);
    }

    /**
     * @param list<string> $sql
     */
    #[DataProvider('domainProvider')]
    public function testGenerateStops(array $sql, string $domain): void
    {
        foreach ($sql as $statement) {
            $this->getPhalconDb()->execute($statement);
        }
        $this->createTable($domain);

        $this->assertStop(__FUNCTION__, $domain, []);
    }

    /**
     * The name in the message has the schema of the domain. The user needs no right on that schema.
     */
    public function testGenerateStopsOnADomainOfAnotherSchema(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE SCHEMA ' . self::OTHER_SCHEMA);
        $db->execute('CREATE ROLE ' . self::ROLE . " LOGIN NOSUPERUSER PASSWORD '" . self::ROLE . "'");
        try {
            $db->execute('CREATE DOMAIN ' . self::OTHER_SCHEMA . '.price AS NUMERIC(10,2)');
            $this->createTable('price', self::OTHER_SCHEMA);
            $db->execute('GRANT USAGE ON SCHEMA "' . $this->getDefaultSchema() . '" TO ' . self::ROLE);
            $db->execute('GRANT SELECT ON ' . self::TABLE . ' TO ' . self::ROLE);

            $this->assertStop(__FUNCTION__, 'price', ['config' => $this->roleConfig()], self::OTHER_SCHEMA);
        } finally {
            // Close the connection of the role before the drop of the role
            Migration::setup(static::getMigrationsConfig());
            $db->execute('DROP SCHEMA ' . self::OTHER_SCHEMA . ' CASCADE');
            $db->execute('DROP OWNED BY ' . self::ROLE);
            $db->execute('DROP ROLE ' . self::ROLE);
        }
    }

    /**
     * A file of an earlier version has the base type: the run sends no change, and the live column
     * keeps the domain
     */
    public function testRunOfAnOldFileChangesNothing(): void
    {
        $this->getPhalconDb()->execute('CREATE DOMAIN issue_604_price AS NUMERIC(10,2) CHECK (VALUE >= 0)');
        $this->createTable('issue_604_price');
        $dir = $this->getOutputDir(__FUNCTION__);
        mkdir($dir . '/1.0.0');
        file_put_contents(
            $dir . '/1.0.0/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n"
            . "            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),\n"
            . "            new Column('c', ['type' => Column::TYPE_DECIMAL, 'notNull' => false, 'size' => 10,\n"
            . "                'scale' => 2, 'after' => 'id']),\n"
            . "        ], 'indexes' => [new Index('" . self::TABLE . "_pkey', ['id'], 'PRIMARY KEY')]]);\n"
            . "    }\n};\n"
        );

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

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertStringNotContainsString('ALTER', $output);
        $this->assertSame(
            'issue_604_price',
            $this->getPhalconDb()->fetchOne(
                sprintf(
                    "SELECT domain_name AS d FROM information_schema.columns
                     WHERE table_schema = '%s' AND table_name = '%s' AND column_name = 'c'",
                    $this->getDefaultSchema(),
                    self::TABLE
                )
            )['d']
        );
    }

    /**
     * generate stops with the name of the table, of the column and of the domain, and the version
     * folder is removed
     *
     * @param array<string, mixed> $options
     */
    private function assertStop(string $dir, string $domain, array $options, string $schema = ''): void
    {
        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($dir),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
            $this->fail('generate did not stop');
        } catch (UnknownColumnTypeException $exception) {
            $this->assertSame(
                sprintf(
                    'Unrecognized data type "%s.%s" for column "c" of the table "%s".',
                    $schema ?: $this->getDefaultSchema(),
                    $domain,
                    self::TABLE
                ),
                $exception->getMessage()
            );
        } finally {
            ob_end_clean();
        }

        $this->assertDirectoryDoesNotExist($this->getOutputPath($dir) . '/1.0.0');
    }

    private function createTable(string $domain, string $schema = ''): void
    {
        $this->getPhalconDb()->execute(
            sprintf(
                'CREATE TABLE %s (id INTEGER NOT NULL PRIMARY KEY, c "%s"."%s")',
                self::TABLE,
                $schema ?: $this->getDefaultSchema(),
                $domain
            )
        );
    }

    private function roleConfig(): Config
    {
        return Config::fromArray([
            'database' => [
                'adapter'  => 'postgresql',
                'host'     => $_ENV['POSTGRES_TEST_DB_HOST'],
                'port'     => $_ENV['POSTGRES_TEST_DB_PORT'],
                'username' => self::ROLE,
                'password' => self::ROLE,
                'dbname'   => $_ENV['POSTGRES_TEST_DB_DATABASE'],
                'schema'   => $_ENV['POSTGRES_TEST_DB_SCHEMA'],
            ],
        ]);
    }
}
