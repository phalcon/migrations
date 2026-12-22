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

namespace Phalcon\Migrations\Exception\Db;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Exception\RuntimeException;

use function sprintf;

class UnknownColumnTypeException extends RuntimeException
{
    /**
     * With a table, the message has the name of the table (#582)
     */
    public function __construct(protected Column $column, string $table = '')
    {
        parent::__construct(
            sprintf(
                'Unrecognized data type "%s" for column "%s"%s.',
                $column->getType(),
                $column->getName(),
                $table === '' ? '' : sprintf(' of the table "%s"', $table)
            )
        );
    }

    public function getColumn(): Column
    {
        return $this->column;
    }
}
