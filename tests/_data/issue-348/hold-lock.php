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

/**
 * Holds the run lock of a database in a second process (#348). The first
 * argument is the JSON of the database block, the second the seconds.
 */

use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\RunLock;
use Phalcon\Migrations\Utils\Config;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$config = Config::fromArray(['database' => json_decode($argv[1], true)]);
$lock   = new RunLock(Connection::fromConfig($config), $config, 'phalcon_migrations');
if (!$lock->acquire(0)) {
    exit(1);
}

echo "locked\n";
fflush(STDOUT);
sleep((int) $argv[2]);
$lock->release();
