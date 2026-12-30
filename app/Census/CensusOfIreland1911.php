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

namespace Fisharebest\Webtrees\Census;

readonly class CensusOfIreland1911 extends CensusOfIreland implements CensusInterface
{
    public function censusDate(): string
    {
        return '02 APR 1911';
    }

    /**
     * @return list<CensusColumnInterface>
     */
    public function columns(): array
    {
        return [
            new CensusColumnGivenNames($this, 'Forenames', 'Christian name'),
            new CensusColumnSurname($this, 'Surname', 'Surname'),
            new CensusColumnRelationToHeadEnglish($this, 'Relation', 'Relationship to head of family'),
            new CensusColumnReligion($this, 'Religion', 'Religious profession'),
            new CensusColumnNull($this, 'Education', 'Ability to read and write'),
            new CensusColumnAgeMale($this, 'AgeM', 'Age (males)'),
            new CensusColumnAgeFemale($this, 'AgeF', 'Age (females)'),
            new CensusColumnOccupation($this, 'Occupation', 'Rank, profession or occupation'),
            new CensusColumnConditionEnglish($this, 'Condition', 'Marital status'),
            new CensusColumnYearsMarried($this, 'YrM', 'Completed years of present marriage'),
            new CensusColumnChildrenBornAlive($this, 'ChA', 'Children born alive to the present marriage'),
            new CensusColumnChildrenLiving($this, 'ChL', 'Children of the present marriage still living'),
            new CensusColumnBirthPlace($this, 'Birthplace', 'Where born'),
            new CensusColumnNull($this, 'Irish', 'Irish language'),
            new CensusColumnNull($this, 'Infirm', 'Infirmity'),
        ];
    }
}
