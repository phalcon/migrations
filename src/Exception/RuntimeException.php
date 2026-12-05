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

namespace Phalcon\Migrations\Exception;

use Phalcon\Migrations\Contracts\Exceptions\MigrationsThrowable;

use function count;
use function implode;
use function sprintf;

class RuntimeException extends \RuntimeException implements MigrationsThrowable
{
    public static function cannotLoadDatabaseConfiguration(): self
    {
        return new self('Cannot load database configuration');
    }

    public static function cannotWriteDirectory(string $path): self
    {
        return new self("Unable to write '{$path}' directory. Permission denied");
    }

    public static function cannotWriteFile(string $path): self
    {
        return new self("Unable to write '{$path}' file. Permission denied");
    }

    /**
     * The caller gave a config that is not a Config object
     */
    public static function configMustBeInstance(): self
    {
        return new self(
            'The option config must be an object of Phalcon\\Migrations\\Utils\\Config (Config::fromArray())'
        );
    }

    /**
     * generate with a description and no ts-based: the folder would be a
     * timestamped version, which run, list and export do not see
     */
    public static function descrNeedsTsBased(): self
    {
        return new self(
            'The option descr needs ts-based: a description is a part of a timestamped version only.'
            . ' Set ts-based, or remove descr.'
        );
    }

    /**
     * The description of a timestamped version: groups of lower case letters
     * and digits, with _ between them
     */
    public static function descrNotValid(string $descr): self
    {
        return new self(
            "The description '{$descr}' is not valid: use lower case letters and digits, in groups with _"
            . ' between them (for example add_users)'
        );
    }

    public static function directoryNotCreated(string $path): self
    {
        return new self(sprintf('Directory "%s" was not created', $path));
    }

    /**
     * Two versions that are the same version, for example the same version in
     * two migrations folders, or 1.0.0 and 1.0.0.0
     */
    public static function equalVersions(
        string $first,
        string $firstPath,
        string $second,
        string $secondPath
    ): self {
        if ($firstPath === $secondPath) {
            return new self(
                "The versions '{$first}' and '{$second}' (in '{$firstPath}') are the same version. "
                . 'Remove or rename one of the two version folders.'
            );
        }

        return new self(
            "The versions '{$first}' (in '{$firstPath}') and '{$second}' (in '{$secondPath}') are the same version. "
            . 'Use one config for each set of migrations, each with its own log (--log-table or --log-path).'
        );
    }

    /**
     * The option data (exportData) of generate. The value is in PHP form
     * (var_export), so a text has quotes and true has none
     */
    public static function exportDataNotValid(string $value): self
    {
        return new self('The option data (exportData) accepts only always or oncreate, not ' . $value);
    }

    public static function failedToAddColumn(
        string $column,
        string $table,
        string $migrationClass,
        string $dbError
    ): self {
        return new self(sprintf(
            "Failed to add column '%s' in table '%s'. In '%s' migration. DB error: %s",
            $column,
            $table,
            $migrationClass,
            $dbError
        ));
    }

    public static function failedToAddForeignKey(
        string $key,
        string $table,
        string $migrationClass,
        string $dbError
    ): self {
        return new self(sprintf(
            "Failed to add foreign key '%s' in '%s'. In '%s' migration. DB error: %s",
            $key,
            $table,
            $migrationClass,
            $dbError
        ));
    }

    public static function failedToAddIndex(
        string $index,
        string $table,
        string $migrationClass,
        string $dbError
    ): self {
        return new self(sprintf(
            "Failed to add index '%s' in '%s'. In '%s' migration. DB error: %s",
            $index,
            $table,
            $migrationClass,
            $dbError
        ));
    }

    public static function failedToAddPrimaryKey(
        string $key,
        string $table,
        string $migrationClass,
        string $dbError
    ): self {
        return new self(sprintf(
            "Failed to add primary key '%s' in '%s'. In '%s' migration. DB error: %s",
            $key,
            $table,
            $migrationClass,
            $dbError
        ));
    }

    public static function failedToCreateTable(
        string $table,
        string $migrationClass,
        string $dbError
    ): self {
        return new self(sprintf(
            "Failed to create table '%s'. In '%s' migration. DB error: %s",
            $table,
            $migrationClass,
            $dbError
        ));
    }

