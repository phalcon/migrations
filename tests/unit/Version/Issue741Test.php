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

namespace Phalcon\Migrations\Tests\Unit\Version;

use PDO;
use Phalcon\Migrations\Exception\CannotReadFile;
use Phalcon\Migrations\Exception\CannotWriteFile;
use Phalcon\Migrations\Exception\DatabaseError;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Tests\Fakes\Utils\FakeFullDiskWrapper;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionClass;

use function array_keys;
use function chmod;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function function_exists;
use function is_link;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function posix_geteuid;
use function str_contains;
use function str_replace;
use function stream_wrapper_register;
use function stream_wrapper_unregister;
use function strlen;
use function symlink;
use function unlink;

/**
 * An action that cannot write the file log stops, and the log keeps its versions
 *
 * @see https://github.com/phalcon/migrations/issues/741
 */
final class Issue741Test extends AbstractTestCase
{
    private const MESSAGE = 'Version 1.0.1 changed the database, but the log does not have the change. Before you run'
        . ' again, correct the log: add the version after a run, or remove it after a rollback.';

    private string $dir = '';

    private string $log = '';

    private string $output = '';

    /**
     * Two versions: each one adds its row, and the rollback deletes the row
     */
    protected function setUp(): void
    {
        parent::setUp();

        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
        Migrations::resetStorage();
        $this->dir = $this->getOutputDir('issue-741');
        $this->log = $this->dir . '/log';
        foreach ([1, 2] as $id) {
            mkdir($this->dir . '/migrations/1.0.' . $id, 0755, true);
            file_put_contents(
                $this->dir . '/migrations/1.0.' . $id . '/items.php',
                <<<PHP
                    <?php

                    use Phalcon\Migrations\Db\Column;
                    use Phalcon\Migrations\Mvc\Model\Migration;

                    return new class extends Migration {
                        public function morph(): void
                        {
                            \$this->morphTable('items', [
                                'columns' => [new Column('id', ['type' => Column::TYPE_INTEGER])],
                            ]);
                        }

                        public function up(): void
                        {
                            \$this->getConnection()->execute('INSERT INTO items VALUES ($id)');
                        }

                        public function down(): void
                        {
                            \$this->getConnection()->execute('DELETE FROM items WHERE id = $id');
                        }
                    };
                    PHP
            );
        }
    }

    protected function tearDown(): void
    {
        // The link, not the device
        if (is_link($this->log)) {
            unlink($this->log);
        }

        Migrations::resetStorage();

        parent::tearDown();
    }

    public function testActionsThatChangeNothingOnlyReadTheLog(): void
    {
        $this->run2Versions();
        $this->makeReadOnly();

        $this->assertStringContainsString('Everything is up to date', $this->act('run'));
        $this->assertStringContainsString('1.0.2', $this->act('listAll'));
        $this->assertStringContainsString('1.0.2', $this->act('run', ['dry' => true, 'version' => '1.0.1']));
        $this->assertStringContainsString('was deleted', $this->act('clean', ['data-only' => true]));
    }

    public function testCleanOfOneTableDoesNotWriteTheLog(): void
    {
        $this->run2Versions();
        $this->makeReadOnly();

        $this->assertStringContainsString('was dropped', $this->act('clean', ['tableName' => 'items']));
    }

    public function testCleanStopsBeforeTheDrop(): void
    {
        $this->run2Versions();
        $this->makeReadOnly();

        $this->assertStop('clean', [], 'Permission denied');

        $this->assertSame([1, 2], $this->rows());
    }

    public function testRollbackStopsBeforeTheChange(): void
    {
        $this->run2Versions();
        $this->makeReadOnly();

        $this->assertStop('run', ['version' => '1.0.1'], 'Permission denied');

        $this->assertSame([1, 2], $this->rows());
    }

    public function testRollbackWritesAShorterLog(): void
    {
        $this->run2Versions();

        $this->act('run', ['version' => '1.0.1']);

        $this->assertSame('1.0.1', file_get_contents($this->log));
    }

