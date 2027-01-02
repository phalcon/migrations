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
use Phalcon\Migrations\Exception\UnknownOption;
use Phalcon\Migrations\Utils\Helper;

use function array_filter;
use function array_keys;
use function array_merge;
use function explode;
use function implode;
use function in_array;
use function is_string;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * Checks the options of a command: the keys of getPossibleParams(). An
 * option that needs a value ends with "=s". The command has the parser in
 * $this->parser.
 */
trait ValueOptionTrait
{
    /**
     * Stop for an option that the command does not have: with no message,
     * clean --force --tables=users drops all the tables (#804)
     *
     * @param array<string, ?string> $others An option of another command, and the option of this
     *                                       command for it, or null
     *
     * @throws InvalidArgumentException
     */
    protected function checkNames(array $others): void
    {
        $known = [];
        foreach (array_keys($this->getPossibleParams()) as $param) {
            [$name]       = explode('=', $param);
            $known[$name] = $name;
        }

        $known = array_merge($known, $others);
        foreach (array_keys($this->parser->getParsedCommands()) as $name) {
            // An integer is the position of an argument, for example the action
            if (is_string($name) && ($known[$name] ?? null) !== $name) {
                // No suggestion for one letter, and not the opposite: --truncate for --no-truncate
                $nearest = strlen($name) === 1 ? null : Helper::nearest($name, $known);
                if ($nearest !== null && str_starts_with($name, 'no') !== str_starts_with($nearest, 'no')) {
                    $nearest = null;
                }

                throw new UnknownOption(
                    (strlen($name) === 1 ? '-' : '--') . $name,
                    $nearest === null ? null : '--' . $nearest
                );
            }
        }
    }

    /**
     * Stop for an option that needs a value and has none: the parser gives
     * true, and "1" is then the name of the log table (#737). An empty text,
     * for example from a variable of the shell, is no value (#804).
     *
     * @throws InvalidArgumentException
     */
    protected function checkValues(): void
    {
        foreach (array_keys($this->getPossibleParams()) as $param) {
            $name = substr($param, 0, -2);
            if (str_ends_with($param, '=s') && in_array($this->parser->get($name), ['', true], true)) {
                throw new OptionNeedsValue($name);
            }
        }
    }

    /**
     * --help, -h or -help. After one dash, the parser gives each letter as an
     * option: the "h" of -log-path does not ask for the help (#804).
     */
    protected function needsHelp(): bool
    {
        $letters = array_filter(
            array_keys($this->parser->getParsedCommands()),
            static fn (int|string $name): bool => is_string($name) && strlen($name) === 1
        );

        return $this->parser->has('help') || in_array(implode('', $letters), ['h', 'help'], true);
    }
}
