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

namespace Phalcon\Migrations\Db;

/**
 * A part of an index on an expression, for example lower(email). The text is
 * the SQL of the expression for the database of the file. The adapters write
 * the part as (text).
 *
 * @see https://github.com/phalcon/migrations/issues/410
 */
final class IndexExpression
{
    public function __construct(
        private readonly string $text
    ) {
    }

    public function getText(): string
    {
        return $this->text;
    }
}
