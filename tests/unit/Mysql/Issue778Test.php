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
use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Exception\DatabaseReferencesNotVisible;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Version\IncrementalItem;
use ReflectionProperty;

use function str_replace;

/**
 * MariaDB does not show the rules of the foreign keys to a user with only the SELECT right. The
 * test server is MySQL, which shows them: the adapter of the test reads no rule.
 *
 * @see https://github.com/phalcon/migrations/issues/778
 */
final class Issue778Test extends AbstractMysqlTestCase
{
    public function testGenerateStopsWhenTheServerHidesTheRulesOfTheForeignKeys(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_778_parent (id INT NOT NULL PRIMARY KEY)');
        $db->execute(
            'CREATE TABLE issue_778 (id INT NOT NULL PRIMARY KEY, parent_id INT NULL,'
            . ' CONSTRAINT fk_issue_778 FOREIGN KEY (parent_id) REFERENCES issue_778_parent (id))'
        );
        $config = static::getMigrationsConfig();
        Migration::setup($config);
        (new ReflectionProperty(Migration::class, 'database'))
            ->setValue(null, new Database($this->adapterWithNoRules(), $config));

        try {
            $code = Migration::generate(new IncrementalItem('1.0.0'), 'issue_778');
            $this->fail("generate did not stop:\n" . $code);
        } catch (DatabaseReferencesNotVisible $exception) {
            $this->assertStringContainsString("the table 'issue_778'", $exception->getMessage());
        } finally {
            Migration::setup($config);
        }
    }

    private function adapterWithNoRules(): Mysql
    {
        return new class (Connection::fromConfig(static::getMigrationsConfig())) extends Mysql {
            public function fetchAll(string $sql, array $values = []): array
            {
                $rules = 'information_schema.REFERENTIAL_CONSTRAINTS';

                return parent::fetchAll(str_replace($rules, "(SELECT * FROM {$rules} WHERE FALSE)", $sql), $values);
            }
        };
    }
}
