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

use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Dialect\MysqlDialect;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_map;
use function basename;
use function file_put_contents;
use function glob;
use function mkdir;
use function ob_get_clean;
use function ob_start;

/**
 * MySQL with lower_case_table_names other than 0 does not count the case of a letter that is not ASCII
 *
 * @see https://github.com/phalcon/migrations/issues/713
 */
final class Issue713Test extends AbstractMysqlTestCase
{
    /**
     * The names that a server with the value 1 has as one table, and as two tables (measured)
     *
     * @return array<string, array{string, string, string, bool}>
     */
    public static function tableNameProvider(): array
    {
        return [
            'accent'                         => ['utf8mb4', 'ÉTÉ', 'été', true],
            'Cyrillic'                       => ['utf8mb4', 'ПОЛЬЗОВАТЕЛИ', 'Пользователи', true],
            'Greek, end of a word'           => ['utf8mb4', 'ΟΔΟΣ', 'οδοσ', true],
            'Greek, two forms of sigma'      => ['utf8mb4', 'οδος', 'οδοσ', false],
            'Turkish'                        => ['utf8mb4', 'İSTANBUL', 'istanbul', true],
            'other letters'                  => ['utf8mb4', 'été', 'ete', false],
            'a letter that MySQL does not know' => ['utf8mb4', 'tӀ', 'tӏ', false],
            'not UTF-8, cut by the server'   => ['utf8mb4', "T\xC9", 't', false],
            'not UTF-8, two tables'          => ['utf8mb4', "t\xE9", "t\xE8", false],
            'not UTF-8, one table'           => ['utf8mb4', "T\xE9", "t\xE9", true],
            'utf8, four bytes'               => ['utf8', "a\u{1F600}", "a\u{1F601}", false],
            'utf8, four bytes, one table'    => ['utf8', "A\u{1F600}", "a\u{1F600}", true],
            'latin1, the name that it reads' => ['latin1', 'ÉTÉ', "\xE3\x89t\xE3\x89", true],
        ];
    }

    /**
     * With the value 0 the table keeps the name of the file, with the value 1 the table is été
     */
    public function testGenerateDropsNoLiveTable(): void
    {
        $dir = $this->getOutputDir('issue-713');
        mkdir($dir . '/1.0.0');
        file_put_contents($dir . '/1.0.0/ÉTÉ.php', <<<'PHP'
<?php

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Mvc\Model\Migration;

return new class extends Migration {
    public function morph(): void
    {
        $this->morphTable('ÉTÉ', ['columns' => [new Column('id', ['type' => Column::TYPE_INTEGER])]]);
    }
};
PHP);
        $options = ['config' => static::getMigrationsConfig(), 'migrationsDir' => $dir];

        ob_start();
        try {
            Migrations::run($options + ['migrationsInDb' => true]);
            Migrations::generate($options + ['tableName' => '@', 'version' => '1.0.1']);
        } finally {
            ob_get_clean();
        }

        $tables = $this->getPhalconDb()->listTables($_ENV['MYSQL_TEST_DB_DATABASE']);
        $files  = array_map(static fn (string $file): string => basename($file, '.php'), glob($dir . '/1.0.1/*'));
        $this->assertCount(1, $files);
        $this->assertContains($files[0], $tables);
    }

    #[DataProvider('tableNameProvider')]
    public function testIsSameTableName(string $charset, string $first, string $second, bool $expected): void
    {
        $dialect = new MysqlDialect();

        $this->assertSame($expected, $dialect->isSameTableName($this->adapter($charset, '1'), $first, $second));
        $this->assertFalse($dialect->isSameTableName($this->adapter($charset, '0'), $first, $second));
    }

    /**
     * The test server with another lower_case_table_names: it cannot change after the start
     */
    private function adapter(string $charset, string $setting): AdapterInterface
    {
        $config  = ['database' => ['charset' => $charset] + static::getMigrationsConfig()->toArray()];
        $server  = AdapterFactory::create(Connection::fromConfig(Config::fromArray($config)));
        $adapter = $this->createStub(AdapterInterface::class);
        $adapter->method('fetchOne')->willReturnCallback(
            static fn (string $sql, array $values = []): array => $sql === 'SELECT @@lower_case_table_names AS value'
                ? ['value' => $setting]
                : $server->fetchOne($sql, $values)
        );

        return $adapter;
    }
}
