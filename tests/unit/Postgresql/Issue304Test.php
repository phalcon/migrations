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

use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function ksort;
use function ob_end_clean;
use function ob_start;
use function sprintf;

/**
 * The generated indexes keep the primary key column.
 *
 * @see https://github.com/phalcon/migrations/issues/304
 */
final class Issue304Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_304';

    protected function tearDown(): void
    {
        $this->removeDir($this->getOutputPath(self::TABLE));

        parent::tearDown();
    }

    public function testGenerateKeepsThePrimaryKeyColumnOfTheOtherIndexes(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(sprintf(
            'CREATE TABLE %s (id SERIAL PRIMARY KEY, name VARCHAR(20), created INTEGER)',
            self::TABLE
        ));
        $db->execute(sprintf('CREATE INDEX issue_304_id_name ON %s (id, name)', self::TABLE));
        $db->execute(sprintf('CREATE UNIQUE INDEX issue_304_id_unique ON %s (id)', self::TABLE));

        $this->generate();
        $this->runMigration();

        $this->assertSame(
            [
                'issue_304_id_name'   => [['id', 'name'], ''],
                'issue_304_id_unique' => [['id'], Index::TYPE_UNIQUE],
                'issue_304_pkey'      => [['id'], Index::TYPE_PRIMARY],
            ],
            $this->indexes()
        );
    }

    private function generate(): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir(self::TABLE),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The columns and the type of each index of the table, by name
     */
    private function indexes(): array
    {
        $result = [];
        foreach ($this->describeIndexes(self::TABLE) as $name => $index) {
            $result[$name] = [$index->getColumns(), $index->getType()];
        }

        ksort($result);

        return $result;
    }

    private function runMigration(): void
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath(self::TABLE),
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
            Migrations::resetStorage();
        }
    }
}
