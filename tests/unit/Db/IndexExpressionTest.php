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

namespace Phalcon\Migrations\Tests\Unit\Db;

use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Tests\AbstractTestCase;

/**
 * @see https://github.com/phalcon/migrations/issues/410
 */
final class IndexExpressionTest extends AbstractTestCase
{
    public function testGetTextGivesTheText(): void
    {
        $this->assertSame('lower(`email`)', (new IndexExpression('lower(`email`)'))->getText());
    }
}
