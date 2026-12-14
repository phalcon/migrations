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

class TransactionAlreadyOpen extends LogicException
{
    /**
     * Connection::beginWith() on a connection with an open transaction (#345)
     */
    public function __construct()
    {
        parent::__construct(
            'A transaction is open on the connection. The read transaction of the data export '
            . 'starts only on a connection with no open transaction.'
        );
    }
}