    /**
     * The system refuses the write after the commit: the message tells the state of the version
     */
    public function testRunOnAFullDiskStops(): void
    {
        symlink('/dev/full', $this->log);

        $output = $this->assertStop(
            'run',
            [],
            'Write of 5 bytes failed with errno=28 No space left on device'
        );

        $this->assertStringContainsString(self::MESSAGE, $output);
        $this->assertStringNotContainsString('successfully', $output);
        $this->assertSame([1], $this->rows());
    }

    public function testRunStopsBeforeTheChange(): void
    {
        file_put_contents($this->log, '');
        $this->makeReadOnly();

        $this->assertStop('run', [], 'Permission denied');

        $this->assertNull($this->rows());
    }

    /**
     * Before, the folder was an empty log at each run
     */
    public function testRunStopsForALogThatIsAFolder(): void
    {
        mkdir($this->log);

        $this->assertStop('run', [], 'Is a directory');

        $this->assertNull($this->rows());
    }

    /**
     * Another process changes the log after the first version: the second version changes nothing, and a log
     * that went away does not come back as an empty log
     */
    #[TestWith(['chmod', 'Permission denied'])]
    #[TestWith(['unlink', 'No such file or directory'])]
    public function testRunStopsWhenTheLogChangesAfterAVersion(string $change, string $reason): void
    {
        file_put_contents($this->log, '');
        if ($change === 'chmod') {
            $this->skipForRoot();
        }

        $log = $this->log;
        ob_start(static function (string $text) use ($change, $log): string {
            if (str_contains($text, '1.0.1 was successfully migrated')) {
                $change === 'chmod' ? chmod($log, 0444) : unlink($log);
            }

            return '';
        }, 1);
        try {
            Migrations::run($this->options());
            $this->fail('The run did not stop');
        } catch (CannotWriteFile $error) {
            $this->assertSame("Unable to write '$log' file. $reason", $error->getMessage());
        } finally {
            ob_end_clean();
        }

        $this->assertSame([1], $this->rows());
        $this->assertSame($change === 'chmod', file_exists($log));
    }

    /**
     * A device keeps no version
     */
    public function testRunWithADeviceAsTheLog(): void
    {
        $this->log = '/dev/null';

        $output = $this->act('run');

        $this->assertStringContainsString('1.0.2 was successfully migrated', $output);
        $this->assertSame([1, 2], $this->rows());
    }

    /**
     * The disk has place for the old log and a part of the new version
     */
    #[TestWith([0])]
    #[TestWith([4])]
    public function testTheLogKeepsItsVersionsOnAFullDisk(int $free): void
    {
        FakeFullDiskWrapper::$content = "1.0.1\n1.0.3";
        FakeFullDiskWrapper::$size    = strlen(FakeFullDiskWrapper::$content) + $free;
        stream_wrapper_register('full-disk', FakeFullDiskWrapper::class);
        try {
            (new ReflectionClass(Migrations::class))->setStaticPropertyValue('storage', 'full-disk://log');
            Migrations::addCurrentVersion(['migrationsInDb' => false], '1.0.2');
            $this->fail('The write has no error');
        } catch (CannotWriteFile $error) {
            $this->assertSame("Unable to write 'full-disk://log' file. The write failed", $error->getMessage());
        } finally {
            stream_wrapper_unregister('full-disk');
        }

        $this->assertSame("1.0.1\n1.0.3", FakeFullDiskWrapper::$content);
    }

    public function testTheLogOfALinkStaysALink(): void
    {
        file_put_contents($this->dir . '/target', '');
        symlink($this->dir . '/target', $this->log);

        $this->run2Versions();

        $this->assertTrue(is_link($this->log));
        $this->assertSame("1.0.1\n1.0.2", file_get_contents($this->dir . '/target'));
    }

