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
use Fisharebest\Webtrees\Census\CensusOfEngland;
use Fisharebest\Webtrees\Census\CensusOfEngland1841;
use Fisharebest\Webtrees\Census\CensusOfEngland1851;
use Fisharebest\Webtrees\Census\CensusOfEngland1861;
use Fisharebest\Webtrees\Census\CensusOfEngland1871;
use Fisharebest\Webtrees\Census\CensusOfEngland1881;
use Fisharebest\Webtrees\Census\CensusOfEngland1891;
use Fisharebest\Webtrees\Census\CensusOfEngland1901;
use Fisharebest\Webtrees\Census\CensusOfEngland1911;
use Fisharebest\Webtrees\Census\CensusOfEngland1921;
use Fisharebest\Webtrees\Census\RegisterOfEngland1939;

#[CoversClass(CensusOfEngland::class)]
class CensusOfEnglandTest extends TestCase
{
    public function testPlace(): void
    {
        $census = new CensusOfEngland();

        self::assertSame('England', $census->censusPlace());
    }

    public function testLanguage(): void
    {
        $census = new CensusOfEngland();

        self::assertSame('en-GB', $census->censusLanguage());
    }

    public function testAllDates(): void
    {
        $census = new CensusOfEngland();

        $census_dates = $census->allCensusDates();

        self::assertCount(10, $census_dates);
        self::assertInstanceOf(CensusOfEngland1841::class, $census_dates[0]);
        self::assertInstanceOf(CensusOfEngland1851::class, $census_dates[1]);
        self::assertInstanceOf(CensusOfEngland1861::class, $census_dates[2]);
        self::assertInstanceOf(CensusOfEngland1871::class, $census_dates[3]);
        self::assertInstanceOf(CensusOfEngland1881::class, $census_dates[4]);
        self::assertInstanceOf(CensusOfEngland1891::class, $census_dates[5]);
        self::assertInstanceOf(CensusOfEngland1901::class, $census_dates[6]);
        self::assertInstanceOf(CensusOfEngland1911::class, $census_dates[7]);
        self::assertInstanceOf(CensusOfEngland1921::class, $census_dates[8]);
        self::assertInstanceOf(RegisterOfEngland1939::class, $census_dates[9]);
    }
}
