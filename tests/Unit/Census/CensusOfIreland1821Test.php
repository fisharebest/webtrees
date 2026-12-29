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
use Fisharebest\Webtrees\Census\CensusColumnAge;
use Fisharebest\Webtrees\Census\CensusColumnFullName;
use Fisharebest\Webtrees\Census\CensusColumnNull;
use Fisharebest\Webtrees\Census\CensusColumnOccupation;
use Fisharebest\Webtrees\Census\CensusColumnRelationToHeadEnglish;
use Fisharebest\Webtrees\Census\CensusOfIreland1821;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CensusOfIreland1821::class)]
#[CoversClass(AbstractCensusColumn::class)]
class CensusOfIreland1821Test extends AbstractCensusTestCase
{
    public function testColumns(): void
    {
        self::assertCensusColumns(new CensusOfIreland1821(), [
            [CensusColumnNull::class, 'House', 'Number of house'],
            [CensusColumnNull::class, 'Storeys', 'Number of storeys'],
            [CensusColumnFullName::class, 'Name', 'Names of inhabitants'],
            [CensusColumnRelationToHeadEnglish::class, 'Relation', 'Relationship to head of household'],
            [CensusColumnAge::class, 'Age', 'Age'],
            [CensusColumnOccupation::class, 'Occupation', 'Occupation'],
            [CensusColumnNull::class, 'Acres', 'Number of acres'],
            [CensusColumnNull::class, 'Observations', 'Observations'],
        ]);
    }

    public function testPlaceAndDate(): void
    {
        $census = new CensusOfIreland1821();

        self::assertSame('Ireland', $census->censusPlace());
        self::assertSame('1821', $census->censusDate());
    }
}
