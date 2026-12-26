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

use Closure;
use Phalcon\Migrations\Db\TableNames;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Version\ItemCollection;
use Phalcon\Migrations\Version\RunPlan;

use function array_flip;
use function array_map;
use function strcasecmp;

/**
 * The plan of a run, from the version folders, the log, the target and the tables of each version
 *
 * @see https://github.com/phalcon/migrations/issues/346
 */
final class RunPlanTest extends AbstractTestCase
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

    public function testForwardAppliesEachVersionThatIsNotInTheLog(): void
    {
        $plan = $this->plan(['1.0.0', '1.0.1', '1.0.2'], ['1.0.0']);

        $this->assertFalse($plan->isRollback());
        $this->assertFalse($plan->isUpToDate());
        $this->assertSame(
            ['applied 1.0.0 1.0.0>1.0.0', 'apply 1.0.1 0.0.0>1.0.1', 'apply 1.0.2 1.0.1>1.0.2'],
            $this->steps($plan)
        );
    }

    public function testForwardStopsAtTheTarget(): void
    {
        $plan = $this->plan(['1.0.0', '1.0.1', '1.0.2'], [], '1.0.1');

        $this->assertFalse($plan->isRollback());
        $this->assertSame(['apply 1.0.0 0.0.0>1.0.0', 'apply 1.0.1 1.0.0>1.0.1'], $this->steps($plan));
    }

    public function testLoggedVersionsWithNoFolderAreUnknown(): void
    {
        $plan = $this->plan(['1.0.0', '1.0.1'], ['2.0.0', '1.0.0', '0.9.0']);

        $this->assertSame(['2.0.0', '0.9.0'], $plan->unknownVersions());
        $this->assertSame(['1.0.0' => 1], $plan->loggedVersions());
        $this->assertSame('1.0.0', (string) $plan->start());
        $this->assertFalse($plan->isRollback());
        $this->assertSame(['applied 1.0.0 1.0.0>1.0.0', 'apply 1.0.1 0.0.0>1.0.1'], $this->steps($plan));
    }

    public function testLoggedVersionWithNoFolderSharesNoTable(): void
    {
        $plan = $this->plan(['1.0.0', '1.0.5'], ['1.0.0', '2.0.0'], null, ['1.0.5' => ['t']]);

        $this->assertSame([], $plan->sharedTables());
        $this->assertSame(['2.0.0'], $plan->unknownVersions());
    }

    public function testMissedVersionWithASharedTable(): void
    {
        $plan = $this->plan(
            ['1.0.0', '1.0.5', '1.1.0'],
            ['1.0.0', '1.1.0'],
            null,
            ['1.0.0' => ['t'], '1.0.5' => ['u', 't'], '1.1.0' => ['t']]
        );

        $this->assertSame(['1.0.5' => ['t' => '1.1.0']], $plan->sharedTables());
    }

    public function testMissedVersionWithOnlyItsOwnTables(): void
    {
        $plan = $this->plan(
            ['1.0.0', '1.0.5', '1.1.0'],
            ['1.0.0', '1.1.0'],
            null,
            ['1.0.5' => ['u'], '1.1.0' => ['t']]
        );

        $this->assertSame([], $plan->sharedTables());
    }

    public function testRollbackHasNoSharedTables(): void
    {
        $plan = $this->plan(
            ['1.0.0', '1.0.5', '1.1.0'],
            ['1.0.0', '1.1.0'],
            '1.0.0',
            ['1.0.0' => ['t'], '1.0.5' => ['t'], '1.1.0' => ['t']]
        );

        $this->assertTrue($plan->isRollback());
        $this->assertSame([], $plan->sharedTables());
    }

    public function testRollbackStepsDownFromTheHighestFolder(): void
    {
        $plan = $this->plan(['1.0.0', '1.0.1', '1.0.2', '1.0.3'], ['1.0.0', '1.0.1', '1.0.2'], '1.0.0');

        $this->assertTrue($plan->isRollback());
        $this->assertSame(
            ['rolledBack 1.0.3 1.0.3>1.0.2', 'rollback 1.0.2 1.0.2>1.0.1', 'rollback 1.0.1 1.0.1>1.0.0'],
            $this->steps($plan)
        );
        $this->assertSame('/m', $plan->steps()[1]['version']->getPath());
    }

    public function testRollbackToATargetBetweenTwoFolders(): void
    {
        $plan = $this->plan(['1.0.0', '1.0.1', '1.0.2'], ['1.0.0', '1.0.1', '1.0.2'], '1.0.0.5');

        $this->assertTrue($plan->isRollback());
        $this->assertSame(['rollback 1.0.2 1.0.2>1.0.1'], $this->steps($plan));
    }

    public function testSameHighestVersionWithAMissedVersionIsNotUpToDate(): void
    {
        $plan = $this->plan(['1.0.0', '1.0.1'], ['1.0.1']);

        $this->assertFalse($plan->isUpToDate());
        $this->assertSame(['apply 1.0.0 0.0.0>1.0.0', 'applied 1.0.1 1.0.1>1.0.1'], $this->steps($plan));
    }

    public function testSharedTableNamesTheHighestLoggedVersionThatHasIt(): void
    {
        $plan = $this->plan(
            ['1.0.0', '1.0.5', '1.1.0', '1.2.0', '1.3.0', '1.4.0'],
            ['1.0.0', '1.1.0', '1.2.0', '1.3.0', '1.4.0'],
            null,
            ['1.0.5' => ['t'], '1.1.0' => ['t'], '1.2.0' => ['t'], '1.3.0' => ['u']]
        );

        $this->assertSame(['1.0.5' => ['t' => '1.2.0']], $plan->sharedTables());
    }

    /**
     * The compare of the names is the compare of the database (#745). The name is the name in the missed version.
     */
    public function testSharedTablesAreComparedAsTheDatabaseDoes(): void
    {
        $versions   = ['1.0.0', '1.0.5', '1.1.0'];
        $logged     = ['1.0.0', '1.1.0'];
        $tables     = ['1.0.5' => ['users'], '1.1.0' => ['Users']];
        $ignoreCase = static fn (string $a, string $b): bool => strcasecmp($a, $b) === 0;

        $this->assertSame([], $this->plan($versions, $logged, null, $tables)->sharedTables());
        $this->assertSame(
            ['1.0.5' => ['users' => '1.1.0']],
            $this->plan($versions, $logged, null, $tables, $ignoreCase)->sharedTables()
        );
    }

    /**
     * The order of the files in a folder changes with the file system. The message must not.
     */
    public function testSharedTablesAreInTheOrderOfTheirNames(): void
    {
        $plan = $this->plan(
            ['1.0.0', '1.0.5', '1.1.0'],
            ['1.0.0', '1.1.0'],
            null,
            ['1.0.5' => ['t_b', 't_a'], '1.1.0' => ['t_b', 't_a']]
        );

        $this->assertSame(['1.0.5' => ['t_a' => '1.1.0', 't_b' => '1.1.0']], $plan->sharedTables());
    }

    public function testTimestampedMissedVersionWithASharedTable(): void
    {
        ItemCollection::setType(ItemCollection::TYPE_TIMESTAMPED);

        $plan = $this->plan(
            ['1795874588275611_a', '1795874588275612_b'],
            ['1795874588275612_b'],
            null,
            ['1795874588275611_a' => ['t'], '1795874588275612_b' => ['t']]
        );

        $this->assertSame(['1795874588275611_a' => ['t' => '1795874588275612_b']], $plan->sharedTables());
        $this->assertSame(
            [
                'apply 1795874588275611_a 0000000_0>1795874588275611_a',
                'applied 1795874588275612_b 1795874588275612_b>1795874588275612_b',
            ],
            $this->steps($plan)
        );
    }

    public function testUpToDateHasNoSteps(): void
    {
        $plan = $this->plan(['1.0.0', '1.0.1'], ['1.0.0', '1.0.1']);

        $this->assertTrue($plan->isUpToDate());
        $this->assertFalse($plan->isRollback());
        $this->assertSame([], $plan->steps());
    }

    public function testVersionAboveTheLogIsNotMissed(): void
    {
        $plan = $this->plan(['1.0.0', '1.1.0'], ['1.0.0'], null, ['1.0.0' => ['t'], '1.1.0' => ['t']]);

        $this->assertSame([], $plan->sharedTables());
    }

    /**
     * The plan of the versions (folders in /m), the logged versions (a list), the target and the
     * tables of each version, with the compare of the names (with none, the exact name)
     */
    private function plan(
        array $versions,
        array $logged,
        ?string $target = null,
        array $tables = [],
        ?Closure $isSame = null
    ): RunPlan {
        $isSame ??= static fn (string $a, string $b): bool => $a === $b;

        $items = array_map(static function (string $version) {
            $item = ItemCollection::createItem($version);
            $item->setPath('/m');

            return $item;
        }, $versions);

        return new RunPlan(
            $items,
            array_flip($logged),
            $target === null ? null : ItemCollection::createItem($target),
            array_map(static fn (array $names): TableNames => TableNames::fromIterable($names, $isSame), $tables)
        );
    }

    /**
     * Each step as "<action> <version> <from>><to>"
     *
     * @return list<string>
     */
    private function steps(RunPlan $plan): array
    {
        return array_map(
            static fn (array $step): string => $step['action'] . ' ' . $step['version'] . ' '
                . $step['from'] . '>' . $step['to'],
            $plan->steps()
        );
    }
}
