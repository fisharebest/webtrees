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

readonly class CensusOfScotland1921 extends CensusOfScotland implements CensusInterface
{
    public function censusDate(): string
    {
        return '19 JUN 1921';
    }

    /**
     * @return list<CensusColumnInterface>
     */
    public function columns(): array
    {
        return [
            new CensusColumnNull($this, 'Rooms', 'Number of rooms in the house'),
            new CensusColumnNull($this, 'Persons', 'Number of persons in the house'),
            new CensusColumnNull($this, 'HldRooms', 'Number of rooms in the holding'),
            new CensusColumnNull($this, 'HldPersons', 'Number of persons in the holding'),
            new CensusColumnFullName($this, 'Name', 'Name and surname'),
            new CensusColumnRelationToHeadEnglish($this, 'Relation', 'Relationship to head of household'),
            new CensusColumnAge($this, 'Years', 'Age in completed years'),
            new CensusColumnNull($this, 'Months', 'Additional months of age'),
            new CensusColumnSexMF($this, 'Sex', 'Sex'),
            new CensusColumnConditionEnglish($this, 'Condition', 'Marriage or orphanhood'),
            new CensusColumnBirthPlace($this, 'Birthplace', 'Where born'),
            new CensusColumnNationality($this, 'Nat', 'Nationality'),
            new CensusColumnNull($this, 'Gaelic', 'Gaelic only or Gaelic and English'),
            new CensusColumnOccupation($this, 'Occupation', 'Personal occupation'),
            new CensusColumnNull($this, 'Status', 'Employment status'),
            new CensusColumnNull($this, 'Employment', 'Employment'),
            new CensusColumnNull($this, 'NHI', 'National Health Insurance'),
            new CensusColumnNull($this, 'Children', 'Number of dependent children under 16'),
            new CensusColumnNull($this, 'Ages', 'Ages of dependent children under 16, e.g. 2, 5, 5, 12'),
        ];
    }
}
