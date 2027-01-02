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

namespace Phalcon\Migrations\Tests\Unit\Db;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Db\Dialect\MysqlDialect;
use Phalcon\Migrations\Db\Dialect\PostgresqlDialect;
use Phalcon\Migrations\Db\Dialect\SqliteDialect;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\KeyDiff;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Db\TableDefinition;
use Phalcon\Migrations\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The key steps of the morph: the indexes, the primary key and the foreign
 * keys of the file against the keys of the table
 *
 * @see https://github.com/phalcon/migrations/issues/393
 */
final class KeyDiffTest extends AbstractTestCase
{
    /**
     * The morph changes the foreign keys and the primary key of a table that exists: not on SQLite
     */
    private const CHANGES_KEYS = [
        MysqlDialect::class      => true,
        PostgresqlDialect::class => true,
        SqliteDialect::class     => false,
    ];

    /**
     * The database keeps the index of a dropped foreign key: only MySQL
     */
    private const KEEPS_FOREIGN_KEY_INDEX = [
        MysqlDialect::class      => true,
        PostgresqlDialect::class => false,
        SqliteDialect::class     => false,
    ];

    public static function dialectProvider(): array
    {
        return [
            'mysql'      => [new MysqlDialect()],
            'postgresql' => [new PostgresqlDialect()],
            'sqlite'     => [new SqliteDialect()],
        ];
    }

    /**
     * @param Index[]|null     $fileIndexes
     * @param Reference[]|null $fileReferences
     * @param Index[]          $tableIndexes
     * @param Reference[]      $tableReferences
     */
    private static function diff(
        DialectInterface $dialect,
        ?array $fileIndexes,
        ?array $fileReferences,
        array $tableIndexes,
        array $tableReferences
    ): KeyDiff {
        return KeyDiff::between(
            $dialect,
            'phalcon',
            TableDefinition::fromFile('t', ['indexes' => $fileIndexes, 'references' => $fileReferences]),
            $tableIndexes,
            $tableReferences
        );
    }

    private static function reference(string $name, array $columns, array $definition = []): Reference
    {
        return new Reference($name, $definition + [
            'referencedTable'   => 'parent',
            'columns'           => $columns,
            'referencedColumns' => ['id'],
        ]);
    }

    /**
     * A key that does not change, then a key that changes
     */
    #[DataProvider('dialectProvider')]
    public function testChangedActionsOfAForeignKey(DialectInterface $dialect): void
    {
        $same = self::reference('fk_b', ['b_id']);
        $file = self::reference('fk_a', ['a_id'], ['onDelete' => 'CASCADE']);
        $diff = self::diff($dialect, null, [$same, $file], [], [$same, self::reference('fk_a', ['a_id'])]);

        $this->assertForeignKeyChange($dialect, $diff, $file);
    }

    #[DataProvider('dialectProvider')]
    public function testChangedColumnOrderOfAForeignKey(DialectInterface $dialect): void
    {
        $file  = self::reference('fk_a', ['a_id', 'b_id'], ['referencedColumns' => ['a', 'b']]);
        $table = self::reference('fk_a', ['b_id', 'a_id'], ['referencedColumns' => ['b', 'a']]);
        $diff  = self::diff($dialect, null, [$file], [], [$table]);

        $this->assertForeignKeyChange($dialect, $diff, $file);
    }

    #[DataProvider('dialectProvider')]
    public function testChangedColumnOrderOfAnIndex(DialectInterface $dialect): void
    {
        $file = new Index('ix_ab', ['a', 'b']);
        $diff = self::diff($dialect, [$file], null, [new Index('ix_ab', ['b', 'a'])], []);

        $this->assertSame(['ix_ab'], $diff->dropIndexes);
        $this->assertSame([$file], $diff->addIndexes);
        $this->assertFalse($diff->dropPrimaryKey);
        $this->assertNull($diff->addPrimaryKey);
        $this->assertSame([], $diff->dropForeignKeys);
        $this->assertSame([], $diff->addForeignKeys);
    }

