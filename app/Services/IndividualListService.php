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
 */

declare(strict_types=1);

namespace Fisharebest\Webtrees\Services;

use Fisharebest\Webtrees\Date;
use Fisharebest\Webtrees\Enums\DateType;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Individual;

use function in_array;
use function min;
use function str_contains;

class IndividualListService
{
    /**
     * @return iterable<int,Fact> Visible events during life, keyed by Gregorian year.
     */
    public static function datedEvents(Individual $individual, int $today): iterable
    {
        $events = $individual->facts([], false, null, true);
        foreach ($individual->spouseFamilies() as $family) {
            if ($family->canShow()) {
                $events = $events->concat($family->facts(['MARR', 'DIV', 'CENS', 'RESI', 'ENGA'], false, null, true));
            }
        }

        foreach ($events as $fact) {
            if (
                !str_contains($fact->gedcom(), "\n2 DATE ") ||
                in_array($fact->tag(), ['INDI:CHAN', 'INDI:BURI', 'INDI:CREM', 'INDI:PROB', 'INDI:OBJE', 'INDI:SOUR'], true)
            ) {
                continue;
            }

            $date = $fact->date();
            if (self::hasBoundedDate($date) && $date->gregorianYear() <= $today) {
                yield $date->gregorianYear() => $fact;
            }
        }
    }

    public static function hasBoundedDate(Date $date): bool
    {
        return $date->isOK() && !in_array($date->type, [DateType::Before, DateType::After, DateType::From, DateType::To], true);
    }

    /**
     * @return array{int,int}|null Inclusive Gregorian years, if there is dated evidence.
     */
    public static function lifespan(Individual $individual, int $today): array|null
    {
        if (!$individual->canShow()) {
            return null;
        }

        $birth = $individual->getEstimatedBirthDate();
        if ($birth->isOK()) {
            $start = $birth->gregorianYear();
        } else {
            $start = null;
            foreach (self::datedEvents($individual, $today) as $year => $fact) {
                if ($start === null || $year < $start) {
                    $start = $year;
                }
            }
            if ($start === null) {
                return null;
            }
        }

        $death = $individual->getEstimatedDeathDate();
        $end   = $death->isOK() ? $death->gregorianYear() : $start + (int) $individual->tree()->getPreference('MAX_ALIVE_AGE');

        return [$start, min($end, $today)];
    }
}
