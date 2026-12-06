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

class TransactionLeftOpen extends LogicException
{
    /**
     * A begin() of a migration method with no commit() or rollback() (#350)
     */
    public function __construct(string $version)
    {
        parent::__construct(
            "A migration method of the version '{$version}' called begin() with no commit() or rollback(). "
            . 'End each transaction that a migration method starts.'
        );
    }
}
