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

namespace Phalcon\Migrations\Tests\RoundTrip;

use Phalcon\Migrations\Db\Column;

use function array_key_last;

/**
 * One case of the round-trip contract: the tables of a migration file, as a
 * user writes them
 */
final class RoundTripCase
{
    public const COLUMN = 'field';

    /**
     * @param array<string, array<string, mixed>> $tables  The definitions, in the order of the morph.
     *                                                     The last table is the table under test.
     * @param string|null                         $column  The column under test (a column case)
     * @param array<string, mixed>                $options The options of the column under test
     * @param array<string, mixed>                $row     The row of the step R: the column name and the value
     * @param list<string>                        $before  The SQL to run before the morphs
     * @param list<string>                        $after   The SQL to run after the step, also when it fails
     */
    public function __construct(
        public readonly array $tables,
        public readonly ?string $column = null,
        public readonly array $options = [],
        public readonly array $row = [],
        public readonly array $before = [],
        public readonly array $after = [],
    ) {
    }

    /**
     * A column case: the table rt_<name> with the column "id" and the column
     * under test
     *
     * @param array<string, mixed> $options
     */
    public static function column(string $name, array $options, mixed $sample): self
    {
        $id = new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]);

        return new self(
            ['rt_' . $name => ['columns' => [$id, new Column(self::COLUMN, $options)]]],
            self::COLUMN,
            $options,
            ['id' => 1, self::COLUMN => $sample]
        );
    }

    /**
     * The definition of the table under test with the column under test
     * renamed to <column>_renamed, at the same place
     *
     * @return array<string, mixed>
     */
    public function renamed(): array
    {
        $definition = $this->tables[$this->table()];
        foreach ($definition['columns'] as $index => $column) {
            if ($column->getName() === $this->column) {
                $definition['columns'][$index] = new Column($this->column . '_renamed', $this->options);
            }
        }

        return $definition;
    }

    /**
     * The name of the table under test
     */
    public function table(): string
    {
        return (string) array_key_last($this->tables);
    }
}
