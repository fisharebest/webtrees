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

namespace Fisharebest\Webtrees\Tests\Feature\Views;

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Date;
use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

use function view;

#[CoversNothing]
class FactParentsAgeTest extends TestCase
{
    /**
     * @return iterable<string,array{string,string}>
     */
    public static function datesWithoutCalculatedAge(): iterable
    {
        yield 'child born before' => ['1 JAN 1870', 'BEF 1900'];
        yield 'child born after' => ['1 JAN 1870', 'AFT 1900'];
        yield 'parent born before' => ['BEF 1870', '1 JAN 1900'];
        yield 'parent born after' => ['AFT 1850', '1 JAN 1900'];
    }

    #[DataProvider('datesWithoutCalculatedAge')]
    public function testParentAgeIsHiddenWhenItCannotBeCalculated(string $parent_birth, string $child_birth): void
    {
        $html = $this->parentsAge($parent_birth, $child_birth);

        self::assertStringNotContainsString('title=', $html);
        self::assertStringNotContainsString('-1', strip_tags($html));
    }

    public function testParentAgeIsShown(): void
    {
        $html = $this->parentsAge('1 JAN 1870', '1 JAN 1900');

        self::assertStringContainsString('title="Father’s age"', $html);
        self::assertStringContainsString('title="Mother’s age"', $html);
        self::assertStringContainsString('</small>30', $html);
    }

    private function parentsAge(string $parent_birth, string $child_birth): string
    {
        $parents = [];

        foreach ([Sex::Male, Sex::Female] as $sex) {
            $parent = self::createStub(Individual::class);
            $parent->method('sex')->willReturn($sex);
            $parent->method('getBirthDate')->willReturn(new Date($parent_birth));
            $parent->method('getDeathDate')->willReturn(new Date(''));
            $parents[] = $parent;
        }

        $family = self::createStub(Family::class);
        $family->method('spouses')->willReturn(new Collection($parents));

        $child = self::createStub(Individual::class);
        $child->method('childFamilies')->willReturn(new Collection([$family]));

        return view('fact-parents-age', ['individual' => $child, 'birth_date' => new Date($child_birth)]);
    }
}