    public static function failedToDropColumn(
        string $column,
        string $table,
        string $migrationClass,
        string $dbError
    ): self {
        return new self(sprintf(
            "Failed to drop column '%s' in table '%s'. In '%s' migration. DB error: %s",
            $column,
            $table,
            $migrationClass,
            $dbError
        ));
    }

    public static function failedToDropForeignKey(
        string $key,
        string $table,
        string $migrationClass,
        string $dbError
    ): self {
        return new self(sprintf(
            "Failed to drop foreign key '%s' in '%s'. In '%s' migration. DB error: %s",
            $key,
            $table,
            $migrationClass,
            $dbError
        ));
    }

    public static function failedToDropIndex(
        string $index,
        string $table,
        string $migrationClass,
        string $dbError
    ): self {
        return new self(sprintf(
            "Failed to drop index '%s' in '%s'. In '%s' migration. DB error: %s",
            $index,
            $table,
            $migrationClass,
            $dbError
        ));
    }

    public static function failedToDropPrimaryKey(
        string $table,
        string $migrationClass,
        string $dbError
    ): self {
        return new self(sprintf(
            "Failed to drop primary key in '%s'. In '%s' migration. DB error: %s",
            $table,
            $migrationClass,
            $dbError
        ));
    }

    public static function failedToModifyColumn(
        string $column,
        string $table,
        string $migrationClass,
        string $dbError
    ): self {
        return new self(sprintf(
            "Failed to modify column '%s' in table '%s'. In '%s' migration. DB error: %s",
            $column,
            $table,
            $migrationClass,
            $dbError
        ));
    }

    public static function fileLogEmpty(string $file): self
    {
        return new self("The file log '{$file}' does not exist or has no version. Nothing was imported.");
    }

    /**
     * The folder of the file log (.phalcon) is a file of the user
     */
    public static function logFolderIsFile(string $path): self
    {
        return new self(
            "The file log needs the folder '{$path}', but it is a file. Move the file, or set the option log-path"
        );
    }

    public static function logImportNoTables(string $table): self
    {
        return new self(
            "The database has no table other than the log table '{$table}', so the file log is not its log. "
            . 'The file log was not imported.'
        );
    }

    public static function logTableEmptyNextToFileLog(string $table, string $file, int $count): self
    {
        return new self(
            "The log table '{$table}' is empty, but the file log '{$file}' has {$count} "
            . ($count === 1 ? 'version. ' : 'versions. ')
            . 'If the file is the log of this database, run import-log, or set log-in-db to false '
            . '(migrationsInDb in PHP) to keep the file log. If not, delete or rename the file.'
        );
    }

    public static function logTableNotEmpty(string $table): self
    {
        return new self("The log table '{$table}' is not empty. The file log was not imported.");
    }

    /**
     * The class of an old migration file is already declared by another file
     */
    public static function migrationClassDeclared(string $className, string $fileName, string $declaredIn): self
    {
        return new self("The class '{$className}' of '{$fileName}' is already declared in '{$declaredIn}'");
    }

    public static function migrationClassNotFound(string $className, string $fileName): self
    {
        return new self('Migration class cannot be found ' . $className . ' at ' . $fileName);
    }

    public static function migrationEntityEmpty(): self
    {
        return new self('Migration entity is empty. Call Generate::createEntity()');
    }

    public static function migrationNotReturned(string $fileName): self
    {
        return new self("The migration file '{$fileName}' does not return a Migration object");
    }

    public static function migrationsDirectoryNotDefined(): self
    {
        return new self('Migrations directory is not defined. Cannot proceed');
    }

    public static function migrationsDirNotFound(): self
    {
        return new self('Migrations directory was not found.');
    }

    /**
     * The morph drops columns with data and adds columns: it can be a rename that it cannot see (#340)
     *
     * @param string[] $dropped
     * @param string[] $added
     */
    public static function morphDropsColumnsWithData(string $table, array $dropped, array $added): self
    {
        $names = static fn (array $columns): string => "'" . implode("', '", $columns) . "'";

        return new self(
            "The morph of the table '{$table}' drops "
            . (count($dropped) === 1 ? 'the column ' : 'the columns ') . $names($dropped)
            . (count($dropped) === 1 ? ', which has data, ' : ', which have data, ')
            . 'and adds ' . (count($added) === 1 ? 'the column ' : 'the columns ') . $names($added) . '. '
            . 'The morph cannot tell a rename from a new column. To rename a column, keep its type and its place '
            . '(see "Renamed columns"). To replace a column, drop it in one version and add the new column in '
            . 'the next version.'
        );
    }

