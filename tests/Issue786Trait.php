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
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Exception\FailedToAddIndex;
use Phalcon\Migrations\Exception\IndexOptionNotSupported;
use Phalcon\Migrations\Mvc\Model\Migration;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * MySQL and SQLite have no INCLUDE columns and no NULLS NOT DISTINCT: a file with them stops, and does not make an
 * index with a weaker rule
 *
 * @see https://github.com/phalcon/migrations/issues/786
 */
trait Issue786Trait
{
    use VersionFilesTrait;

    /**
     * @return array<string, array{Index}>
     */
    public static function indexProvider(): array
    {
        return [
            'include'             => [new Index('issue_786_ix', ['id'], include: ['state'])],
            'include, unique'     => [new Index('issue_786_ix', ['id'], 'UNIQUE', include: ['state'])],
            'include, primary'    => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY, include: ['state'])],
            'nulls not distinct'  => [new Index('issue_786_ix', ['id'], 'UNIQUE', nullsNotDistinct: true)],
        ];
    }

    #[DataProvider('indexProvider')]
    public function testCreateTableStops(Index $index): void
    {
        $this->expectException(IndexOptionNotSupported::class);

        try {
            Migration::getAdapter()->createTable('issue_786', (string) Migration::getSchema(), [
                'columns' => [
                    new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                    new Column('state', ['type' => Column::TYPE_INTEGER]),
                ],
                'indexes' => [$index],
            ]);
        } finally {
            $this->assertNotContains('issue_786', $this->tables());
        }
    }

    /**
     * On SQLite, the primary key of such a column is in the column
     */
    public function testCreateTableStopsForAnAutoIncrementKey(): void
    {
        $this->expectException(IndexOptionNotSupported::class);

        Migration::getAdapter()->createTable('issue_786', (string) Migration::getSchema(), [
            'columns' => [
                new Column('id', [
                    'type'          => Column::TYPE_INTEGER,
                    'notNull'       => true,
                    'primary'       => true,
                    'autoIncrement' => true,
                ]),
                new Column('state', ['type' => Column::TYPE_INTEGER]),
            ],
            'indexes' => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY, include: ['state'])],
        ]);
    }

    public function testRunStops(): void
    {
        $this->writeTable('1.0.0', 'issue_786', ['id', 'state']);
        $this->writeTable('1.0.1', 'issue_786', ['id', 'state']);
        $this->replaceInFile(
            '1.0.1',
            'issue_786',
            "'PRIMARY')]",
            "'PRIMARY'), new Index('issue_786_ix', ['state'], 'UNIQUE', nullsNotDistinct: true)]"
        );

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToAddIndex::class, $error);
        $this->assertInstanceOf(IndexOptionNotSupported::class, $error->getPrevious());
        $this->assertNotContains('issue_786_ix', $this->indexNames('issue_786'));
        $this->assertSame(['1.0.0'], $this->logged());
    }
}
