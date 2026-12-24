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

        $db = $this->getPhalconDb();
        $db->execute('CREATE SCHEMA ' . self::OTHER_SCHEMA);
        $db->execute('CREATE ROLE ' . self::ROLE . " LOGIN NOSUPERUSER PASSWORD '" . self::ROLE . "'");
        $db->execute('GRANT USAGE ON SCHEMA "' . $this->getDefaultSchema() . '" TO ' . self::ROLE);
    }

    protected function tearDown(): void
    {
        // Close the connection of the role before the drop of the role
        Migration::setup(static::getMigrationsConfig());
        $db = $this->getPhalconDb();
        $db->execute('DROP SCHEMA ' . self::OTHER_SCHEMA . ' CASCADE');
        $db->execute('DROP OWNED BY ' . self::ROLE);
        $db->execute('DROP ROLE ' . self::ROLE);

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string}> The definition of the type, and the type
     *                                                    of the column
     */
    public static function typeProvider(): array
    {
        return [
            'an array of an enum' => ["mood AS ENUM ('a', 'b')", 'mood[]'],
            'an enum'             => ["mood AS ENUM ('a', 'b')", 'mood'],
            'capitals, composite' => ['"Big Pair" AS (x INTEGER, y INTEGER)', '"Big Pair"'],
        ];
    }

    #[DataProvider('typeProvider')]
    public function testGenerateStopsWithTheNameOfTheType(string $definition, string $type): void
    {
        $db   = $this->getPhalconDb();
        $type = self::OTHER_SCHEMA . '.' . $type;
        $db->execute('CREATE TYPE ' . self::OTHER_SCHEMA . '.' . $definition);
        $db->execute(sprintf('CREATE TABLE %s (id INTEGER NOT NULL PRIMARY KEY, c %s)', self::TABLE, $type));
        $db->execute('GRANT SELECT ON ' . self::TABLE . ' TO ' . self::ROLE);

        $this->expectException(UnknownColumnTypeException::class);
        $this->expectExceptionMessage(
            sprintf('Unrecognized data type "%s" for column "c" of the table "%s".', $type, self::TABLE)
        );

        ob_start();
        try {
            Migrations::generate([
                'config'        => $this->roleConfig(),
                'migrationsDir' => $this->getOutputDir('issue-665'),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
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
