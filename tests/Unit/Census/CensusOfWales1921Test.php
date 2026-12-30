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
use Fisharebest\Webtrees\Census\CensusOfWales1921;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CensusOfWales1921::class)]
#[CoversClass(AbstractCensusColumn::class)]
class CensusOfWales1921Test extends AbstractCensusTestCase
{
    public function testColumns(): void
    {
        self::assertCensusColumns(new CensusOfWales1921(), [
            [CensusColumnFullName::class, 'Name', 'Name and surname'],
            [CensusColumnRelationToHeadEnglish::class, 'Relation', 'Relationship to head of household'],
            [CensusColumnAge::class, 'Years', 'Age in completed years'],
            [CensusColumnNull::class, 'Months', 'Additional months of age'],
            [CensusColumnSexMF::class, 'Sex', 'Sex'],
            [CensusColumnConditionEnglish::class, 'Condition', 'Marriage or orphanhood'],
            [CensusColumnBirthPlace::class, 'Birthplace', 'Where born'],
            [CensusColumnNationality::class, 'Nat', 'Nationality'],
            [CensusColumnNull::class, 'School', 'Attending school or other educational institution'],
            [CensusColumnOccupation::class, 'Occupation', 'Personal occupation'],
            [CensusColumnNull::class, 'Employment', 'Name and business of employer or own account'],
            [CensusColumnNull::class, 'Workplace', 'Place of work'],
            [CensusColumnNull::class, 'Children', 'Total number of living children and stepchildren under 16'],
            [CensusColumnNull::class, 'Ages', 'Ages of living children and stepchildren under 16, e.g. 2, 5, 5, 12'],
            [CensusColumnNull::class, 'Lang', 'Language spoken: English, Welsh or Both. Leave blank for children under three.'],
        ]);
    }

    public function testPlaceAndDate(): void
    {
        $census = new CensusOfWales1921();

        self::assertSame('Wales', $census->censusPlace());
        self::assertSame('19 JUN 1921', $census->censusDate());
    }
}
