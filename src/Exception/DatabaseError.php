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

use PDOException;
use Phalcon\Migrations\Contracts\Exceptions\MigrationsThrowable;

/**
 * An error of the database. It keeps the message, the code (the SQLSTATE) and errorInfo of the
 * error of PDO, and that error is the previous one. A catch of PDOException also gets it.
 */
class DatabaseError extends PDOException implements MigrationsThrowable
{
    public function __construct(PDOException $error)
    {
        parent::__construct($error->getMessage(), 0, $error);

        // The SQLSTATE is a text: the constructor of an exception accepts only an integer
        $this->code      = $error->getCode();
        $this->errorInfo = $error->errorInfo;
    }
}
