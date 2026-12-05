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
use Phalcon\Migrations\Exception\InvalidBooleanOption;

use function strtolower;

/**
 * Reads the boolean options of a command. The command has the parser in
 * $this->parser.
 */
trait BooleanOptionTrait
{
    /**
     * Returns the value of a boolean option. With no option, the default (for
     * example the value of the config). With no value, true. A value can turn
     * the option off, for example --log-in-db=false.
     *
     * @throws InvalidArgumentException
     */
    protected function flag(string $name, bool $default = false): bool
    {
        if (!$this->parser->has($name)) {
            return $default;
        }

        $value = $this->parser->get($name);
        if ($value === true) {
            return true;
        }

        $value = (string) $value;

        return match (strtolower($value)) {
            'true', 'yes', 'y', 'on', '1'  => true,
            'false', 'no', 'n', 'off', '0' => false,
            default                        => throw new InvalidBooleanOption($name, $value),
        };
    }
}
