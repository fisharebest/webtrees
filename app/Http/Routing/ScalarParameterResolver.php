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

use BackedEnum;
use Fisharebest\Webtrees\Http\ScalarConverter;
use LogicException;

use function in_array;
use function is_subclass_of;

/**
 * Resolves scalar values and backed enums.
 */
final readonly class ScalarParameterResolver implements ParameterResolverInterface
{
    private const SCALAR_TYPES = ['string', 'int', 'float', 'bool'];

    public function __construct(private ScalarConverter $converter = new ScalarConverter())
    {
    }

    public function deserialize(string $value, string $type_name, array $context = []): BackedEnum|bool|float|int|string
    {
        if (is_subclass_of($type_name, BackedEnum::class)) {
            return $this->converter->castToEnum($value, $type_name);
        }

        return match ($type_name) {
            'string' => $this->converter->castToString($value),
            'int'    => $this->converter->castToInt($value),
            'float'  => $this->converter->castToFloat($value),
            'bool'   => $this->converter->castToBool($value),
            default  => throw new LogicException('Unsupported scalar type: ' . $type_name),
        };
    }

    public function serialize(mixed $value): bool|float|int|string|array|null
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        return $value;
    }

    public function supports(string $type_name): bool
    {
        return in_array($type_name, self::SCALAR_TYPES, true) || is_subclass_of($type_name, BackedEnum::class);
    }
}