    /**
     * The morph renames a column and drops a column with data next to it: the rename can be of the
     * dropped column (#340)
     */
    public static function morphRenamesNextToDroppedColumn(
        string $table,
        string $from,
        string $to,
        string $dropped
    ): self {
        return new self(
            "The morph of the table '{$table}' renames the column '{$from}' to '{$to}' and drops the column "
            . "'{$dropped}' next to it, which has data. The morph cannot tell which of the two columns is the "
            . 'rename. Drop the column in one version, and do the rename in the next version.'
        );
    }

    /**
     * An old name of an option of the application block (#82, #415)
     */
    public static function removedOption(string $old, string $new): self
    {
        return new self("The '{$old}' option was removed in 6.0. Use '{$new}'.");
    }

    /**
     * PostgreSQL rejects the SET of session_replication_role (SQLSTATE 42501)
     */
    public static function skipForeignChecksNeedsPrivilege(string $error): self
    {
        return new self(
            'The option skip-foreign-checks on PostgreSQL needs a superuser, or on PostgreSQL 15 and later the SET'
            . ' privilege on session_replication_role (GRANT SET ON PARAMETER session_replication_role TO <role>).'
            . ' DB error: ' . $error
        );
    }

    public static function tableMustHaveAtLeastOneColumn(): self
    {
        return new self('Table must have at least one column');
    }

    /**
     * SQL of a migration method ended the version transaction (#350)
     */
    public static function transactionEndedBySql(): self
    {
        return new self(
            'SQL ended the transaction of the version, for example a COMMIT that execute() sent. '
            . 'Some changes of the version can stay, and the version is not in the log. '
            . 'Use begin(), commit() and rollback() of the adapter.'
        );
    }

    /**
     * A commit() or rollback() of a migration method at the level of the version
     * transaction (#350)
     */
    public static function transactionEndsVersion(): self
    {
        return new self(
            'commit() or rollback() has no begin() before it. '
            . 'A migration method cannot end the transaction of the version.'
        );
    }

    /**
     * A begin() of a migration method with no commit() or rollback() (#350)
     */
    public static function transactionLeftOpen(string $version): self
    {
        return new self(
            "A migration method of the version '{$version}' called begin() with no commit() or rollback(). "
            . 'End each transaction that a migration method starts.'
        );
    }

    /**
     * A key of the application block near a known key (#415)
     */
    public static function unknownOption(string $key, string $suggestion): self
    {
        return new self("Unknown option '{$key}'. Did you mean '{$suggestion}'?");
    }

    public static function unspecifiedDatabaseAdapter(): self
    {
        return new self('Unspecified database Adapter in your configuration!');
    }

    public static function versionAlreadyExists(string $version): self
    {
        return new self('Version ' . $version . ' already exists');
    }

    /**
     * Two versions with the same old order number (the stamp), for example
     * 1.0.10 and 1.1.0: before the fix of the order, only one of them ran
     *
     * @param string $notRun The version of the two that is not in the log,
     *                       when the other one is
     */
    public static function versionClassNamesCollide(
        string $first,
        string $firstPath,
        string $second,
        string $secondPath,
        string $notRun = ''
    ): self {
        return new self(
            "The versions '{$first}' (in '{$firstPath}') and '{$second}' (in '{$secondPath}') have the same old order "
            . 'number, so before this release only one of the two ran. '
            . ($notRun === ''
                ? 'Remove one of the two versions, or generate one of them again.'
                : "The version '{$notRun}' is not in the log: it did not run on this database. "
                . 'Remove it, or generate it again.')
        );
    }

    /**
     * The name of a version folder is not the version that the tool reads from
     * it, for example "1.1" for 1.1.0. The tool cannot find the folder.
     */
    public static function versionFolderNotFullVersion(string $folder, string $path, string $version): self
    {
        return new self(
            "The name of the version folder '{$folder}' (in '{$path}') is not a full version. "
            . "Rename the folder to '{$version}'."
        );
    }

    /**
     * A version folder is the same version as the start of a run (0.0.0, or
     * 0000000_0 for timestamped versions): run cannot apply it
     */
    public static function versionIsStartOfRun(string $version, string $path, string $start): self
    {
        return new self(
            "The version '{$version}' (in '{$path}') is the same version as the start of a run ({$start}), "
            . 'so run cannot apply it. Rename the version folder to a higher version.'
        );
    }
}
