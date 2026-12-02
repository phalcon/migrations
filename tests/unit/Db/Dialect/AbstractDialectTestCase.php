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

use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

use function array_map;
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
     * The DDL name and the size of some types of the dialect
     *
     * @return array<string, array{string, string, bool}>
     */
    abstract public static function ddlProvider(): array;
    /**
     * Each Column::TYPE_* that the dialect maps, with the name that the
     * database gives back for its DDL type
     *
     * @return array<string, array{string, string}>
     */
    abstract public static function readProvider(): array;

    #[DataProvider('ddlProvider')]
    public function testDdlTypeAndSize(string $type, string $ddlType, bool $hasSize): void
    {
        $dialect = $this->dialect();

        $this->assertSame($ddlType, $dialect->ddlType($type));
        $this->assertSame($hasSize, $dialect->ddlHasSize($type));
    }

    public function testKeepsTheNameThePositionAndTheDefaultExpression(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('created', [
            'type'              => Column::TYPE_TIMESTAMP,
            'first'             => true,
            'after'             => 'id',
            'default'           => 'CURRENT_TIMESTAMP',
            'defaultExpression' => true,
        ]));

        $this->assertSame('created', $column->getName());
        $this->assertTrue($column->isFirst());
        $this->assertSame('id', $column->getAfterPosition());
        $this->assertTrue($column->isDefaultExpression());
        $this->assertSame('CURRENT_TIMESTAMP', $column->getDefault());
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
        // The case of the name does not matter
        $this->assertSame($dialect->readType($readName), $dialect->readType(strtoupper($readName)));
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

    public function testUnknownTypes(): void
    {
        $dialect = $this->dialect();

        // As the adapters did before the dialects
        $this->assertSame('UNKNOWN_TYPE', $dialect->ddlType('unknown_type'));
        $this->assertSame(Column::TYPE_VARCHAR, $dialect->readType('unknown_type'));
        $this->assertSame('unknown_type', $dialect->normalType('unknown_type'));
    }

    /**
     * The checks are off for the callback, then the value of before is back
     *
     * @see https://github.com/phalcon/migrations/issues/343
     */
    public function testWithoutForeignKeyChecks(): void
    {
        $checks  = $this->foreignKeyChecks();
        $log     = [];
        $adapter = $this->recordingAdapter($checks, $log);

        $this->dialect()->withoutForeignKeyChecks($adapter, function () use (&$log): void {
            $log[] = 'callback';
        });

        $this->assertSame([$checks['off'], 'callback', $checks['back']], $log);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/343
     */
    public function testWithoutForeignKeyChecksPutsBackAfterAnError(): void
    {
        $checks  = $this->foreignKeyChecks();
        $log     = [];
        $adapter = $this->recordingAdapter($checks, $log);

        try {
            $this->dialect()->withoutForeignKeyChecks($adapter, function (): void {
                throw new RuntimeException('The work failed');
            });
            $this->fail('No exception from the callback');
        } catch (RuntimeException $exception) {
            $this->assertSame('The work failed', $exception->getMessage());
        }

        $this->assertSame([$checks['off'], $checks['back']], $log);
    }

    abstract protected function dialect(): DialectInterface;

    /**
     * The read of the foreign key checks, the row that it gives, and the
     * statements that turn them off and put back the value of the row
     *
     * @return array{read: string, row: array<string, string>, off: string, back: string}
     */
    abstract protected function foreignKeyChecks(): array;

    /**
     * An adapter that gives the row of the read one time and records each
     * statement
     *
     * @param array{read: string, row: array<string, string>, off: string, back: string} $checks
     * @param list<string>                                                               $log
     */
    private function recordingAdapter(array $checks, array &$log): AdapterInterface
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->expects($this->once())->method('fetchOne')->with($checks['read'])->willReturn($checks['row']);
        $adapter->method('quote')->willReturnCallback(static fn (string $value): string => "'" . $value . "'");
        $adapter->method('execute')->willReturnCallback(function (string $sql) use (&$log): void {
            $log[] = $sql;
        });

        return $adapter;
    }
}
