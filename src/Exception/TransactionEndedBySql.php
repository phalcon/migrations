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

class TransactionEndedBySql extends RuntimeException
{
    /**
     * SQL of a migration method ended the version transaction (#350)
     */
    public function __construct()
    {
        parent::__construct(
            'SQL ended the transaction of the version, for example a COMMIT that execute() sent. '
            . 'Some changes of the version can stay, and the version is not in the log. '
            . 'Use begin(), commit() and rollback() of the adapter.'
        );
    }
}
