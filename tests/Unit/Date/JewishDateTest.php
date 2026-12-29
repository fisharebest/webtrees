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

namespace Fisharebest\Webtrees\Tests\Unit\Date;

use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Fisharebest\Webtrees\Date\JewishDate;

#[CoversClass(JewishDate::class)]
class JewishDateTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(JewishDate::class));
    }

    public function testAgeDifferenceInNonLeapYear(): void
    {
        $date1 = new JewishDate(['5780', 'SHV', '1']);
        $date2 = new JewishDate(['5780', 'ADS', '1']);
        self::assertSame([0, 1, 0], $date1->ageDifference($date2));

        $date1 = new JewishDate(['5780', 'SHV', '1']);
        $date2 = new JewishDate(['5780', 'NSN', '1']);
        self::assertSame([0, 2, 0], $date1->ageDifference($date2));

        $date1 = new JewishDate(['5780', 'KSL', '15']);
        $date2 = new JewishDate(['5780', 'IYR', '15']);
        self::assertSame([0, 5, 0], $date1->ageDifference($date2));
    }

    public function testAgeDifferenceInLeapYear(): void
    {
        $date1 = new JewishDate(['5779', 'SHV', '1']);
        $date2 = new JewishDate(['5779', 'NSN', '1']);
        self::assertSame([0, 3, 0], $date1->ageDifference($date2));
    }

    public function testAgeDifferenceAcrossNewYear(): void
    {
        $date1 = new JewishDate(['5779', 'ELL', '1']);
        $date2 = new JewishDate(['5780', 'TSH', '1']);
        self::assertSame([0, 1, 0], $date1->ageDifference($date2));

        $date1 = new JewishDate(['5780', 'ELL', '1']);
        $date2 = new JewishDate(['5781', 'TSH', '1']);
        self::assertSame([0, 1, 0], $date1->ageDifference($date2));

        $date1 = new JewishDate(['5779', 'NSN', '1']);
        $date2 = new JewishDate(['5781', 'TSH', '1']);
        self::assertSame([1, 6, 0], $date1->ageDifference($date2));

        $date1 = new JewishDate(['5780', 'NSN', '1']);
        $date2 = new JewishDate(['5781', 'NSN', '1']);
        self::assertSame([1, 0, 0], $date1->ageDifference($date2));
    }
}
