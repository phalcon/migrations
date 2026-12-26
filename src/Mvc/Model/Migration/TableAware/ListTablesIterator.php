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
use Phalcon\Migrations\Mvc\Model\Migration as ModelMigration;

use function implode;
use function iterator_to_array;
use function sort;

class ListTablesIterator implements ListTablesInterface
{
    /**
     * Get table names with prefix for running migration. The names compare as the database of
     * Migration::setup() compares them (#733).
     */
    public function listTablesForPrefix(string $tablePrefix, ?DirectoryIterator $iterator = null): string
    {
        if (empty($tablePrefix) || $iterator === null) {
            throw new ParametersNotDefined(__METHOD__);
        }

        $fileNames = [];
        foreach ($iterator as $fileInfo) {
            if ($fileInfo->getExtension() === 'php') {
                $fileNames[] = $fileInfo->getBasename('.php');
            }
        }

        // As with no prefix: the order of the names, not of the folder
        sort($fileNames);

        return implode(
            ',',
            iterator_to_array(ModelMigration::getDatabase()->tableNames($fileNames)->startingWith($tablePrefix))
        );
    }
}
