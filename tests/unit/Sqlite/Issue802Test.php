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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Exception\DatabaseNameNotSet;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;

use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * With no name, SQLite uses a temporary database: each run said "Success", and nothing was stored
 *
 * @see https://github.com/phalcon/migrations/issues/802
 */
final class Issue802Test extends AbstractTestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->getOutputDir('issue-802');
        // The list connects only when there is a version
        mkdir($this->dir . '/1.0.0');
    }

    protected function tearDown(): void
    {
        Migrations::resetStorage();
        $this->removeDir($this->dir);

        parent::tearDown();
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function commandProvider(): array
    {
        $rows = [];
        foreach (['generate', 'listAll', 'run'] as $command) {
            $rows[$command . ', an empty text'] = [$command, ['dbname' => '']];
            $rows[$command . ', false']         = [$command, ['dbname' => false]];
            $rows[$command . ', no key']        = [$command, []];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $database
     */
    #[DataProvider('commandProvider')]
    public function testCommandWithNoDatabaseNameStops(string $command, array $database): void
    {
        $this->expectException(DatabaseNameNotSet::class);

        ob_start();
        try {
            Migrations::$command([
                'config'         => Config::fromArray(['database' => ['adapter' => 'sqlite'] + $database]),
                'migrationsDir'  => [$this->dir],
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