    /**
     * The up() drops the log table. In a transaction, the database log is a part of the version: the version
     * leaves no change (no table), so there is no message.
     */
    #[TestWith([false, null])]
    #[TestWith([true, []])]
    public function testTheMessageForTheDatabaseLog(bool $skipTransaction, ?array $rows): void
    {
        $file = $this->dir . '/migrations/1.0.1/items.php';
        $code = (string) file_get_contents($file);
        file_put_contents($file, str_replace('INSERT INTO items VALUES (1)', 'DROP TABLE phalcon_migrations', $code));

        try {
            $this->act('run', ['migrationsInDb' => true, 'skip-transaction' => $skipTransaction]);
            $this->fail('The run did not stop');
        } catch (DatabaseError $error) {
            $this->assertStringContainsString('no such table: phalcon_migrations', $error->getMessage());
        }

        $this->assertSame($skipTransaction, str_contains($this->output, self::MESSAGE));
        $this->assertSame($rows, $this->rows());
    }

    /**
     * The version is applied, with or with no transaction: the message must not tell the user to run it again
     */
    #[TestWith(['up', false])]
    #[TestWith(['up', true])]
    #[TestWith(['down', false])]
    #[TestWith(['down', true])]
    public function testTheMessageWhenTheLogHasNotTheChange(string $method, bool $skipTransaction): void
    {
        file_put_contents($this->log, $method === 'up' ? '' : "1.0.0\n1.0.1");
        mkdir($this->dir . '/migrations/1.0.0');
        file_put_contents(
            $this->dir . '/migrations/1.0.1/items.php',
            "<?php\n\nreturn new class extends \Phalcon\Migrations\Mvc\Model\Migration {\n"
            . "    public function $method(): void\n    {\n        unlink('" . $this->log . "');\n    }\n};\n"
        );

        try {
            $this->act('run', [
                'skip-transaction' => $skipTransaction,
                'version'          => $method === 'up' ? '1.0.1' : '1.0.0',
            ]);
            $this->fail('The run did not stop');
        } catch (CannotReadFile $error) {
            $this->assertStringContainsString('No such file or directory', $error->getMessage());
        }

        $this->assertStringContainsString(self::MESSAGE, $this->output);
        $this->assertStringNotContainsString('stopped with no transaction', $this->output);
    }

    /**
     * The output of the action
     */
    private function act(string $action, array $options = []): string
    {
        ob_start();
        try {
            Migrations::$action($options + $this->options());
        } finally {
            $this->output = (string) ob_get_clean();
        }

        return $this->output;
    }

    /**
     * The output before the error
     */
    private function assertStop(string $action, array $options, string $reason): string
    {
        try {
            $this->act($action, $options);
            $this->fail('The action did not stop');
        } catch (CannotWriteFile $error) {
            $this->assertSame("Unable to write '" . $this->log . "' file. " . $reason, $error->getMessage());
        }

        return $this->output;
    }

    private function makeReadOnly(): void
    {
        $this->skipForRoot();
        chmod($this->log, 0444);
    }

    private function options(): array
    {
        return [
            'config'         => Config::fromArray([
                'database' => ['adapter' => 'sqlite', 'dbname' => $this->dir . '/db'],
            ]),
            'log-path'       => $this->log,
            'migrationsDir'  => $this->dir . '/migrations',
            'migrationsInDb' => false,
        ];
    }

    /**
     * The rows of the table, or null for no table
     *
     * @return list<int>|null
     */
    private function rows(): ?array
    {
        $pdo   = new PDO('sqlite:' . $this->dir . '/db');
        $table = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'items'")->fetchColumn();

        return $table === 0 ? null : $pdo->query('SELECT id FROM items ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    }

    private function run2Versions(): void
    {
        $this->act('run');

        $this->assertSame([1, 2], $this->rows());
        $this->assertSame(['1.0.1', '1.0.2'], array_keys(Migrations::getCompletedVersions([
            'log-path'       => $this->log,
            'migrationsInDb' => false,
        ])));
    }

    private function skipForRoot(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('The root user can write each file');
        }
    }
}
