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
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Db\Dialect\DialectFactory;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Throwable;

/**
 * A plain time default with a smaller precision than the column. MariaDB stores it, so a MariaDB
 * file can have it. MySQL refuses it (1067), but accepts the expression: on MySQL, the default is
 * the expression now(n). Another precision that is not the precision of the column is an error of
 * the file: MySQL refuses it.
 *
 * @see https://github.com/phalcon/migrations/issues/636
 */
final class Issue636Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_636';

    /**
     * @return array<string, array{string}>
     */
    public static function otherNameProvider(): array
    {
        return [
            'LOCALTIME'      => ['LOCALTIME(2)'],
            'LOCALTIMESTAMP' => ['localtimestamp(2)'],
            'NOW'            => ['NOW(2)'],
        ];
    }

    /**
     * The precision of the column, the default of the file and the SQL of the default
     *
     * @return array<string, array{int|null, string, string}>
     */
    public static function otherPrecisionProvider(): array
    {
        return [
            'no precision'              => [3, 'CURRENT_TIMESTAMP', 'CURRENT_TIMESTAMP'],
            'NOW()'                     => [3, 'NOW()', 'NOW()'],
            'precision 0'               => [3, 'CURRENT_TIMESTAMP(0)', 'CURRENT_TIMESTAMP(0)'],
            'same precision'            => [3, 'CURRENT_TIMESTAMP(3)', 'CURRENT_TIMESTAMP(3)'],
            'bigger precision'          => [3, 'CURRENT_TIMESTAMP(6)', 'CURRENT_TIMESTAMP(6)'],
            'bigger precision, no size' => [null, 'CURRENT_TIMESTAMP(6)', 'CURRENT_TIMESTAMP(6)'],
            'bigger precision, size 0'  => [0, 'CURRENT_TIMESTAMP(6)', 'CURRENT_TIMESTAMP(6)'],
            // The other names (#653)
            'LOCALTIME'                 => [null, 'LOCALTIME', 'LOCALTIME'],
            'LOCALTIMESTAMP, bigger'    => [3, 'localtimestamp(6)', 'LOCALTIMESTAMP(6)'],
            'NOW, same precision'       => [3, 'NOW(3)', 'NOW(3)'],
        ];
    }

    /**
     * The type, the precision of the column, the default of the file and its precision
     *
     * @return array<string, array{string, int|string, string, int}>
     */
    public static function smallerPrecisionProvider(): array
    {
        return [
            'DATETIME(3)'  => [Column::TYPE_DATETIME, 3, 'CURRENT_TIMESTAMP(2)', 2],
            'DATETIME(2)'  => [Column::TYPE_DATETIME, 2, 'CURRENT_TIMESTAMP(1)', 1],
            'TIMESTAMP(6)' => [Column::TYPE_TIMESTAMP, 6, 'CURRENT_TIMESTAMP(5)', 5],
            'small case'   => [Column::TYPE_DATETIME, 3, 'current_timestamp(2)', 2],
            'size as text' => [Column::TYPE_DATETIME, '3', 'CURRENT_TIMESTAMP(2)', 2],
        ];
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function textProvider(): array
    {
        return [
            'TIME(3)'     => [Column::TYPE_TIME, 3],
            'VARCHAR(40)' => [Column::TYPE_VARCHAR, 40],
        ];
    }

    /**
     * The row of liveColumn()
     *
     * @return array<string, string>
     */
    private static function live(
        string $type,
        string $default,
        string $nullable = 'YES',
        string $extra = 'DEFAULT_GENERATED'
    ): array {
        return ['type' => $type, 'default' => $default, 'nullable' => $nullable, 'extra' => $extra];
    }

    /**
     * On another column type, the name of the function is a text (#526)
     */
    #[DataProvider('textProvider')]
    public function testAnotherColumnTypeKeepsTheText(string $type, int $size): void
    {
        $adapter = $this->adapter(false);
        $column  = $this->column($type, $size, 'CURRENT_TIMESTAMP(2)');
        $normal  = DialectFactory::create('mysql')->normalizeColumn($column, $adapter);

        $this->assertStringEndsWith(" DEFAULT 'CURRENT_TIMESTAMP(2)'", $adapter->definition($column));
        $this->assertSame('CURRENT_TIMESTAMP(2)', $normal->getDefault());
        $this->assertFalse($normal->isDefaultExpression());
    }

    /**
     * The compare (#537) and the SQL (#653) take each name of the function
     */
    #[DataProvider('otherNameProvider')]
    public function testAnotherNameIsTheExpression(string $default): void
    {
        $this->createTable(', c DATETIME(3) NULL DEFAULT (now(2))');
        $column = $this->column(Column::TYPE_DATETIME, 3, $default);

        $this->assertSame([], $this->morph($column));
        $this->assertStringEndsWith(' DEFAULT (now(2))', $this->adapter(false)->definition($column));
    }

    #[DataProvider('smallerPrecisionProvider')]
    public function testMariadbKeepsThePlainFunction(
        string $type,
        int|string $size,
        string $default,
        int $precision
    ): void {
        $adapter  = $this->adapter(true);
        $column   = $this->column($type, $size, $default);
        $function = 'CURRENT_TIMESTAMP(' . $precision . ')';

        $this->assertStringEndsWith(' DEFAULT ' . $function, $adapter->definition($column));
        // generate gives no adapter
        foreach ([$adapter, null] as $server) {
            $normal = DialectFactory::create('mysql')->normalizeColumn($column, $server);
            $this->assertSame($function, $normal->getDefault());
            $this->assertFalse($normal->isDefaultExpression());
        }
    }

    /**
     * The new TIMESTAMP column, NOT NULL, of a table with a row
     */
    public function testMorphAddsTheColumn(): void
    {
        $this->createTable('');
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');
        $column = new Column('c', [
            'type'    => Column::TYPE_TIMESTAMP,
            'size'    => 6,
            'notNull' => true,
            'default' => 'CURRENT_TIMESTAMP(2)',
        ]);

        $this->morph($column);

        $this->assertSame(self::live('timestamp(6)', 'now(2)', 'NO'), $this->liveColumn());
        $this->assertNotNull($this->value());
        $this->assertSame([], $this->morph($column));
    }

    /**
     * The first morph changes the default, the second morph changes nothing
     */
    public function testMorphChangesThePlainFunctionOneTime(): void
    {
        $this->createTable(', c DATETIME(3) NULL DEFAULT CURRENT_TIMESTAMP(3)');
        $this->insert('2026-01-02 03:04:05.123');
        $column = $this->column(Column::TYPE_DATETIME, 3, 'CURRENT_TIMESTAMP(2)');

        $this->assertSame(['c'], $this->morph($column));
        $this->assertSame(self::live('datetime(3)', 'now(2)'), $this->liveColumn());
        $this->assertSame('2026-01-02 03:04:05.123', $this->value());
        $this->assertSame([], $this->morph($column));
    }

    /**
     * The new table has the default as an expression, also with ON UPDATE
     */
    public function testMorphMakesTheExpression(): void
    {
        $column = $this->column(Column::TYPE_DATETIME, 3, 'CURRENT_TIMESTAMP(2)', 'CURRENT_TIMESTAMP(3)');

        $this->morph($column);

        $this->assertSame(
            self::live('datetime(3)', 'now(2)', 'YES', 'DEFAULT_GENERATED on update CURRENT_TIMESTAMP(3)'),
            $this->liveColumn()
        );
        $this->assertSame([], $this->morph($column));
    }

    /**
     * With no size, the change of the column would remove the fraction of the value
     */
    public function testMorphWithABiggerPrecisionStops(): void
    {
        $this->createTable(', c DATETIME(6) NULL DEFAULT CURRENT_TIMESTAMP(6)');
        $this->insert('2026-01-02 03:04:05.123456');

        $message = '';
        try {
            $this->morph($this->column(Column::TYPE_DATETIME, null, 'CURRENT_TIMESTAMP(6)'));
        } catch (Throwable $exception) {
            $message = $exception->getMessage();
        }

        $this->assertStringContainsString('1067', $message);
        $this->assertSame(self::live('datetime(6)', 'CURRENT_TIMESTAMP(6)'), $this->liveColumn());
        $this->assertSame('2026-01-02 03:04:05.123456', $this->value());
    }

    /**
     * The adapter does not ask for the server
     */
    #[DataProvider('otherPrecisionProvider')]
    public function testMysqlKeepsAnotherPrecision(?int $size, string $default, string $sql): void
    {
        $adapter = $this->adapter(false);
        $column  = $this->column(Column::TYPE_DATETIME, $size, $default);
        $normal  = DialectFactory::create('mysql')->normalizeColumn($column, $adapter);

        $this->assertStringEndsWith(' DEFAULT ' . $sql, $adapter->definition($column));
        $this->assertFalse($normal->isDefaultExpression());
        $this->assertSame(0, $adapter->serverReads);
    }

    #[DataProvider('smallerPrecisionProvider')]
    public function testMysqlWritesTheExpression(
        string $type,
        int|string $size,
        string $default,
        int $precision
    ): void {
        $adapter = $this->adapter(false);
        $column  = $this->column($type, $size, $default);
        $normal  = DialectFactory::create('mysql')->normalizeColumn($column, $adapter);

        $this->assertStringEndsWith(' DEFAULT (now(' . $precision . '))', $adapter->definition($column));
        $this->assertSame('now(' . $precision . ')', $normal->getDefault());
        $this->assertTrue($normal->isDefaultExpression());
    }

    /**
     * A MySQL adapter that is MariaDB or MySQL. It keeps the name of each column that
     * modifyColumn() changes, and the number of the calls of isMariadb().
     */
    private function adapter(bool $mariadb): Mysql
    {
        return new class (Connection::fromConfig(static::getMigrationsConfig()), $mariadb) extends Mysql {
            /**
             * @var list<string>
             */
            public array $changed = [];

            public int $serverReads = 0;

            public function __construct(Connection $connection, private readonly bool $server)
            {
                parent::__construct($connection);
            }

            /**
             * The SQL of the column
             */
            public function definition(Column $column): string
            {
                return $this->buildColumnDefinitionSql($column);
            }

            public function isMariadb(): bool
            {
                $this->serverReads++;

                return $this->server;
            }

            public function modifyColumn(string $table, string $schema, Column $new, Column $current): void
            {
                $this->changed[] = $new->getName();
                parent::modifyColumn($table, $schema, $new, $current);
            }
        };
    }

    /**
     * The column c of the file. It can be null, and its default has no defaultExpression.
     */
    private function column(
        string $type,
        int|string|null $size,
        string $default,
        ?string $onUpdate = null
    ): Column {
        return new Column('c', [
            'type'     => $type,
            'size'     => $size,
            'notNull'  => false,
            'default'  => $default,
            'onUpdate' => $onUpdate,
        ]);
    }

    private function createTable(string $columns): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY' . $columns . ')'
        );
    }

    private function insert(string $value): void
    {
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . " (id, c) VALUES (1, '" . $value . "')");
    }

    /**
     * The live column c, as information_schema shows it
     *
     * @return array<string, mixed>
     */
    private function liveColumn(): array
    {
        return $this->getPhalconDb()->fetchOne(
            'SELECT column_type AS type, column_default AS `default`, is_nullable AS nullable, extra AS extra'
            . ' FROM information_schema.columns'
            . " WHERE table_schema = DATABASE() AND table_name = :table AND column_name = 'c'",
            ['table' => self::TABLE]
        );
    }

    /**
     * The morph of the test table on MySQL, with the columns id and c
     *
     * @return list<string> The columns that the morph changes
     */
    private function morph(Column $column): array
    {
        $adapter = $this->adapter(false);
        $config  = static::getMigrationsConfig();
        Migration::setup($config);
        (new ReflectionProperty(Migration::class, 'database'))->setValue(null, new Database($adapter, $config));

        try {
            (new MigrationFake())->morphTable(self::TABLE, [
                'columns' => [
                    new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                    $column,
                ],
                'indexes' => [new Index('PRIMARY', ['id'], 'PRIMARY')],
            ]);
        } finally {
            Migration::setup($config);
        }

        return $adapter->changed;
    }

    private function value(): mixed
    {
        return $this->getPhalconDb()->fetchOne('SELECT c FROM ' . self::TABLE)['c'];
    }
}
