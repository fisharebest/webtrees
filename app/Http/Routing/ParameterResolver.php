<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Fisharebest\Webtrees\Http\Routing;

use Fisharebest\Webtrees\Services\TreeService;
use LogicException;

use function array_is_list;
use function assert;
use function is_object;

/**
 * Aggregates multiple ParameterResolver implementations.
 * Delegates to the first resolver that supports the given type.
 */
final class ParameterResolver implements ParameterResolverInterface
{
    /** @var list<ParameterResolverInterface> */
    private array $resolvers;

    /** @param array<ParameterResolverInterface> $resolvers */
    public function __construct(array $resolvers = [])
    {
        assert(array_is_list($resolvers));
        $this->resolvers = $resolvers;
    }

    public function add(ParameterResolverInterface $resolver): self
    {
        $this->resolvers[] = $resolver;

        return $this;
    }

    public function deserialize(string $value, string $type_name, array $context = []): bool|float|int|object|string
    {
        $resolver = $this->resolverFor($type_name) ?? throw new LogicException('No parameter resolver for ' . $type_name);

        return $resolver->deserialize($value, $type_name, $context);
    }

    private function resolverFor(string $type_name): ParameterResolverInterface|null
    {
        foreach ($this->resolvers as $resolver) {
            if ($resolver->supports($type_name)) {
                return $resolver;
            }
        }

        return null;
    }

    public function serialize(mixed $value): bool|float|int|string|array|null
    {
        if (!is_object($value)) {
            return $value;
        }

        $resolver = $this->resolverFor($value::class) ?? throw new LogicException('No parameter resolver for ' . $value::class);

        return $resolver->serialize($value);
    }

    public function supports(string $type_name): bool
    {
        return $this->resolverFor($type_name) !== null;
    }

    public static function withDefaults(TreeService $tree_service): self
    {
        return new self([
            new TreeParameterResolver($tree_service),
            new GedcomRecordParameterResolver(),
            new LocalUrlParameterResolver(),
            new ScalarParameterResolver(),
        ]);
    }
}
