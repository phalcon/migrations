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

use Phalcon\Migrations\Exception\UnknownVersionType;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Version\IncrementalItem;
use Phalcon\Migrations\Version\ItemCollection;
use Phalcon\Migrations\Version\ItemInterface;
use Phalcon\Migrations\Version\TimestampedItem;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_map;

/**
 * @see https://github.com/phalcon/migrations/issues/269
 */
final class ItemCollectionTest extends AbstractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
    }

    protected function tearDown(): void
    {
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
        parent::tearDown();
    }

    public static function compareProvider(): array
    {
        return [
            ['1.0.10', '1.0.9', 1],
            ['1.1.0', '1.0.10', 1],
            ['1.0.11', '1.1.0', -1],
            ['1.0.0.1', '1.0.0', 1],
            ['1.0.0', '1.0.0.0', 0],
            ['2.0.0', '1.99.99', 1],
            ['1.0.0', '1.0.0', 0],
        ];
    }

    public function testBetweenKeepsVersionsWithSameStamp(): void
    {
        $versions = $this->items(['1.0.9', '1.0.10', '1.1.0', '1.1.1']);

        $up   = ItemCollection::between(new IncrementalItem('1.0.9'), new IncrementalItem('1.1.0'), $versions);
        $down = ItemCollection::between(new IncrementalItem('1.1.0'), new IncrementalItem('1.0.9'), $versions);

        $this->assertSame(['1.0.9', '1.0.10', '1.1.0'], $this->versions($up));
        $this->assertSame(['1.1.0', '1.0.10', '1.0.9'], $this->versions($down));
    }

    public function testBetweenReturnsEmptyForSameStamp(): void
    {
        $v1 = new IncrementalItem('1.0.0');
        $v2 = new IncrementalItem('1.0.0');
        $v3 = new IncrementalItem('1.0.0');

        $result = ItemCollection::between($v1, $v2, [$v3]);

        $this->assertSame([], $result);
    }

    public function testBetweenReturnsVersionsInAscendingRange(): void
    {
        $v1 = new IncrementalItem('1.0.0');
        $v2 = new IncrementalItem('1.5.0');
        $v3 = new IncrementalItem('2.0.0');
        $v4 = new IncrementalItem('3.0.0');

        $initial = new IncrementalItem('1.0.0');
        $final   = new IncrementalItem('2.0.0');

        $result = ItemCollection::between($initial, $final, [$v1, $v2, $v3, $v4]);

        $this->assertCount(3, $result);
        $this->assertSame('1.0.0', $result[0]->getVersion());
        $this->assertSame('1.5.0', $result[1]->getVersion());
        $this->assertSame('2.0.0', $result[2]->getVersion());
    }

    public function testBetweenWithDescendingBoundsSwapsOrder(): void
    {
        $v1 = new IncrementalItem('1.0.0');
        $v2 = new IncrementalItem('1.5.0');
        $v3 = new IncrementalItem('2.0.0');
        $v4 = new IncrementalItem('3.0.0');

        $initial = new IncrementalItem('2.0.0');
        $final   = new IncrementalItem('1.0.0');

        $result = ItemCollection::between($initial, $final, [$v1, $v2, $v3, $v4]);

        $this->assertCount(3, $result);
        $this->assertSame('2.0.0', $result[0]->getVersion());
        $this->assertSame('1.5.0', $result[1]->getVersion());
        $this->assertSame('1.0.0', $result[2]->getVersion());
    }

    public function testCompareMixedItemsByStamp(): void
    {
        // The stamps: 900 and 100. Part by part, 9 is less than 100.
        $incremental = new IncrementalItem('9.0.0');
        $timestamped = new TimestampedItem('0000100');

        $this->assertSame(1, ItemCollection::compare($incremental, $timestamped) <=> 0);
        $this->assertSame(-1, ItemCollection::compare($timestamped, $incremental) <=> 0);
    }

    #[DataProvider('compareProvider')]
    public function testCompareOrdersPartByPart(string $first, string $second, int $expected): void
    {
        $result = ItemCollection::compare(new IncrementalItem($first), new IncrementalItem($second));

        $this->assertSame($expected, $result <=> 0);
    }

    public function testCompareTimestampedItemsByStamp(): void
    {
        $first  = new TimestampedItem('1795874588275612_a');
        $second = new TimestampedItem('1795874588275613_a');

        $this->assertSame(-1, ItemCollection::compare($first, $second) <=> 0);
        $this->assertSame(1, ItemCollection::compare($second, $first) <=> 0);
        $this->assertSame(
            0,
            ItemCollection::compare(
                new TimestampedItem('1795874588275612_one'),
                new TimestampedItem('1795874588275612_two')
            )
        );
    }

    /**
     * A name with an incremental version in it; a timestamped type has no such name
     *
     * @see https://github.com/phalcon/migrations/issues/335
     */
    public function testContainsVersion(): void
    {
        $this->assertTrue(ItemCollection::containsVersion('1.0.0-old'));
        $this->assertTrue(ItemCollection::containsVersion('backup-1.0'));
        $this->assertFalse(ItemCollection::containsVersion('old'));

        ItemCollection::setType(ItemCollection::TYPE_TIMESTAMPED);

        $this->assertFalse(ItemCollection::containsVersion('1.0.0-old'));
    }

    public function testCreateItemIncrementalWithDefaultVersion(): void
    {
        $item = ItemCollection::createItem();

        $this->assertInstanceOf(IncrementalItem::class, $item);
        $this->assertSame('0.0.0', $item->getVersion());
    }

    public function testCreateItemIncrementalWithVersion(): void
    {
        $item = ItemCollection::createItem('1.2.3');

        $this->assertInstanceOf(IncrementalItem::class, $item);
        $this->assertSame('1.2.3', $item->getVersion());
    }

    public function testCreateItemThrowsForUnknownType(): void
    {
        ItemCollection::$type = 0;

        $this->expectException(UnknownVersionType::class);
        $this->expectExceptionMessage('Could not create an item of unknown type.');

        ItemCollection::createItem();
    }

    public function testCreateItemTimestampedWithDefaultVersion(): void
    {
        ItemCollection::setType(ItemCollection::TYPE_TIMESTAMPED);

        $item = ItemCollection::createItem();

        $this->assertInstanceOf(TimestampedItem::class, $item);
        $this->assertSame('0000000_0', $item->getVersion());
    }

    public function testCreateItemTimestampedWithVersion(): void
    {
        ItemCollection::setType(ItemCollection::TYPE_TIMESTAMPED);

        $item = ItemCollection::createItem('1234567_1');

        $this->assertInstanceOf(TimestampedItem::class, $item);
        $this->assertSame('1234567_1', $item->getVersion());
    }

    public function testDefaultTypeIsIncremental(): void
    {
        $this->assertSame(ItemCollection::TYPE_INCREMENTAL, ItemCollection::$type);
    }

    public function testIsCorrectVersionIncrementalInvalid(): void
    {
        $this->assertFalse(ItemCollection::isCorrectVersion('abc'));
        $this->assertFalse(ItemCollection::isCorrectVersion(''));
        // A name with a version in it is not a version (#335)
        $this->assertFalse(ItemCollection::isCorrectVersion('1.0.0-old'));
        $this->assertFalse(ItemCollection::isCorrectVersion('backup-1.0'));
        $this->assertFalse(ItemCollection::isCorrectVersion('v2.1'));
        $this->assertFalse(ItemCollection::isCorrectVersion('1.z'));
    }

    public function testIsCorrectVersionIncrementalValid(): void
    {
        $this->assertTrue(ItemCollection::isCorrectVersion('1.0.0'));
        $this->assertTrue(ItemCollection::isCorrectVersion('10.20.30'));
        $this->assertTrue(ItemCollection::isCorrectVersion('1.1'));
    }

    public function testIsCorrectVersionReturnsFalseForUnknownType(): void
    {
        ItemCollection::$type = 0;

        $this->assertFalse(ItemCollection::isCorrectVersion('1.0.0'));
    }

    public function testIsCorrectVersionTimestampedInvalid(): void
    {
        ItemCollection::setType(ItemCollection::TYPE_TIMESTAMPED);

        $this->assertFalse(ItemCollection::isCorrectVersion('123456'));
        $this->assertFalse(ItemCollection::isCorrectVersion('abc'));
        $this->assertFalse(ItemCollection::isCorrectVersion('v1234567'));
        $this->assertFalse(ItemCollection::isCorrectVersion('1234567-old'));
    }

    public function testIsCorrectVersionTimestampedValid(): void
    {
        ItemCollection::setType(ItemCollection::TYPE_TIMESTAMPED);

        $this->assertTrue(ItemCollection::isCorrectVersion('1234567'));
        $this->assertTrue(ItemCollection::isCorrectVersion('1777342845124457_1'));
    }

    public function testMaximumOfVersionsWithSameStamp(): void
    {
        $max = ItemCollection::maximum($this->items(['1.1.0', '1.0.9', '1.0.10']));

        $this->assertNotNull($max);
        $this->assertSame('1.1.0', $max->getVersion());
    }

    public function testMaximumReturnsHighestVersion(): void
    {
        $v1 = new IncrementalItem('1.0.0');
        $v2 = new IncrementalItem('3.0.0');
        $v3 = new IncrementalItem('2.0.0');

        $max = ItemCollection::maximum([$v1, $v2, $v3]);

        $this->assertNotNull($max);
        $this->assertSame('3.0.0', $max->getVersion());
    }

    public function testMaximumReturnsNullForEmptyArray(): void
    {
        $this->assertNull(ItemCollection::maximum([]));
    }

    public function testSetTypeToTimestamped(): void
    {
        ItemCollection::setType(ItemCollection::TYPE_TIMESTAMPED);

        $this->assertSame(ItemCollection::TYPE_TIMESTAMPED, ItemCollection::$type);
    }

    public function testSortAscKeepsVersionsWithSameStamp(): void
    {
        $sorted = ItemCollection::sortAsc($this->items(['1.1.0', '1.0.10', '1.0.9']));

        $this->assertSame(['1.0.9', '1.0.10', '1.1.0'], $this->versions($sorted));
    }

    public function testSortAscReturnsVersionsInAscendingOrder(): void
    {
        $v1 = new IncrementalItem('2.0.0');
        $v2 = new IncrementalItem('1.0.0');
        $v3 = new IncrementalItem('3.0.0');

        $sorted = ItemCollection::sortAsc([$v1, $v2, $v3]);

        $this->assertSame('1.0.0', $sorted[0]->getVersion());
        $this->assertSame('2.0.0', $sorted[1]->getVersion());
        $this->assertSame('3.0.0', $sorted[2]->getVersion());
    }

    public function testSortDescKeepsVersionsWithSameStamp(): void
    {
        $sorted = ItemCollection::sortDesc($this->items(['1.0.9', '1.1.0', '1.0.10']));

        $this->assertSame(['1.1.0', '1.0.10', '1.0.9'], $this->versions($sorted));
    }

    public function testSortDescReturnsVersionsInDescendingOrder(): void
    {
        $v1 = new IncrementalItem('1.0.0');
        $v2 = new IncrementalItem('3.0.0');
        $v3 = new IncrementalItem('2.0.0');

        $sorted = ItemCollection::sortDesc([$v1, $v2, $v3]);

        $this->assertSame('3.0.0', $sorted[0]->getVersion());
        $this->assertSame('2.0.0', $sorted[1]->getVersion());
        $this->assertSame('1.0.0', $sorted[2]->getVersion());
    }

    public function testSortsKeepOrderOfEqualVersions(): void
    {
        $first  = new IncrementalItem('1.0.0');
        $second = new IncrementalItem('1.0.0.0');
        $first->setPath('x');
        $second->setPath('y');

        $paths = static fn (array $items): array => array_map(
            static fn (ItemInterface $item): string => $item->getPath(),
            $items
        );

        $this->assertSame(['x', 'y'], $paths(ItemCollection::sortAsc([$first, $second])));
        $this->assertSame(['x', 'y'], $paths(ItemCollection::sortDesc([$first, $second])));
    }

    /**
     * @return IncrementalItem[]
     */
    private function items(array $versions): array
    {
        return array_map(static fn (string $version): IncrementalItem => new IncrementalItem($version), $versions);
    }

    /**
     * @return string[]
     */
    private function versions(array $items): array
    {
        return array_map(static fn (ItemInterface $item): string => $item->getVersion(), $items);
    }
}
