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
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

use function array_map;
use function strtoupper;
use function ucfirst;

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

    /**
     * A text in quotes is a value or an exact name: its letter case has a meaning
     *
     * @see https://github.com/phalcon/migrations/issues/679
     */
    public function testDdlTypeKeepsATextWithQuotes(): void
    {
        $dialect = $this->dialect();
        foreach (["enum('A','b')", '"Status"', 'varchar(5) collate `Name`', 'text default $$ab$$'] as $type) {
            $this->assertSame($type, $dialect->ddlType($type));
        }

        $this->assertSame('VARCHAR(5)', $dialect->ddlType('varchar(5)'));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testForeignKeyName(): void
    {
        $reference = $this->dialect()->normalizeReference(
            new Reference('fk_child_parent', ['referencedTable' => 'parent', 'columns' => ['parent_id']]),
            'phalcon'
        );

        $this->assertSame($this->keyRules()['foreignKeyName'] ? 'fk_child_parent' : '', $reference->getName());
    }

    /**
     * MySQL and SQLite write each value, and move their counter with the insert: the import has no
     * SQL of its own for them. PostgreSQL has its own test.
     *
     * @see https://github.com/phalcon/migrations/issues/573
     */
    public function testImportOfASequenceColumn(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->expects($this->never())->method($this->anything());

        $this->dialect()->moveSequences($adapter, '"users"');

        $this->assertSame('', $this->dialect()->insertOverride());
    }

    public function testKeepsTheNameThePositionAndTheDefaultExpression(): void
    {
        $column = $this->dialect()->normalizeColumn(new Column('created', [
            'type'              => Column::TYPE_TIMESTAMP,
            'first'             => true,
            'after'             => 'id',
            'default'           => '(CURRENT_TIMESTAMP + 1)',
            'defaultExpression' => true,
        ]));

        $this->assertSame('created', $column->getName());
        $this->assertTrue($column->isFirst());
        $this->assertSame('id', $column->getAfterPosition());
        $this->assertTrue($column->isDefaultExpression());
        $this->assertSame('(CURRENT_TIMESTAMP + 1)', $column->getDefault());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testKeyFlags(): void
    {
        $dialect = $this->dialect();
        $rules   = $this->keyRules();

        $this->assertSame($rules['changesKeys'], $dialect->changesKeys());
        $this->assertSame($rules['keepsForeignKeyIndex'], $dialect->keepsForeignKeyIndex());
    }

    /**
     * A file can have the name of a type in another letter case
     *
     * @see https://github.com/phalcon/migrations/issues/638
     */
    #[DataProvider('typeProvider')]
    public function testNormalFormIgnoresTheCaseOfTheType(string $type): void
    {
        $dialect = $this->dialect();
        $state   = static fn (string $name): array => self::state($dialect->normalizeColumn(new Column('field', [
            'type'    => $name,
            'size'    => 10,
            'scale'   => 2,
            'options' => ['a', 'b'],
            'default' => 'CURRENT_TIMESTAMP',
        ])));

        $this->assertSame($state($type), $state(strtoupper($type)));
        $this->assertSame($state($type), $state(ucfirst($type)));
    }

    /**
     * Another spelling of the same foreign key gives the same normal form
     *
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testNormalFormIgnoresTheSpelling(): void
    {
        $dialect   = $this->dialect();
        $hasSchema = $this->keyRules()['referencedSchema'];
        $reference = static fn (array $definition): Reference => $dialect->normalizeReference(
            new Reference('fk_a', $definition + [
                'referencedTable'   => 'parent',
                'columns'           => ['parent_id'],
                'referencedColumns' => ['id'],
            ]),
            'phalcon'
        );

        $actions = $reference(['onDelete' => 'cascade', 'onUpdate' => '']);
        $this->assertSame('CASCADE', $actions->getOnDelete());
        $this->assertSame('NO ACTION', $actions->getOnUpdate());
        $this->assertSame('RESTRICT', $reference(['onDelete' => 'RESTRICT'])->getOnDelete());

        $schema = static fn (?string $value): ?string => $reference(['referencedSchema' => $value])
            ->getReferencedSchema();
        $this->assertSame($hasSchema ? 'phalcon' : '', $schema(null));
        $this->assertSame($hasSchema ? 'phalcon' : '', $schema(''));
        $this->assertSame($hasSchema ? 'other' : '', $schema('other'));

        $this->assertSame('parent', $actions->getReferencedTable());
        $this->assertSame(['parent_id'], $actions->getColumns());
        $this->assertSame(['id'], $actions->getReferencedColumns());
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

    /**
     * The normal form of a normal form is the same
     *
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testNormalFormsAreStable(): void
    {
        $dialect = $this->dialect();
        $indexes = [
            new Index('t_pkey', ['a', 'b'], Index::TYPE_PRIMARY_ALT),
            new Index('idx_b_a', ['b', 'a'], 'unique'),
            new Index('idx_text', ['c'], 'FULLTEXT'),
        ];
        foreach ($indexes as $index) {
            $once  = $dialect->normalizeIndex($index);
            $twice = $dialect->normalizeIndex($once);

            $this->assertSame($once->getName(), $twice->getName());
            $this->assertSame($once->getColumns(), $twice->getColumns());
            $this->assertSame($once->getType(), $twice->getType());
        }

        $once  = $dialect->normalizeReference(new Reference('fk_a', [
            'referencedTable'   => 'parent',
            'columns'           => ['parent_id'],
            'referencedColumns' => ['id'],
            'onDelete'          => 'set null',
        ]), 'phalcon');
        $twice = $dialect->normalizeReference($once, 'other');

        $this->assertSame($once->getName(), $twice->getName());
        $this->assertSame($once->getReferencedSchema(), $twice->getReferencedSchema());
        $this->assertSame($once->getReferencedTable(), $twice->getReferencedTable());
        $this->assertSame($once->getColumns(), $twice->getColumns());
        $this->assertSame($once->getReferencedColumns(), $twice->getReferencedColumns());
        $this->assertSame($once->getOnDelete(), $twice->getOnDelete());
        $this->assertSame($once->getOnUpdate(), $twice->getOnUpdate());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/794
     */
    public function testNormalIndexKeepsTheCollations(): void
    {
        $index = new Index('ix', ['v'], collations: ['v' => 'ci']);

        $this->assertSame(['v' => 'ci'], $this->dialect()->normalizeIndex($index)->getCollations());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/747
     */
    public function testNormalIndexKeepsTheCondition(): void
    {
        $index = $this->dialect()->normalizeIndex(new Index('ix', ['v'], 'UNIQUE', where: 'state = 1'));

        $this->assertSame('state = 1', $index->getWhere());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/786
     */
    public function testNormalIndexKeepsTheIncludedColumnsAndTheNulls(): void
    {
        $dialect = $this->dialect();
        $index   = new Index('ix', ['v'], 'UNIQUE', include: ['w'], nullsNotDistinct: true);
        $primary = new Index('t_pkey', ['v', 'x'], Index::TYPE_PRIMARY, include: ['w']);

        $this->assertSame(['w'], $dialect->normalizeIndex($index)->getInclude());
        $this->assertTrue($dialect->normalizeIndex($index)->isNullsNotDistinct());
        $this->assertFalse($dialect->normalizeIndex(new Index('ix', ['v'], 'UNIQUE'))->isNullsNotDistinct());
        $this->assertSame(['w'], $dialect->normalizeIndex($primary)->getInclude());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testNormalIndexKeepsTheOrderAndTheType(): void
    {
        $dialect = $this->dialect();

        $unique = $dialect->normalizeIndex(new Index('idx_b_a', ['b', 'a'], 'unique'));
        $this->assertSame('idx_b_a', $unique->getName());
        $this->assertSame(['b', 'a'], $unique->getColumns());
        $this->assertSame(Index::TYPE_UNIQUE, $unique->getType());

        $this->assertSame('', $dialect->normalizeIndex(new Index('idx_text', ['c'], 'FULLTEXT'))->getType());
        $this->assertSame('', $dialect->normalizeIndex(new Index('idx_c', ['c']))->getType());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/624
     */
    public function testNormalIndexKeepsThePrefixLengths(): void
    {
        $dialect = $this->dialect();

        $this->assertSame(
            ['v' => 4],
            $dialect->normalizeIndex(new Index('ix', ['v'], '', ['v' => 4]))->getPrefixLengths()
        );
        $this->assertSame(
            ['v' => 8],
            $dialect->normalizeIndex(new Index('PRIMARY', ['v', 'w'], Index::TYPE_PRIMARY, ['v' => 8]))
                ->getPrefixLengths()
        );
    }

    /**
     * Each form of a primary key gives one normal form: the name and the type
     * are not part of it (#386)
     *
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testNormalIndexOfAPrimaryKey(): void
    {
        $dialect = $this->dialect();
        $keys    = [
            new Index('t_pkey', ['a', 'b'], Index::TYPE_PRIMARY),
            new Index('PRIMARY', ['a', 'b']),
            new Index('x', ['a', 'b'], Index::TYPE_PRIMARY_ALT),
        ];
        foreach ($keys as $key) {
            $index = $dialect->normalizeIndex($key);

            $this->assertSame('PRIMARY', $index->getName());
            $this->assertSame(Index::TYPE_PRIMARY, $index->getType());
            $this->assertSame(['a', 'b'], $index->getColumns());
        }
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

    /**
     * SQLite lists no index for a primary key of one column
     *
     * @see https://github.com/phalcon/migrations/issues/393
     */
    public function testOneColumnPrimaryKeyIsNotAnIndex(): void
    {
        $dialect = $this->dialect();
        $key     = $dialect->normalizeIndex(new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY));

        if ($this->keyRules()['oneColumnPrimaryKey']) {
            $this->assertSame(['id'], $key?->getColumns());
        } else {
            $this->assertNull($key);
        }

        // Only a primary key can give null
        $this->assertSame(['id'], $dialect->normalizeIndex(new Index('idx_id', ['id'], 'UNIQUE'))?->getColumns());
    }

    /**
     * DECIMAL(10) is DECIMAL(10,0): the scale 0 is no scale
     *
     * @see https://github.com/phalcon/migrations/issues/530
     */
    public function testScaleZeroIsNoScale(): void
    {
        $dialect = $this->dialect();
        $zero    = new Column('field', ['type' => Column::TYPE_DECIMAL, 'size' => 10, 'scale' => 0]);
        $none    = new Column('field', ['type' => Column::TYPE_DECIMAL, 'size' => 10]);

        $this->assertNull($dialect->normalizeColumn($zero)->getScale());
        $this->assertSame(self::state($dialect->normalizeColumn($none)), self::state($dialect->normalizeColumn($zero)));
    }

    /**
     * Only the SQLite adapter has columns that a key keeps: another adapter gets no check and no
     * read
     *
     * @see https://github.com/phalcon/migrations/issues/439
     */
    public function testUndroppableColumnsOfAnAdapterThatIsNotSqlite(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->expects($this->never())->method($this->anything());

        $this->assertSame([], $this->dialect()->undroppableColumns($adapter, 'main', 'users', ['id', 'a']));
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
     * Only PostgreSQL has a setting for the digits
     *
     * @see https://github.com/phalcon/migrations/issues/788
     */
    public function testWithAllDigits(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->expects($this->never())->method($this->anything());

        $this->assertSame('result', $this->dialect()->withAllDigits($adapter, static fn (): string => 'result'));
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
     * The key rules of the dialect: a primary key of one column is an index,
     * the name of a foreign key is kept, a foreign key has a referenced
     * schema, the morph changes the keys (the foreign keys and the primary
     * key), and the database keeps the index of a foreign key
     *
     * @return array{
     *     oneColumnPrimaryKey: bool,
     *     foreignKeyName: bool,
     *     referencedSchema: bool,
     *     changesKeys: bool,
     *     keepsForeignKeyIndex: bool
     * }
     */
    abstract protected function keyRules(): array;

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
