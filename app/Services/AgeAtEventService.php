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

namespace Fisharebest\Webtrees\Services;

use Fisharebest\Webtrees\Age;
use Fisharebest\Webtrees\Date;
use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Gedcom;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Individual;

use function array_filter;
use function explode;
use function in_array;
use function preg_match;

class AgeAtEventService
{
    private const array TAGS_WITHOUT_CALCULATED_AGE = ['BIRT', '_CREA', '_TODO', 'BAPL', 'CONL', 'ENDL', 'SLGC', 'SLGS'];

    /**
     * The page determines whose age to calculate. The fact determines whose age was recorded.
     *
     * @return array<string,array{sex:Sex, age:Age, since_death:bool, warning:bool}>
     */
    public function calculatedAges(Fact $fact, Individual|Family $record): array
    {
        [, $tag] = explode(':', $fact->tag());

        if (in_array($tag, self::TAGS_WITHOUT_CALCULATED_AGE, true)) {
            return [];
        }

        $date = $fact->date();
        if (!$date->isOK()) {
            return [];
        }

        $individual_page = $record instanceof Individual;
        $ages            = [];

        foreach ($this->people($fact, $record) as $role => $person) {
            $death_date         = null;
            $buried_or_cremated = false;

            foreach ($person->facts(Gedcom::DEATH_EVENTS) as $event) {
                if (!$event->date()->isOK()) {
                    continue;
                }

                if ($event->tag() === 'INDI:DEAT') {
                    $death_date = $event->date();
                    break;
                }

                if (Date::compare($event->date(), $date) <= 0) {
                    $buried_or_cremated = true;
                }
            }

            // Burial and cremation bound the lifetime but cannot date the death.
            if ($death_date === null && $buried_or_cremated) {
                continue;
            }

            // Only individual pages distinguish events on the day of death.
            $origin = null;

            if ($tag !== 'DEAT' && $death_date !== null) {
                if ($individual_page) {
                    $since_death = Date::compare($death_date, $date) <= 0;
                } else {
                    $since_death = Date::compare($date, $death_date) > 0 && $person->isDead();
                }

                if ($since_death) {
                    $origin = $death_date;
                }
            }

            $age = new Age($origin ?? $person->getBirthDate(), $date);

            if (!$age->isValid() || ($origin === null && $individual_page && $age->isZero())) {
                continue;
            }

            $ages[$role] = [
                'sex'         => $person->sex(),
                'age'         => $age,
                'since_death' => $origin !== null,
                'warning'     => $origin !== null && $fact->record() instanceof Family,
            ];
        }

        return $ages;
    }

    /**
     * @return list<array{age:Age, died:bool, sex:Sex}>
     */
    public function parentAges(Individual $child, Date $birth_date): array
    {
        $family = $child->childFamilies()->first();

        if (!$family instanceof Family || !$birth_date->isOK()) {
            return [];
        }

        $ages = [];

        foreach ($family->spouses() as $parent) {
            $sex        = $parent->sex();
            $death_date = $parent->getDeathDate();
            $cutoff     = $birth_date->minimumJulianDay() + ($sex === Sex::Female ? 90 : 0);
            $died       = $death_date->isOK() && $death_date->maximumJulianDay() < $cutoff;
            $age        = new Age($parent->getBirthDate(), $birth_date);

            if ($age->isValid() || $died) {
                $ages[] = ['age' => $age, 'died' => $died, 'sex' => $sex];
            }
        }

        return $ages;
    }

    /**
     * @return array<string,Individual>
     */
    private function people(Fact $fact, Individual|Family $record): array
    {
        if ($record instanceof Family) {
            return array_filter(['HUSB:AGE' => $record->husband(), 'WIFE:AGE' => $record->wife()]);
        }

        $owner = $fact->record();
        $role  = 'AGE';

        if ($owner instanceof Family && $fact->attribute('AGE') === '') {
            $role = match ($record) {
                $owner->husband() => 'HUSB:AGE',
                $owner->wife()    => 'WIFE:AGE',
                default           => 'AGE',
            };
        }

        return [$role => $record];
    }

    /**
     * @return array<string,string>
     */
    public function recordedAges(Fact $fact): array
    {
        $ages = ['AGE' => $fact->attribute('AGE'), 'HUSB:AGE' => '', 'WIFE:AGE' => ''];

        foreach (['HUSB', 'WIFE'] as $role) {
            if (preg_match('/\n2 ' . $role . '\n3 AGE (.+)/', $fact->gedcom(), $match) === 1) {
                $ages[$role . ':AGE'] = $match[1];
            }
        }

        return $ages;
    }

    public function showParentAges(Fact $fact, GedcomRecord $record): bool
    {
        return
            $record instanceof Individual &&
            $record === $fact->record() &&
            in_array(explode(':', $fact->tag())[1], Gedcom::BIRTH_EVENTS, true) &&
            $record->tree()->getPreference('SHOW_PARENTS_AGE') === '1';
    }
}
