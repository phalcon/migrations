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

namespace Phalcon\Migrations\Tests\Unit\Version;

use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Version\IncrementalItem;
use Phalcon\Migrations\Version\ItemInterface;
use Phalcon\Migrations\Version\Stamp;
use Phalcon\Migrations\Version\TimestampedItem;
use PHPUnit\Framework\Attributes\DataProvider;

use function method_exists;

/**
 * The stamp of the class names of the old migration files
 *
 * @see https://github.com/phalcon/migrations/issues/415
 */
final class StampTest extends AbstractTestCase
{
    public static function stampProvider(): array
    {
        return [
            '1.2.3'            => [new IncrementalItem('1.2.3'), 123],
            // The code of the letter z is 122
            '1.z.0'            => [new IncrementalItem('1.z.0'), 1320],
            // A part of more than one character gives the code of its first character
            '1.zz.0'           => [new IncrementalItem('1.zz.0'), 1320],
            // An empty part gives 0
            '1..0'             => [new IncrementalItem('1..0'), 100],
            // Two versions with the same stamp
            '1.0.10'           => [new IncrementalItem('1.0.10'), 110],
            '1.1.0'            => [new IncrementalItem('1.1.0'), 110],
            '1.0.0.0'          => [new IncrementalItem('1.0.0.0'), 100],
            '1234567_1'        => [new TimestampedItem('1234567_1'), 1234567],
            '1777342845124457' => [new TimestampedItem('1777342845124457'), 1777342845124457],
        ];
    }

    public function testItemsHaveNoGetStamp(): void
    {
        $this->assertFalse(method_exists(ItemInterface::class, 'getStamp'));
        $this->assertFalse(method_exists(IncrementalItem::class, 'getStamp'));
        $this->assertFalse(method_exists(TimestampedItem::class, 'getStamp'));
    }

    #[DataProvider('stampProvider')]
    public function testOf(ItemInterface $item, int $expected): void
    {
        $this->assertSame($expected, Stamp::of($item));
    }

    public function testOfIncrementalItemAfterAddMinor(): void
    {
        $item = new IncrementalItem('1.2.3');
        $item->addMinor(1);

        $this->assertSame(124, Stamp::of($item));
    }
}
