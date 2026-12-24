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

use function ob_end_clean;
use function ob_start;
use function sprintf;

/**
 * A column with a type of a schema on which the user has no USAGE right: generate stopped with the
 * SQL error 42501, with no name of the table. Now it stops as for each other type with no constant.
 *
 * @see https://github.com/phalcon/migrations/issues/665
 */
final class Issue665Test extends AbstractPostgresqlTestCase
{
    private const OTHER_SCHEMA = 'issue_665_other';
    private const ROLE         = 'mig_issue_665';
    private const TABLE        = 'issue_665';

    protected function setUp(): void
    {
        parent::setUp();

        // Of a run that stopped before tearDown()
        $this->dropSchemaAndRole();
        $db = $this->getPhalconDb();
        $db->execute('CREATE SCHEMA ' . self::OTHER_SCHEMA);
        $db->execute('CREATE ROLE ' . self::ROLE . " LOGIN NOSUPERUSER PASSWORD '" . self::ROLE . "'");
        $db->execute('GRANT USAGE ON SCHEMA "' . $this->getDefaultSchema() . '" TO ' . self::ROLE);
    }

    protected function tearDown(): void
    {
        // Close the connection of the role before the drop of the role
        Migration::setup(static::getMigrationsConfig());
        $this->dropSchemaAndRole();

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2?: string}> The definition of the type,
     *                                                                the type of the column, and the
     *                                                                tables of generate
     */
    public static function typeProvider(): array
    {
        return [
            'all the tables'      => ["mood AS ENUM ('a', 'b')", 'mood', '@'],
            'an array of an enum' => ["mood AS ENUM ('a', 'b')", 'mood[]'],
            'an enum'             => ["mood AS ENUM ('a', 'b')", 'mood'],
            'capitals, composite' => ['"Big Pair" AS (x INTEGER, y INTEGER)', '"Big Pair"'],
        ];
    }

    #[DataProvider('typeProvider')]
    public function testGenerateStopsWithTheNameOfTheType(
        string $definition,
        string $type,
        string $tables = self::TABLE
    ): void {
        $db   = $this->getPhalconDb();
        $type = self::OTHER_SCHEMA . '.' . $type;
        $db->execute('CREATE TYPE ' . self::OTHER_SCHEMA . '.' . $definition);
        $db->execute(sprintf('CREATE TABLE %s (id INTEGER NOT NULL PRIMARY KEY, c %s)', self::TABLE, $type));
        $db->execute('GRANT SELECT ON ' . self::TABLE . ' TO ' . self::ROLE);

        $dir = $this->getOutputDir('issue-665');
        ob_start();
        try {
            Migrations::generate([
                'config'        => $this->roleConfig(),
                'migrationsDir' => $dir,
                'tableName'     => $tables,
                'version'       => '1.0.0',
            ]);
            $this->fail('generate did not stop');
        } catch (UnknownColumnTypeException $exception) {
            $this->assertSame(
                sprintf('Unrecognized data type "%s" for column "c" of the table "%s".', $type, self::TABLE),
                $exception->getMessage()
            );
        } finally {
            ob_end_clean();
        }

        $this->assertDirectoryDoesNotExist($dir . '/1.0.0');
    }

    private function dropSchemaAndRole(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('DROP SCHEMA IF EXISTS ' . self::OTHER_SCHEMA . ' CASCADE');
        if ($db->fetchAll("SELECT 1 FROM pg_catalog.pg_roles WHERE rolname = '" . self::ROLE . "'") !== []) {
            $db->execute('DROP OWNED BY ' . self::ROLE);
            $db->execute('DROP ROLE ' . self::ROLE);
        }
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
