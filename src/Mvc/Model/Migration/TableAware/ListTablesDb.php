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

namespace Phalcon\Migrations\Mvc\Model\Migration\TableAware;

use DirectoryIterator;
use Phalcon\Migrations\Exception\ParametersNotDefined;
use Phalcon\Migrations\Exception\TablePrefixNoMatch;
use Phalcon\Migrations\Mvc\Model\Migration as ModelMigration;

use function implode;
use function iterator_to_array;

class ListTablesDb implements ListTablesInterface
{
    /**
     * Get table names with prefix for running migration
     */
    public function listTablesForPrefix(string $tablePrefix, ?DirectoryIterator $iterator = null): string
    {
        if (empty($tablePrefix)) {
            throw new ParametersNotDefined(__METHOD__);
        }

        $schema     = ModelMigration::getSchema() ?? '';
        $tablesList = ModelMigration::getAdapter()->listTables($schema);

        if (empty($tablesList)) {
            return '';
        }

        $tablesList = iterator_to_array(
            ModelMigration::getDatabase()->tableNames($tablesList)->startingWith($tablePrefix)
        );
        if (empty($tablesList)) {
            throw new TablePrefixNoMatch();
        }

        return implode(',', $tablesList);
    }
}
