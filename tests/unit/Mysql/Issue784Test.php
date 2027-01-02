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

use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Issue784Trait;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * @see https://github.com/phalcon/migrations/issues/784
 */
final class Issue784Test extends AbstractMysqlTestCase
{
    use Issue784Trait;

    /**
     * MySQL shows a FLOAT with 6 digits. The shortest text of the largest FLOAT, 3.4028235E+38, does not load.
     */
    #[TestWith(['FLOAT'])]
    #[TestWith(['FLOAT INVISIBLE'])]
    public function testFloatKeepsItsValue(string $type): void
    {
        $this->assertKeepsTheValues($type, [
            '0.1'             => '0.1',
            '16777216'        => '16777216',
            '3.14159274'      => '3.1415927410125732',
            '3.4028234e+38'   => '3.4028234663852886E+38',
            '-1.17549435e-38' => '-1.1754943508222875E-38',
            '-0e0'            => '-0',
            'NULL'            => 'NULL',
        ], 'v * 1e0');
    }

    public function testUnsignedFloatWithZerosKeepsItsValue(): void
    {
        $this->assertKeepsTheValues(
            'FLOAT UNSIGNED ZEROFILL',
            ['1.5' => '1.5', '16777217' => '16777216'],
            'v * 1e0'
        );
    }
}
