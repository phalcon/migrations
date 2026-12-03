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

use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Tests\AbstractTestCase;

/**
 * @see https://github.com/phalcon/migrations/issues/391
 */
final class IndexTest extends AbstractTestCase
{
    public function testHasExpressionForANullColumn(): void
    {
        $this->assertTrue((new Index('ix_lower', [null]))->hasExpression());
        $this->assertTrue((new Index('ix_mixed', ['id', null]))->hasExpression());
    }

    public function testHasNoExpressionForColumnNames(): void
    {
        $this->assertFalse((new Index('ix_id', ['id']))->hasExpression());
        $this->assertFalse((new Index('ix_none', []))->hasExpression());
    }
}
