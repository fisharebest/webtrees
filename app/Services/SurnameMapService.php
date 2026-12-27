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
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\PlaceLocation;
use Fisharebest\Webtrees\Registry;

use function array_key_exists;
use function array_keys;
use function count;
use function floor;
use function ksort;
use function str_contains;
use function usort;
use function view;

class SurnameMapService
{
    /**
     * @param Collection<Individual> $individuals
     * @param Collection<Family>     $families
     *
     * @return array{features:list<array<string,mixed>>,unmapped:list<array{place:string,individuals:int,events:int}>,periods:list<array{int,int,float,float}>}
     */
    public function allEventsByPlace(Collection $individuals, Collection $families, bool $map_enabled): array
    {
        $locations = [];
        $counts    = [];
        $periods   = [];
        $year      = Registry::timestampFactory()->now()->year;

        if ($map_enabled) {
            foreach ($individuals as $individual) {
                foreach ($this->locationPeriods($individual, $year, $locations) as $period) {
                    $periods[] = $period;
                }
            }
        }

        foreach ($this->eventRecords($individuals, $families) as [$record, $members]) {
            foreach ($record->facts([], false, null, true) as $fact) {
                if (!str_contains($fact->gedcom(), "\n2 PLAC ")) {
                    continue;
                }

                $place = $fact->place()->gedcomName();
                if ($place === '') {
                    continue;
                }

                [$latitude, $longitude] = $map_enabled ? $this->coordinates($fact, $locations) : [null, null];

                // Events at different addresses may share the same place name.
                $key = $place . ':' . $latitude . ':' . $longitude;
                $counts[$key] ??= [
                    'place'     => $place,
                    'latitude'  => $latitude,
                    'longitude' => $longitude,
                    'members'   => [],
                    'events'    => 0,
                ];
                $counts[$key]['members'] += $members;
                ++$counts[$key]['events'];
            }
        }

        usort($counts, static function (array $a, array $b): int {
            $order = count($b['members']) <=> count($a['members']);

            return $order !== 0 ? $order : I18N::compare($a['place'], $b['place']);
        });

        $features = [];
        $unmapped = [];

        foreach ($counts as $row) {
            $summary = ['place' => $row['place'], 'individuals' => count($row['members']), 'events' => $row['events']];
            if ($row['latitude'] === null || $row['longitude'] === null) {
                $unmapped[] = $summary;
                continue;
            }

            $features[] = [
                'type'       => 'Feature',
                'id'         => count($features),
                'geometry'   => [
                    'type'        => 'Point',
                    'coordinates' => [$row['longitude'], $row['latitude']],
                ],
                'properties' => [
                    'icon'    => ['color' => 'darkcyan', 'name' => 'map-marker-alt fas'],
                    'tooltip' => $row['place'],
                    'summary' => view('modules/surname-list/place', $summary),
                ],
            ];
        }

        return ['features' => $features, 'unmapped' => $unmapped, 'periods' => $periods];
    }

    /**
     * @param array<array-key,PlaceLocation|null> $locations
     * @return array{float|null,float|null}
     */
    private function coordinates(Fact $fact, array &$locations): array
    {
        $latitude  = $fact->latitude();
        $longitude = $fact->longitude();
        if ($latitude !== null && $longitude !== null) {
            return [$latitude, $longitude];
        }

        $place = $fact->place()->gedcomName();
        if (!array_key_exists($place, $locations)) {
            // Looking up coordinates via id() would create rows for unknown places.
            $location = new PlaceLocation($place);
            $locations[$place] = $location->exists() ? $location : null;
        }

        return [$locations[$place]?->latitude(), $locations[$place]?->longitude()];
    }

    /**
     * Associate each record with the surname bearers who share its events.
     *
     * @param Collection<Individual> $individuals
     * @param Collection<Family>     $families
     * @return iterable<array{Individual|Family,array<array-key,true>}>
     */
    private function eventRecords(Collection $individuals, Collection $families): iterable
    {
        $matches = [];
        foreach ($individuals as $individual) {
            $matches[$individual->xref()] = true;
            yield [$individual, [$individual->xref() => true]];
        }

        foreach ($families as $family) {
            $members = [];
            foreach ($family->spouses() as $spouse) {
                if (isset($matches[$spouse->xref()])) {
                    $members[$spouse->xref()] = true;
                }
            }

            if ($members !== []) {
                yield [$family, $members];
            }
        }
    }

    /**
     * Cover the estimated lifespan with the nearest dated, mapped positions.
     *
     * @param array<array-key,PlaceLocation|null> $locations
     * @return iterable<array{int,int,float,float}> First year, last year, latitude, longitude.
     */
    private function locationPeriods(Individual $individual, int $today, array &$locations): iterable
    {
        $lifespan = IndividualListService::lifespan($individual, $today);
        if ($lifespan === null) {
            return;
        }

        [$start, $end] = $lifespan;
        $positions = [];
        foreach (IndividualListService::datedEvents($individual, $today) as $year => $fact) {
            if ($year < $start || $year > $end || $fact->place()->gedcomName() === '') {
                continue;
            }

            [$latitude, $longitude] = $this->coordinates($fact, $locations);
            if ($latitude === null || $longitude === null) {
                continue;
            }

            if (
                !isset($positions[$year]) || $fact->tag() === 'INDI:DEAT' ||
                ($positions[$year]['fact']->tag() !== 'INDI:DEAT' && $fact->date()->julianDay() >= $positions[$year]['fact']->date()->julianDay())
            ) {
                $positions[$year] = ['fact' => $fact, 'latitude' => $latitude, 'longitude' => $longitude];
            }
        }

        if ($positions === []) {
            return;
        }

        ksort($positions);
        $years = array_keys($positions);
        foreach ($years as $index => $year) {
            // At the midpoint, keep the earlier position for one final year.
            $until = isset($years[$index + 1]) ? (int) floor(($year + $years[$index + 1]) / 2) : $end;
            yield [$start, $until, $positions[$year]['latitude'], $positions[$year]['longitude']];
            $start = $until + 1;
        }
    }
}
