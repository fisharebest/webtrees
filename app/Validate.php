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

namespace Fisharebest\Webtrees;

use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use NoDiscard;

use function array_is_list;
use function array_keys;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;
use function sprintf;

final class Validate
{
    public function between(float|int $value, float|int $minimum, float|int $maximum, string $name): void
    {
        $this->check($this->isBetween($value, $minimum, $maximum), $name);
    }

    /** @phpstan-assert true $valid */
    private function check(bool $valid, string $name): void
    {
        if (!$valid) {
            throw new HttpBadRequestException(sprintf('The parameter “%s” is invalid.', $name));
        }
    }

    /** @param array<int|string> $values */
    public function inArray(int|string $value, array $values, string $name): void
    {
        $this->check($this->isInArray($value, $values), $name);
    }

    /** @param array<mixed> $values */
    public function inArrayKeys(int|string $value, array $values, string $name): void
    {
        $this->check($this->isInArrayKeys($value, $values), $name);
    }

    #[NoDiscard('No validation occurs unless you use the return value.')]
    public function isBetween(float|int $value, float|int $minimum, float|int $maximum): bool
    {
        return $value >= $minimum && $value <= $maximum;
    }

    /** @param array<int|string> $values */
    #[NoDiscard('No validation occurs unless you use the return value.')]
    public function isInArray(int|string $value, array $values): bool
    {
        return in_array($value, $values, true);
    }

    /** @param array<mixed> $values */
    #[NoDiscard('No validation occurs unless you use the return value.')]
    public function isInArrayKeys(int|string $value, array $values): bool
    {
        return $this->isInArray($value, array_keys($values));
    }

    #[NoDiscard('No validation occurs unless you use the return value.')]
    public function isLoggedIn(): bool
    {
        return Auth::check();
    }

    /**
     * @param array<mixed> $values
     * @phpstan-assert-if-true array<array<string>> $values
     */
    #[NoDiscard('No validation occurs unless you use the return value.')]
    public function isNestedStringArray(array $values): bool
    {
        foreach ($values as $value) {
            if (!is_array($value) || !$this->isStringArray($value)) {
                return false;
            }
        }

        return true;
    }

    #[NoDiscard('No validation occurs unless you use the return value.')]
    public function isNotEmpty(string $value): bool
    {
        return $value !== '';
    }

    /**
     * @param array<mixed> $values
     * @phpstan-assert-if-true array<string> $values
     */
    #[NoDiscard('No validation occurs unless you use the return value.')]
    public function isStringArray(array $values): bool
    {
        foreach ($values as $value) {
            if (!is_string($value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<mixed> $values
     * @phpstan-assert-if-true list<string> $values
     */
    #[NoDiscard('No validation occurs unless you use the return value.')]
    public function isStringList(array $values): bool
    {
        return array_is_list($values) && $this->isStringArray($values);
    }

    #[NoDiscard('No validation occurs unless you use the return value.')]
    public function isTag(string $value): bool
    {
        return preg_match('/^' . Gedcom::REGEX_TAG . '$/D', $value) === 1;
    }

    #[NoDiscard('No validation occurs unless you use the return value.')]
    public function isXref(string $value): bool
    {
        return preg_match('/^' . Gedcom::REGEX_XREF . '$/D', $value) === 1;
    }

    /**
     * @param array<mixed> $values
     * @phpstan-assert array<array<string>> $values
     */
    public function nestedStringArray(array $values, string $name): void
    {
        $this->check($this->isNestedStringArray($values), $name);
    }

    public function notEmpty(string $value, string $name): void
    {
        $this->check($this->isNotEmpty($value), $name);
    }

    /**
     * @param array<mixed> $values
     * @phpstan-assert array<string> $values
     */
    public function stringArray(array $values, string $name): void
    {
        $this->check($this->isStringArray($values), $name);
    }

    /**
     * @param array<mixed> $values
     * @phpstan-assert list<string> $values
     */
    public function stringList(array $values, string $name): void
    {
        $this->check($this->isStringList($values), $name);
    }

    public function tag(string $value, string $name): void
    {
        $this->check($this->isTag($value), $name);
    }

    public function xref(mixed $value, string $name): string
    {
        $this->check(is_string($value) && $this->isXref($value), $name);

        return $value;
    }
}
