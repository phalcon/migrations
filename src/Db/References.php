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
use function iterator_to_array;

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
    private function __construct(private array $references)
    {
    }

    /**
     * A definition can give the foreign keys in a Traversable that can be read again, as an
     * ArrayObject. The keys do not count: a Traversable can give a key two times.
     *
     * @param iterable<int|string, Reference> $references
     */
    public static function fromIterable(iterable $references): self
    {
        return new self(iterator_to_array($references, false));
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
