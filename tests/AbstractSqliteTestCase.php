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

namespace Phalcon\Migrations\Tests;

use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Utils\Config;

/**
 * The SQLite test base: a new database file for each test
 */
abstract class AbstractSqliteTestCase extends AbstractTestCase
{
    protected static ?AdapterInterface $db = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->getOutputDir('sqlite-test');
        self::$db = AdapterFactory::create(
            Connection::fromConfig(static::getMigrationsConfig())
        );
    }

    protected function tearDown(): void
    {
        self::$db = null;
        Migrations::resetStorage();
        $this->removeDir($this->getOutputPath('sqlite-test'));

        parent::tearDown();
    }

    public static function getMigrationsConfig(): Config
    {
        return Config::fromArray([
            'database' => [
                'adapter' => 'sqlite',
                'dbname'  => __DIR__ . '/_output/migrations/sqlite-test/db.sqlite',
            ],
        ]);
    }

    public function getPhalconDb(): AdapterInterface
    {
        return self::$db;
    }
}
