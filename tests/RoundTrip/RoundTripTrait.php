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

use Closure;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Dialect\DialectFactory;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\KeyDiff;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Version\IncrementalItem;
use PHPUnit\Framework\Attributes\DataProvider;
use Throwable;

use function array_fill;
use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function array_unique;
use function array_values;
use function count;
use function dirname;
use function explode;
use function file_put_contents;
use function implode;
use function in_array;
use function is_file;
use function is_numeric;
use function is_resource;
use function ltrim;
use function preg_grep;
use function sprintf;
use function str_contains;
use function str_starts_with;
use function stream_get_contents;
use function strtoupper;
use function unlink;
use function var_export;

/**
 * The round-trip contract of the morph, for each database (#341):
 *
 * - S: a second morph with the same definition sends no change;
 * - G: the file of generate() sends no change;
 * - R: a rename of a column keeps the data (the column cases).
 *
 * A known failure is skipped with its issues. A listed case that passes fails
 * the test, so that the fix removes it from the list.
 *
 * @see https://github.com/phalcon/migrations/issues/341
 */
trait RoundTripTrait
{
    private string $dir = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // The record has the steps of the last run of the class only
        $file = self::recordFile();
        if (is_file($file)) {
            unlink($file);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->getOutputDir('round-trip');
        // No static state of an earlier test (the namespace, skipAI)
        Migration::reset();
        Migration::setup(static::getMigrationsConfig());
        Migration::setMigrationPath($this->dir);
    }

    protected function tearDown(): void
    {
        Migration::getAdapter()->getConnection()->setLogger(null);
        $this->removeDir($this->dir);

        parent::tearDown();
    }

    /**
     * @return array<string, array{RoundTripCase}>
     */
    public static function caseProvider(): array
    {
        $cases = [];
        foreach (array_merge(self::commonCases(), static::databaseCases()) as $name => $case) {
            $cases[$name] = [$case];
        }

        return $cases;
    }

    /**
     * @return array<string, array{RoundTripCase}>
     */
    public static function columnCaseProvider(): array
    {
        return array_filter(
            self::caseProvider(),
            fn (array $data): bool => $data[0]->column !== null
        );
    }

