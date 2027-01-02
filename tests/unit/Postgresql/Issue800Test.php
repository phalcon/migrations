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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

use function copy;
use function mkdir;
use function ob_get_clean;
use function ob_start;

/**
 * PostgreSQL gives a list on a VARCHAR column with one cast, and after a round trip with a cast for each value
 *
 * @see https://github.com/phalcon/migrations/issues/800
 */
final class Issue800Test extends AbstractPostgresqlTestCase
{
    use VersionFilesTrait;

    /**
     * @return array<string, array{string}>
     */
    public static function tableProvider(): array
    {
        return [
            'a generated column' => [
                "(id INT PRIMARY KEY, note VARCHAR(20), ok BOOLEAN GENERATED ALWAYS AS (note IN ('a', 'b')) STORED)",
            ],
            'no list, a CASE'    => [
                '(id INT PRIMARY KEY, note VARCHAR(20), ok INT GENERATED ALWAYS AS'
                . " (CASE WHEN note NOT IN ('it''s, (x)]', '\\', NULL) THEN 1 ELSE 0 END) STORED)",
            ],
            'casts in a list'    => [
                '(id INT PRIMARY KEY, note VARCHAR(20), ok BOOLEAN GENERATED ALWAYS AS'
                . " (note IN ('a'::varchar(5), 'b'::text::varchar) OR note IN ('c', 'd')) VIRTUAL)",
            ],
            'a default'          => [
                "(id INT PRIMARY KEY, ok BOOLEAN DEFAULT ('a'::varchar IN ('a', 'b')))",
            ],
            'a partition key'    => [
                "(id INT, note VARCHAR(20)) PARTITION BY LIST ((note IN ('a', 'b')))",
            ],
        ];
    }

    /**
     * In a database that the run made, generate finds no change, and the next version changes nothing
     */
    #[DataProvider('tableProvider')]
    public function testNewDatabaseAgreesWithTheFile(string $table): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE issue_800 ' . $table);
        $this->generate('1.0.0');
        $this->getPhalconDb()->execute('DROP TABLE issue_800');
        [, $error] = $this->runVersions();
        $this->assertNull($error);

        $this->assertStringContainsString('Nothing to generate', $this->generate('1.0.1'));

        mkdir($this->dir . '/1.0.2');
        copy($this->dir . '/1.0.0/issue_800.php', $this->dir . '/1.0.2/issue_800.php');
        [$output, $error] = $this->runVersions(['verbose' => true]);

        $this->assertNull($error);
        $this->assertStringContainsString('1.0.2 was successfully migrated', $output);
        $this->assertStringNotContainsString('ALTER TABLE', $output);
    }

    private function generate(string $version): string
    {
        Migrations::resetStorage();
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$this->dir],
                'tableName'     => 'issue_800',
                'version'       => $version,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }
}
