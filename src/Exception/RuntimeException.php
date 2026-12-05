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

class RuntimeException extends \RuntimeException implements MigrationsThrowable
{
    public static function cannotLoadDatabaseConfiguration(): self
    {
        return new self('Cannot load database configuration');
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

    /**
     * The option data (exportData) of generate. The value is in PHP form
     * (var_export), so a text has quotes and true has none
     */
    public static function exportDataNotValid(string $value): self
    {
        return new self('The option data (exportData) accepts only always or oncreate, not ' . $value);
    }

    public static function migrationEntityEmpty(): self
    {
        return new self('Migration entity is empty. Call Generate::createEntity()');
    }

    public static function migrationsDirectoryNotDefined(): self
    {
        return new self('Migrations directory is not defined. Cannot proceed');
    }

    /**
     * An old name of an option of the application block (#82, #415)
     */
    public static function removedOption(string $old, string $new): self
    {
        return new self("The '{$old}' option was removed in 6.0. Use '{$new}'.");
    }

    public static function tableMustHaveAtLeastOneColumn(): self
    {
        return new self('Table must have at least one column');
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
}