    /**
     * MySQL: a foreign key whose columns change gives up its index, also when
     * the file has no indexes, so that the new foreign key can make its own
     * (#361). The name is in the list one time.
     */
    public function testChangedForeignKeyColumnsDropItsIndex(): void
    {
        $dialect = new MysqlDialect();
        $file    = self::reference('fk_a', ['b_id']);
        $tables  = [[new Index('fk_a', ['a_id'])], [self::reference('fk_a', ['a_id'])]];

        foreach ([null, [new Index('ix_c', ['c'])]] as $fileIndexes) {
            $table = $fileIndexes === null ? $tables[0] : [...$tables[0], new Index('ix_c', ['c'])];
            $diff  = self::diff($dialect, $fileIndexes, [$file], $table, $tables[1]);

            $this->assertSame(['fk_a'], $diff->dropForeignKeys);
            $this->assertSame(['fk_a'], $diff->dropForeignKeyIndexes);
            $this->assertSame([], $diff->dropIndexes);
            $this->assertSame([], $diff->addIndexes);
            $this->assertSame([$file], $diff->addForeignKeys);
        }

        // The file has the index: it stays
        $diff = self::diff($dialect, [new Index('fk_a', ['a_id'])], [$file], $tables[0], $tables[1]);
        $this->assertSame([], $diff->dropForeignKeyIndexes);
        $this->assertSame([], $diff->dropIndexes);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/624
     */
    #[DataProvider('dialectProvider')]
    public function testChangedPrefixLengthOfAnIndex(DialectInterface $dialect): void
    {
        $file = new Index('ix_v', ['v'], '', ['v' => 6]);
        $diff = self::diff($dialect, [$file], null, [new Index('ix_v', ['v'], '', ['v' => 4])], []);

        $this->assertSame(['ix_v'], $diff->dropIndexes);
        $this->assertSame([$file], $diff->addIndexes);
    }

    #[DataProvider('dialectProvider')]
    public function testChangedReferencedSchemaOfAForeignKey(DialectInterface $dialect): void
    {
        $file = self::reference('fk_a', ['a_id'], ['referencedSchema' => 'other']);
        $diff = self::diff(
            $dialect,
            null,
            [$file],
            [],
            [self::reference('fk_a', ['a_id'], ['referencedSchema' => 'phalcon'])]
        );

        $this->assertForeignKeyChange($dialect, $diff, $file);
    }

    #[DataProvider('dialectProvider')]
    public function testChangedTypeOfAnIndex(DialectInterface $dialect): void
    {
        $file = new Index('ix_a', ['a'], Index::TYPE_UNIQUE);
        $diff = self::diff($dialect, [$file], null, [new Index('ix_a', ['a'])], []);

        $this->assertSame(['ix_a'], $diff->dropIndexes);
        $this->assertSame([$file], $diff->addIndexes);
    }

    /**
     * A column name is not an expression with the same text (#410)
     */
    #[DataProvider('dialectProvider')]
    public function testColumnIsNotAnExpressionWithItsName(DialectInterface $dialect): void
    {
        $file = new Index('ix_b', ['b']);
        $diff = self::diff($dialect, [$file], null, [new Index('ix_b', [new IndexExpression('b')])], []);

        $this->assertSame(['ix_b'], $diff->dropIndexes);
        $this->assertSame([$file], $diff->addIndexes);
    }

    /**
     * The drops of the table indexes on an expression or with a condition (#747): another definition, or
     * not in the file. The morph drops them before the column changes (#410).
     */
    #[DataProvider('dialectProvider')]
    public function testExpressionIndexDropsGivesTheDroppedIndexesOnAnExpression(DialectInterface $dialect): void
    {
        $drops = KeyDiff::expressionIndexDrops(
            $dialect,
            [
                new Index('ix_b', ['c']),
                new Index('ix_lower', [new IndexExpression('lower(c)')]),
                new Index('ix_same', [new IndexExpression('abs(a)')]),
                new Index('ix_state', ['a'], where: 'b = 2'),
            ],
            [
                new Index('ix_b', ['b']),
                new Index('ix_lower', [new IndexExpression('lower(b)')]),
                new Index('ix_same', [new IndexExpression('abs(a)')]),
                new Index('ix_gone', ['a', new IndexExpression('abs(a)')]),
                new Index('ix_state', ['a'], where: 'b = 1'),
            ]
        );

        $this->assertSame(['ix_lower', 'ix_state', 'ix_gone'], $drops);
    }

    /**
     * An index that loses the collation of a column with a new type, but not an index that keeps it, or whose
     * column keeps its type: its column can have a new name (#794)
     */
    public function testExpressionIndexDropsGivesTheIndexesThatLoseACollation(): void
    {
        $drops = KeyDiff::expressionIndexDrops(
            new PostgresqlDialect(),
            [
                new Index('ix_lost', ['a']),
                new Index('ix_kept', ['a'], collations: ['a' => '"C"']),
                new Index('ix_other', ['a', 'd'], collations: ['a' => '"C"']),
                new Index('ix_renamed', ['c'], collations: ['c' => '"C"']),
                new Index('ix_retyped', ['f'], collations: ['f' => '"C"']),
            ],
            [
                new Index('ix_lost', ['a'], collations: ['a' => '"C"']),
                new Index('ix_kept', ['a'], collations: ['a' => '"C"']),
                new Index('ix_other', ['a', 'b'], collations: ['a' => '"C"']),
                new Index('ix_renamed', ['b'], collations: ['b' => '"C"']),
                new Index('ix_retyped', ['e'], collations: ['e' => '"C"']),
                new Index('ix_gone', ['7', 'b'], collations: ['7' => '"C"', 'b' => '"C"']),
                new Index('ix_plain', ['a']),
            ],
            ['a' => 'a', 'e' => 'f', '7' => '7']
        );

        $this->assertSame(['ix_lost', 'ix_gone'], $drops);
    }

    /**
     * A table index with the name of a foreign key that stays: MySQL needs it
     * for the foreign key (#405). The other databases have no such index.
     */
    #[DataProvider('dialectProvider')]
    public function testIndexOfAForeignKeyStays(DialectInterface $dialect): void
    {
        $key  = self::reference('fk_a', ['a_id']);
        $diff = self::diff(
            $dialect,
            [new Index('ix_c', ['c'])],
            [$key],
            [new Index('fk_a', ['a_id']), new Index('ix_c', ['c'])],
            [$key]
        );

        $this->assertSame(self::KEEPS_FOREIGN_KEY_INDEX[$dialect::class] ? [] : ['fk_a'], $diff->dropIndexes);
        $this->assertSame([], $diff->dropForeignKeys);
        $this->assertSame([], $diff->addIndexes);
        $this->assertSame([], $diff->addForeignKeys);
    }

    /**
     * Another text of an expression is another index (#410)
     */
    #[DataProvider('dialectProvider')]
    public function testIndexOnAnExpressionWithAnotherTextIsDroppedAndAdded(DialectInterface $dialect): void
    {
        $file = new Index('ix_lower', ['a', new IndexExpression('lower(c)')]);
        $diff = self::diff(
            $dialect,
            [$file],
            null,
            [new Index('ix_lower', ['a', new IndexExpression('lower(b)')])],
            []
        );

        $this->assertSame(['ix_lower'], $diff->dropIndexes);
        $this->assertSame([$file], $diff->addIndexes);
    }

    /**
     * Two objects with the same text are the same part (#410)
     */
    #[DataProvider('dialectProvider')]
    public function testIndexOnAnExpressionWithTheSameTextHasNoStep(DialectInterface $dialect): void
    {
        $diff = self::diff(
            $dialect,
            [new Index('ix_lower', [new IndexExpression('lower(b)')])],
            null,
            [new Index('ix_lower', [new IndexExpression('lower(b)')])],
            []
        );

        $this->assertNoSteps($diff);
    }

    /**
     * The same keys in another spelling: the case of a type or an action, no
     * action, no referenced schema, the name and the type of the primary key
     */
    #[DataProvider('dialectProvider')]
    public function testNoStepsForAnotherSpelling(DialectInterface $dialect): void
    {
        $diff = self::diff(
            $dialect,
            [new Index('PRIMARY', ['id', 'b']), new Index('ux_c', ['c'], 'unique')],
            [self::reference('fk_a', ['a_id'], ['onDelete' => 'cascade', 'referencedSchema' => null])],
            [new Index('t_pkey', ['id', 'b'], Index::TYPE_PRIMARY), new Index('ux_c', ['c'], Index::TYPE_UNIQUE)],
            [
                self::reference('fk_a', ['a_id'], [
                    'onDelete'         => 'CASCADE',
                    'onUpdate'         => 'NO ACTION',
                    'referencedSchema' => 'phalcon',
                ]),
            ]
        );

        $this->assertNoSteps($diff);
    }

    #[DataProvider('dialectProvider')]
    public function testNoStepsForEqualKeys(DialectInterface $dialect): void
    {
        $indexes    = [
            new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
            new Index('ix_b', ['b']),
            new Index('ux_c', ['c'], Index::TYPE_UNIQUE),
        ];
        $references = [self::reference('fk_a', ['a_id'], ['onDelete' => 'CASCADE'])];

        $this->assertNoSteps(self::diff($dialect, $indexes, $references, $indexes, $references));
    }

    /**
     * A file with no indexes and no references does not change the keys
     */
    #[DataProvider('dialectProvider')]
    public function testNoStepsWhenTheFileHasNoKeys(DialectInterface $dialect): void
    {
        $diff = KeyDiff::between(
            $dialect,
            'phalcon',
            TableDefinition::fromFile('t', [
                'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER, 'primary' => true])],
            ]),
            [new Index('PRIMARY', ['b', 'c'], Index::TYPE_PRIMARY), new Index('ix_b', ['b'])],
            [self::reference('fk_a', ['a_id'])]
        );

        $this->assertNoSteps($diff);
    }

    /**
     * The primary key of the file is PRIMARY on the columns with the primary
     * flag, when the indexes have no primary key (#406)
     */
    #[DataProvider('dialectProvider')]
    public function testPrimaryKeyOfTheColumnFlags(DialectInterface $dialect): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'primary' => true]),
            new Column('b', ['type' => Column::TYPE_INTEGER]),
        ];
        $diff    = KeyDiff::between(
            $dialect,
            'phalcon',
            TableDefinition::fromFile('t', ['columns' => $columns, 'indexes' => [new Index('ix_b', ['b'])]]),
            [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY), new Index('ix_b', ['b'])],
            []
        );

        $this->assertNoSteps($diff);

        $key = KeyDiff::filePrimaryKey($dialect, [new Index('ix_b', ['b'])], $columns);
        $this->assertSame('PRIMARY', $key?->getName());
        $this->assertSame(['id'], $key?->getColumns());
        $this->assertSame(Index::TYPE_PRIMARY, $key?->getType());

        // The index of the file comes first
        $index = new Index('pk_b', ['b'], Index::TYPE_PRIMARY);
        $this->assertSame($index, KeyDiff::filePrimaryKey($dialect, [new Index('ix_b', ['b']), $index], $columns));
        $this->assertNull(KeyDiff::filePrimaryKey($dialect, null, [$columns[1]]));
    }

    /**
     * The primary keys pair by type, not by name (#386)
     */
    #[DataProvider('dialectProvider')]
    public function testPrimaryKeyPairsByType(DialectInterface $dialect): void
    {
        $file = new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY);

        $table = [new Index('t_pkey', ['id'], Index::TYPE_PRIMARY)];
        $this->assertNoSteps(self::diff($dialect, [$file], null, $table, []));

        $diff = self::diff($dialect, [$file], null, [new Index('t_pkey', ['id', 'b'], Index::TYPE_PRIMARY)], []);
        $this->assertSame(self::CHANGES_KEYS[$dialect::class], $diff->dropPrimaryKey);
        $this->assertSame(self::CHANGES_KEYS[$dialect::class] ? $file : null, $diff->addPrimaryKey);
        $this->assertSame([], $diff->dropIndexes);
        $this->assertSame([], $diff->addIndexes);
    }

    #[DataProvider('dialectProvider')]
    public function testRemovedKeysAreDropped(DialectInterface $dialect): void
    {
        $diff = self::diff(
            $dialect,
            [],
            [],
            [new Index('PRIMARY', ['id', 'b'], Index::TYPE_PRIMARY), new Index('ix_b', ['b'])],
            [self::reference('fk_a', ['a_id'])]
        );

        $this->assertSame(self::CHANGES_KEYS[$dialect::class] ? ['fk_a'] : [], $diff->dropForeignKeys);
        $this->assertSame(['ix_b'], $diff->dropIndexes);
        $this->assertSame(self::CHANGES_KEYS[$dialect::class], $diff->dropPrimaryKey);
        $this->assertNull($diff->addPrimaryKey);
        $this->assertSame([], $diff->addIndexes);
        $this->assertSame([], $diff->addForeignKeys);
    }

    /**
     * The files can have an index on an expression: such an index of the
     * table that the file does not have is dropped, as any other (#410)
     */
    #[DataProvider('dialectProvider')]
    public function testTableIndexOnAnExpressionThatTheFileDoesNotHaveIsDropped(DialectInterface $dialect): void
    {
        $diff = self::diff(
            $dialect,
            [new Index('ix_b', ['b'])],
            null,
            [
                new Index('ix_b', ['b']),
                new Index('ix_lower', [new IndexExpression('lower(b)')]),
                new Index('ix_mixed', ['b', new IndexExpression('lower(b)')]),
            ],
            []
        );

        $this->assertSame(['ix_lower', 'ix_mixed'], $diff->dropIndexes);
        $this->assertSame([], $diff->addIndexes);
    }

    /**
     * Drop and add, and nothing else. SQLite does not change a foreign key.
     */
    private function assertForeignKeyChange(DialectInterface $dialect, KeyDiff $diff, Reference $file): void
    {
        $changes = self::CHANGES_KEYS[$dialect::class];

        $this->assertSame($changes ? ['fk_a'] : [], $diff->dropForeignKeys);
        $this->assertSame($changes ? [$file] : [], $diff->addForeignKeys);
        $this->assertSame([], $diff->dropForeignKeyIndexes);
        $this->assertSame([], $diff->dropIndexes);
        $this->assertFalse($diff->dropPrimaryKey);
        $this->assertNull($diff->addPrimaryKey);
        $this->assertSame([], $diff->addIndexes);
    }

    private function assertNoSteps(KeyDiff $diff): void
    {
        $this->assertSame([], $diff->dropForeignKeys);
        $this->assertSame([], $diff->dropForeignKeyIndexes);
        $this->assertSame([], $diff->dropIndexes);
        $this->assertFalse($diff->dropPrimaryKey);
        $this->assertNull($diff->addPrimaryKey);
        $this->assertSame([], $diff->addIndexes);
        $this->assertSame([], $diff->addForeignKeys);
    }
}
