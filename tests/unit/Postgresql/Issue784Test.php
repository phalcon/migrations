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

use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Issue784Trait;

use function file_get_contents;
use function preg_replace_callback;
use function sprintf;

/**
 * @see https://github.com/phalcon/migrations/issues/784
 */
final class Issue784Test extends AbstractPostgresqlTestCase
{
    use Issue784Trait;

    /**
     * PostgreSQL 12 and later shows a REAL with all its digits
     */
    public function testRealKeepsItsValue(): void
    {
        $this->assertKeepsTheValues(
            'REAL',
            ['0.1' => '0.1', '16777216' => '16777216', '3.14159274' => '3.1415927', 'NULL' => 'NULL'],
            'v::double precision'
        );
    }

    /**
     * PHP 8.2 and 8.3 give a float as the text of the server, for example 1e+25: each number in the form of PHP 8.4
     */
    private function dataFile(): string
    {
        return (string) preg_replace_callback(
            '/(?<=,)[-+.e\d]+$/m',
            static fn (array $matches): string => sprintf('%.*H', -1, (float) $matches[0]),
            (string) file_get_contents($this->dir . '/1.0.0/issue_784.dat')
        );
    }
}
