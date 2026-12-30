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
use Fisharebest\Webtrees\Census\CensusColumnGivenNames;
use Fisharebest\Webtrees\Census\CensusColumnNull;
use Fisharebest\Webtrees\Census\CensusColumnOccupation;
use Fisharebest\Webtrees\Census\CensusColumnRelationToHeadEnglish;
use Fisharebest\Webtrees\Census\CensusColumnSexMF;
use Fisharebest\Webtrees\Census\CensusColumnSurname;
use Fisharebest\Webtrees\Census\CensusOfIreland1851;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CensusOfIreland1851::class)]
#[CoversClass(AbstractCensusColumn::class)]
class CensusOfIreland1851Test extends AbstractCensusTestCase
{
    public function testColumns(): void
    {
        self::assertCensusColumns(new CensusOfIreland1851(), [
            [CensusColumnGivenNames::class, 'Forenames', 'Christian names'],
            [CensusColumnSurname::class, 'Surname', 'Surname'],
            [CensusColumnAge::class, 'Years', 'Age in years'],
            [CensusColumnNull::class, 'Months', 'Age in months for infants under one year'],
            [CensusColumnSexMF::class, 'Sex', 'Sex'],
            [CensusColumnRelationToHeadEnglish::class, 'Relation', 'Relationship to head of family'],
            [CensusColumnConditionEnglish::class, 'Condition', 'Marital status'],
            [CensusColumnNull::class, 'Married', 'Year or years of marriage'],
            [CensusColumnOccupation::class, 'Occupation', 'Rank, profession, occupation or school attendance'],
            [CensusColumnNull::class, 'Education', 'Ability to read and write, and knowledge of Irish and English'],
            [CensusColumnBirthPlace::class, 'Birthplace', 'Country, county or city of birth'],
            [CensusColumnNull::class, 'Infirm', 'Whether deaf and dumb or blind'],
        ]);
    }

    public function testPlaceAndDate(): void
    {
        $census = new CensusOfIreland1851();

        self::assertSame('Ireland', $census->censusPlace());
        self::assertSame('30 MAR 1851', $census->censusDate());
    }
}
