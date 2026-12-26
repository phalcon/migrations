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

namespace Phalcon\Migrations\Exception;

class ExportTablesNotValid extends InvalidArgumentException
{
    /**
     * The tables of generate whose data goes into the files. The type is in the
     * form of get_debug_type()
     */
    public function __construct(string $type)
    {
        parent::__construct(
            'The option export-data-from-tables (exportDataFromTables) needs a list of table names, not ' . $type
        );
    }
}
