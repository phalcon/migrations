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

namespace Phalcon\Migrations\Console\Commands;

use Phalcon\Migrations\Exception\InvalidArgumentException;
use Phalcon\Migrations\Exception\OptionNeedsValue;

use function array_keys;
use function str_ends_with;
use function substr;

/**
 * Checks the options of a command that need a value: the keys of
 * getPossibleParams() that end with "=s". The command has the parser in
 * $this->parser.
 */
trait ValueOptionTrait
{
    /**
     * Stop for an option that needs a value and has none: the parser gives
     * true, and "1" is then the name of the log table (#737)
     *
     * @throws InvalidArgumentException
     */
    protected function checkValues(): void
    {
        foreach (array_keys($this->getPossibleParams()) as $param) {
            if (str_ends_with($param, '=s') && $this->parser->get(substr($param, 0, -2)) === true) {
                throw new OptionNeedsValue(substr($param, 0, -2));
            }
        }
    }
}
