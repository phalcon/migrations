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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Exception\ExportTablesNotValid;
use Phalcon\Migrations\Exception\FileLogEmpty;
use Phalcon\Migrations\Exception\TableNameNotValid;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use PHPUnit\Framework\Attributes\TestWith;

use function array_map;
use function basename;
use function glob;
use function ob_get_clean;
use function ob_start;

/**
 * A value of a wrong kind in the options of the tables stops an action with a clear error
 *
 * @see https://github.com/phalcon/migrations/issues/737
 */
final class Issue737Test extends AbstractSqliteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->getOutputDir('issue-737');
        $this->getPhalconDb()->execute('CREATE TABLE "123" ("id" INTEGER)');
    }

    /**
     * True is not the table 1
     */
    #[TestWith(['clean', true, 'bool'])]
    #[TestWith(['clean', ['users'], 'array'])]
    #[TestWith(['clean', 1.0, 'float'])]
    #[TestWith(['export', true, 'bool'])]
    #[TestWith(['export', ['users'], 'array'])]
    #[TestWith(['generate', true, 'bool'])]
    #[TestWith(['generate', ['users'], 'array'])]
    #[TestWith(['run', true, 'bool'])]
    #[TestWith(['run', ['users'], 'array'])]
    public function testAnActionStopsForATableNameThatIsNotAText(string $action, mixed $tableName, string $type): void
    {
        $this->expectException(TableNameNotValid::class);
        $this->expectExceptionMessage('The option table (tableName) needs a text, not ' . $type);

        $this->action($action, ['tableName' => $tableName]);
    }

    /**
     * A name of digits can be an integer (#709)
     */
    public function testGenerateAndRunTakeANameOfDigits(): void
    {
        $this->action('generate', ['exportDataFromTables' => [null, false], 'tableName' => 123]);
        $this->getPhalconDb()->execute('DROP TABLE "123"');
        $this->action('run', ['tableName' => 123]);

        $this->assertSame(['123.php'], array_map(basename(...), (array) glob($this->dir . '/1.0.0/*')));
        $this->assertTrue($this->getPhalconDb()->tableExists('123'));
    }

    #[TestWith(['users', 'string'])]
    #[TestWith([true, 'bool'])]
    #[TestWith([['users', ['roles']], 'a list with array'])]
    #[TestWith([['users', true], 'a list with bool'])]
    #[TestWith([['users', 1.0], 'a list with float'])]
    public function testGenerateStopsForAListThatIsNotValid(mixed $exportTables, string $type): void
    {
        $this->expectException(ExportTablesNotValid::class);
        $this->expectExceptionMessage('needs a list of table names, not ' . $type);

        $this->action('generate', ['exportDataFromTables' => $exportTables, 'tableName' => '@']);
    }

    /**
     * The actions listAll and importLog do not read the option
     */
    public function testOtherActionsDoNotReadTheTableName(): void
    {
        $this->action('listAll', ['tableName' => true]);

        $this->expectException(FileLogEmpty::class);

        $this->action('importLog', ['log-path' => $this->dir . '/no-log', 'tableName' => true]);
    }

    /**
     * False is no value: all the tables. An object can be a text.
     */
    public function testRunTakesFalseAndAnObjectThatIsAText(): void
    {
        $this->action('generate', ['tableName' => '@']);
        $this->getPhalconDb()->execute('DROP TABLE "123"');

        $this->action('run', ['tableName' => new class () {
            public function __toString(): string
            {
                return '123';
            }
        }]);
        $this->assertTrue($this->getPhalconDb()->tableExists('123'));

        $this->getPhalconDb()->execute('DROP TABLE "123"');
        $this->getPhalconDb()->execute('DELETE FROM "phalcon_migrations"');
        $this->action('run', ['tableName' => false]);
        $this->assertTrue($this->getPhalconDb()->tableExists('123'));
    }

    private function action(string $action, array $options): void
    {
        ob_start();
        try {
            Migrations::$action($options + [
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->dir,
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_get_clean();
        }
    }
}
