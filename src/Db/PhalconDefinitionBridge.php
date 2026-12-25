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

use Phalcon\Migrations\Exception\ColumnNotValid;
use Phalcon\Migrations\Exception\Db\UnknownColumnTypeException;
use Phalcon\Migrations\Exception\IndexNotValid;
use Phalcon\Migrations\Exception\ReferenceNotValid;
use Phalcon\Migrations\Exception\TableHasNoColumns;

use function count;
use function is_object;
use function method_exists;

/**
 * Changes the old Phalcon objects of a table definition (indexes, references, columns) into the
 * objects of the package, and checks each item (#420). No database.
 *
 * @internal
 */
final class PhalconDefinitionBridge
{
    /**
     * The methods of an old Phalcon column that PhalconColumnBridge::fromPhalcon() calls (#420)
     */
    private const COLUMN_METHODS = [
        'getAfterPosition',
        'getComment',
        'getDefault',
        'getName',
        'getScale',
        'getSize',
        'getType',
        'hasDefault',
        'isAutoIncrement',
        'isFirst',
        'isNotNull',
        'isPrimary',
        'isUnsigned',
    ];

    /**
     * The methods of an old Phalcon index that the change calls (#420)
     */
    private const INDEX_METHODS = ['getColumns', 'getName', 'getType'];

    /**
     * The kinds in the order of the checks: the key of the definition, the class of the package,
     * the methods of an old object, and the exception for an item that is not valid
     */
    private const KINDS = [
        'indexes'    => [Index::class, self::INDEX_METHODS, IndexNotValid::class],
        'references' => [Reference::class, self::REFERENCE_METHODS, ReferenceNotValid::class],
        'columns'    => [Column::class, self::COLUMN_METHODS, ColumnNotValid::class],
    ];

    /**
     * The methods of an old Phalcon reference that the change calls (#420)
     */
    private const REFERENCE_METHODS = [
        'getColumns',
        'getName',
        'getOnDelete',
        'getOnUpdate',
        'getReferencedColumns',
        'getReferencedSchema',
        'getReferencedTable',
    ];

    /**
     * The definition with the objects of the package. The checks run in the order of the kinds;
     * with a columns key, an empty column list stops before the check of the columns. A key that
     * is not in the definition is not checked.
     *
     * @throws ColumnNotValid
     * @throws IndexNotValid
     * @throws ReferenceNotValid
     * @throws TableHasNoColumns
     * @throws UnknownColumnTypeException
     */
    public static function fromPhalcon(string $tableName, array $definition): array
    {
        foreach (self::KINDS as $kind => [$class, $methods, $exception]) {
            if ($kind === 'columns' && isset($definition['columns']) && count($definition['columns']) === 0) {
                throw new TableHasNoColumns($tableName);
            }

            foreach ($definition[$kind] ?? [] as $key => $item) {
                if ($item instanceof $class) {
                    continue;
                }

                if (!self::hasMethods($item, $methods)) {
                    throw new $exception($tableName, $key);
                }

                // A migration file from before the upgrade can have old Phalcon objects: each one
                // becomes the object of the package
                $definition[$kind][$key] = self::change($tableName, $kind, $item);
            }
        }

        return $definition;
    }

    /**
     * The object of the package for an old Phalcon object of the kind. The table is for the
     * message of a column type that the package does not have (#619)
     *
     * @throws UnknownColumnTypeException
     */
    private static function change(string $tableName, string $kind, object $item): Column|Index|Reference
    {
        return match ($kind) {
            'indexes'    => new Index($item->getName(), $item->getColumns(), (string) $item->getType()),
            'references' => new Reference($item->getName(), [
                'referencedTable'   => $item->getReferencedTable(),
                'referencedSchema'  => $item->getReferencedSchema(),
                'columns'           => $item->getColumns(),
                'referencedColumns' => $item->getReferencedColumns(),
                'onUpdate'          => $item->getOnUpdate(),
                'onDelete'          => $item->getOnDelete(),
            ]),
            default      => PhalconColumnBridge::fromPhalcon($item, $tableName),
        };
    }

    /**
     * True for an object with each method: an old Phalcon object that the morph can change. An
     * object of another package class (for example a Reference in the indexes) is not (#420)
     *
     * @param string[] $methods
     */
    private static function hasMethods(mixed $item, array $methods): bool
    {
        if (!is_object($item)) {
            return false;
        }

        foreach ($methods as $method) {
            if (!method_exists($item, $method)) {
                return false;
            }
        }

        return true;
    }
}
