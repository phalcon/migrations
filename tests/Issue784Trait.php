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

use Phalcon\Migrations\Migrations;

use function array_column;
use function file_get_contents;
use function ob_end_clean;
use function ob_start;

/**
 * The data file has all the digits of a number: after a run, the table has the same values
 *
 * @see https://github.com/phalcon/migrations/issues/784
 */
trait Issue784Trait
{
    use VersionFilesTrait;

    public function testDoubleKeepsItsValue(): void
    {
        $this->assertKeepsTheValues('DOUBLE PRECISION', [
            '0.1'                     => '0.1',
            '0.30000000000000004'     => '0.30000000000000004',
            '123456789.12345679'      => '123456789.12345679',
            '9007199254740992'        => '9007199254740992',
            '1.7976931348623157e+308' => '1.7976931348623157E+308',
            '-2.5e-300'               => '-2.5E-300',
            '1e25'                    => '1.0E+25',
            'NULL'                    => 'NULL',
        ]);
    }

    /**
     * generate writes the rows, and a run makes the table again
     *
     * @param array<string> $fields The field in the data file, by the value in the SQL
     * @param string        $read   The SQL that reads the value with all its digits
     */
    private function assertKeepsTheValues(string $type, array $fields, string $read = 'v'): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_784 (id INTEGER NOT NULL PRIMARY KEY, v ' . $type . ')');
        $id   = 0;
        $data = '';
        foreach ($fields as $value => $field) {
            $id++;
            $db->execute("INSERT INTO issue_784 (id, v) VALUES ($id, $value)");
            $data .= "$id,$field\n";
        }

        $sql    = 'SELECT ' . $read . ' AS v FROM issue_784 ORDER BY id';
        $values = array_column($db->fetchAll($sql), 'v');

        $this->generateData();
        $db->execute('DROP TABLE issue_784');
        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame($data, $this->dataFile());
        $this->assertSame($values, array_column($db->fetchAll($sql), 'v'));
    }

    private function dataFile(): string
    {
        return (string) file_get_contents($this->dir . '/1.0.0/issue_784.dat');
    }

    private function generateData(): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'exportData'    => 'always',
                'migrationsDir' => [$this->dir],
                'tableName'     => 'issue_784',
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
