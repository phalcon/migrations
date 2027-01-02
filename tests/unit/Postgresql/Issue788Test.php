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

use Phalcon\Migrations\Db\Adapter\Postgresql;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use PHPUnit\Framework\Attributes\TestWith;

use function array_column;
use function array_shift;
use function copy;
use function file_get_contents;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function putenv;

/**
 * PostgreSQL 11, and a later version with extra_float_digits of 0 or less, shows a float with only a part of its
 * digits: the files of generate have them all. PGOPTIONS gives this setting to the connections of a test.
 *
 * @see https://github.com/phalcon/migrations/issues/788
 */
final class Issue788Test extends AbstractPostgresqlTestCase
{
    use VersionFilesTrait;

    /**
     * A default of another type, and a default that is not a number, do not change
     */
    public function testDefaultsKeepTheirValue(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE issue_788 (id INTEGER NOT NULL PRIMARY KEY,'
            . " d DOUBLE PRECISION DEFAULT '0.30000000000000004', m DOUBLE PRECISION DEFAULT '-9007199254740993',"
            . " r REAL DEFAULT '16777216', s DOUBLE PRECISION DEFAULT '0.1', n REAL DEFAULT 'NaN',"
            . " e DOUBLE PRECISION DEFAULT 0.30000000000000004, t TEXT DEFAULT '0.30', w DOUBLE PRECISION)"
        );
        $sql = 'SELECT float8send(d) || float8send(m) || float4send(r) || float8send(s) || float4send(n)'
            . " || float8send(e) || convert_to(t, 'UTF8') AS bytes, w FROM issue_788";
        $db->execute('INSERT INTO issue_788 (id) VALUES (1)');
        $values = $this->bytes($sql);

        $code = $this->generate(0);
        $db->execute('DROP TABLE issue_788');
        [, $error] = $this->runVersions();
        $db->execute('INSERT INTO issue_788 (id) VALUES (1)');

        $this->assertNull($error);
        $this->assertStringContainsString("'default' => \"0.30000000000000004\"", $code);
        $this->assertStringContainsString("'default' => \"0.1\"", $code);
        $this->assertSame($values, $this->bytes($sql));
    }

    /**
     * PostgreSQL 11 shows more digits than the value needs: a text with the same value stays
     */
    #[TestWith(['double precision', '0.3', '0.300000000000000044', '0.300000000000000044'])]
    #[TestWith(['double precision', '0.1', '0.100000000000000006', '0.1'])]
    #[TestWith(['double precision', 'NaN', 'NaN', 'NaN'])]
    #[TestWith(['real', '1.67772e+07', '16777216', '16777216'])]
    #[TestWith(['real', '0.1', '0.100000001', '0.1'])]
    public function testDefaultsOfPostgresql11(string $type, string $short, string $long, string $expected): void
    {
        $answer  = static fn (string $text): array => [[
            'name'                  => 'v',
            'type'                  => $type,
            'size'                  => null,
            'numeric_scale'         => null,
            'default_value'         => "'" . $text . "'::" . $type,
            'is_default_expression' => false,
            'is_numeric'            => 1,
            'is_not_null'           => 0,
            'comment'               => null,
            'is_first'              => 0,
            'is_primary'            => 0,
            'is_unsigned'           => 0,
            'is_auto_increment'     => 0,
            'extended'              => '',
            'on_update'             => '',
            'generation_expression' => null,
            'is_stored'             => null,
        ]];
        $answers = [$answer($short), $answer($long)];
        $adapter = new class ($this->getPhalconDb()->getConnection(), $answers) extends Postgresql {
            public function __construct(Connection $connection, private array $answers)
            {
                parent::__construct($connection);
            }

            public function fetchAll(string $sql, array $values = []): array
            {
                return array_shift($this->answers);
            }
        };

        $this->assertSame($expected, $adapter->listColumns('public', 'issue_788')['v']->getDefault());
    }

    /**
     * The same value with another text: the file keeps the text of the server
     */
    public function testDefaultWithTheSameValueKeepsItsText(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_788 (id INTEGER NOT NULL PRIMARY KEY,'
            . " d DOUBLE PRECISION DEFAULT '1000000000000', r REAL DEFAULT '10000')"
        );

        $code = $this->generate(-5);

        $this->assertStringContainsString("'default' => \"1e+12\"", $code);
        $this->assertStringContainsString("'default' => \"1e+04\"", $code);
    }

