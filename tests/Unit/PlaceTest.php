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

use Fisharebest\Webtrees\Place;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_values;

#[CoversClass(Place::class)]
class PlaceTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(Place::class));
    }

    /**
     * @return array<string,array{string,int,int,array<int,string>}>
     */
    public static function backPartsProvider(): array
    {
        return [
            'omit 0 levels (matches lastParts)' => ['A, B, C, D, E', 2, 1, ['D', 'E']],
            'omit 1 top level'                  => ['A, B, C, D, E', 2, 2, ['C', 'D']],
            'omit 2 top levels'                 => ['A, B, C, D, E', 2, 3, ['B', 'C']],
            'omit 3 top levels'                 => ['A, B, C, D, E', 2, 4, ['A', 'B']],
            'omit exceeds depth preserves num'  => ['A, B, C, D, E', 2, 5, ['A', 'B']],
            'short place omits fewer levels'    => ['A, B, C', 2, 3, ['A', 'B']],
            'num exceeds depth keeps all parts' => ['A, B, C', 5, 2, ['A', 'B', 'C']],
            'empty segments are ignored'        => ['A, , B, , C', 2, 2, ['A', 'B']],
            'empty place returns empty'         => ['', 2, 2, []],
        ];
    }

    /**
     * @param array<int,string> $expected
     */
    #[DataProvider('backPartsProvider')]
    public function testBackParts(string $place_name, int $num, int $omit, array $expected): void
    {
        $tree  = self::createStub(Tree::class);
        $place = new Place($place_name, $tree);

        self::assertSame($expected, array_values($place->backParts($num, $omit)->array()));
    }

    public function testBackPartsWithOmitOneMatchesLastParts(): void
    {
        $tree  = self::createStub(Tree::class);
        $place = new Place('A, B, C, D, E', $tree);

        for ($n = 1; $n <= 5; $n++) {
            self::assertSame(
                $place->lastParts($n)->array(),
                $place->backParts($n, 1)->array()
            );
        }
    }

    /**
     * @return array<string,array{string,string,string}>
     */
    public static function shortNameProvider(): array
    {
        return [
            'suffix 0 uses firstParts'       => ['0', '2', '<span class="ut">A, B</span>'],
            'empty suffix uses firstParts'   => ['', '2', '<span class="ut">A, B</span>'],
            'negative suffix uses first'     => ['-1', '2', '<span class="ut">A, B</span>'],
            'non-numeric suffix uses first'  => ['abc', '2', '<span class="ut">A, B</span>'],
            'suffix 1 uses last 2 parts'     => ['1', '2', '<span class="ut">D, E</span>'],
            'suffix 2 omits 1 top level'     => ['2', '2', '<span class="ut">C, D</span>'],
            'suffix 3 omits 2 top levels'    => ['3', '2', '<span class="ut">B, C</span>'],
            'suffix 4 omits 3 top levels'    => ['4', '2', '<span class="ut">A, B</span>'],
            'suffix 9 clamped to first 2'    => ['9', '2', '<span class="ut">A, B</span>'],
            'num 0 returns empty span'       => ['2', '0', '<span class="ut"></span>'],
        ];
    }

    #[DataProvider('shortNameProvider')]
    public function testShortNameUsesSuffixPreference(string $suffix, string $num, string $expected): void
    {
        $tree = self::createStub(Tree::class);
        $tree->method('getPreference')->willReturnCallback(
            static fn (string $name): string => match ($name) {
                'SHOW_PEDIGREE_PLACES'        => $num,
                'SHOW_PEDIGREE_PLACES_SUFFIX' => $suffix,
                default                       => '',
            }
        );

        $place = new Place('A, B, C, D, E', $tree);

        self::assertSame($expected, $place->shortName());
    }
}
