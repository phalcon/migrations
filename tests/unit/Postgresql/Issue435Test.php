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

namespace Phalcon\Migrations\Tests\Unit\Postgresql;

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function array_keys;
use function file_get_contents;
use function ob_end_clean;
use function ob_start;

/**
 * A foreign key to a unique index: generate writes it, and the morph sees it
 *
 * @see https://github.com/phalcon/migrations/issues/435
 */
final class Issue435Test extends AbstractPostgresqlTestCase
{
    protected function tearDown(): void
    {
        $this->removeDir($this->getOutputPath('issue-435'));

        parent::tearDown();
    }

    public function testGenerateWritesAForeignKeyToAUniqueIndex(): void
    {
        $this->runFixture(['version' => '1.0.0']);

        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir('issue-435'),
                'tableName'     => 'issue_435_orders',
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }

        $this->assertStringContainsString(
            "'fk_issue_435_orders_user_code'",
            (string) file_get_contents($this->getOutputPath('issue-435') . '/1.0.0/issue_435_orders.php')
        );
    }

    /**
     * The morph of 1.1.0 sees the foreign key that 1.0.0 added, and does not add it again
     */
    public function testLaterVersionKeepsAForeignKeyToAUniqueIndex(): void
    {
        $this->runFixture();

        $this->assertSame(
            ['fk_issue_435_orders_user_code'],
            array_keys($this->getPhalconDb()->listReferences($this->getDefaultSchema(), 'issue_435_orders'))
        );
    }

    /**
     * Runs the versions of tests/_data/issues/435, with the database log
     */
    private function runFixture(array $options = []): void
    {
        ob_start();
        try {
            Migrations::run($options + [
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getDataDir('issues/435'),
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
