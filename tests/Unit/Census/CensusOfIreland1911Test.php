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
use Fisharebest\Webtrees\Census\CensusColumnAgeFemale;
use Fisharebest\Webtrees\Census\CensusColumnAgeMale;
use Fisharebest\Webtrees\Census\CensusColumnBirthPlace;
use Fisharebest\Webtrees\Census\CensusColumnChildrenBornAlive;
use Fisharebest\Webtrees\Census\CensusColumnChildrenLiving;
use Fisharebest\Webtrees\Census\CensusColumnConditionEnglish;
use Fisharebest\Webtrees\Census\CensusColumnGivenNames;
use Fisharebest\Webtrees\Census\CensusColumnNull;
use Fisharebest\Webtrees\Census\CensusColumnOccupation;
use Fisharebest\Webtrees\Census\CensusColumnRelationToHeadEnglish;
use Fisharebest\Webtrees\Census\CensusColumnReligion;
use Fisharebest\Webtrees\Census\CensusColumnSurname;
use Fisharebest\Webtrees\Census\CensusColumnYearsMarried;
use Fisharebest\Webtrees\Census\CensusOfIreland1911;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CensusOfIreland1911::class)]
#[CoversClass(AbstractCensusColumn::class)]
class CensusOfIreland1911Test extends AbstractCensusTestCase
{
    public function testColumns(): void
    {
        self::assertCensusColumns(new CensusOfIreland1911(), [
            [CensusColumnGivenNames::class, 'Forenames', 'Christian name'],
            [CensusColumnSurname::class, 'Surname', 'Surname'],
            [CensusColumnRelationToHeadEnglish::class, 'Relation', 'Relationship to head of family'],
            [CensusColumnReligion::class, 'Religion', 'Religious profession'],
            [CensusColumnNull::class, 'Education', 'Ability to read and write'],
            [CensusColumnAgeMale::class, 'AgeM', 'Age (males)'],
            [CensusColumnAgeFemale::class, 'AgeF', 'Age (females)'],
            [CensusColumnOccupation::class, 'Occupation', 'Rank, profession or occupation'],
            [CensusColumnConditionEnglish::class, 'Condition', 'Marital status'],
            [CensusColumnYearsMarried::class, 'YrM', 'Completed years of present marriage'],
            [CensusColumnChildrenBornAlive::class, 'ChA', 'Children born alive to the present marriage'],
            [CensusColumnChildrenLiving::class, 'ChL', 'Children of the present marriage still living'],
            [CensusColumnBirthPlace::class, 'Birthplace', 'Where born'],
            [CensusColumnNull::class, 'Irish', 'Irish language'],
            [CensusColumnNull::class, 'Infirm', 'Infirmity'],
        ]);
    }

    public function testPlaceAndDate(): void
    {
        $census = new CensusOfIreland1911();

        self::assertSame('Ireland', $census->censusPlace());
        self::assertSame('02 APR 1911', $census->censusDate());
    }
}
