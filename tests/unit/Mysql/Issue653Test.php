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
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Throwable;

/**
 * NOW(n), LOCALTIME and LOCALTIMESTAMP are names of the time function, as CURRENT_TIMESTAMP. The
 * SQL of a DATETIME or TIMESTAMP column has each name with no quotes: MySQL refuses the text.
 *
 * @see https://github.com/phalcon/migrations/issues/653
 */
final class Issue653Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_653';

    /**
     * The type, the precision of the column, the default of the file and the default of the server
     *
     * @return array<string, array{string, int|null, string, string}>
     */
    public static function nameProvider(): array
    {
        return [
            'LOCALTIME'         => [Column::TYPE_DATETIME, null, 'LOCALTIME', 'CURRENT_TIMESTAMP'],
            'LOCALTIME()'       => [Column::TYPE_DATETIME, null, 'localtime()', 'CURRENT_TIMESTAMP'],
            'LOCALTIME(3)'      => [Column::TYPE_DATETIME, 3, 'LOCALTIME(3)', 'CURRENT_TIMESTAMP(3)'],
            'LOCALTIMESTAMP'    => [Column::TYPE_TIMESTAMP, null, 'LOCALTIMESTAMP', 'CURRENT_TIMESTAMP'],
            'LOCALTIMESTAMP()'  => [Column::TYPE_DATETIME, null, 'LOCALTIMESTAMP()', 'CURRENT_TIMESTAMP'],
            'LOCALTIMESTAMP(6)' => [Column::TYPE_TIMESTAMP, 6, 'localtimestamp(6)', 'CURRENT_TIMESTAMP(6)'],
            'NOW(0)'            => [Column::TYPE_DATETIME, null, 'now(0)', 'CURRENT_TIMESTAMP'],
            'NOW(3)'            => [Column::TYPE_DATETIME, 3, 'NOW(3)', 'CURRENT_TIMESTAMP(3)'],
        ];
    }

    /**
     * The type, the size and the default of a column whose default is a text
     *
     * @return array<string, array{string, int|null, string}>
     */
    public static function textProvider(): array
    {
        return [
            'a VARCHAR column'  => [Column::TYPE_VARCHAR, 40, 'LOCALTIME'],
            'a TIME column'     => [Column::TYPE_TIME, 3, 'NOW(3)'],
            'NOW with no ()'    => [Column::TYPE_DATETIME, null, 'NOW'],
            'NOW with a space'  => [Column::TYPE_DATETIME, null, 'NOW ()'],
            'a value'           => [Column::TYPE_DATETIME, null, '2026-01-02 03:04:05'],
        ];
    }

    /**
     * As for CURRENT_TIMESTAMP(n): a precision that is bigger than the precision of the column is an
     * error of the file (#636)
     */
    public function testABiggerPrecisionStops(): void
    {
        $this->createTable('DATETIME(3) NULL DEFAULT CURRENT_TIMESTAMP(3)');

        $message = '';
        try {
            $this->morph($this->column(Column::TYPE_DATETIME, 3, 'NOW(6)'));
        } catch (Throwable $exception) {
            $message = $exception->getMessage();
        }

        $this->assertStringContainsString('1067', $message);
        $this->assertSame(['default' => 'CURRENT_TIMESTAMP(3)', 'nullable' => 'YES'], $this->liveColumn());
        $this->assertSame('2026-01-02 03:04:05', $this->value());
    }

    #[DataProvider('textProvider')]
    public function testAnotherTextStaysAText(string $type, ?int $size, string $default): void
    {
        $this->assertStringEndsWith(
            " DEFAULT '" . $default . "'",
            $this->adapter()->definition($this->column($type, $size, $default))
        );
    }

    /**
     * MariaDB keeps the plain function, also with a smaller precision (#636)
     */
    public function testMariadbHasThePlainFunction(): void
    {
        $adapter = $this->adapter(true);

        foreach (['NOW(3)', 'NOW(2)'] as $default) {
            $this->assertStringEndsWith(
                ' DEFAULT ' . $default,
                $adapter->definition($this->column(Column::TYPE_DATETIME, 3, $default))
            );
        }
    }

    /**
     * The new column, NOT NULL, of a table with a row: the row gets the time
     */
    public function testMorphAddsTheColumn(): void
    {
        $this->createTable('DATETIME NULL');
        $this->getPhalconDb()->execute('ALTER TABLE ' . self::TABLE . ' DROP COLUMN c');
        $column = $this->column(Column::TYPE_DATETIME, 3, 'NOW(3)', true);

        $this->morph($column);

        $this->assertSame(['default' => 'CURRENT_TIMESTAMP(3)', 'nullable' => 'NO'], $this->liveColumn());
        $this->assertStringStartsWith('20', (string) $this->value());
        $this->assertSame([], $this->morph($column));
    }

    /**
     * Another option of the column changes: the SQL of the change has the default
     */
    #[DataProvider('nameProvider')]
    public function testMorphChangesTheColumn(string $type, ?int $size, string $default, string $live): void
    {
        $sqlType = ($type === Column::TYPE_TIMESTAMP ? 'TIMESTAMP' : 'DATETIME') . ($size === null ? '' : "({$size})");
        $this->createTable($sqlType . ' NULL DEFAULT ' . $live);
        $column = $this->column($type, $size, $default, true);

        $this->assertSame(['c'], $this->morph($column));
        $this->assertSame(['default' => $live, 'nullable' => 'NO'], $this->liveColumn());
        $this->assertSame('2026-01-02 03:04:05', $this->value());
        $this->assertSame([], $this->morph($column));
    }

    #[DataProvider('nameProvider')]
    public function testMorphMakesTheFunction(string $type, ?int $size, string $default, string $live): void
    {
        $column = $this->column($type, $size, $default);

        $this->morph($column);

        $this->assertSame(['default' => $live, 'nullable' => 'YES'], $this->liveColumn());
        $this->assertSame([], $this->morph($column));
    }

    /**
     * An adapter that is MySQL or MariaDB. It keeps the name of each column that modifyColumn()
     * changes.
     */
    private function adapter(bool $mariadb = false): Mysql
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

            /**
             * The SQL of the column
             */
            public function definition(Column $column): string
            {
                return $this->buildColumnDefinitionSql($column);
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
     * The column c of the file. Its default has no defaultExpression.
     */
    private function column(string $type, ?int $size, string $default, bool $notNull = false): Column
    {
        return new Column('c', [
            'type'    => $type,
            'size'    => $size,
            'notNull' => $notNull,
            'default' => $default,
        ]);
    }

    /**
     * The table with the column c and one row
     */
    private function createTable(string $definition): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, c ' . $definition . ')'
        );
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . " VALUES (1, '2026-01-02 03:04:05')");
    }

    /**
     * The live column c, as information_schema shows it
     *
     * @return array<string, mixed>
     */
    private function liveColumn(): array
    {
        return $this->getPhalconDb()->fetchOne(
            'SELECT column_default AS `default`, is_nullable AS nullable FROM information_schema.columns'
            . " WHERE table_schema = DATABASE() AND table_name = :table AND column_name = 'c'",
            ['table' => self::TABLE]
        );
    }

    /**
     * The morph of the test table, with the columns id and c
     *
     * @return list<string> The columns that the morph changes
     */
    private function morph(Column $column): array
    {
        $adapter = $this->adapter();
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

    /**
     * The value of the row, with no fraction
     */
    private function value(): mixed
    {
        return $this->getPhalconDb()->fetchOne(
            "SELECT DATE_FORMAT(c, '%Y-%m-%d %H:%i:%s') AS c FROM " . self::TABLE
        )['c'];
    }
}
