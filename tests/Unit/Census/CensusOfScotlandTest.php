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
use Fisharebest\Webtrees\Census\CensusOfScotland;
use Fisharebest\Webtrees\Census\CensusOfScotland1841;
use Fisharebest\Webtrees\Census\CensusOfScotland1851;
use Fisharebest\Webtrees\Census\CensusOfScotland1861;
use Fisharebest\Webtrees\Census\CensusOfScotland1871;
use Fisharebest\Webtrees\Census\CensusOfScotland1881;
use Fisharebest\Webtrees\Census\CensusOfScotland1891;
use Fisharebest\Webtrees\Census\CensusOfScotland1901;
use Fisharebest\Webtrees\Census\CensusOfScotland1911;
use Fisharebest\Webtrees\Census\CensusOfScotland1921;
use Fisharebest\Webtrees\Census\RegisterOfScotland1939;

use function array_map;

#[CoversClass(CensusOfScotland::class)]
#[CoversClass(CensusOfScotland1921::class)]
class CensusOfScotlandTest extends TestCase
{
    public function test1921EnumerationBook(): void
    {
        $census = new CensusOfScotland1921();

        self::assertSame('19 JUN 1921', $census->censusDate());
        self::assertSame([
            'Rooms', 'Persons', 'HldRooms', 'HldPersons', 'Name', 'Relation', 'Years', 'Months',
            'Sex', 'Condition', 'Birthplace', 'Nat', 'Gaelic', 'Occupation', 'Status', 'Employment',
            'NHI', 'Children', 'Ages',
        ], array_map(static fn (CensusColumnInterface $column): string => $column->abbreviation(), $census->columns()));
    }

    public function testPlace(): void
    {
        $census = new CensusOfScotland();

        self::assertSame('Scotland', $census->censusPlace());
    }

    public function testLanguage(): void
    {
        $census = new CensusOfScotland();

        self::assertSame('en-GB', $census->censusLanguage());
    }

    public function testAllDates(): void
    {
        $census = new CensusOfScotland();

        $census_dates = $census->allCensusDates();

        self::assertCount(10, $census_dates);
        self::assertInstanceOf(CensusOfScotland1841::class, $census_dates[0]);
        self::assertInstanceOf(CensusOfScotland1851::class, $census_dates[1]);
        self::assertInstanceOf(CensusOfScotland1861::class, $census_dates[2]);
        self::assertInstanceOf(CensusOfScotland1871::class, $census_dates[3]);
        self::assertInstanceOf(CensusOfScotland1881::class, $census_dates[4]);
        self::assertInstanceOf(CensusOfScotland1891::class, $census_dates[5]);
        self::assertInstanceOf(CensusOfScotland1901::class, $census_dates[6]);
        self::assertInstanceOf(CensusOfScotland1911::class, $census_dates[7]);
        self::assertInstanceOf(CensusOfScotland1921::class, $census_dates[8]);
        self::assertInstanceOf(RegisterOfScotland1939::class, $census_dates[9]);
    }
}
