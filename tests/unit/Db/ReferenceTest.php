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

use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Tests\AbstractTestCase;

final class ReferenceTest extends AbstractTestCase
{
    public function testConstructorKeepsActions(): void
    {
        $reference = new Reference('fk_orders', [
            'referencedTable' => 'customers',
            'onDelete'        => 'CASCADE',
            'onUpdate'        => 'SET NULL',
        ]);

        $this->assertSame('CASCADE', $reference->getOnDelete());
        $this->assertSame('SET NULL', $reference->getOnUpdate());
    }

    public function testConstructorWithNoActions(): void
    {
        $reference = new Reference('fk_orders');

        $this->assertSame('', $reference->getOnDelete());
        $this->assertSame('', $reference->getOnUpdate());
    }
}