    /**
     * The column cases of the three databases
     *
     * @return array<string, RoundTripCase>
     */
    private static function columnCases(): array
    {
        // One case for each type: the sample value of the step R
        $samples = [
            Column::TYPE_BIGINTEGER    => 9000000000,
            Column::TYPE_BIT           => 1,
            Column::TYPE_BLOB          => 'abc',
            Column::TYPE_BOOLEAN       => 1,
            Column::TYPE_CHAR          => 'abc',
            Column::TYPE_DATE          => '2026-12-02',
            Column::TYPE_DATETIME      => '2026-12-02 10:20:30',
            Column::TYPE_DECIMAL       => '12.34',
            Column::TYPE_DOUBLE        => 1.5,
            Column::TYPE_ENUM          => 'b',
            Column::TYPE_FLOAT         => 1.5,
            Column::TYPE_INTEGER       => 5,
            Column::TYPE_JSON          => '{"a": 1}',
            Column::TYPE_JSONB         => '{"a": 1}',
            Column::TYPE_LONGBLOB      => 'abc',
            Column::TYPE_LONGTEXT      => 'abc',
            Column::TYPE_MEDIUMBLOB    => 'abc',
            Column::TYPE_MEDIUMINTEGER => 5,
            Column::TYPE_MEDIUMTEXT    => 'abc',
            Column::TYPE_SMALLINTEGER  => 5,
            Column::TYPE_TEXT          => 'abc',
            Column::TYPE_TIME          => '10:20:30',
            Column::TYPE_TIMESTAMP     => '2026-12-02 10:20:30',
            Column::TYPE_TINYBLOB      => 'abc',
            Column::TYPE_TINYINTEGER   => 5,
            Column::TYPE_TINYTEXT      => 'abc',
            Column::TYPE_VARCHAR       => 'abc',
        ];
        $more = [
            Column::TYPE_CHAR    => ['size' => 10],
            Column::TYPE_DECIMAL => ['size' => 10, 'scale' => 2],
            Column::TYPE_ENUM    => ['options' => ['a', 'b', 'c']],
            Column::TYPE_VARCHAR => ['size' => 255],
        ];

        $cases = [];
        foreach ($samples as $type => $sample) {
            $options      = ['type' => $type, 'notNull' => true] + ($more[$type] ?? []);
            $cases[$type] = RoundTripCase::column($type, $options, $sample);
        }

        $time    = '2026-12-02 10:20:30';
        $integer = ['type' => Column::TYPE_INTEGER];
        $varchar = ['type' => Column::TYPE_VARCHAR, 'size' => 32];
        $autoId  = [
            'type'          => Column::TYPE_INTEGER,
            'notNull'       => true,
            'primary'       => true,
            'autoIncrement' => true,
        ];

        return $cases + [
            'not_null_false'            => RoundTripCase::column(
                'not_null_false',
                $integer + ['notNull' => false],
                5
            ),
            'default_text'              => RoundTripCase::column(
                'default_text',
                $varchar + ['notNull' => true, 'default' => 'none'],
                'abc'
            ),
            'default_numeric_text'      => RoundTripCase::column(
                'default_numeric_text',
                $integer + ['notNull' => true, 'default' => '0'],
                5
            ),
            'default_null'              => RoundTripCase::column(
                'default_null',
                $varchar + ['notNull' => false, 'default' => null],
                'abc'
            ),
            'default_current_timestamp' => RoundTripCase::column(
                'default_current_timestamp',
                ['type' => Column::TYPE_TIMESTAMP, 'notNull' => true, 'default' => 'CURRENT_TIMESTAMP'],
                $time
            ),
            // A text, not the function (#402)
            'default_text_current_timestamp' => RoundTripCase::column(
                'default_text_current_timestamp',
                $varchar + ['notNull' => true, 'default' => 'Not CURRENT_TIMESTAMP'],
                'abc'
            ),
            'datetime_precision'        => RoundTripCase::column(
                'datetime_precision',
                ['type' => Column::TYPE_DATETIME, 'notNull' => true, 'size' => 3],
                $time . '.123'
            ),
            'time_precision'            => RoundTripCase::column(
                'time_precision',
                ['type' => Column::TYPE_TIME, 'notNull' => true, 'size' => 3],
                '10:20:30.123'
            ),
            'timestamp_precision'       => RoundTripCase::column(
                'timestamp_precision',
                ['type' => Column::TYPE_TIMESTAMP, 'notNull' => true, 'size' => 3],
                $time . '.123'
            ),
            // MySQL: the AUTO_INCREMENT column must be the key, so the column under test is "id"
            'auto_increment'            => new RoundTripCase(
                [
                    'rt_auto_increment' => [
                        'columns' => [
                            new Column('id', $autoId),
                            new Column('label', ['type' => Column::TYPE_VARCHAR, 'size' => 20]),
                        ],
                    ],
                ],
                'id',
                $autoId,
                ['label' => 'a']
            ),
        ];
    }

    /**
     * The cases of the three databases. A class can replace a case with a case
     * of the same name.
     *
     * @return array<string, RoundTripCase>
     */
    private static function commonCases(): array
    {
        return array_merge(self::columnCases(), self::foreignKeyCases(), self::indexCases());
    }

    /**
     * One line for each attribute that differs: "<getter>: <file>, read: <read>".
     * The name and the position are not compared: the place of a column comes
     * from the table, and the pairing checks it. A default compares by value,
     * as the morph does.
     *
     * @return list<string>
     */
    private static function differences(Column $file, Column $read): array
    {
        $getters = [
            'getComment',
            'getDefault',
            'getOnUpdate',
            'getOptions',
            'getScale',
            'getSize',
            'getType',
            'hasDefault',
            'isAutoIncrement',
            'isDefaultExpression',
            'isNotNull',
            'isPrimary',
            'isUnsigned',
        ];

        $lines = [];
        foreach ($getters as $getter) {
            $first  = $file->$getter();
            $second = $read->$getter();
            $same   = is_numeric($first) && is_numeric($second)
                ? (float) $first === (float) $second
                : $first === $second;
            if (!$same) {
                $lines[] = $getter . ': ' . var_export($first, true) . ', read: ' . var_export($second, true);
            }
        }

        return $lines;
    }

