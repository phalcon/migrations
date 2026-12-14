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

namespace Phalcon\Migrations\Tests;

use Phalcon\Migrations\Console\Color;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\RunLock;
use Phalcon\Migrations\Exception\BoolOptionNotValid;
use Phalcon\Migrations\Exception\MissedVersionSharesTables;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;

use function array_column;
use function array_map;
use function file_put_contents;
use function mkdir;

/**
 * The plan of a run: a missed version (not in the log, lower than a logged version) that has a
 * morph() for a table of a higher logged version stops the run before any change. Its morph
 * would take the table back to its own definition. A dry run prints the plan and changes nothing.
 *
 * @see https://github.com/phalcon/migrations/issues/346
 */
trait Issue346Trait
{
    use VersionFilesTrait;

    public function testDryOptionThatIsNotABooleanStops(): void
    {
        $this->writeTable('1.0.0', 'issue_346_t', ['id']);

        [, $error] = $this->runVersions(['dry' => 'yes']);

        $this->assertInstanceOf(BoolOptionNotValid::class, $error);
        $this->assertSame("The option dry accepts only true or false, not 'yes'", $error->getMessage());
    }

    /**
     * A dry run gives the same error as a run, and changes nothing
     */
    public function testDryRunOfAMissedVersionThatSharesATableStops(): void
    {
        $this->runTwoVersions();
        $this->writeTable('1.0.5', 'issue_346_t', ['id']);

        [, $error] = $this->runVersions(['dry' => true]);

        $this->assertInstanceOf(MissedVersionSharesTables::class, $error);
        $this->assertSame($this->sharedTableMessage(), $error->getMessage());
        $this->assertSame(['id', 'x'], $this->columnNames('issue_346_t'));
        $this->assertSame([5], $this->xValues());
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    public function testDryRunOfARollbackPrintsThePlanAndChangesNothing(): void
    {
        $this->writeTable('1.0.0', 'issue_346_t', ['id']);
        $this->writeTable('1.0.1', 'issue_346_t', ['id', 'x']);
        [, $error] = $this->runVersions();
        $this->assertNull($error);

        [$output, $error] = $this->runVersions(['dry' => true, 'version' => '1.0.0']);

        $this->assertNull($error);
        $this->assertSame(Color::info('Version 1.0.1 will be rolled back') . $this->dryLine(), $output);
        $this->assertSame(['id', 'x'], $this->columnNames('issue_346_t'));
        $this->assertSame(['1.0.0', '1.0.1'], $this->logged());
    }

    public function testDryRunOnANewDatabaseMakesNoLogTable(): void
    {
        $this->writeTable('1.0.0', 'issue_346_t', ['id']);

        [$output, $error] = $this->runVersions(['dry' => true]);

        $this->assertNull($error);
        $this->assertSame(Color::info('Version 1.0.0 will be migrated') . $this->dryLine(), $output);
        $this->assertSame([], $this->tables());
    }

    public function testDryRunPrintsThePlanAndChangesNothing(): void
    {
        $this->writeTable('1.0.0', 'issue_346_t', ['id']);
        [, $error] = $this->runVersions();
        $this->assertNull($error);
        $this->writeTable('1.0.1', 'issue_346_t', ['id', 'x']);

        [$output, $error] = $this->runVersions(['dry' => true]);

        $this->assertNull($error);
        $this->assertSame(
            Color::info('Version 1.0.0 was already applied') . Color::info('Version 1.0.1 will be migrated')
            . $this->dryLine(),
            $output
        );
        $this->assertSame(['id'], $this->columnNames('issue_346_t'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * A dry run takes no run lock: it prints the plan while another run holds the lock
     */
    public function testDryRunWithTheLockTakenPrintsThePlan(): void
    {
        $this->writeTable('1.0.0', 'issue_346_t', ['id']);
        $config = static::getMigrationsConfig();
        $lock   = new RunLock(Connection::fromConfig($config), $config, 'phalcon_migrations');
        try {
            $this->assertTrue($lock->acquire(0));

            [$output, $error] = $this->runVersions(['dry' => true]);

            $this->assertNull($error);
            $this->assertSame(Color::info('Version 1.0.0 will be migrated') . $this->dryLine(), $output);
        } finally {
            $lock->release();
        }
    }

    /**
     * A dry run leaves no log storage: a read of the log after it makes the log, as with no dry run
     */
    public function testLogReadAfterADryRunOnANewDatabase(): void
    {
        $this->writeTable('1.0.0', 'issue_346_t', ['id']);
        [, $error] = $this->runVersions(['dry' => true]);
        $this->assertNull($error);

        $this->assertSame([], Migrations::getCompletedVersions([
            'config'         => static::getMigrationsConfig(),
            'migrationsDir'  => [$this->dir],
            'migrationsInDb' => true,
        ]));
    }

    public function testMissedVersionThatSharesATableStopsBeforeAnyChange(): void
    {
        $this->runTwoVersions();
        $this->writeTable('1.0.5', 'issue_346_t', ['id']);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(MissedVersionSharesTables::class, $error);
        $this->assertSame($this->sharedTableMessage(), $error->getMessage());
        $this->assertSame(['id', 'x'], $this->columnNames('issue_346_t'));
        $this->assertSame([5], $this->xValues());
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * PHP finds a method with no attention to the case of its name: Morph() is a morph
     */
    public function testMissedVersionWithAMorphOfOtherCaseThatSharesATableStops(): void
    {
        $this->runTwoVersions();
        $this->writeTable('1.0.5', 'issue_346_t', ['id']);
        $this->replaceInFile('1.0.5', 'issue_346_t', 'function morph()', 'function Morph()');

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(MissedVersionSharesTables::class, $error);
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    public function testMissedVersionWithItsOwnTablesRuns(): void
    {
        $this->runTwoVersions();
        $this->writeTable('1.0.5', 'issue_346_u', ['id']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertContains('issue_346_u', $this->tables());
        $this->assertSame(['1.0.0', '1.0.5', '1.1.0'], $this->logged());
        $this->assertSame(['id', 'x'], $this->columnNames('issue_346_t'));
    }

    /**
     * A file with no morph() cannot take a table back: the missed version runs (#66)
     */
    public function testMissedVersionWithNoMorphThatSharesATableRuns(): void
    {
        $this->runTwoVersions();
        mkdir($this->dir . '/1.0.5');
        file_put_contents(
            $this->dir . '/1.0.5/issue_346_t.php',
            "<?php\n\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function up(): void\n    {\n    }\n};\n"
        );

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['1.0.0', '1.0.5', '1.1.0'], $this->logged());
        $this->assertSame(['id', 'x'], $this->columnNames('issue_346_t'));
        $this->assertSame([5], $this->xValues());
    }

    /**
     * The last line of a dry run
     */
    private function dryLine(): string
    {
        return Color::info('Dry run: no change to the database or the log');
    }

    /**
     * Runs 1.0.0 (issue_346_t with id) and 1.1.0 (issue_346_t with id and x), then adds a row with
     * x = 5
     */
    private function runTwoVersions(array $options = []): void
    {
        $this->writeTable('1.0.0', 'issue_346_t', ['id']);
        $this->writeTable('1.1.0', 'issue_346_t', ['id', 'x']);

        [, $error] = $this->runVersions($options);

        $this->assertNull($error);
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());

        Migration::getAdapter()->execute('INSERT INTO issue_346_t (id, x) VALUES (1, 5)');
    }

    private function sharedTableMessage(): string
    {
        return 'Version 1.0.5 is not in the log, and it is lower than logged versions that have the same '
            . 'tables: issue_346_t (1.1.0). Its morph would take these tables back to the definition of 1.0.5. '
            . 'Remove from 1.0.5 the files of the tables that it does not change, or make the version again '
            . 'above 1.1.0.';
    }

    /**
     * @return int[]
     */
    private function xValues(): array
    {
        return array_map(
            'intval',
            array_column(Migration::getAdapter()->fetchAll('SELECT x FROM issue_346_t ORDER BY id'), 'x')
        );
    }
}