    /**
     * The bound of a partition, and a default that the attach copies from the partitioned table
     */
    public function testPartitionKeepsItsNumbers(): void
    {
        $db     = $this->getPhalconDb();
        $schema = $this->getDefaultSchema();
        $db->execute(
            "CREATE TABLE issue_788 (d DOUBLE PRECISION NOT NULL, v DOUBLE PRECISION DEFAULT '0.30000000000000004')"
            . ' PARTITION BY RANGE (d)'
        );
        $db->execute('CREATE TABLE issue_788_p (d DOUBLE PRECISION NOT NULL, v DOUBLE PRECISION)');
        $db->execute('SET extra_float_digits = 0');
        try {
            $db->attachPartition('issue_788_p', $schema, 'issue_788', 'FOR VALUES FROM (0.30000000000000004) TO (1)');
            $options = $db->getTableOptions($schema, 'issue_788_p');
        } finally {
            $db->execute('RESET extra_float_digits');
        }

        $db->execute('INSERT INTO issue_788_p (d) VALUES (0.5)');

        $this->assertSame("FOR VALUES FROM ('0.30000000000000004') TO ('1')", $options['PARTITION_BOUND']);
        $this->assertSame(
            $this->bytes('SELECT float8send(CAST(0.30000000000000004 AS DOUBLE PRECISION)) AS bytes'),
            $this->bytes('SELECT float8send(v) AS bytes FROM issue_788_p')
        );
    }

    /**
     * A second version with the same file changes no column
     */
    public function testRunOfTheSameFileChangesNoColumn(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_788 (id INTEGER NOT NULL PRIMARY KEY,'
            . " d DOUBLE PRECISION DEFAULT '0.30000000000000004', r REAL DEFAULT '16777216')"
        );
        $this->generate(0);
        mkdir($this->dir . '/1.0.1');
        copy($this->dir . '/1.0.0/issue_788.php', $this->dir . '/1.0.1/issue_788.php');

        [$output, $error] = $this->withDigits(0, fn (): array => $this->runVersions(['verbose' => true]));

        $this->assertNull($error);
        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('ALTER COLUMN', $output);
    }

    /**
     * A setting for one transaction does not become the setting of the session
     */
    public function testSettingOfATransactionEndsWithIt(): void
    {
        $db = $this->getPhalconDb();
        $db->execute("CREATE TABLE issue_788 (d DOUBLE PRECISION DEFAULT '0.30000000000000004')");
        $sql    = "SELECT current_setting('extra_float_digits') AS value";
        $before = $db->fetchOne($sql);

        $db->begin();
        $db->execute('SET LOCAL extra_float_digits = -3');
        $default = $db->listColumns($this->getDefaultSchema(), 'issue_788')['d']->getDefault();
        $local   = $db->fetchOne($sql);
        $db->commit();

        $this->assertSame('0.30000000000000004', $default);
        $this->assertSame(['value' => '-3'], $local);
        $this->assertSame($before, $db->fetchOne($sql));
    }

    public function testValuesKeepTheirDigits(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_788 (id INTEGER NOT NULL PRIMARY KEY, d DOUBLE PRECISION, r REAL)');
        $db->execute(
            'INSERT INTO issue_788 VALUES (1, 0.1, 0.1), (2, 0.30000000000000004, 16777216),'
            . " (3, 9007199254740992, 3.14159274), (4, '-Infinity', 'NaN'), (5, '-0', NULL)"
        );
        $sql    = 'SELECT float8send(d) || COALESCE(float4send(r), float4send(0)) AS bytes FROM issue_788 ORDER BY id';
        $values = $this->bytes($sql);

        $this->generate(0, 'always');
        $db->execute('DROP TABLE issue_788');
        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame($values, $this->bytes($sql));
    }

    /**
     * The bytes of the values: the server shows them with no setting
     *
     * @return string[]
     */
    private function bytes(string $sql): array
    {
        $rows = $this->getPhalconDb()->fetchAll("SELECT encode(bytes, 'hex') AS hex FROM (" . $sql . ') AS v');

        return array_column($rows, 'hex');
    }

    /**
     * The code of the file that generate writes, in a session with the setting
     */
    private function generate(int $digits, ?string $exportData = null): string
    {
        $this->withDigits($digits, function () use ($digits, $exportData): void {
            ob_start();
            try {
                Migrations::generate([
                    'config'        => static::getMigrationsConfig(),
                    'exportData'    => $exportData,
                    'migrationsDir' => [$this->dir],
                    'tableName'     => 'issue_788',
                    'version'       => '1.0.0',
                ]);
            } finally {
                ob_end_clean();
            }

            // The setting of before is there again
            $this->assertSame((string) $digits, $this->setting());
        });

        return (string) file_get_contents($this->dir . '/1.0.0/issue_788.php');
    }

    private function setting(): mixed
    {
        return Migration::getAdapter()->fetchOne("SELECT current_setting('extra_float_digits') AS value")['value'];
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    private function withDigits(int $digits, callable $callback): mixed
    {
        putenv('PGOPTIONS=-c extra_float_digits=' . $digits);
        try {
            return $callback();
        } finally {
            putenv('PGOPTIONS');
        }
    }
}