    /**
     * An index case of a database: the table rt_<name> with the columns id and email, and the
     * index rt_<name>_email with the parts and the condition (#747), in the texts that the
     * database gives (#410)
     *
     * @param array<string|IndexExpression> $parts
     */
    private static function expressionIndexCase(
        string $name,
        Column $email,
        array $parts,
        string $type = '',
        string $where = ''
    ): RoundTripCase {
        return new RoundTripCase([
            'rt_' . $name => [
                'columns' => [
                    new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                    $email,
                ],
                'indexes' => [new Index('rt_' . $name . '_email', $parts, $type, where: $where)],
            ],
        ]);
    }

    /**
     * The foreign key cases of the three databases: the parent first, then the
     * child (the table under test)
     *
     * @return array<string, RoundTripCase>
     */
    private static function foreignKeyCases(): array
    {
        $id    = new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]);
        $int   = static fn (string $name, bool $notNull = true): Column => new Column(
            $name,
            ['type' => Column::TYPE_INTEGER, 'notNull' => $notNull]
        );
        $child = static fn (string $name, array $columns, array $reference): array => [
            'columns'    => array_merge([$id], $columns),
            'references' => [new Reference('fk_rt_' . $name, $reference)],
        ];
        $one   = static fn (
            string $name,
            array $actions = [],
            bool $notNull = true
        ): RoundTripCase => new RoundTripCase([
            'rt_' . $name . '_parent' => ['columns' => [$id]],
            'rt_' . $name             => $child(
                $name,
                [$int('parent_id', $notNull)],
                [
                    'referencedTable'   => 'rt_' . $name . '_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                ] + $actions
            ),
        ]);

        return [
            'fk_cascade_restrict' => $one('fk_cascade_restrict', ['onDelete' => 'CASCADE', 'onUpdate' => 'RESTRICT']),
            'fk_one'              => $one('fk_one'),
            'fk_set_null'         => $one('fk_set_null', ['onDelete' => 'SET NULL'], false),
            // MySQL 8.4: the referenced columns must be a full primary or unique key
            'fk_two_columns'      => new RoundTripCase([
                'rt_fk_two_columns_parent' => [
                    'columns' => [$int('a'), $int('b')],
                    'indexes' => [new Index('PRIMARY', ['a', 'b'], Index::TYPE_PRIMARY)],
                ],
                'rt_fk_two_columns'        => $child(
                    'fk_two_columns',
                    [$int('parent_a'), $int('parent_b')],
                    [
                        'referencedTable'   => 'rt_fk_two_columns_parent',
                        'columns'           => ['parent_a', 'parent_b'],
                        'referencedColumns' => ['a', 'b'],
                    ]
                ),
            ]),
            // A list of indexes without the index that MySQL makes for the foreign key (#405)
            'fk_with_index_list'  => new RoundTripCase([
                'rt_fk_with_index_list_parent' => ['columns' => [$id]],
                'rt_fk_with_index_list'        => $child('fk_with_index_list', [$int('parent_id')], [
                    'referencedTable'   => 'rt_fk_with_index_list_parent',
                    'columns'           => ['parent_id'],
                    'referencedColumns' => ['id'],
                ]) + ['indexes' => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY)]],
            ]),
        ];
    }

    /**
     * The index cases of the three databases. The morph drops each index that
     * the file does not list.
     *
     * @return array<string, RoundTripCase>
     */
    private static function indexCases(): array
    {
        $table = static fn (string $name, array $columns, array $indexes): RoundTripCase => new RoundTripCase([
            $name => [
                'columns' => array_map(
                    fn (string $column): Column => new Column(
                        $column,
                        ['type' => Column::TYPE_INTEGER, 'notNull' => true]
                    ),
                    $columns
                ),
                'indexes' => $indexes,
            ],
        ]);

        return [
            'index_one'                      => $table(
                'rt_index_one',
                ['id', 'code'],
                [new Index('rt_index_one_code', ['code'])]
            ),
            'index_primary_column_and_other' => $table(
                'rt_index_primary_column_and_other',
                ['id', 'code'],
                [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY), new Index('rt_index_pk_other', ['id', 'code'])]
            ),
            // Not the order of the table (#308, #393)
            'index_two_columns'              => $table(
                'rt_index_two_columns',
                ['id', 'a', 'b'],
                [new Index('rt_index_two_columns_ba', ['b', 'a'])]
            ),
            'index_unique'                   => $table(
                'rt_index_unique',
                ['id', 'code'],
                [new Index('rt_index_unique_code', ['code'], Index::TYPE_UNIQUE)]
            ),
            'primary_named_primary'          => $table(
                'rt_primary_named_primary',
                ['id', 'title'],
                [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY)]
            ),
            // The primary key of the column flags and a list of other indexes (#406)
            'primary_column_flag_with_index' => new RoundTripCase([
                'rt_primary_column_flag_with_index' => [
                    'columns' => [
                        new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
                        new Column('code', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                    ],
                    'indexes' => [new Index('rt_pcf_code', ['code'])],
                ],
            ]),
            // Not the order of the table (#286, #393)
            'primary_two_columns'            => $table(
                'rt_primary_two_columns',
                ['a', 'b'],
                [new Index('PRIMARY', ['b', 'a'], Index::TYPE_PRIMARY)]
            ),
        ];
    }

    /**
     * One line for each file index that the read does not have, or that
     * differs: "index <name>: <getter>: <file>, read: <read>"
     *
     * @param Index[]  $fileIndexes
     * @param Column[] $fileColumns
     * @param Index[]  $readIndexes
     *
     * @return list<string>
     */
    private static function indexDifferences(
        DialectInterface $dialect,
        array $fileIndexes,
        array $fileColumns,
        array $readIndexes
    ): array {
        $read = [];
        foreach ($readIndexes as $index) {
            $normal = $dialect->normalizeIndex($index);
            if ($normal !== null) {
                $read[$normal->getName()] = $normal;
            }
        }

        $file = [KeyDiff::filePrimaryKey($dialect, $fileIndexes, $fileColumns), ...$fileIndexes];
        $lines = [];
        foreach ($file as $index) {
            $normal = $index === null ? null : $dialect->normalizeIndex($index);
            if ($normal === null) {
                continue;
            }

            $name = $normal->getName();
            if (!isset($read[$name])) {
                $lines[] = 'index ' . $name . ': not in the read';
                continue;
            }

            foreach (['getColumns', 'getType'] as $getter) {
                // An expression part is an object: the compare is by its text (#410)
                $same = $getter === 'getColumns'
                    ? $normal->hasSameParts($read[$name])
                    : $normal->$getter() === $read[$name]->$getter();
                if (!$same) {
                    $lines[] = 'index ' . $name . ': ' . $getter . ': ' . var_export($normal->$getter(), true)
                        . ', read: ' . var_export($read[$name]->$getter(), true);
                }
            }
        }

        return array_values(array_unique($lines));
    }

    /**
     * A read: SELECT, SHOW, or PRAGMA with no "="
     */
    private static function isRead(string $sql): bool
    {
        $sql = strtoupper(ltrim($sql));

        return str_starts_with($sql, 'SELECT')
            || str_starts_with($sql, 'SHOW')
            || (str_starts_with($sql, 'PRAGMA') && !str_contains($sql, '='));
    }

    /**
     * The line of a failure message that has the text of a known failure: the
     * skip line shows the cause
     */
    private static function lineWith(string $message, string $text): string
    {
        $lines = explode("\n", $message);
        foreach ($lines as $line) {
            if (str_contains($line, $text)) {
                return $line;
            }
        }

        // A text with a new line
        return $lines[0];
    }

    /**
     * The record file of the class: one JSON line for each step
     */
    private static function recordFile(): string
    {
        return dirname(__DIR__) . '/_output/round-trip/' . static::getMigrationsConfig()->adapter . '.jsonl';
    }

    /**
     * One line for each file foreign key that the read does not have, or that
     * differs: "foreign key <name>: <getter>: <file>, read: <read>". A key
     * with no normal name (SQLite) pairs by the whole form.
     *
     * @param Reference[] $fileReferences
     * @param Reference[] $readReferences
     *
     * @return list<string>
     */
    private static function referenceDifferences(
        DialectInterface $dialect,
        string $schema,
        array $fileReferences,
        array $readReferences
    ): array {
        $getters = [
            'getReferencedSchema',
            'getReferencedTable',
            'getColumns',
            'getReferencedColumns',
            'getOnDelete',
            'getOnUpdate',
        ];
        $form    = static function (Reference $reference) use ($getters): array {
            $values = [];
            foreach ($getters as $getter) {
                $values[$getter] = $reference->$getter();
            }

            return $values;
        };

        $read = array_map(
            static fn (Reference $reference): Reference => $dialect->normalizeReference($reference, $schema),
            array_values($readReferences)
        );
        $lines = [];
        foreach ($fileReferences as $reference) {
            $normal = $dialect->normalizeReference($reference, $schema);
            $name   = $normal->getName();
            $pair   = null;
            foreach ($read as $candidate) {
                $match = $name === '' ? $form($candidate) === $form($normal) : $candidate->getName() === $name;
                $pair  = $match ? $candidate : $pair;
            }

            $label = 'foreign key ' . ($name === '' ? 'to ' . $normal->getReferencedTable() : $name);
            if ($pair === null) {
                $lines[] = $label . ': not in the read';
                continue;
            }

            foreach ($form($normal) as $getter => $value) {
                if ($value !== $form($pair)[$getter]) {
                    $lines[] = $label . ': ' . $getter . ': ' . var_export($value, true)
                        . ', read: ' . var_export($form($pair)[$getter], true);
                }
            }
        }

        return $lines;
    }

    /**
     * The logger sees the writes of the morph: a changed definition sends a
     * change
     */
    public function testChangedDefinitionSendsChange(): void
    {
        $case = RoundTripCase::column('control', ['type' => Column::TYPE_INTEGER, 'notNull' => true], 5);
        $this->makeTables($case);
        $changed              = $case->tables[$case->table()];
        $changed['columns'][] = new Column('extra', ['type' => Column::TYPE_INTEGER]);

        $writes = $this->writes(fn () => $this->morph($case->table(), $changed));

        $this->assertNotSame([], $writes);
    }

    #[DataProvider('caseProvider')]
    public function testGeneratedFileSendsNoChange(RoundTripCase $case): void
    {
        $this->runStep('G', $case, function () use ($case): void {
            $code = Migration::generate(new IncrementalItem('1.0.0'), $case->table());
            // A path for each database and case: an included file is never written two times
            $file = $this->dir . '/' . Migration::getAdapter()->getConnection()->getDriverName()
                . '-' . $this->dataName() . '.php';
            file_put_contents($file, $code);
            $migration = include $file;

            $this->assertNoWrites($this->writes(fn () => $migration->morph()));
        });
    }

    /**
     * Each known failure names a step and a case of this class, one or more
     * issues, and a text
     */
    public function testKnownFailuresNameRealCases(): void
    {
        $cases  = self::caseProvider();
        $errors = [];
        foreach (static::knownFailures() as $key => $entry) {
            [$step, $name] = explode(':', $key, 2) + [1 => ''];
            if (!in_array($step, ['G', 'K', 'N', 'R', 'S'], true) || !isset($cases[$name])) {
                $errors[] = $key . ': no such step or case';
            } elseif (in_array($step, ['N', 'R'], true) && $cases[$name][0]->column === null) {
                $errors[] = $key . ': the steps N and R are only for a column case';
            }

            if ($entry['issues'] === [] || preg_grep('/^#\d+$/', $entry['issues'], PREG_GREP_INVERT) !== []) {
                $errors[] = $key . ': the issues must be one or more #<number>';
            }

            if ($entry['text'] === '') {
                $errors[] = $key . ': the text is empty';
            }

            if (($entry['cause'] ?? '') === '') {
                $errors[] = $key . ': the cause is empty';
            }
        }

        $this->assertSame([], $errors);
    }

    /**
     * The step N: the normal form of the file column equals the normal form of
     * the column that the database gives back, and the normal form is stable
     */
    #[DataProvider('columnCaseProvider')]
    public function testReadEqualsTheFile(RoundTripCase $case): void
    {
        $this->runStep('N', $case, function () use ($case): void {
            $dialect = DialectFactory::create((string) static::getMigrationsConfig()->adapter);
            $name    = (string) $case->column;
            $file    = null;
            foreach ($case->tables[$case->table()]['columns'] as $column) {
                if ($column->getName() === $name) {
                    $file = $column;
                }
            }

            $read        = Migration::getAdapter()->listColumns(Migration::getSchema() ?? '', $case->table())[$name];
            $normal      = $dialect->normalizeColumn($read);
            $differences = self::differences($dialect->normalizeColumn($file), $normal);
            $this->assertSame([], $differences, implode("\n", $differences));

            $unstable = self::differences($dialect->normalizeColumn($normal), $normal);
            $this->assertSame([], $unstable, 'The normal form is not stable: ' . implode("\n", $unstable));
        });
    }

    /**
     * The step K: the normal form of each key of the file (the primary key,
     * also of the column flags, the indexes and the foreign keys) equals the
     * normal form of a key that the database gives back (#393)
     */
    #[DataProvider('caseProvider')]
    public function testReadKeysEqualTheFile(RoundTripCase $case): void
    {
        $this->runStep('K', $case, function () use ($case): void {
            $dialect    = DialectFactory::create((string) static::getMigrationsConfig()->adapter);
            $adapter    = Migration::getAdapter();
            $schema     = Migration::getSchema() ?? '';
            $table      = $case->table();
            $definition = $case->tables[$table];

            $differences = array_merge(
                self::indexDifferences(
                    $dialect,
                    $definition['indexes'] ?? [],
                    $definition['columns'],
                    $adapter->listIndexes($schema, $table)
                ),
                self::referenceDifferences(
                    $dialect,
                    $schema,
                    $definition['references'] ?? [],
                    $adapter->listReferences($schema, $table)
                )
            );
            $this->assertSame([], $differences, implode("\n", $differences));
        });
    }

    #[DataProvider('columnCaseProvider')]
    public function testRenameKeepsTheData(RoundTripCase $case): void
    {
        $this->runStep('R', $case, function () use ($case): void {
            $column = (string) $case->column;
            $this->insertCaseRow($case->table(), $case->row);
            $before = $this->readValue($case->table(), $column);
            $this->assertNotNull($before, 'The row of the step R has no value to compare');

            $writes = $this->writes(fn () => $this->morph($case->table(), $case->renamed()));
            // The statements of the rename: a known failure can name the statement that lost the data
            $message = implode("\n", $writes);

            $columns = Migration::getAdapter()->listColumns(Migration::getSchema() ?? '', $case->table());
            $this->assertArrayHasKey($column . '_renamed', $columns, $message);
            $this->assertArrayNotHasKey($column, $columns, $message);
            $this->assertSame($before, $this->readValue($case->table(), $column . '_renamed'), $message);
        });
    }

    #[DataProvider('caseProvider')]
    public function testSecondMorphSendsNoChange(RoundTripCase $case): void
    {
        $this->runStep('S', $case, function () use ($case): void {
            $table = $case->table();

            $this->assertNoWrites($this->writes(fn () => $this->morph($table, $case->tables[$table])));
        });
    }

    /**
     * The cases of one database
     *
     * @return array<string, RoundTripCase>
     */
    abstract protected static function databaseCases(): array;

    /**
     * The known failures. The key is "<step>:<case>". The value has the issues,
     * a part of the failure message (on any line of the message) and the cause.
     *
     * @return array<string, array{issues: list<string>, text: string, cause: string}>
     */
    abstract protected static function knownFailures(): array;

    /**
     * @param list<string> $writes
     */
    private function assertNoWrites(array $writes): void
    {
        // The message lists the statements: the first line of a failure is the first write
        $this->assertSame([], $writes, implode("\n", $writes));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function insertCaseRow(string $table, array $row): void
    {
        $connection = Migration::getAdapter()->getConnection();
        $columns    = array_map(fn (string $name): string => $connection->quoteIdentifier($name), array_keys($row));

        Migration::getAdapter()->execute(
            sprintf(
                'INSERT INTO %s (%s) VALUES (%s)',
                $this->tableName($table),
                implode(', ', $columns),
                implode(', ', array_fill(0, count($row), '?'))
            ),
            array_values($row)
        );
    }

    private function makeTables(RoundTripCase $case): void
    {
        foreach ($case->before as $sql) {
            Migration::getAdapter()->execute($sql);
        }

        foreach ($case->tables as $table => $definition) {
            $this->morph($table, $definition);
        }
    }

    /**
     * @param array<string, mixed> $definition
     */
    private function morph(string $table, array $definition): void
    {
        (new MigrationFake())->morphTable($table, $definition);
    }

    private function readValue(string $table, string $column): mixed
    {
        $quoted = Migration::getAdapter()->getConnection()->quoteIdentifier($column);
        $value  = Migration::getAdapter()->fetchOne(
            sprintf('SELECT %s FROM %s', $quoted, $this->tableName($table))
        )[$column] ?? null;

        // PostgreSQL gives a BYTEA value as a stream
        return is_resource($value) ? stream_get_contents($value) : $value;
    }

    /**
     * Runs a step of a case. The tables of the case are made in the step, so
     * that a failed CREATE is a failure of each step.
     */
    private function runStep(string $step, RoundTripCase $case, Closure $body): void
    {
        $key   = $step . ':' . $this->dataName();
        $entry = static::knownFailures()[$key] ?? null;
        $failure = null;
        try {
            $this->makeTables($case);
            $body();
        } catch (Throwable $exception) {
            $failure = $exception;
        } finally {
            foreach ($case->after as $sql) {
                Migration::getAdapter()->execute($sql);
            }
        }

        // The full failure message, also of a listed failure (composer round-trip-report)
        RoundTripReport::append(self::recordFile(), [
            'key'     => $key,
            'result'  => $failure === null ? 'pass' : 'fail',
            'message' => $failure?->getMessage(),
            'entry'   => $entry,
        ]);

        // Outside the try: the wrapper does not catch its own result
        if ($failure !== null) {
            if ($entry === null || !str_contains($failure->getMessage(), $entry['text'])) {
                throw $failure;
            }

            $this->markTestSkipped(
                implode(', ', $entry['issues']) . ': ' . self::lineWith($failure->getMessage(), $entry['text'])
            );
        }

        if ($entry !== null) {
            $this->fail(implode(', ', $entry['issues']) . ' now passes: remove ' . $key . ' from the known failures');
        }
    }

    private function tableName(string $table): string
    {
        $connection = Migration::getAdapter()->getConnection();
        $schema     = (string) Migration::getSchema();
        $prefix     = $schema === '' ? '' : $connection->quoteIdentifier($schema) . '.';

        return $prefix . $connection->quoteIdentifier($table);
    }

    /**
     * The statements of the action that are not a read
     *
     * @return list<string>
     */
    private function writes(Closure $action): array
    {
        $statements = [];
        $connection = Migration::getAdapter()->getConnection();
        $connection->setLogger(function (string $sql) use (&$statements): void {
            $statements[] = $sql;
        });
        try {
            $action();
        } finally {
            $connection->setLogger(null);
        }

        return array_values(array_filter($statements, fn (string $sql): bool => !self::isRead($sql)));
    }
}
