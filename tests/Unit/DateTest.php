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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Fisharebest\Webtrees\Date;
use Fisharebest\Webtrees\Tests\TestCase;
use Fisharebest\Webtrees\Tree;

#[CoversClass(Date::class)]
class DateTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(Date::class));
    }

    #[DataProvider('calendarConversions')]
    public function testDisplayConvertsCalendars(string $calendar_format, string $gedcom_date, string $expected): void
    {
        $tree = self::createStub(Tree::class);
        $tree->method('getPreference')->willReturn($calendar_format);

        self::assertSame($expected, (new Date($gedcom_date))->display($tree, null, true));
    }

    /**
     * @return array<string,array{string,string,string}>
     */
    public static function calendarConversions(): array
    {
        return [
            'exact date'               => ['gregorian', '14 NSN 5700', 'Nissan 14, 5700 [April 22, 1940]'],
            'month and year'           => ['gregorian', 'NSN 5700', 'Nissan 5700 [April 1940]'],
            'year'                     => ['gregorian', '@#DHEBREW@ 5700', '5700 [1940]'],
            'approximate date'         => ['french', 'ABT 9 NOV 1799', 'about November 9, 1799 [about Brumaire 18, An VIII]'],
            'date range'               => ['gregorian', 'BET 14 NSN 5700 AND 15 NSN 5700', 'between Nissan 14, 5700 and Nissan 15, 5700 [between April 22, 1940 and April 23, 1940]'],
            'two calendars'            => ['gregorian_and_jewish', '18 BRUM 8', 'Brumaire 18, An VIII [November 9, 1799] [Heshvan 11, 5560]'],
            'already in this calendar' => ['gregorian', '9 NOV 1799', 'November 9, 1799'],
            'outside the calendar'     => ['french', '9 NOV 1899', 'November 9, 1899'],
            'no year'                  => ['gregorian', '14 NSN', 'Nissan 14'],
            'no calendar conversion'   => ['none', '14 NSN 5700', 'Nissan 14, 5700'],
        ];
    }
}
