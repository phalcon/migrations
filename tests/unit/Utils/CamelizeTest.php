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

namespace Phalcon\Migrations\Tests\Unit\Utils;

use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Camelize;
use PHPUnit\Framework\Attributes\DataProvider;

final class CamelizeTest extends AbstractTestCase
{
    public static function textProvider(): array
    {
        return [
            ['customer_orders', null, false, 'CustomerOrders'],
            ['CUSTOMER-orders', null, false, 'CustomerOrders'],
            ['customer_orders', null, true, 'customerOrders'],
            ['customer orders', ' ', true, 'customerOrders'],
        ];
    }

    #[DataProvider('textProvider')]
    public function testInvoke(string $text, ?string $delimiters, bool $lowerFirst, string $expected): void
    {
        $this->assertSame($expected, (new Camelize())($text, $delimiters, $lowerFirst));
    }
}
