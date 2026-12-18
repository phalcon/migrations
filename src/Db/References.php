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

namespace Phalcon\Migrations\Db;

use function array_map;
use function array_values;

/**
 * A set of foreign keys, with the rules about the set. It does not read the database.
 *
 * @internal
 */
final readonly class References
{
    /**
     * @param array<int|string, Reference> $references
     */
    public function __construct(private array $references)
    {
    }

    /**
     * The first foreign key with the name, or null. The adapters give the foreign keys by name,
     * but AdapterInterface does not promise it.
     */
    public function named(string $name): ?Reference
    {
        foreach ($this->references as $reference) {
            if ($reference->getName() === $name) {
                return $reference;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_values(
            array_map(static fn (Reference $reference): string => $reference->getName(), $this->references)
        );
    }
}
