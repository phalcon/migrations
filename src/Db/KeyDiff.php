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

namespace Phalcon\Migrations\Db;

use Phalcon\Migrations\Db\Dialect\DialectInterface;

use function array_intersect;
use function array_intersect_key;
use function array_values;
use function in_array;

/**
 * The key steps of the morph of a table that exists: the foreign keys, the
 * indexes and the primary key of the file against the keys of the table,
 * compared in their normal forms. The steps run in the order of the
 * properties: the foreign keys are dropped first and added last. When the
 * dialect does not change keys (changesKeys()), there is no foreign key step
 * and no primary key step.
 *
 * @internal
 *
 * @see https://github.com/phalcon/migrations/issues/393
 */
final class KeyDiff
{
    private const PRIMARY = 'PRIMARY';

    /**
     * @param list<string>    $dropForeignKeys       The names of the foreign keys of the table
     * @param list<string>    $dropForeignKeyIndexes MySQL: the names of the indexes of the dropped
     *                                               foreign keys (#361)
     * @param list<string>    $dropIndexes           The names of the other indexes of the table
     * @param Index|null      $addPrimaryKey         The primary key of the file
     * @param list<Index>     $addIndexes            The indexes of the file
     * @param list<Reference> $addForeignKeys        The foreign keys of the file
     */
    private function __construct(
        public readonly array $dropForeignKeys,
        public readonly array $dropForeignKeyIndexes,
        public readonly array $dropIndexes,
        public readonly bool $dropPrimaryKey,
        public readonly ?Index $addPrimaryKey,
        public readonly array $addIndexes,
        public readonly array $addForeignKeys,
    ) {
    }

    /**
     * @param TableDefinition $file            The definition of the file. With no indexes, the
     *                                         indexes do not change; the same for the references.
     *                                         The columns give the primary key of the column flags.
     * @param Index[]         $tableIndexes    listIndexes() of the table
     * @param Reference[]     $tableReferences listReferences() of the table
     */
    public static function between(
        DialectInterface $dialect,
        string $schema,
        TableDefinition $file,
        array $tableIndexes,
        array $tableReferences
    ): self {
        $dropForeignKeys = [];
        $addForeignKeys  = [];
        if ($file->changesReferences() && $dialect->changesKeys()) {
            [$dropForeignKeys, $addForeignKeys] = self::foreignKeySteps(
                $dialect,
                $schema,
                $file->references(),
                $tableReferences
            );
        }

        $dropIndexes    = [];
        $dropPrimaryKey = false;
        $addPrimaryKey  = null;
        $addIndexes     = [];
        if ($file->changesIndexes()) {
            $fileIndexes  = $file->indexes();
            $filePrimary  = self::filePrimaryKey($dialect, $fileIndexes, $file->columns());
            $fileNormal   = $filePrimary === null ? null : $dialect->normalizeIndex($filePrimary);
            $tablePrimary = self::tablePrimaryKey($dialect, $tableIndexes);
            if ($dialect->changesKeys() && !self::sameIndex($fileNormal, $tablePrimary)) {
                $dropPrimaryKey = $tablePrimary !== null;
                $addPrimaryKey  = $filePrimary;
            }

            // MySQL needs the index of a foreign key (#405). The index of a
            // dropped foreign key goes below.
            $keep = $dialect->keepsForeignKeyIndex() ? References::fromIterable($tableReferences)->names() : [];

            [$dropIndexes, $addIndexes] = self::indexSteps($dialect, $fileIndexes, $tableIndexes, $keep);
        }

        // MySQL: the index of a dropped foreign key goes too, so that a new
        // foreign key can make its own index (#361)
        $dropForeignKeyIndexes = [];
        if ($dialect->keepsForeignKeyIndex()) {
            $fileNames  = Indexes::fromIterable($file->indexes())->names();
            $tableNames = Indexes::fromIterable($tableIndexes)->names();
            foreach ($dropForeignKeys as $name) {
                if (in_array($name, $tableNames, true) && !in_array($name, $fileNames, true)) {
                    $dropForeignKeyIndexes[] = $name;
                }
            }
        }

        return new self(
            $dropForeignKeys,
            $dropForeignKeyIndexes,
            $dropIndexes,
            $dropPrimaryKey,
            $addPrimaryKey,
            $addIndexes,
            $addForeignKeys
        );
    }

    /**
     * The names of the table indexes on an expression or with a condition that the index steps
     * drop, in the order of the steps. The morph drops them before the column
     * changes (#410). Also an index that loses the collation of a column with a new type: PostgreSQL
     * refuses a type with no collation for such a column (#794).
     *
     * @param Index[]                       $fileIndexes
     * @param Index[]                       $tableIndexes
     * @param array<int|string, int|string> $retyped      The columns that get a new type: the name in the table
     *                                                    => the name in the file
     *
     * @return list<string>
     */
    public static function expressionIndexDrops(
        DialectInterface $dialect,
        array $fileIndexes,
        array $tableIndexes,
        array $retyped = []
    ): array {
        [$drop] = self::indexSteps($dialect, $fileIndexes, $tableIndexes, []);
        $names  = Indexes::fromIterable($tableIndexes)->withExpression()->names();
        $files  = Indexes::fromIterable($fileIndexes);
        foreach ($tableIndexes as $index) {
            $fileCollations = $files->named($index->getName())?->getCollations() ?? [];
            foreach (array_intersect_key($retyped, $index->getCollations()) as $column) {
                if (!isset($fileCollations[$column])) {
                    $names[] = $index->getName();
                }
            }
        }

        return array_values(array_intersect($drop, $names));
    }

