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

class TransactionEndsVersion extends LogicException
{
    /**
     * A commit() or rollback() of a migration method at the level of the version
     * transaction (#350)
     */
    public function __construct()
    {
        parent::__construct(
            'commit() or rollback() has no begin() before it. '
            . 'A migration method cannot end the transaction of the version.'
        );
    }
}
