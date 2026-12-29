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

readonly class CensusOfIreland1821 extends CensusOfIreland implements CensusInterface
{
    public function censusDate(): string
    {
        return '1821';
    }

    /**
     * @return list<CensusColumnInterface>
     */
    public function columns(): array
    {
        return [
            new CensusColumnNull($this, 'House', 'Number of house'),
            new CensusColumnNull($this, 'Storeys', 'Number of storeys'),
            new CensusColumnFullName($this, 'Name', 'Names of inhabitants'),
            new CensusColumnRelationToHeadEnglish($this, 'Relation', 'Relationship to head of household'),
            new CensusColumnAge($this, 'Age', 'Age'),
            new CensusColumnOccupation($this, 'Occupation', 'Occupation'),
            new CensusColumnNull($this, 'Acres', 'Number of acres'),
            new CensusColumnNull($this, 'Observations', 'Observations'),
        ];
    }
}
