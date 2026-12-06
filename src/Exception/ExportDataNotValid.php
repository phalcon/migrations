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

class ExportDataNotValid extends InvalidArgumentException
{
    /**
     * The option data (exportData) of generate. The value is in PHP form
     * (var_export), so a text has quotes and true has none
     */
    public function __construct(string $value)
    {
        parent::__construct('The option data (exportData) accepts only always or oncreate, not ' . $value);
    }
}
