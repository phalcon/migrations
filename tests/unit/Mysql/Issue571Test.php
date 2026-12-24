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

/**
 * An expression default with the time function. MySQL shows each name of the function as now()
 * or now(n), MariaDB as current_timestamp() or current_timestamp(n): the morph compares these
 * forms as the same. On MySQL, the plain function and the expression stay two defaults.
 *
 * @see https://github.com/phalcon/migrations/issues/571
 */
final class Issue571Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_571';

    /**
     * MariaDB stores the plain function, with the precision of the column for no precision, for 0
     * and for a bigger precision (measured on MariaDB 11.4)
     *
     * @return array<string, array{string, int|null, string, string}>
     */
    public static function mariadbDatetimeProvider(): array
    {
        return [
            'no size'                    => [Column::TYPE_DATETIME, null, 'now()', 'CURRENT_TIMESTAMP'],
            'size 0'                     => [Column::TYPE_DATETIME, 0, 'now()', 'CURRENT_TIMESTAMP'],
            'size 3'                     => [Column::TYPE_DATETIME, 3, 'now()', 'CURRENT_TIMESTAMP(3)'],
            'smaller precision'          => [Column::TYPE_DATETIME, 3, 'now(2)', 'CURRENT_TIMESTAMP(2)'],
            'bigger precision, no size'  => [Column::TYPE_DATETIME, null, 'now(3)', 'CURRENT_TIMESTAMP'],
            'bigger precision'           => [Column::TYPE_DATETIME, 2, 'current_timestamp(3)', 'CURRENT_TIMESTAMP(2)'],
            'precision 0'                => [Column::TYPE_DATETIME, 3, 'current_timestamp(0)', 'CURRENT_TIMESTAMP(3)'],
            'no parentheses'             => [Column::TYPE_DATETIME, 3, 'current_timestamp', 'CURRENT_TIMESTAMP(3)'],
            'TIMESTAMP'                  => [Column::TYPE_TIMESTAMP, 6, 'now()', 'CURRENT_TIMESTAMP(6)'],
            'TIMESTAMP, same precision'  => [Column::TYPE_TIMESTAMP, 6, 'LOCALTIMESTAMP(6)', 'CURRENT_TIMESTAMP(6)'],
        ];
    }

    /**
     * @return array<string, array{string, int|null, string, string}>
     */
    public static function mariadbExpressionProvider(): array
    {
        return [
            'DATE'           => [Column::TYPE_DATE, null, 'now(3)', 'now(3)'],
            'VARCHAR'        => [Column::TYPE_VARCHAR, 40, 'current_timestamp()', 'now()'],
            'sum, DATETIME'  => [Column::TYPE_DATETIME, null, '(now() + interval 1 day)', '(now() + interval 1 day)'],
        ];
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function mysqlProvider(): array
    {
        return [
            'MySQL adapter' => [true],
            'no adapter'    => [false],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function otherExpressionProvider(): array
    {
        return [
            'sum'            => [Column::TYPE_DATETIME, '(now() + interval 1 day)'],
            'function of'    => [Column::TYPE_DATE, 'date(now())'],
            'other function' => [Column::TYPE_DATE, 'curdate()'],
            'UTC'            => [Column::TYPE_DATETIME, 'utc_timestamp()'],
            'no parentheses' => [Column::TYPE_VARCHAR, 'now'],
            'text'           => [Column::TYPE_VARCHAR, "_utf8mb4'now()'"],
        ];
    }

    /**
     * @return array<string, array{bool, list<string>}>
     */
    public static function serverProvider(): array
    {
        return [
            'MariaDB' => [true, []],
            'MySQL'   => [false, ['c']],
        ];
    }

    /**
     * @return array<string, array{string, int|null, string, string}>
     */
    public static function timeFunctionProvider(): array
    {
        return [
            'now()'                => [Column::TYPE_DATE, null, 'now()', 'now()'],
            'NOW()'                => [Column::TYPE_DATE, null, 'NOW()', 'now()'],
            'current_timestamp()'  => [Column::TYPE_DATE, null, 'current_timestamp()', 'now()'],
            'current_timestamp'    => [Column::TYPE_VARCHAR, 40, 'current_timestamp', 'now()'],
            'localtime()'          => [Column::TYPE_DATE, null, 'localtime()', 'now()'],
            'localtime'            => [Column::TYPE_VARCHAR, 40, 'localtime', 'now()'],
            'localtimestamp()'     => [Column::TYPE_VARCHAR, 40, 'localtimestamp()', 'now()'],
            'LOCALTIMESTAMP'       => [Column::TYPE_TIMESTAMP, null, 'LOCALTIMESTAMP', 'now()'],
            'now(0)'               => [Column::TYPE_DATE, null, 'now(0)', 'now()'],
            'current_timestamp(0)' => [Column::TYPE_VARCHAR, 40, 'current_timestamp(0)', 'now()'],
            'now(3)'               => [Column::TYPE_DATE, null, 'now(3)', 'now(3)'],
            'LOCALTIME(2)'         => [Column::TYPE_VARCHAR, 40, 'LOCALTIME(2)', 'now(2)'],
            'current_timestamp(3)' => [Column::TYPE_DATETIME, 3, 'current_timestamp(3)', 'now(3)'],
        ];
    }

    #[DataProvider('mariadbExpressionProvider')]
    public function testMariadbKeepsTheExpressionOnOtherColumns(
        string $type,
        ?int $size,
        string $default,
        string $expected
    ): void {
        $column = $this->normal($this->column('c', $type, $size, $default, true), $this->adapter(true));

        $this->assertSame($expected, $column->getDefault());
        $this->assertTrue($column->isDefaultExpression());
    }

    #[DataProvider('mariadbDatetimeProvider')]
    public function testMariadbNormalFormOnDatetime(string $type, ?int $size, string $default, string $expected): void
    {
        $column = $this->normal($this->column('c', $type, $size, $default, true), $this->adapter(true));

        $this->assertSame($expected, $column->getDefault());
        $this->assertFalse($column->isDefaultExpression());
    }

    /**
     * The file has the other form of each expression: no column changes
     */
    public function testMorphOfAnotherFormOfTheExpressionChangesNoColumn(): void
    {
        $this->createTable(
            'e DATE NULL DEFAULT (now()), v VARCHAR(40) NULL DEFAULT (now(2)), d DATETIME(3) NULL DEFAULT (now(3))'
        );
        $adapter = $this->adapter(false);

        $this->morph($adapter, [
            $this->column('e', Column::TYPE_DATE, null, 'current_timestamp()', true),
            $this->column('v', Column::TYPE_VARCHAR, 40, 'localtime(2)', true),
            $this->column('d', Column::TYPE_DATETIME, 3, 'current_timestamp(3)', true),
        ]);

        $this->assertSame([], $adapter->changed);
    }

    /**
     * The test server is MySQL: the live column has the plain function, as the read of MariaDB
     * gives it. A MySQL file has the expression now() for it.
     *
     * @param list<string> $changed
     */
    #[DataProvider('serverProvider')]
    public function testMorphOnMariadbOfAnExpressionOnDatetime(bool $mariadb, array $changed): void
    {
        $this->createTable('c DATETIME(3) NULL DEFAULT CURRENT_TIMESTAMP(3)');
        $adapter = $this->adapter($mariadb);

        $this->morph($adapter, [$this->column('c', Column::TYPE_DATETIME, 3, 'now()', true)]);

        $this->assertSame($changed, $adapter->changed);
    }

    /**
     * On MySQL, DEFAULT (now()) and DEFAULT CURRENT_TIMESTAMP are two defaults
     */
    public function testMorphOnMysqlChangesAnExpressionToThePlainFunction(): void
    {
        $this->createTable('c DATETIME NULL DEFAULT (now())');
        $adapter = $this->adapter(false);

        $this->morph($adapter, [$this->column('c', Column::TYPE_DATETIME, null, 'CURRENT_TIMESTAMP', false)]);

        $this->assertSame(['c'], $adapter->changed);
        $this->assertSame('CURRENT_TIMESTAMP', $this->liveDefault('c'));

        $again = $this->adapter(false);
        $this->morph($again, [$this->column('c', Column::TYPE_DATETIME, null, 'CURRENT_TIMESTAMP', false)]);

        $this->assertSame([], $again->changed);
    }

    #[DataProvider('mysqlProvider')]
    public function testMysqlKeepsTheExpressionOnDatetime(bool $withAdapter): void
    {
        $column = $this->column('c', Column::TYPE_DATETIME, null, 'now()', true);

        $normal = $this->normal($column, $withAdapter ? $this->adapter(false) : null);

        $this->assertSame('now()', $normal->getDefault());
        $this->assertTrue($normal->isDefaultExpression());
    }

    #[DataProvider('timeFunctionProvider')]
    public function testNormalFormOfTheTimeFunctionInAnExpression(
        string $type,
        ?int $size,
        string $default,
        string $expected
    ): void {
        $column = $this->normal($this->column('c', $type, $size, $default, true), null);

        $this->assertSame($expected, $column->getDefault());
        $this->assertTrue($column->isDefaultExpression());
    }

    #[DataProvider('otherExpressionProvider')]
    public function testOtherExpressionsKeepTheirText(string $type, string $default): void
    {
        $column = $this->normal($this->column('c', $type, null, $default, true), null);

        $this->assertSame($default, $column->getDefault());
        $this->assertTrue($column->isDefaultExpression());
    }

    /**
     * On a VARCHAR column, the name of the function with no defaultExpression is a text (#526)
     */
    public function testPlainTextIsNotAnExpression(): void
    {
        $column = $this->normal($this->column('c', Column::TYPE_VARCHAR, 40, 'NOW()', false), null);

        $this->assertSame('NOW()', $column->getDefault());
        $this->assertFalse($column->isDefaultExpression());
    }

    /**
     * A MySQL adapter that is MariaDB or MySQL, and that keeps the name of each column that
     * modifyColumn() changes
     */
    private function adapter(bool $mariadb): Mysql
    {
        return new class (Connection::fromConfig(static::getMigrationsConfig()), $mariadb) extends Mysql {
            /**
             * @var list<string>
             */
            public array $changed = [];

            public function __construct(Connection $connection, private readonly bool $server)
            {
                parent::__construct($connection);
            }

            public function isMariadb(): bool
            {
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
     * A column of the file that can be null, with a default
     */
    private function column(string $name, string $type, ?int $size, string $default, bool $expression): Column
    {
        return new Column($name, [
            'type'              => $type,
            'size'              => $size,
            'notNull'           => false,
            'default'           => $default,
            'defaultExpression' => $expression,
        ]);
    }

    private function createTable(string $columns): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, ' . $columns . ')'
        );
    }

    /**
     * The default of the live column, as information_schema shows it
     */
    private function liveDefault(string $column): mixed
    {
        return $this->getPhalconDb()->fetchOne(
            'SELECT column_default AS d FROM information_schema.columns'
            . ' WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column',
            ['table' => self::TABLE, 'column' => $column]
        )['d'];
    }

    /**
     * The morph of the test table with the column id, the key and the columns
     *
     * @param Column[] $columns
     */
    private function morph(Mysql $adapter, array $columns): void
    {
        $config = static::getMigrationsConfig();
        Migration::setup($config);
        (new ReflectionProperty(Migration::class, 'database'))->setValue(null, new Database($adapter, $config));

        try {
            (new MigrationFake())->morphTable(self::TABLE, [
                'columns' => [
                    new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                    ...$columns,
                ],
                'indexes' => [new Index('PRIMARY', ['id'], 'PRIMARY')],
            ]);
        } finally {
            Migration::setup($config);
        }
    }

    /**
     * The normal form of the MySQL dialect, with the adapter of the server
     */
    private function normal(Column $column, ?Mysql $adapter): Column
    {
        return DialectFactory::create('mysql')->normalizeColumn($column, $adapter);
    }
}
