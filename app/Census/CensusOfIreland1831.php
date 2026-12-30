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

readonly class CensusOfIreland1831 extends CensusOfIreland implements CensusInterface
{
    public function censusDate(): string
    {
        return '1831';
    }

    /**
     * @return list<CensusColumnInterface>
     */
    public function columns(): array
    {
        return [
            new CensusColumnFullName($this, 'Name', 'Name of owner or occupier'),
            new CensusColumnNull($this, 'Townland', 'Name of townland or street'),
            new CensusColumnNull($this, 'House', 'Number of house'),
            new CensusColumnNull($this, 'Families', 'Number of families in the house'),
            new CensusColumnNull($this, 'FamilyM', 'Males in family'),
            new CensusColumnNull($this, 'FamilyF', 'Females in family'),
            new CensusColumnNull($this, 'ServantsM', 'Male servants'),
            new CensusColumnNull($this, 'ServantsF', 'Female servants'),
            new CensusColumnNull($this, 'Total', 'Total number of persons'),
            new CensusColumnNull($this, 'Est', 'Established Church'),
            new CensusColumnNull($this, 'RC', 'Roman Catholics'),
            new CensusColumnNull($this, 'Presb', 'Presbyterians'),
            new CensusColumnNull($this, 'Other', 'Other Protestant dissenters'),
            new CensusColumnNull($this, 'Observations', 'Observations'),
        ];
    }
}
