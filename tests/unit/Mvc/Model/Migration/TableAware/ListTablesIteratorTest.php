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

namespace Phalcon\Migrations\Tests\Unit\Mvc\Model\Migration\TableAware;

use DirectoryIterator;
use InvalidArgumentException;
use Phalcon\Migrations\Exception\ParametersNotDefined;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Mvc\Model\Migration\TableAware\ListTablesIterator;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;

use function touch;

final class ListTablesIteratorTest extends AbstractTestCase
{
    private ListTablesIterator $iterator;

    protected function setUp(): void
    {
        parent::setUp();

        // The compare of the names is the compare of the database (#733)
        Migration::setup(Config::fromArray([
            'database' => [
                'adapter' => 'sqlite',
                'dbname'  => ':memory:',
            ],
        ]));

        $this->iterator = new ListTablesIterator();
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/759
     */
    public function testListTablesForPrefixAcceptsThePrefixZero(): void
    {
        $dir = $this->getOutputDir('list-tables-zero');
        touch($dir . '/0.php');
        touch($dir . '/0abc.php');
        touch($dir . '/10.php');

        $this->assertSame('0,0abc', $this->iterator->listTablesForPrefix('0', new DirectoryIterator($dir)));
    }

    public function testListTablesForPrefixDeduplicatesFiles(): void
    {
        $dir = $this->getOutputDir('list-tables-dedup');
        touch($dir . '/prefix_table1.php');
        touch($dir . '/prefix_table1.dat');

        $dirIterator = new DirectoryIterator($dir);
        $result      = $this->iterator->listTablesForPrefix('prefix_', $dirIterator);

        $this->assertSame('prefix_table1', $result);
    }

    public function testListTablesForPrefixFiltersFiles(): void
    {
        $dir      = $this->getOutputDir('list-tables-iterator');
        touch($dir . '/prefix_table2.php');
        touch($dir . '/Prefix_table3.php');
        touch($dir . '/prefix_table1.old.php');
        touch($dir . '/prefix_table1.php');
        touch($dir . '/prefix_data.dat');
        touch($dir . '/prefix_upper.PHP');
        touch($dir . '/100.php');
        touch($dir . '/11.php');
        touch($dir . '/other_table.php');

        $dirIterator = new DirectoryIterator($dir);
        $result      = $this->iterator->listTablesForPrefix('prefix_', $dirIterator);

        $this->assertSame('Prefix_table3,prefix_table1,prefix_table1.old,prefix_table2', $result);
        // The order of a run with no prefix
        $this->assertSame('11,100', $this->iterator->listTablesForPrefix('1', $dirIterator));
    }

    public function testListTablesForPrefixReturnsEmptyStringWhenNoMatch(): void
    {
        $dir = $this->getOutputDir('list-tables-empty');
        touch($dir . '/other_table.php');

        $dirIterator = new DirectoryIterator($dir);
        $result      = $this->iterator->listTablesForPrefix('prefix_', $dirIterator);

        $this->assertSame('', $result);
    }

    public function testListTablesForPrefixThrowsOnEmptyPrefix(): void
    {
        $this->expectException(ParametersNotDefined::class);

        $this->iterator->listTablesForPrefix('', new DirectoryIterator($this->getOutputDir('list-tables-no-prefix')));
    }

    public function testListTablesForPrefixThrowsOnNullIterator(): void
    {
        $this->expectException(ParametersNotDefined::class);

        $this->iterator->listTablesForPrefix('prefix_', null);
    }
}
