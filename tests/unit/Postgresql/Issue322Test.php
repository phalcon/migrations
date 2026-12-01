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

use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\IncrementalItem;

/**
 * --skip-foreign-checks on PostgreSQL sets session_replication_role. Only a
 * superuser, or (PostgreSQL 15 and later) a role with the SET privilege on the
 * parameter, can set it. For another role, the run stops with a clear message
 * (decision D2.2).
 *
 * @see https://github.com/phalcon/migrations/issues/322
 */
final class Issue322Test extends AbstractPostgresqlTestCase
{
    private const ROLE = 'mig_plain';

    protected function setUp(): void
    {
        parent::setUp();

        // A role that is not a superuser. A role is for all the databases of the server.
        $this->getPhalconDb()->execute(
            'DO $$ BEGIN IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = \'' . self::ROLE . '\') THEN'
            . ' CREATE ROLE ' . self::ROLE . ' LOGIN NOSUPERUSER PASSWORD \'' . self::ROLE . '\'; END IF; END $$'
        );
    }

    protected function tearDown(): void
    {
        // Close the connection of the role before the drop of the role
        Migration::setup(static::getMigrationsConfig());
        $this->getPhalconDb()->execute('DROP ROLE IF EXISTS ' . self::ROLE);

        parent::tearDown();
    }

    public function testSkipForeignChecksWithNoPrivilegeStopsWithClearMessage(): void
    {
        Migration::setup(Config::fromArray([
            'database' => [
                'adapter'  => 'postgresql',
                'host'     => $_ENV['POSTGRES_TEST_DB_HOST'],
                'port'     => $_ENV['POSTGRES_TEST_DB_PORT'],
                'username' => self::ROLE,
                'password' => self::ROLE,
                'dbname'   => $_ENV['POSTGRES_TEST_DB_DATABASE'],
            ],
        ]));

        try {
            Migration::migrate('issue_322', new IncrementalItem('0.0.0'), new IncrementalItem('1.0.0'), true);
            $this->fail('No exception for the SET of a role that is not a superuser');
        } catch (RuntimeException $exception) {
            $this->assertStringStartsWith(
                'The option skip-foreign-checks on PostgreSQL needs a superuser, or on PostgreSQL 15 and later'
                . ' the SET privilege on session_replication_role (GRANT SET ON PARAMETER session_replication_role'
                . ' TO <role>). DB error: SQLSTATE[42501]',
                $exception->getMessage()
            );
        }
    }
}
