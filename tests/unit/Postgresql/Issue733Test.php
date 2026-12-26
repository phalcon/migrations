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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function array_map;
use function basename;
use function glob;
use function ob_get_clean;
use function ob_start;

/**
 * PostgreSQL keeps the case of a table name: the prefix i733_u* is not a prefix of the table I733_Users
 *
 * @see https://github.com/phalcon/migrations/issues/733
 */
final class Issue733Test extends AbstractPostgresqlTestCase
{
    public function testGenerateAndRunKeepTheCaseOfThePrefix(): void
    {
        $db  = $this->getPhalconDb();
        $dir = $this->getOutputDir('issue-733');
        $db->execute('CREATE TABLE "I733_Users" (id INTEGER NOT NULL PRIMARY KEY)');
        $db->execute('CREATE TABLE "i733_user_roles" (id INTEGER NOT NULL PRIMARY KEY)');
        $options = ['config' => static::getMigrationsConfig(), 'migrationsDir' => $dir];

        ob_start();
        try {
            Migrations::generate($options + ['tableName' => 'i733_u*']);
            $files = array_map(basename(...), (array) glob($dir . '/1.0.0/*.php'));

            $this->writeMigrationFile($dir, '1.0.0', 'I733_Users', ['id'], false);
            $db->execute('DROP TABLE "I733_Users", "i733_user_roles"');
            Migrations::run($options + ['migrationsInDb' => true, 'tableName' => 'i733_u*']);

            $db->execute('ALTER TABLE "i733_user_roles" ADD COLUMN c INTEGER');
            Migrations::generate($options + ['tableName' => 'i733_u*']);
        } finally {
            ob_get_clean();
        }

        $this->assertSame(['i733_user_roles.php'], $files);
        $this->assertTrue($db->tableExists('i733_user_roles'));
        $this->assertFalse($db->tableExists('I733_Users'));
        $this->assertSame(
            ['i733_user_roles.php'],
            array_map(basename(...), (array) glob($dir . '/1.0.1/*.php')),
            'No drop file for I733_Users'
        );
    }
}
