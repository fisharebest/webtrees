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

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Charts\BarChartData;
use Fisharebest\Webtrees\Charts\ChartDataInterface;
use Fisharebest\Webtrees\Date;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;

use function array_keys;
use function array_pop;
use function floor;
use function max;
use function min;
use function str_contains;
use function usort;

class SurnameStatisticsService
{
    /**
     * Parent-child links can join two lines or form cycles. Visit each person only once.
     *
     * @param Collection<Individual> $individuals
     * @return list<array{head:Individual,size:int}>
     */
    public function branches(Collection $individuals): array
    {
        $members = [];
        foreach ($individuals as $individual) {
            $members[$individual->xref()] = $individual;
        }

        $links = [];
        $children = [];
        foreach ($individuals as $individual) {
            foreach ($individual->childFamilies() as $family) {
                if (!$family->canShow()) {
                    continue;
                }

                foreach ($family->spouses() as $parent) {
                    if (isset($members[$parent->xref()]) && $parent !== $individual) {
                        $links[$individual->xref()][] = $parent;
                        $links[$parent->xref()][] = $individual;
                        $children[$individual->xref()] = true;
                    }
                }
            }
        }

        $branches = [];
        foreach ($individuals as $individual) {
            if (!isset($members[$individual->xref()], $links[$individual->xref()])) {
                continue;
            }

            $pending = [$individual];
            $roots = [];
            $size = 0;
            while ($pending !== []) {
                $person = array_pop($pending);
                if (!isset($members[$person->xref()])) {
                    continue;
                }

                unset($members[$person->xref()]);
                ++$size;
                if (!isset($children[$person->xref()])) {
                    $roots[] = $person;
                }

                foreach ($links[$person->xref()] as $relative) {
                    $pending[] = $relative;
                }
            }

            // A cycle may leave the branch without a root.
            $head = $roots[0] ?? $individual;
            $earliest = null;
            foreach ($roots as $person) {
                $birth = $person->getBirthDate();
                if ($birth->isOK() && ($earliest === null || Date::compare($birth, $earliest) < 0)) {
                    $earliest = $birth;
                    $head = $person;
                }
            }

            $branches[] = ['head' => $head, 'size' => $size];
        }

        usort($branches, static fn (array $a, array $b): int => $b['size'] <=> $a['size']);

        return $branches;
    }

    /**
     * @param Collection<Individual> $individuals
     * @param Collection<Family>     $families
     */
    public function eventsByDecade(Collection $individuals, Collection $families): BarChartData
    {
        $counts = [];

        foreach (['BIRT' => $individuals, 'MARR' => $families, 'DEAT' => $individuals] as $event => $records) {
            foreach ($records as $record) {
                // Use one recorded date per event and record, not proxies or inferred dates.
                foreach ($record->getAllEventDates([$event]) as $date) {
                    if (!IndividualListService::hasBoundedDate($date)) {
                        continue;
                    }

                    $decade = (int) floor($date->gregorianYear() / 10) * 10;
                    $counts[$decade][$event] ??= 0;
                    ++$counts[$decade][$event];
                    break;
                }
            }
        }

        if ($counts === []) {
            return new BarChartData([], []);
        }

        $labels    = [];
        $births    = [];
        $marriages = [];
        $deaths    = [];
        $decades   = array_keys($counts);
        $last      = max($decades);

        for ($year = min($decades); $year <= $last; $year += 10) {
            $labels[]    = I18N::digits($year) . '–' . I18N::digits($year + 9);
            $births[]    = $counts[$year]['BIRT'] ?? 0;
            $marriages[] = $counts[$year]['MARR'] ?? 0;
            $deaths[]    = $counts[$year]['DEAT'] ?? 0;
        }

        return new BarChartData($labels, [
            ['label' => I18N::translate('Births'), 'data' => $births, 'backgroundColor' => ChartDataInterface::COLOR_LIVING],
            ['label' => I18N::translate('Marriages'), 'data' => $marriages, 'backgroundColor' => ChartDataInterface::COLOR_PALETTE[1]],
            ['label' => I18N::translate('Deaths'), 'data' => $deaths, 'backgroundColor' => ChartDataInterface::COLOR_DEAD],
        ]);
    }

    /**
     * @param Collection<Individual> $individuals
     * @param Collection<Family> $families
     * @return array{
     *     earliest_birth: Fact|null,
     *     earliest_place: Fact|null,
     *     average_children: float|null,
     *     families: int
     * }
     */
    public function summary(Collection $individuals, Collection $families): array
    {
        $earliest_birth = null;
        $earliest_place = null;
        $children       = 0;

        foreach ([...$individuals, ...$families] as $record) {
            foreach ($record->facts([], false, null, true) as $fact) {
                $tag = $fact->tag();
                if (
                    $tag === 'INDI:CHAN' || $tag === 'FAM:CHAN' ||
                    !str_contains($fact->gedcom(), "\n2 DATE ") ||
                    !IndividualListService::hasBoundedDate($fact->date())
                ) {
                    continue;
                }

                if ($tag === 'INDI:BIRT' && ($earliest_birth === null || Date::compare($fact->date(), $earliest_birth->date()) < 0)) {
                    $earliest_birth = $fact;
                }

                if ($fact->place()->gedcomName() !== '' && ($earliest_place === null || Date::compare($fact->date(), $earliest_place->date()) < 0)) {
                    $earliest_place = $fact;
                }
            }
        }

        foreach ($families as $family) {
            $children += $family->numberOfChildren();
        }

        return [
            'average_children' => $families->isEmpty() ? null : $children / $families->count(),
            'earliest_birth'   => $earliest_birth,
            'earliest_place'   => $earliest_place,
            'families'         => $families->count(),
        ];
    }
}
