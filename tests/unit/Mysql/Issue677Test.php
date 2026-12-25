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
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_filter;
use function array_values;
use function str_starts_with;

/**
 * TINYINT(1) has two types in a file: TYPE_BOOLEAN, and TYPE_TINYINTEGER with the size 1. A second
 * morph sends no change for each of them.
 *
 * @see https://github.com/phalcon/migrations/issues/677
 */
final class Issue677Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_677';

    /**
     * The options of the column in the file
     *
     * @return array<string, array{array<string, mixed>}>
     */
    public static function columnProvider(): array
    {
        $tinyint = ['type' => Column::TYPE_TINYINTEGER, 'size' => 1];

        return [
            'BOOLEAN'                 => [['type' => Column::TYPE_BOOLEAN]],
            'BOOLEAN, unsigned'       => [['type' => Column::TYPE_BOOLEAN, 'unsigned' => true]],
            'TINYINT(1)'              => [$tinyint],
            'TINYINT(1), a comment'   => [$tinyint + ['comment' => 'x']],
            'TINYINT(1), a default'   => [$tinyint + ['default' => 1]],
            'TINYINT(1), a generated' => [$tinyint + ['generated' => '`id`', 'stored' => true]],
            'TINYINT(1), unsigned'    => [$tinyint + ['unsigned' => true]],
        ];
    }

    /**
     * The options of the column in the first and in the second file
     *
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function otherColumnProvider(): array
    {
        $boolean = ['type' => Column::TYPE_BOOLEAN];
        $tinyint = ['type' => Column::TYPE_TINYINTEGER];

        return [
            'BOOLEAN to TINYINT'                => [$boolean, $tinyint],
            'BOOLEAN to TINYINT(1), unsigned'   => [$boolean, $tinyint + ['size' => 1, 'unsigned' => true]],
            'BOOLEAN, unsigned to TINYINT(1)'   => [$boolean + ['unsigned' => true], $tinyint + ['size' => 1]],
            'TINYINT to BOOLEAN'                => [$tinyint, $boolean],
            'TINYINT to TINYINT(1)'             => [$tinyint, $tinyint + ['size' => 1]],
            'TINYINT(1) to TINYINT'             => [$tinyint + ['size' => 1], $tinyint],
            'TINYINT(1) to another default'     => [$tinyint + ['size' => 1], $boolean + ['default' => 1]],
            'TINYINT(1) to SMALLINT(1)'         => [
                $tinyint + ['size' => 1],
                ['type' => Column::TYPE_SMALLINTEGER, 'size' => 1],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $first
     * @param array<string, mixed> $second
     */
    #[DataProvider('otherColumnProvider')]
    public function testAnotherColumnChangesOneTime(array $first, array $second): void
    {
        $this->morph($first);

        $this->assertCount(1, $this->morph($second));
        $this->assertSame([], $this->morph($second));
    }

    /**
     * A renamed column has the type of its pair in the table. Before, the types were different, and the
     * morph stopped: it did not drop a column with data.
     */
    public function testARenameKeepsTheValue(): void
    {
        $tinyint = ['type' => Column::TYPE_TINYINTEGER, 'size' => 1];
        $this->morph($tinyint);
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . ' (id, c) VALUES (1, 1)');

        $this->assertCount(1, $this->morph($tinyint, 'd'));
        $this->assertEquals(['d' => 1], $this->getPhalconDb()->fetchOne('SELECT d FROM ' . self::TABLE));
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('columnProvider')]
    public function testASecondMorphSendsNoChange(array $options): void
    {
        $this->morph($options);

        $this->assertSame([], $this->morph($options));
    }

    /**
     * The morph of the test table, with the column id and the column of the test
     *
     * @param array<string, mixed> $options
     *
     * @return list<string> The ALTER statements that the morph sends
     */
    private function morph(array $options, string $name = 'c'): array
    {
        Migration::setup(static::getMigrationsConfig());
        $logged = [];
        Migration::getAdapter()->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });

        (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column($name, $options + ['notNull' => false]),
        ]]);

        return array_values(array_filter($logged, fn (string $sql): bool => str_starts_with($sql, 'ALTER')));
    }
}
