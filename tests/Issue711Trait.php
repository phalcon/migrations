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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Database;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;

use function file_get_contents;
use function ob_get_clean;
use function ob_start;

/**
 * An index and a foreign key with a name of digits: PHP makes such an array key an integer
 *
 * @see https://github.com/phalcon/migrations/issues/711
 */
trait Issue711Trait
{
    protected function setUp(): void
    {
        parent::setUp();

        Migration::setup(static::getMigrationsConfig());
        $this->getPhalconDb()->execute('CREATE TABLE issue_711_parent (id INTEGER NOT NULL PRIMARY KEY)');
        (new MigrationFake())->morphTable('issue_711_child', $this->definition(['a'], 'RESTRICT'));
    }

    public function testGenerateAndRunKeepTheKeys(): void
    {
        $keys = $this->keys();
        $this->assertSame([['a'], 'RESTRICT'], [$keys['indexes']['123'], $keys['references']['456']]);

        $file = $this->generate();
        $this->assertStringContainsString("new Index('123', ['a'], '')", $file);
        $this->assertStringContainsString("new Index('0', ['a', 'parent_id'], '')", $file);
        // MySQL also has an index with the name 456
        $this->assertMatchesRegularExpression("/new Reference\\(\\s+'456',/", $file);

        $this->assertDoesNotMatchRegularExpression('/ALTER TABLE|CREATE INDEX|DROP/', $this->runFolder());
        $this->assertSame($keys, $this->keys());

        foreach (['issue_711_child', 'issue_711_parent', 'phalcon_migrations'] as $table) {
            $this->getPhalconDb()->execute('DROP TABLE ' . $table);
        }

        $this->runFolder();

        $this->assertSame($keys, $this->keys());
    }

    public function testMorphChangesAndDropsTheKeys(): void
    {
        $migration = new MigrationFake();

        $migration->morphTable('issue_711_child', $this->definition(['a', 'id'], 'CASCADE'));
        $keys = $this->keys();
        $this->assertSame([['a', 'id'], 'CASCADE'], [$keys['indexes']['123'], $keys['references']['456']]);

        $migration->morphTable('issue_711_child', ['indexes' => [], 'references' => []] + $this->definition([], ''));
        $keys = $this->keys();
        $this->assertArrayNotHasKey('123', $keys['indexes']);
        $this->assertArrayNotHasKey('0', $keys['indexes']);
        $this->assertSame([], $keys['references']);
    }

    /**
     * @param list<string> $columns The columns of the index 123
     *
     * @return array<string, mixed>
     */
    private function definition(array $columns, string $onDelete): array
    {
        $integer = ['type' => Column::TYPE_INTEGER, 'notNull' => true];

        return [
            'columns'    => [
                new Column('id', $integer + ['primary' => true]),
                new Column('a', $integer),
                new Column('parent_id', $integer),
            ],
            'indexes'    => [new Index('123', $columns), new Index('0', ['a', 'parent_id'])],
            'references' => [new Reference('456', [
                'referencedTable'   => 'issue_711_parent',
                'columns'           => ['parent_id'],
                'referencedColumns' => ['id'],
                'onDelete'          => $onDelete,
            ])],
        ];
    }

    /**
     * Generate version 1.0.0 of the two tables
     *
     * @return string The text of the file of the child table
     */
    private function generate(): string
    {
        $dir = $this->getOutputDir('issue-711');
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
                'tableName'     => '@',
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_get_clean();
        }

        return (string) file_get_contents($dir . '/1.0.0/issue_711_child.php');
    }

    /**
     * The columns of each index, and the action ON DELETE of each foreign key, by the names
     *
     * @return array{indexes: array<int|string, mixed>, references: array<int|string, ?string>}
     */
    private function keys(): array
    {
        $schema = (string) Database::schemaOf(static::getMigrationsConfig());
        $keys   = ['indexes' => [], 'references' => []];
        foreach ($this->getPhalconDb()->listIndexes($schema, 'issue_711_child') as $index) {
            $keys['indexes'][$index->getName()] = $index->getColumns();
        }

        foreach ($this->getPhalconDb()->listReferences($schema, 'issue_711_child') as $reference) {
            $keys['references'][$reference->getName()] = $reference->getOnDelete();
        }

        return $keys;
    }

    /**
     * Run the version, with the log in the database
     *
     * @return string The output, with the SQL
     */
    private function runFolder(): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath('issue-711'),
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }
}