    /**
     * The primary key of the file: its primary index, else PRIMARY on the
     * columns with the primary flag, in the order of the columns (#406)
     *
     * @param Index[]|null $fileIndexes
     * @param Column[]     $fileColumns
     */
    public static function filePrimaryKey(DialectInterface $dialect, ?array $fileIndexes, array $fileColumns): ?Index
    {
        foreach ($fileIndexes ?? [] as $index) {
            $normal = $dialect->normalizeIndex($index);
            if ($normal === null || $normal->getName() === self::PRIMARY) {
                return $index;
            }
        }

        $columns = Columns::fromIterable($fileColumns)->primaryNames();

        return $columns === [] ? null : new Index(self::PRIMARY, $columns, Index::TYPE_PRIMARY);
    }

    /**
     * Pairs by name: a file key that the table does not have is added, a
     * pair that differs is dropped and added, a table key that the file does
     * not have is dropped
     *
     * @param Reference[] $fileReferences
     * @param Reference[] $tableReferences
     *
     * @return array{0: list<string>, 1: list<Reference>}
     */
    private static function foreignKeySteps(
        DialectInterface $dialect,
        string $schema,
        array $fileReferences,
        array $tableReferences
    ): array {
        $table = [];
        foreach ($tableReferences as $reference) {
            $table[$reference->getName()] = $dialect->normalizeReference($reference, $schema);
        }

        $drop = [];
        $add  = [];
        foreach ($fileReferences as $reference) {
            $name = $reference->getName();
            $pair = $table[$name] ?? null;
            unset($table[$name]);
            if ($pair !== null && self::sameReference($dialect->normalizeReference($reference, $schema), $pair)) {
                continue;
            }

            if ($pair !== null) {
                $drop[] = $name;
            }

            $add[] = $reference;
        }

        foreach ($table as $reference) {
            $drop[] = $reference->getName();
        }

        return [$drop, $add];
    }

    /**
     * The indexes that are not the primary key, paired by name. A table index
     * in $keep stays.
     *
     * @param Index[]  $fileIndexes
     * @param Index[]  $tableIndexes
     * @param string[] $keep
     *
     * @return array{0: list<string>, 1: list<Index>}
     */
    private static function indexSteps(
        DialectInterface $dialect,
        array $fileIndexes,
        array $tableIndexes,
        array $keep
    ): array {
        $table = [];
        foreach ($tableIndexes as $index) {
            $normal = $dialect->normalizeIndex($index);
            if ($normal !== null && $normal->getName() !== self::PRIMARY) {
                $table[$normal->getName()] = $normal;
            }
        }

        $drop = [];
        $add  = [];
        foreach ($fileIndexes as $index) {
            $normal = $dialect->normalizeIndex($index);
            if ($normal === null || $normal->getName() === self::PRIMARY) {
                continue;
            }

            $name = $normal->getName();
            $pair = $table[$name] ?? null;
            unset($table[$name]);
            if ($pair !== null && self::sameIndex($normal, $pair)) {
                continue;
            }

            if ($pair !== null) {
                $drop[] = $name;
            }

            $add[] = $index;
        }

        foreach ($table as $index) {
            if (!in_array($index->getName(), $keep, true)) {
                $drop[] = $index->getName();
            }
        }

        return [$drop, $add];
    }

    private static function sameIndex(?Index $first, ?Index $second): bool
    {
        if ($first === null || $second === null) {
            return $first === $second;
        }

        return $first->getName() === $second->getName()
            && $first->hasSameParts($second)
            && $first->getType() === $second->getType();
    }

    private static function sameReference(Reference $first, Reference $second): bool
    {
        return $first->getName() === $second->getName()
            && $first->getReferencedSchema() === $second->getReferencedSchema()
            && $first->getReferencedTable() === $second->getReferencedTable()
            && $first->getColumns() === $second->getColumns()
            && $first->getReferencedColumns() === $second->getReferencedColumns()
            && $first->getOnDelete() === $second->getOnDelete()
            && $first->getOnUpdate() === $second->getOnUpdate();
    }

    /**
     * The normal form of the primary key of the table, or null when the
     * database does not list it
     *
     * @param Index[] $tableIndexes
     */
    private static function tablePrimaryKey(DialectInterface $dialect, array $tableIndexes): ?Index
    {
        foreach ($tableIndexes as $index) {
            $normal = $dialect->normalizeIndex($index);
            if ($normal !== null && $normal->getName() === self::PRIMARY) {
                return $normal;
            }
        }

        return null;
    }
}
