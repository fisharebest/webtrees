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

use Fisharebest\Webtrees\Census\AbstractCensusColumn;
use Fisharebest\Webtrees\Census\CensusColumnFullName;
use Fisharebest\Webtrees\Census\CensusColumnNull;
use Fisharebest\Webtrees\Census\CensusOfIreland1831;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CensusOfIreland1831::class)]
#[CoversClass(AbstractCensusColumn::class)]
class CensusOfIreland1831Test extends AbstractCensusTestCase
{
    public function testColumns(): void
    {
        self::assertCensusColumns(new CensusOfIreland1831(), [
            [CensusColumnFullName::class, 'Name', 'Name of owner or occupier'],
            [CensusColumnNull::class, 'Townland', 'Name of townland or street'],
            [CensusColumnNull::class, 'House', 'Number of house'],
            [CensusColumnNull::class, 'Families', 'Number of families in the house'],
            [CensusColumnNull::class, 'FamilyM', 'Males in family'],
            [CensusColumnNull::class, 'FamilyF', 'Females in family'],
            [CensusColumnNull::class, 'ServantsM', 'Male servants'],
            [CensusColumnNull::class, 'ServantsF', 'Female servants'],
            [CensusColumnNull::class, 'Total', 'Total number of persons'],
            [CensusColumnNull::class, 'Est', 'Established Church'],
            [CensusColumnNull::class, 'RC', 'Roman Catholics'],
            [CensusColumnNull::class, 'Presb', 'Presbyterians'],
            [CensusColumnNull::class, 'Other', 'Other Protestant dissenters'],
            [CensusColumnNull::class, 'Observations', 'Observations'],
        ]);
    }

    public function testPlaceAndDate(): void
    {
        $census = new CensusOfIreland1831();

        self::assertSame('Ireland', $census->censusPlace());
        self::assertSame('1831', $census->censusDate());
    }
}
