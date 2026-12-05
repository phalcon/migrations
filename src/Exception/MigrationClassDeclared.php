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

class MigrationClassDeclared extends RuntimeException
{
    /**
     * The class of an old migration file is already declared by another file
     */
    public function __construct(string $className, string $fileName, string $declaredIn)
    {
        parent::__construct("The class '{$className}' of '{$fileName}' is already declared in '{$declaredIn}'");
    }
}
