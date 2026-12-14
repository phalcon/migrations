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

use Phalcon\Migrations\Exception\MissedVersionSharesTables;
use Phalcon\Migrations\Mvc\Model\Migration;

use function array_column;
use function array_map;

/**
 * The plan of a run: a missed version (not in the log, lower than a logged version) that has a
 * table of a higher logged version stops the run before any change. Its morph would take the
 * table back to its own definition.
 *
 * @see https://github.com/phalcon/migrations/issues/346
 */
trait Issue346Trait
{
    use VersionFilesTrait;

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
