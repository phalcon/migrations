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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Dialect\PostgresqlDialect;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

use function addcslashes;
use function array_filter;
use function array_map;
use function array_values;
use function file_get_contents;
use function getenv;
use function glob;
use function ob_get_clean;
use function ob_start;
use function preg_match;
use function putenv;

/**
 * PostgreSQL shows a moment with a time zone in the time zone of the session, also in an expression. The
 * same moment in another time zone is the same expression.
 *
 * @see https://github.com/phalcon/migrations/issues/717
 */
final class Issue717Test extends AbstractPostgresqlTestCase
{
    private const NEW_YORK = "'2026-01-02 07:00:00-05'::timestamp with time zone";

    private const TABLE = 'issue_717';

    private const UTC = "'2026-01-02 12:00:00+00'::timestamp with time zone";

    private string|false $zone = false;

    protected function setUp(): void
    {
        $this->zone = getenv('PGTZ');
        parent::setUp();
        putenv('PGTZ=UTC');
    }

    protected function tearDown(): void
    {
        putenv($this->zone === false ? 'PGTZ' : 'PGTZ=' . $this->zone);
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string}> The key and the bound of the partition; the bound
     *                                                    has the same text in the file
     */
    public static function boundProvider(): array
    {
        return [
            'a moment'          => ['RANGE (z)', "FROM ('2026-01-02 12:00:00+00') TO ('2026-02-01 12:00:00+00')"],
            'a list, with NULL' => ['LIST (z)', "IN ('2026-01-02 12:00:00+00', NULL)"],
            'also a number'     => ['RANGE (id, z)', "FROM (1, '2026-01-02 12:00:00+00') TO (2, MINVALUE)"],
            'a text'            => ['LIST (c)', "IN ('2026-01-02 07:00:00-05')"],
            'also a text'       => ['RANGE (c, id)', "FROM ('2026-01-02 07:00:00-05', 1) TO ('2027', 1)"],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}> The expression of the file and of the live column
     */
    public static function otherExpressionProvider(): array
    {
        return [
            'another moment'    => ['(z > ' . self::NEW_YORK . ')', "(z > '2026-01-02 12:00:01+00'::timestamptz)"],
            'another precision' => [
                "(z > '2026-01-02 07:00:00-05'::timestamp(3) with time zone)",
                '(z > ' . self::UTC . ')',
            ],
            'a text'            => ["((c)::text = '2026-01-02 07:00:00-05'::text)", "(c = '2026-01-02 12:00:00+00')"],
            'a text with quotes' => [
                "((c)::text = 'x''2026-01-02 07:00:00-05''::timestamp with time zone'::text)",
                "(c = 'x''2026-01-02 12:00:00+00''::timestamp with time zone')",
            ],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}> The expression of the file and of the live column
     */
    public static function sameExpressionProvider(): array
    {
        return [
            'a moment'         => ['(z > ' . self::NEW_YORK . ')', '(z > ' . self::UTC . ')'],
            'with a precision' => [
                "(z > '2026-01-02 07:00:00.5-05'::timestamp(3) with time zone)",
                "(z > '2026-01-02 12:00:00.5+00'::timestamp(3) with time zone)",
            ],
            'two moments'      => [
                '((z > ' . self::NEW_YORK . ") AND (z < '2026-07-01 08:00:00-04'::timestamp with time zone))",
                '((z > ' . self::UTC . ") AND (z < '2026-07-01 12:00:00+00'::timestamp with time zone))",
            ],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}> The key and the bound of the partition; the bound
     *                                                    is the text of the server
     */
    public static function textBoundProvider(): array
    {
        return [
            'an enum'       => ['LIST (e)', "IN ('2026-01-02 07:00:00-05')"],
            'an expression' => [
                'RANGE (z, (lower(c)))',
                "FROM ('2026-01-02 07:00:00-05', '2026-01-02 07:00:00-05') TO ('2026-02-01 07:00:00-05', '2027')",
            ],
        ];
    }

    #[DataProvider('boundProvider')]
    public function testGenerateGivesTheBoundInUtc(string $key, string $bound): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INTEGER, z TIMESTAMPTZ, c VARCHAR(60)) PARTITION BY {$key}"
        );
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . '_p PARTITION OF ' . self::TABLE . " FOR VALUES {$bound}"
        );

        $file = $this->generateInTwoTimeZones(self::TABLE . '_p');

