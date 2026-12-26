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

namespace Phalcon\Migrations\Tests\Unit\Mysql;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Exception\FailedToAddIndex;
use Phalcon\Migrations\Exception\IndexWhereNotSupported;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * MySQL has no partial index: a file with the condition of an index stops, and does not make an index for all
 * the rows
 *
 * @see https://github.com/phalcon/migrations/issues/747
 */
final class Issue747Test extends AbstractMysqlTestCase
{
    use VersionFilesTrait;

    #[TestWith([''])]
    #[TestWith(['UNIQUE'])]
    public function testCreateTableStops(string $type): void
    {
        $this->expectException(IndexWhereNotSupported::class);

        try {
            Migration::getAdapter()->createTable('issue_747', (string) Migration::getSchema(), [
                'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER])],
                'indexes' => [new Index('issue_747_ix', ['id'], $type, where: 'id > 0')],
            ]);
        } finally {
            $this->assertNotContains('issue_747', $this->tables());
        }
    }

    public function testRunStops(): void
    {
        $this->writeTable('1.0.0', 'issue_747', ['id', 'state']);
        $this->writeTable('1.0.1', 'issue_747', ['id', 'state']);
        $this->replaceInFile(
            '1.0.1',
            'issue_747',
            "'PRIMARY')]",
            "'PRIMARY'), new Index('issue_747_ix', ['state'], where: 'state = 1')]"
        );

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToAddIndex::class, $error);
        $this->assertInstanceOf(IndexWhereNotSupported::class, $error->getPrevious());
        $this->assertSame(['PRIMARY'], $this->indexNames('issue_747'));
        $this->assertSame(['1.0.0'], $this->logged());
    }
}
