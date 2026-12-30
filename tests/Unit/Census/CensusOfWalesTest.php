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

namespace Fisharebest\Webtrees\Tests\Unit\Census;

use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\Webtrees\Census\CensusColumnInterface;
use Fisharebest\Webtrees\Census\CensusOfEngland1921;
use Fisharebest\Webtrees\Census\CensusOfWales;
use Fisharebest\Webtrees\Census\CensusOfWales1841;
use Fisharebest\Webtrees\Census\CensusOfWales1851;
use Fisharebest\Webtrees\Census\CensusOfWales1861;
use Fisharebest\Webtrees\Census\CensusOfWales1871;
use Fisharebest\Webtrees\Census\CensusOfWales1881;
use Fisharebest\Webtrees\Census\CensusOfWales1891;
use Fisharebest\Webtrees\Census\CensusOfWales1901;
use Fisharebest\Webtrees\Census\CensusOfWales1911;
use Fisharebest\Webtrees\Census\CensusOfWales1921;
use Fisharebest\Webtrees\Census\RegisterOfWales1939;

use function array_map;

#[CoversClass(CensusOfWales::class)]
#[CoversClass(CensusOfWales1921::class)]
class CensusOfWalesTest extends TestCase
{
    public function test1921AddsLanguageAfterEnglishColumns(): void
    {
        $england = new CensusOfEngland1921();
        $wales   = new CensusOfWales1921();
        $heading = static fn (CensusColumnInterface $column): string => $column->abbreviation();

        self::assertSame('Wales', $wales->censusPlace());
        self::assertSame($england->censusDate(), $wales->censusDate());
        self::assertSame([...array_map($heading, $england->columns()), 'Lang'], array_map($heading, $wales->columns()));
    }

    public function testPlace(): void
    {
        $census = new CensusOfWales();

        self::assertSame('Wales', $census->censusPlace());
    }

    public function testLanguage(): void
    {
        $census = new CensusOfWales();

        self::assertSame('en-GB', $census->censusLanguage());
    }

    public function testAllDates(): void
    {
        $census = new CensusOfWales();

        $census_dates = $census->allCensusDates();

        self::assertCount(10, $census_dates);
        self::assertInstanceOf(CensusOfWales1841::class, $census_dates[0]);
        self::assertInstanceOf(CensusOfWales1851::class, $census_dates[1]);
        self::assertInstanceOf(CensusOfWales1861::class, $census_dates[2]);
        self::assertInstanceOf(CensusOfWales1871::class, $census_dates[3]);
        self::assertInstanceOf(CensusOfWales1881::class, $census_dates[4]);
        self::assertInstanceOf(CensusOfWales1891::class, $census_dates[5]);
        self::assertInstanceOf(CensusOfWales1901::class, $census_dates[6]);
        self::assertInstanceOf(CensusOfWales1911::class, $census_dates[7]);
        self::assertInstanceOf(CensusOfWales1921::class, $census_dates[8]);
        self::assertInstanceOf(RegisterOfWales1939::class, $census_dates[9]);
    }
}
