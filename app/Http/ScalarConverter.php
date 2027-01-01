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

namespace Fisharebest\Webtrees\Http;

use BackedEnum;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use ReflectionEnum;

use function is_array;
use function is_finite;
use function is_int;
use function is_numeric;
use function is_string;
use function is_subclass_of;
use function mb_check_encoding;
use function strpbrk;

final readonly class ScalarConverter
{
    public function acceptsEmptyString(string $type_name): bool
    {
        if (is_subclass_of($type_name, BackedEnum::class)) {
            foreach ($type_name::cases() as $case) {
                if ($case->value === '') {
                    return true;
                }
            }
        }

        return $type_name === 'string' || $type_name === 'bool';
    }

    /**
     * @return array<mixed>
     */
    public function castToArray(mixed $value): array
    {
        if (!is_array($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new HttpBadRequestException();
        }

        $this->checkArrayValues($value);

        return $value;
    }

    public function castToBool(mixed $value): bool
    {
        return match ($value) {
            '', '0', false  => false,
            '1', 'on', true => true,
            default         => throw new HttpBadRequestException(),
        };
    }

    /** @param class-string<BackedEnum> $type_name */
    public function castToEnum(string $value, string $type_name): BackedEnum
    {
        $backing_type = (new ReflectionEnum($type_name))->getBackingType();
        $scalar       = $backing_type->getName() === 'int' ? $this->castToInt($value) : $this->castToString($value);

        return $type_name::tryFrom($scalar) ?? throw new HttpBadRequestException();
    }

    public function castToFloat(string $value): float
    {
        if (!is_numeric($value) || strpbrk($value, " \t\n\r\v\f") !== false || !is_finite((float) $value)) {
            throw new HttpBadRequestException();
        }

        return (float) $value;
    }

    public function castToInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (!is_string($value) || (string) (int) $value !== $value) {
            throw new HttpBadRequestException();
        }

        return (int) $value;
    }

    public function castToString(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new HttpBadRequestException();
        }

        return $value;
    }

    /**
     * @param array<mixed> $values
     */
    private function checkArrayValues(array $values): void
    {
        foreach ($values as $value) {
            if (is_array($value)) {
                $this->checkArrayValues($value);
            } elseif (!is_string($value)) {
                throw new HttpBadRequestException();
            }
        }
    }
}
