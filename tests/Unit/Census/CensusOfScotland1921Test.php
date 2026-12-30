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
use Fisharebest\Webtrees\Census\CensusColumnBirthPlace;
use Fisharebest\Webtrees\Census\CensusColumnConditionEnglish;
use Fisharebest\Webtrees\Census\CensusColumnFullName;
use Fisharebest\Webtrees\Census\CensusColumnNationality;
use Fisharebest\Webtrees\Census\CensusColumnNull;
use Fisharebest\Webtrees\Census\CensusColumnOccupation;
use Fisharebest\Webtrees\Census\CensusColumnRelationToHeadEnglish;
use Fisharebest\Webtrees\Census\CensusColumnSexMF;
use Fisharebest\Webtrees\Census\CensusOfScotland1921;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CensusOfScotland1921::class)]
#[CoversClass(AbstractCensusColumn::class)]
class CensusOfScotland1921Test extends AbstractCensusTestCase
{
    public function testColumns(): void
    {
        self::assertCensusColumns(new CensusOfScotland1921(), [
            [CensusColumnNull::class, 'Rooms', 'Number of rooms in the house'],
            [CensusColumnNull::class, 'Persons', 'Number of persons in the house'],
            [CensusColumnNull::class, 'HldRooms', 'Number of rooms in the holding'],
            [CensusColumnNull::class, 'HldPersons', 'Number of persons in the holding'],
            [CensusColumnFullName::class, 'Name', 'Name and surname'],
            [CensusColumnRelationToHeadEnglish::class, 'Relation', 'Relationship to head of household'],
            [CensusColumnAge::class, 'Years', 'Age in completed years'],
            [CensusColumnNull::class, 'Months', 'Additional months of age'],
            [CensusColumnSexMF::class, 'Sex', 'Sex'],
            [CensusColumnConditionEnglish::class, 'Condition', 'Marriage or orphanhood'],
            [CensusColumnBirthPlace::class, 'Birthplace', 'Where born'],
            [CensusColumnNationality::class, 'Nat', 'Nationality'],
            [CensusColumnNull::class, 'Gaelic', 'Gaelic only or Gaelic and English'],
            [CensusColumnOccupation::class, 'Occupation', 'Personal occupation'],
            [CensusColumnNull::class, 'Status', 'Employment status'],
            [CensusColumnNull::class, 'Employment', 'Employment'],
            [CensusColumnNull::class, 'NHI', 'National Health Insurance'],
            [CensusColumnNull::class, 'Children', 'Number of dependent children under 16'],
            [CensusColumnNull::class, 'Ages', 'Ages of dependent children under 16, e.g. 2, 5, 5, 12'],
        ]);
    }

    public function testPlaceAndDate(): void
    {
        $census = new CensusOfScotland1921();

        self::assertSame('Scotland', $census->censusPlace());
        self::assertSame('19 JUN 1921', $census->censusDate());
    }
}