        $this->assertStringContainsString("'FOR VALUES " . addcslashes($bound, "'") . "'", $file);
    }

    public function testGenerateGivesTheExpressionInUtc(): void
    {
        $this->createTable('(z > ' . self::UTC . ')');
        $this->getPhalconDb()->execute(
            'ALTER TABLE ' . self::TABLE . ' ALTER COLUMN z SET DEFAULT (now() - (' . self::UTC . ' - now()))'
        );
        $this->getPhalconDb()->execute('CREATE INDEX issue_717_i ON ' . self::TABLE . ' ((z > ' . self::UTC . '))');

        $file = $this->generateInTwoTimeZones(self::TABLE);

        $this->assertStringContainsString("'default' => \"(now() - (" . self::UTC . ' - now()))"', $file);
        $this->assertStringContainsString("'generated' => \"(z > " . self::UTC . ')"', $file);
        $this->assertStringContainsString("new IndexExpression('(z > " . addcslashes(self::UTC, "'") . ")')", $file);
    }

    public function testGenerateGivesThePartitionKeyInUtc(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (z TIMESTAMPTZ) PARTITION BY LIST ((z > ' . self::UTC . '))'
        );

        $this->assertStringContainsString(
            "'LIST (((z > " . addcslashes(self::UTC, "'") . ")))'",
            $this->generateInTwoTimeZones(self::TABLE)
        );
    }

    #[DataProvider('otherExpressionProvider')]
    public function testMorphChangesAnotherExpression(string $file, string $live): void
    {
        $this->createTable($live);

        $this->assertCount(1, $this->morph($file));
    }

    public function testMorphChangesOnlyTheOtherAttributes(): void
    {
        $this->createTable('(z > ' . self::UTC . ')');

        $this->assertSame(
            ['ALTER TABLE "' . static::$defaultSchema . '"."' . self::TABLE . '" ALTER COLUMN "b" SET NOT NULL'],
            $this->morph('(z > ' . self::NEW_YORK . ')', ['notNull' => true])
        );
    }

    #[DataProvider('sameExpressionProvider')]
    public function testMorphKeepsTheSameExpression(string $file, string $live): void
    {
        $this->createTable($live);

        $this->assertSame([], $this->morph($file));
    }

    public function testMorphKeepsTheSameExpressionOfADefaultAndOfAnIndex(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (z TIMESTAMPTZ DEFAULT (now() - (' . self::UTC . ' - now())))'
        );
        $definition = [
            'columns' => [new Column('z', [
                'type'              => Column::TYPE_TIMESTAMPTZ,
                'default'           => '(now() - (' . self::NEW_YORK . ' - now()))',
                'defaultExpression' => true,
                'notNull'           => false,
            ])],
            'indexes' => [new Index('issue_717_i', [new IndexExpression('(z > ' . self::NEW_YORK . ')')])],
        ];

        // The first morph makes the index. It gives no line that each run makes the index again.
        ob_start();
        try {
            $first = $this->morphDefinition($definition);
        } finally {
            $output = (string) ob_get_clean();
        }

        $this->assertCount(1, $first);
        $this->assertStringNotContainsString('makes the index again', $output);
        $this->assertSame([], $this->morphDefinition($definition));
    }

    public function testNormalFormKeepsANumber(): void
    {
        $definition = ['type' => Column::TYPE_INTEGER, 'default' => 1, 'defaultExpression' => true];

        $this->assertSame(1, (new PostgresqlDialect())->normalizeColumn(new Column('n', $definition))->getDefault());
    }

    #[DataProvider('textBoundProvider')]
    public function testReadKeepsTheBoundOfAKeyWithAText(string $key, string $bound): void
    {
        $this->getPhalconDb()->execute("CREATE TYPE issue_717_e AS ENUM ('2026-01-02 07:00:00-05')");
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (z TIMESTAMPTZ, c VARCHAR(60), e issue_717_e) PARTITION BY {$key}"
        );
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . '_p PARTITION OF ' . self::TABLE . " FOR VALUES {$bound}"
        );
        putenv('PGTZ=America/New_York');
        Migration::setup(static::getMigrationsConfig());

        $options = Migration::getAdapter()->getTableOptions(static::$defaultSchema, self::TABLE . '_p');

        $this->assertSame('FOR VALUES ' . $bound, $options['PARTITION_BOUND']);
    }

    private function createTable(string $generated): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (z TIMESTAMPTZ, c VARCHAR(60),'
            . " b BOOLEAN GENERATED ALWAYS AS ({$generated}) STORED)"
        );
    }

    /**
     * The text of the file is the same in each time zone, so the second generate makes no version
     *
     * @return string The text of the file of the table
     */
    private function generateInTwoTimeZones(string $table): string
    {
        $dir = $this->getOutputDir('issue-717');
        foreach (['America/New_York', 'Asia/Kolkata'] as $zone) {
            putenv('PGTZ=' . $zone);
            ob_start();
            try {
                Migrations::generate([
                    'config'        => static::getMigrationsConfig(),
                    'migrationsDir' => $dir,
                    'tableName'     => $table,
                ]);
            } finally {
                ob_get_clean();
                Migrations::resetStorage();
            }
        }

        $this->assertSame(['1.0.0'], array_map('basename', (array) glob($dir . '/*')));

        return (string) file_get_contents($dir . '/1.0.0/' . $table . '.php');
    }

    /**
     * The morph of the test table with the generated column b
     *
     * @param array<string, mixed> $more
     *
     * @return list<string> The statements that change the table
     */
    private function morph(string $generated, array $more = []): array
    {
        return $this->morphDefinition(['columns' => [
            new Column('z', ['type' => Column::TYPE_TIMESTAMPTZ, 'notNull' => false]),
            new Column('c', ['type' => Column::TYPE_VARCHAR, 'size' => 60, 'notNull' => false]),
            new Column('b', $more + [
                'type'      => Column::TYPE_BOOLEAN,
                'notNull'   => false,
                'generated' => $generated,
                'stored'    => true,
            ]),
        ]]);
    }

    /**
     * @param array<string, mixed> $definition
     *
     * @return list<string> The statements that change the table
     */
    private function morphDefinition(array $definition): array
    {
        Migration::setup(static::getMigrationsConfig());
        $logged = [];
        Migration::getAdapter()->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });

        (new MigrationFake())->morphTable(self::TABLE, $definition);

        return array_values(array_filter(
            $logged,
            static fn (string $sql): bool => preg_match('/^(?:ALTER|CREATE|DROP)/', $sql) === 1
        ));
    }
}
