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

namespace Phalcon\Migrations\Tests\Unit\Db\Dialect;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClassConstant;

use function array_map;
use function in_array;
use function strtoupper;

/**
 * The rules that each dialect keeps: a stable normal form, and a normal form
 * that follows the read of the database
 *
 * @see https://github.com/phalcon/migrations/issues/342
 */
abstract class AbstractDialectTestCase extends AbstractTestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function typeProvider(): array
    {
        return array_map(static fn (array $row): array => [$row[0]], static::readProvider());
    }

    /**
     * @return array<string, mixed> Each attribute of the column
     */
    protected static function state(Column $column): array
    {
        return [
            'after'             => $column->getAfterPosition(),
            'autoIncrement'     => $column->isAutoIncrement(),
            'comment'           => $column->getComment(),
            'default'           => $column->getDefault(),
            'defaultExpression' => $column->isDefaultExpression(),
            'first'             => $column->isFirst(),
            'hasDefault'        => $column->hasDefault(),
            'name'              => $column->getName(),
            'notNull'           => $column->isNotNull(),
            'onUpdate'          => $column->getOnUpdate(),
            'options'           => $column->getOptions(),
            'primary'           => $column->isPrimary(),
            'scale'             => $column->getScale(),
            'size'              => $column->getSize(),
            'type'              => $column->getType(),
            'unsigned'          => $column->isUnsigned(),
        ];
    }
    /**
     * Each Column::TYPE_* that the dialect maps, with the name that the
     * database gives back for its DDL type
     *
     * @return array<string, array{string, string}>
     */
    abstract public static function readProvider(): array;

    /**
     * Until the adapters use the dialect, the tables of the dialect are the
     * tables of the adapter
     */
    public function testDdlAndReadTablesAreTheAdapterTables(): void
    {
        $dialect = $this->dialect();
        $ddl     = (new ReflectionClassConstant($this->adapterClass(), 'DDL_TYPE_MAP'))->getValue();
        $read    = (new ReflectionClassConstant($this->adapterClass(), 'TYPE_MAP'))->getValue();
        $noSize  = $this->adapterNoSizeTypes();

        foreach ($ddl as $type => $ddlType) {
            $this->assertSame($ddlType, $dialect->ddlType($type), $type);
            $this->assertSame(!in_array($type, $noSize, true), $dialect->ddlHasSize($type), $type);
        }

        foreach ($read as $databaseType => $type) {
            $this->assertSame($type, $dialect->readType($databaseType), $databaseType);
        }

        $this->assertSame(strtoupper('unknown_type'), $dialect->ddlType('unknown_type'));
        $this->assertSame(Column::TYPE_VARCHAR, $dialect->readType('unknown_type'));
    }

    #[DataProvider('typeProvider')]
    public function testNormalFormIsStable(string $type): void
    {
        $dialect = $this->dialect();
        $column  = new Column('field', [
            'type'          => $type,
            'size'          => 10,
            'scale'         => 2,
            'notNull'       => true,
            'unsigned'      => true,
            'primary'       => true,
            'first'         => true,
            'comment'       => 'A comment',
            'onUpdate'      => 'CURRENT_TIMESTAMP',
            'options'       => ['a', 'b'],
            'default'       => 'a',
        ]);

        $once = $dialect->normalizeColumn($column);

        $this->assertSame(self::state($once), self::state($dialect->normalizeColumn($once)));
    }

    #[DataProvider('readProvider')]
    public function testNormalTypeFollowsTheRead(string $type, string $readName): void
    {
        $dialect = $this->dialect();

        $this->assertSame($dialect->normalType($type), $dialect->normalType($dialect->readType($readName)));
    }

    #[DataProvider('typeProvider')]
    public function testNormalTypeIsStable(string $type): void
    {
        $dialect = $this->dialect();

        $this->assertSame($dialect->normalType($type), $dialect->normalType($dialect->normalType($type)));
    }

    public function testNullDefaultIsNoDefault(): void
    {
        $dialect = $this->dialect();
        $null    = new Column('field', ['type' => Column::TYPE_INTEGER, 'notNull' => false, 'default' => null]);
        $zero    = new Column('field', ['type' => Column::TYPE_INTEGER, 'default' => '0']);

        $this->assertFalse($dialect->normalizeColumn($null)->hasDefault());
        $this->assertTrue($dialect->normalizeColumn($zero)->hasDefault());
        $this->assertSame('0', $dialect->normalizeColumn($zero)->getDefault());
    }

    /**
     * @return class-string The adapter of the dialect
     */
    abstract protected function adapterClass(): string;

    /**
     * @return list<string> The types for which the adapter writes no size
     */
    abstract protected function adapterNoSizeTypes(): array;

    abstract protected function dialect(): DialectInterface;
}
