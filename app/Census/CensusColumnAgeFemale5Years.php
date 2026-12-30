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

use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;

final readonly class CensusColumnAgeFemale5Years extends AbstractCensusColumn implements CensusColumnInterface
{
    public function generate(Individual $individual, Individual $head): string
    {
        if ($individual->sex() !== Sex::Female) {
            return '';
        }

        $years = $this->yearsBetween($individual->getEstimatedBirthDate(), $this->date());

        if ($years === null) {
            return '';
        }

        if ($years > 15) {
            $years -= $years % 5;
        }

        return I18N::number($years);
    }
}
