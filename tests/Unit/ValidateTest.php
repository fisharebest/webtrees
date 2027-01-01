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

namespace Fisharebest\Webtrees\Tests\Unit;

use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Validate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(Validate::class)]
class ValidateTest extends TestCase
{
    public function testBetweenIncludesBothLimits(): void
    {
        $validate = new Validate();
        $validate->between(1, 1, 3, 'page');
        $validate->between(3, 1, 3, 'page');
        self::assertFalse($validate->isBetween(0, 1, 3));

        $this->expectException(HttpBadRequestException::class);
        $this->expectExceptionMessage('page');
        $validate->between(4, 1, 3, 'page');
    }

    public function testInArrayKeysUsesStrictComparison(): void
    {
        $validate = new Validate();
        $validate->inArrayKeys(1, [1 => null], 'style');

        $this->expectException(HttpBadRequestException::class);
        $validate->inArrayKeys('1', [1 => null], 'style');
    }

    public function testInArrayUsesStrictComparison(): void
    {
        $validate = new Validate();
        $validate->inArray('1', ['1'], 'style');

        $this->expectException(HttpBadRequestException::class);
        $validate->inArray(1, ['1'], 'style');
    }

    /** @param array<mixed> $values */
    #[TestWith([['xref' => ['I1'], 'other' => []], true])]
    #[TestWith([['a'], false])]
    #[TestWith([[['a'], [1]], false])]
    #[TestWith([[[['a']]], false])]
    public function testNestedStringArray(array $values, bool $valid): void
    {
        $validate = new Validate();
        self::assertSame($valid, $validate->isNestedStringArray($values));

        if (!$valid) {
            $this->expectException(HttpBadRequestException::class);
        }

        $validate->nestedStringArray($values, 'rows');
    }

    /** @param array<mixed> $values */
    #[TestWith([['key' => 'value', 3 => ''], true])]
    #[TestWith([['key' => ['value']], false])]
    public function testStringArray(array $values, bool $valid): void
    {
        $validate = new Validate();
        self::assertSame($valid, $validate->isStringArray($values));

        if (!$valid) {
            $this->expectException(HttpBadRequestException::class);
        }

        $validate->stringArray($values, 'settings');
    }

    /** @param array<mixed> $values */
    #[TestWith([[], true])]
    #[TestWith([['BIRT', 'DEAT'], true])]
    #[TestWith([['key' => 'value'], false])]
    #[TestWith([[1 => 'value'], false])]
    #[TestWith([['a', ['b']], false])]
    #[TestWith([['a', 1], false])]
    public function testStringList(array $values, bool $valid): void
    {
        $validate = new Validate();
        self::assertSame($valid, $validate->isStringList($values));

        if (!$valid) {
            $this->expectException(HttpBadRequestException::class);
        }

        $validate->stringList($values, 'tags');
    }

    public function testTagMustMatchTheWholeString(): void
    {
        $validate = new Validate();
        $validate->tag('_CUSTOM', 'fact');

        $this->expectException(HttpBadRequestException::class);
        $validate->tag("BIRT\n", 'fact');
    }

    #[TestWith([''])]
    #[TestWith(["I1\n"])]
    #[TestWith(['@I1@'])]
    public function testXref(string $invalid): void
    {
        $validate = new Validate();
        $validate->xref('I1', 'individual');

        $this->expectException(HttpBadRequestException::class);
        $validate->xref($invalid, 'individual');
    }
}
