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

namespace Phalcon\Migrations\Tests\Unit\Db\Dialect;

use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Dialect\AbstractDialect;
use Phalcon\Migrations\Tests\AbstractTestCase;

/**
 * The defaults of AbstractDialect that no dialect shows
 *
 * @see https://github.com/phalcon/migrations/issues/350
 */
final class AbstractDialectTest extends AbstractTestCase
{
    /**
     * A new dialect has no version transaction until it sets one
     */
    public function testNewDialectHasNoTransactionalDdl(): void
    {
        $dialect = new class extends AbstractDialect {
            public function defaultSchema(string $dbname): ?string
            {
                return null;
            }

            public function isSameTableName(?AdapterInterface $adapter, string $first, string $second): bool
            {
                return $first === $second;
            }

            protected function putBackForeignKeyChecks(AdapterInterface $adapter, string $previous): void
            {
            }

            protected function turnOffForeignKeyChecks(AdapterInterface $adapter): string
            {
                return '';
            }
        };

        $this->assertFalse($dialect->hasTransactionalDdl());
    }
}
