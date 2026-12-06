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

class DescrNeedsTsBased extends InvalidArgumentException
{
    /**
     * generate with a description and no ts-based: the folder would be a
     * timestamped version, which run, list and export do not see
     */
    public function __construct()
    {
        parent::__construct(
            'The option descr needs ts-based: a description is a part of a timestamped version only.'
            . ' Set ts-based, or remove descr.'
        );
    }
}
