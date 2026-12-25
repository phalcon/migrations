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
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_filter;
use function array_values;
use function file_get_contents;
use function ob_end_clean;
use function ob_start;
use function str_starts_with;

/**
 * The read gave UNSIGNED only for an integer column. Thus, generate lost the UNSIGNED of a DECIMAL,
 * FLOAT or DOUBLE column, and a file that has it changed the column at each run.
 *
 * @see https://github.com/phalcon/migrations/issues/695
 */
final class Issue695Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_695';

    /**
     * The options of the column in the file
     *
     * @return array<string, array{array<string, mixed>}>
     */
    public static function columnProvider(): array
    {
        return [
            'DECIMAL'            => [['type' => Column::TYPE_DECIMAL, 'size' => 8, 'scale' => 3]],
            'DECIMAL, generated' => [
                ['type' => Column::TYPE_DECIMAL, 'size' => 8, 'scale' => 3, 'generated' => '`id`', 'stored' => true],
            ],
            'DOUBLE'             => [['type' => Column::TYPE_DOUBLE]],
            'FLOAT'              => [['type' => Column::TYPE_FLOAT]],
            'INT'                => [['type' => Column::TYPE_INTEGER]],
        ];
    }

    /**
     * The SQL of the column, and its unsigned
     *
     * @return array<string, array{string, bool}>
     */
    public static function definitionProvider(): array
    {
        return [
            'decimal'           => ['DECIMAL(8,3)', false],
            'decimal unsigned'  => ['DECIMAL(8,3) UNSIGNED', true],
            'decimal zerofill'  => ['DECIMAL(8,3) ZEROFILL', true],
            'double'            => ['DOUBLE', false],
            'double unsigned'   => ['DOUBLE UNSIGNED', true],
            'enum with a value' => ["ENUM('unsigned', 'b')", false],
            'float'             => ['FLOAT', false],
            'float unsigned'    => ['FLOAT UNSIGNED', true],
            'int'               => ['INT', false],
            'int unsigned'      => ['INT UNSIGNED', true],
            'set with a value'  => ["SET('unsigned', 'b')", false],
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('columnProvider')]
    public function testAnotherUnsignedChangesOneTime(array $options): void
    {
        $this->morph($options);
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (5)');

        foreach ([true, false] as $unsigned) {
            $changed = $options + ['unsigned' => $unsigned];

            $this->assertCount(1, $this->morph($changed));
            $this->assertSame([], $this->morph($changed));
            $this->assertSame($unsigned, $this->describeColumns(self::TABLE)[1]->isUnsigned());
        }

        $this->assertNumRecords(1, self::TABLE);
    }

    public function testGenerateWritesUnsigned(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL, c DECIMAL(8,3) UNSIGNED NOT NULL)'
        );
        $dir = $this->getOutputDir('issue-695');

        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }

        $this->assertMatchesRegularExpression(
            "/'c',\s*\[[^\]]*'unsigned' => true,/",
            (string) file_get_contents($dir . '/1.0.0/' . self::TABLE . '.php')
        );
    }

    #[DataProvider('definitionProvider')]
    public function testReadOfUnsigned(string $definition, bool $unsigned): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . " (a {$definition})");

        $this->assertSame($unsigned, $this->describeColumns(self::TABLE)[0]->isUnsigned());
    }

    /**
     * A file has no ZEROFILL. Thus, the file of generate has only UNSIGNED, and the column stays.
     */
    public function testZerofillStays(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL, c DECIMAL(8,3) ZEROFILL)'
        );
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . ' (id, c) VALUES (1, 5)');

        $this->assertSame(
            [],
            $this->morph(['type' => Column::TYPE_DECIMAL, 'size' => 8, 'scale' => 3, 'unsigned' => true])
        );
        $this->assertSame(['00005.000'], $this->grabColumnFromDatabase(self::TABLE, 'c'));
    }

    /**
     * The morph of the test table, with the column id and the column of the test
     *
     * @param array<string, mixed> $options
     *
     * @return list<string> The ALTER statements that the morph sends
     */
    private function morph(array $options): array
    {
        Migration::setup(static::getMigrationsConfig());
        $logged = [];
        Migration::getAdapter()->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });

        (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column('c', $options + ['notNull' => false]),
        ]]);

        return array_values(array_filter($logged, fn (string $sql): bool => str_starts_with($sql, 'ALTER')));
    }
}
