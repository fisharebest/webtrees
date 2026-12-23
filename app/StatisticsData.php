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

namespace Fisharebest\Webtrees;

use Fisharebest\Collection\Collection;
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Webtrees\Charts\GeoChartData;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Elements\UnknownElement;
use Fisharebest\Webtrees\Enums\ContactMethod;
use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\Enums\TextDirection;
use Fisharebest\Webtrees\Http\Controllers\Message;
use Fisharebest\Webtrees\Module\IndividualListModule;
use Fisharebest\Webtrees\Module\ModuleInterface;
use Fisharebest\Webtrees\Module\ModuleListInterface;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\UserService;
use SortDirection;

use function abs;
use function array_keys;
use function array_map;
use function array_reverse;
use function array_shift;
use function array_slice;
use function arsort;
use function asort;
use function count;
use function e;
use function explode;
use function floor;
use function implode;
use function in_array;
use function preg_match;
use function preg_quote;
use function route;
use function sprintf;
use function str_replace;
use function strip_tags;
use function uksort;
use function view;

readonly class StatisticsData
{
    public function __construct(
        private Tree $tree,
        private UserService $user_service,
    ) {
    }

    public function averageChildrenPerFamily(): float
    {
        $row = DB::query()
            ->select(DB::alias(DB::avg('f_numchil'), 'average'))
            ->from('families')
            ->whereEqual('f_file', $this->tree->id())
            ->first();

        return (float) $row->average;
    }

    public function averageLifespanDays(Sex|null $sex): int
    {
        $row = $this->birthAndDeathQuery($sex)
            ->select(DB::alias(DB::avg(DB::subtract(DB::column('death.d_julianday2'), DB::column('birth.d_julianday1'))), 'days'))
            ->first();

        return (int) $row->days;
    }

    /**
     * @return Collection<int>
     */
    public function commonGivenNames(Sex|null $sex, int $threshold, int $limit): Collection
    {
        $query = DB::query()
            ->from('name')
            ->whereEqual('n_file', $this->tree->id())
            ->whereNotEqual('n_type', '_MARNM')
            ->whereNotEqual('n_givn', Individual::PRAENOMEN_NESCIO)
            ->whereGreaterThan(DB::length('n_givn'), 1);

        if ($sex !== null) {
            $query = $query
                ->join('individuals', ['i_file' => 'n_file', 'i_id' => 'n_id'])
                ->whereEqual('i_sex', $sex->value);
        }

        $rows = $query
            ->groupBy('n_givn')
            ->pluck(DB::countDistinct('n_id'), 'n_givn', in: Collection::class)
            ->map(static fn (int|string $count): int => (int) $count);

        $given_names = [];

        foreach ($rows as $n_givn => $count) {
            // Split “John Thomas” into “John” and “Thomas” and count against both totals
            foreach (explode(' ', (string) $n_givn) as $given) {
                // Exclude initials and particles.
                if (preg_match('/^([A-Z]|[a-z]{1,3})$/', $given) !== 1) {
                    $given_names[$given] ??= 0;
                    $given_names[$given] += $count;
                }
            }
        }

        return (new Collection($given_names))
            ->sort(static fn (int $left, int $right): int => $right <=> $left)
            ->slice(0, $limit)
            ->filter(static fn (int $count): bool => $count >= $threshold);
    }

    /**
     * @return array<array<int>>
     */
    public function commonSurnames(int $limit, int $threshold, string $sort): array
    {
        // Use the count of base surnames.
        $top_surnames = $limit === 0 ? [] : DB::query()
            ->from('name')
            ->whereEqual('n_file', $this->tree->id())
            ->whereNotEqual('n_type', '_MARNM')
            ->whereNotIn('n_surn', ['', Individual::NOMEN_NESCIO])
            ->groupBy('n_surn')
            ->havingGreaterThanOrEqual(DB::count('n_surn'), $threshold)
            ->orderBy(DB::descending(DB::count('n_surn')))
            ->limit($limit)
            ->pluck('n_surn');

        $surnames = [];

        foreach ($top_surnames as $top_surname) {
            $surnames[$top_surname] = DB::query()
                ->from('name')
                ->whereEqual('n_file', $this->tree->id())
                ->whereNotEqual('n_type', '_MARNM')
                ->whereEqual('n_surn', $top_surname)
                ->groupBy('n_surn')
                ->orderBy(DB::ascending('n_surn'))
                ->pluck(DB::count('n_surn'), 'n_surn', in: Collection::class)
                ->map(static fn (int|string $count): int => (int) $count)
                ->array();
        }

        switch ($sort) {
            default:
            case 'alpha':
                uksort($surnames, I18N::compare(...));
                break;
            case 'count':
                break;
            case 'rcount':
                $surnames = array_reverse($surnames, true);
                break;
        }

        return $surnames;
    }

    /**
     * @param array<string> $events
     */
    public function countAllEvents(array $events): int
    {
        return DB::query()
            ->from('dates')
            ->whereEqual('d_file', $this->tree->id())
            ->whereIn('d_fact', $events)
            ->count();
    }

    public function countAllPlaces(): int
    {
        return DB::query()
            ->from('places')
            ->whereEqual('p_file', $this->tree->id())
            ->count();
    }

    public function countAllRecords(): int
    {
        return
            $this->countIndividuals() +
            $this->countFamilies() +
            $this->countMedia() +
            $this->countNotes() +
            $this->countRepositories() +
            $this->countSources();
    }

    public function countChildren(): int
    {
        return (int) DB::query()
            ->from('families')
            ->whereEqual('f_file', $this->tree->id())
            ->value(DB::sum('f_numchil'));
    }

    /**
     * @return array<array{place:Place,count:int}>
     */
    public function countCountries(int $limit): array
    {
        if ($limit === 0) {
            return [];
        }

        return DB::query()
            ->select(DB::alias(DB::count('*'), 'total'), 'p_place AS place')
            ->from('places')
            ->join('placelinks', ['pl_file' => 'p_file', 'pl_p_id' => 'p_id'])
            ->whereEqual('p_file', $this->tree->id())
            ->whereEqual('p_parent_id', 0)
            ->groupBy('p_place')
            ->orderBy(
                DB::descending(DB::count('*')),
                DB::ascending('p_place'),
            )
            ->limit($limit)
            ->get(in: Collection::class)
            ->map(fn (object $row): array => [
                'place' => new Place($row->place, $this->tree),
                'count' => (int) $row->total,
            ])
            ->array();
    }

    private function countEventQuery(string $event, int $year1 = 0, int $year2 = 0): QueryBuilder
    {
        $query = DB::query()
            ->from('dates')
            ->whereEqual('d_file', $this->tree->id())
            ->whereEqual('d_fact', $event)
            ->whereIn('d_type', ['@#DGREGORIAN@', '@#DJULIAN@']);

        if ($year1 !== 0 && $year2 !== 0) {
            $query = $query->whereBetween('d_year', $year1, $year2);
        } else {
            $query = $query->whereNotEqual('d_year', 0);
        }

        return $query;
    }

    /**
     * @return array<string,int>
     */
    public function countEventsByMonth(string $event, int $year1, int $year2): array
    {
        return $this->countEventQuery($event, $year1, $year2)
            ->groupBy('d_month')
            ->pluck(DB::count(), 'd_month', in: Collection::class)
            ->map(static fn (int|string $total): int => (int) $total)
            ->array();
    }

    /**
     * @return array<object{month:string,sex:string,total:int}>
     */
    public function countEventsByMonthAndSex(string $event, int $year1, int $year2): array
    {
        $rows = $this->countEventQuery($event, $year1, $year2)
            ->select('d_month', 'i_sex', DB::alias(DB::count('*'), 'total'))
            ->join('individuals', ['i_id' => 'd_gid', 'i_file' => 'd_file'])
            ->groupBy('i_sex', 'd_month')
            ->get();

        return array_map(static fn (object $row): object => (object) [
            'month' => $row->d_month,
            'sex'   => $row->i_sex,
            'total' => (int) $row->total,
        ], $rows);
    }

    /**
     * @return array<int,array{0:string,1:int}>
     */
    public function countEventsByCentury(string $event): array
    {
        return $this->countEventQuery($event, 0, 0)
            ->select(
                DB::alias(DB::round(DB::divide(DB::add(DB::column('d_year'), DB::value(49)), DB::value(100)), 0), 'century'),
                DB::alias(DB::count('*'), 'total'),
            )
            ->groupBy('century')
            ->orderBy(DB::ascending('century'))
            ->get(in: Collection::class)
            ->map(fn (object $row): array => [$this->centuryName((int) $row->century), (int) $row->total])
            ->array();
    }

    public function countFamilies(): int
    {
        return DB::query()
            ->from('families')
            ->whereEqual('f_file', $this->tree->id())
            ->count();
    }

    /**
     * @param array<string> $events
     */
    public function countFamiliesWithEvents(array $events): int
    {
        return DB::query()
            ->from('dates')
            ->join('families', ['f_id' => 'd_gid', 'f_file' => 'd_file'])
            ->whereEqual('d_file', $this->tree->id())
            ->whereIn('d_fact', $events)
            ->count();
    }

    public function countFamiliesWithNoChildren(): int
    {
        return DB::query()
            ->from('families')
            ->whereEqual('f_file', $this->tree->id())
            ->whereEqual('f_numchil', 0)
            ->count();
    }

    public function countFamiliesWithSources(): int
    {
        return DB::query()
            ->from('families')
            ->join('link', ['f_id' => 'l_from', 'f_file' => 'l_file'])
            ->whereEqual('l_file', $this->tree->id())
            ->whereEqual('l_type', 'SOUR')
            ->countDistinct('f_id');
    }

    /**
     * @return array<string,int>
     */
    public function countFirstChildrenByMonth(int $year1, int $year2): array
    {
        return $this->countFirstChildrenQuery($year1, $year2)
            ->groupBy('d_month')
            ->pluck(DB::count(), 'd_month', in: Collection::class)
            ->map(static fn (int|string $total): int => (int) $total)
            ->array();
    }

    /**
     * @return array<object{month:string,sex:string,total:int}>
     */
    public function countFirstChildrenByMonthAndSex(int $year1, int $year2): array
    {
        $rows = $this->countFirstChildrenQuery($year1, $year2)
            ->select('d_month', 'i_sex', DB::alias(DB::count('*'), 'total'))
            ->join('individuals', ['i_file' => 'l_file', 'i_id' => 'l_to'])
            ->groupBy('d_month', 'i_sex')
            ->get();

        return array_map(static fn (object $row): object => (object) [
            'month' => $row->d_month,
            'sex'   => $row->i_sex,
            'total' => (int) $row->total,
        ], $rows);
    }

    private function countFirstChildrenQuery(int $year1, int $year2): QueryBuilder
    {
        $first_child_subquery = DB::query()
            ->select('l_from AS family_id', DB::alias(DB::min('d_julianday1'), 'min_birth_jd'))
            ->from('link')
            ->join('dates', ['d_gid' => 'l_to', 'd_file' => 'l_file'])
            ->whereNotEqual('d_julianday1', 0)
            ->whereIn('d_month', ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'])
            ->whereEqual('l_file', $this->tree->id())
            ->whereEqual('l_type', 'CHIL')
            ->groupBy('l_from');

        $query = DB::query()
            ->withCte('first_child', $first_child_subquery)
            ->from('link')
            ->join('dates', ['d_gid' => 'l_to', 'd_file' => 'l_file'])
            ->join('first_child', ['first_child.family_id' => 'l_from', 'first_child.min_birth_jd' => 'd_julianday1'])
            ->whereEqual('link.l_file', $this->tree->id())
            ->whereEqual('link.l_type', 'CHIL');

        if ($year1 !== 0 && $year2 !== 0) {
            $query = $query->whereBetween('d_year', $year1, $year2);
        }

        return $query;
    }

    /**
     * @return array<string,int>
     */
    public function countFirstMarriagesByMonth(Tree $tree, int $year1, int $year2): array
    {
        $query = DB::query()
            ->select('f_husb AS husb', 'f_wife AS wife', 'd_month AS month')
            ->from('families')
            ->join('dates', ['d_gid' => 'f_id', 'd_file' => 'f_file'])
            ->whereEqual('f_file', $tree->id())
            ->whereEqual('d_fact', 'MARR')
            ->whereIn('d_month', ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'])
            ->whereNotEqual('d_julianday2', 0);

        if ($year1 !== 0 && $year2 !== 0) {
            $query = $query->whereBetween('d_year', $year1, $year2);
        }

        $rows = $query
            ->orderBy(DB::ascending('d_julianday2'))
            ->get();

        $months = [
            'JAN' => 0,
            'FEB' => 0,
            'MAR' => 0,
            'APR' => 0,
            'MAY' => 0,
            'JUN' => 0,
            'JUL' => 0,
            'AUG' => 0,
            'SEP' => 0,
            'OCT' => 0,
            'NOV' => 0,
            'DEC' => 0,
        ];
        $seen   = [];

        foreach ($rows as $row) {
            if (!in_array($row->husb, $seen, true) && !in_array($row->wife, $seen, true)) {
                $months[$row->month]++;
                $seen[] = $row->husb;
                $seen[] = $row->wife;
            }
        }

        return $months;
    }

    /**
     * @param array<string> $names
     */
    public function countGivenNames(array $names): int
    {
        if ($names === []) {
            // Count number of distinct given names.
            return DB::query()
                ->from('name')
                ->whereEqual('n_file', $this->tree->id())
                ->whereNotEqual('n_givn', Individual::PRAENOMEN_NESCIO)
                ->whereNotNull('n_givn')
                ->countDistinct('n_givn');
        }

        // Count number of occurrences of specific given names.
        return DB::query()
            ->from('name')
            ->whereEqual('n_file', $this->tree->id())
            ->whereIn('n_givn', $names)
            ->count('n_givn');
    }

    public function countHits(string $page_name, string $page_parameter): int
    {
        return (int) DB::query()
            ->from('hit_counter')
            ->whereEqual('gedcom_id', $this->tree->id())
            ->whereEqual('page_name', $page_name)
            ->whereEqual('page_parameter', $page_parameter)
            ->value(DB::sum('page_count'));
    }

    public function countIndividuals(): int
    {
        return DB::query()
            ->from('individuals')
            ->whereEqual('i_file', $this->tree->id())
            ->count();
    }

    public function countIndividualsBySex(Sex $sex): int
    {
        return DB::query()
            ->from('individuals')
            ->whereEqual('i_file', $this->tree->id())
            ->whereEqual('i_sex', $sex->value)
            ->count();
    }

    public function countIndividualsDeceased(): int
    {
        return DB::query()
            ->from('individuals')
            ->whereEqual('i_file', $this->tree->id())
            ->whereNested(static function (QueryBuilder $query): QueryBuilder {
                foreach (Gedcom::DEATH_EVENTS as $death_event) {
                    $query = $query->orWhereLike('i_gedcom', "%\n1 " . $death_event . '%');
                }

                return $query;
            })
            ->count();
    }

    public function countIndividualsLiving(): int
    {
        $query = DB::query()
            ->from('individuals')
            ->whereEqual('i_file', $this->tree->id());

        foreach (Gedcom::DEATH_EVENTS as $death_event) {
            $query = $query->whereNotLike('i_gedcom', "%\n1 " . $death_event . '%');
        }

        return $query->count();
    }

    /**
     * @param array<string> $events
     */
    public function countIndividualsWithEvents(array $events): int
    {
        return DB::query()
            ->from('dates')
            ->join('individuals', ['i_id' => 'd_gid', 'i_file' => 'd_file'])
            ->whereEqual('d_file', $this->tree->id())
            ->whereIn('d_fact', $events)
            ->countDistinct('i_id');
    }

    public function countIndividualsWithSources(): int
    {
        return DB::query()
            ->from('individuals')
            ->join('link', ['i_id' => 'l_from', 'i_file' => 'l_file'])
            ->whereEqual('l_file', $this->tree->id())
            ->whereEqual('l_type', 'SOUR')
            ->countDistinct('i_id');
    }

    public function countMarriedFemales(): int
    {
        return DB::query()
            ->from('families')
            ->whereEqual('f_file', $this->tree->id())
            ->whereLike('f_gedcom', "%\n1 MARR%")
            ->countDistinct('f_wife');
    }

    public function countMarriedMales(): int
    {
        return DB::query()
            ->from('families')
            ->whereEqual('f_file', $this->tree->id())
            ->whereLike('f_gedcom', "%\n1 MARR%")
            ->countDistinct('f_husb');
    }

    public function countMedia(string $type = 'all'): int
    {
        $query = DB::query()
            ->from('media_file')
            ->whereEqual('m_file', $this->tree->id());

        if ($type !== 'all') {
            $query = $query->whereEqual('source_media_type', $type);
        }

        return $query->count();
    }

    /**
     * @return array<array{0:string,1:int}>
     */
    public function countMediaByType(): array
    {
        $element = Registry::elementFactory()->make('OBJE:FILE:FORM:TYPE');
        $values  = $element->values();

        return DB::query()
            ->select(DB::alias(DB::count('*'), 'total'), 'source_media_type')
            ->from('media_file')
            ->whereEqual('m_file', $this->tree->id())
            ->groupBy('source_media_type')
            ->get(in: Collection::class)
            ->map(static fn (object $row): array => [
                $values[$element->canonical($row->source_media_type)] ?? I18N::translate('Other'),
                (int) $row->total,
            ])
            ->array();
    }

    public function countMediaObjects(): int
    {
        return DB::query()
            ->from('media')
            ->whereEqual('m_file', $this->tree->id())
            ->count();
    }

    public function countNotes(): int
    {
        return DB::query()
            ->from('other')
            ->whereEqual('o_file', $this->tree->id())
            ->whereEqual('o_type', 'NOTE')
            ->count();
    }

    /**
     * @param array<string> $events
     */
    public function countOtherEvents(array $events): int
    {
        return DB::query()
            ->from('dates')
            ->whereEqual('d_file', $this->tree->id())
            ->whereNotIn('d_fact', $events)
            ->count();
    }

    /**
     * @param array<string> $rows
     *
     * @return array<array{place:Place,count:int}>
     */
    private function countPlaces(array $rows, string $event, int $limit): array
    {
        $places = [];

        foreach ($rows as $gedcom) {
            if (preg_match('/\n1 ' . $event . '(?:\n[2-9].*)*\n2 PLAC (.+)/', $gedcom, $match) === 1) {
                $places[$match[1]] ??= 0;
                $places[$match[1]]++;
            }
        }

        arsort($places);

        $records = [];

        foreach (array_slice($places, 0, $limit) as $place => $count) {
            $records[] = [
                'place' => new Place((string) $place, $this->tree), // @phpstan-ignore cast.useless (PHP converts numeric string keys to int)
                'count' => $count,
            ];
        }

        return $records;
    }

    /**
     * @return array<array{place:Place,count:int}>
     */
    public function countPlacesForFamilies(string $event, int $limit): array
    {
        $rows = DB::query()
            ->from('families')
            ->whereEqual('f_file', $this->tree->id())
            ->whereLike('f_gedcom', "%\n2 PLAC %")
            ->pluck('f_gedcom');

        return $this->countPlaces($rows, $event, $limit);
    }

    /**
     * @return array<array{place:Place,count:int}>
     */
    public function countPlacesForIndividuals(string $event, int $limit): array
    {
        $rows = DB::query()
            ->from('individuals')
            ->whereEqual('i_file', $this->tree->id())
            ->whereLike('i_gedcom', "%\n2 PLAC %")
            ->pluck('i_gedcom');

        return $this->countPlaces($rows, $event, $limit);
    }

    public function countRepositories(): int
    {
        return DB::query()
            ->from('other')
            ->whereEqual('o_file', $this->tree->id())
            ->whereEqual('o_type', 'REPO')
            ->count();
    }

    public function countSources(): int
    {
        return DB::query()
            ->from('sources')
            ->whereEqual('s_file', $this->tree->id())
            ->count();
    }

    /**
     * @param array<string> $names
     */
    public function countSurnames(array $names): int
    {
        if ($names === []) {
            // Count number of distinct surnames
            return DB::query()
                ->from('name')
                ->whereEqual('n_file', $this->tree->id())
                ->whereNotNull('n_surn')
                ->countDistinct('n_surn');
        }

        // Count number of occurrences of specific surnames.
        return DB::query()
            ->from('name')
            ->whereEqual('n_file', $this->tree->id())
            ->whereIn('n_surn', $names)
            ->count('n_surn');
    }

    public function countTreeFavorites(): int
    {
        return DB::query()
            ->from('favorite')
            ->whereEqual('gedcom_id', $this->tree->id())
            ->count();
    }

    public function countTreeNews(): int
    {
        return DB::query()
            ->from('news')
            ->whereEqual('gedcom_id', $this->tree->id())
            ->count();
    }

    public function countUserfavorites(): int
    {
        $query   = DB::query()->from('favorite');
        $user_id = Auth::id();

        if ($user_id === null) {
            $query = $query->whereNull('user_id');
        } else {
            $query = $query->whereEqual('user_id', $user_id);
        }

        return $query->count();
    }

    public function countUserJournal(): int
    {
        $query   = DB::query()->from('news');
        $user_id = Auth::id();

        if ($user_id === null) {
            $query = $query->whereNull('user_id');
        } else {
            $query = $query->whereEqual('user_id', $user_id);
        }

        return $query->count();
    }

    public function countUserMessages(): int
    {
        $query   = DB::query()->from('message');
        $user_id = Auth::id();

        if ($user_id === null) {
            $query = $query->whereNull('user_id');
        } else {
            $query = $query->whereEqual('user_id', $user_id);
        }

        return $query->count();
    }

    /**
     * @return array<int,object{family:Family,children:int}>
     */
    public function familiesWithTheMostChildren(int $limit): array
    {
        if ($limit === 0) {
            return [];
        }

        return DB::query()
            ->select('*')
            ->from('families')
            ->whereEqual('f_file', $this->tree->id())
            ->orderBy(DB::descending('f_numchil'))
            ->limit($limit)
            ->get(in: Collection::class)
            ->map(fn (object $row): object => (object) [
                'family'   => Registry::familyFactory()->make($row->f_id, $this->tree, $row->f_gedcom),
                'children' => (int) $row->f_numchil,
            ])
            ->array();
    }

    /**
     * @param array<string> $events
     *
     * @return object{id:string,year:int,fact:string,type:string}|null
     */
    private function firstEvent(array $events, SortDirection $order): object|null
    {
        if ($events === []) {
            $events = [
                ...Gedcom::BIRTH_EVENTS,
                ...Gedcom::DEATH_EVENTS,
                ...Gedcom::MARRIAGE_EVENTS,
                ...Gedcom::DIVORCE_EVENTS,
            ];
        }

        $row = DB::query()
            ->select('d_gid AS id', 'd_year AS year', 'd_fact AS fact', 'd_type AS type')
            ->from('dates')
            ->whereEqual('d_file', $this->tree->id())
            ->whereIn('d_fact', $events)
            ->whereNotEqual('d_julianday1', 0)
            ->orderBy(DB::order('d_julianday1', $order))
            ->first();

        if ($row === null) {
            return null;
        }

        return (object) [
            'id'   => $row->id,
            'year' => (int) $row->year,
            'fact' => $row->fact,
            'type' => $row->type,
        ];
    }

    /**
     * @param array<string> $events
     */
    public function firstEventName(array $events, SortDirection $order): string
    {
        $row = $this->firstEvent($events, $order);

        if ($row !== null) {
            $record = Registry::gedcomRecordFactory()->make($row->id, $this->tree);

            if ($record instanceof GedcomRecord) {
                return '<a href="' . e($record->url()) . '">' . $record->fullName() . '</a>';
            }
        }

        return '';
    }

    /**
     * @param array<string> $events
     */
    public function firstEventPlace(array $events, SortDirection $order): string
    {
        $row = $this->firstEvent($events, $order);

        if ($row !== null) {
            $record = Registry::gedcomRecordFactory()->make($row->id, $this->tree);
            $fact   = null;

            if ($record instanceof GedcomRecord) {
                $fact = $record->facts([$row->fact])->first();
            }

            if ($fact instanceof Fact) {
                return $fact->place()->shortName();
            }
        }

        return I18N::translate('Private');
    }

    /**
     * @param array<string> $events
     */
    public function firstEventRecord(array $events, SortDirection $order): string
    {
        $row    = $this->firstEvent($events, $order);
        $result = I18N::translate('This information is not available.');

        if ($row !== null) {
            $record = Registry::gedcomRecordFactory()->make($row->id, $this->tree);

            if ($record instanceof GedcomRecord && $record->canShow()) {
                $result = $record->formatList();
            } else {
                $result = I18N::translate('This information is private and cannot be shown.');
            }
        }

        return $result;
    }

    /**
     * @param array<string> $events
     */
    public function firstEventType(array $events, SortDirection $order): string
    {
        $row = $this->firstEvent($events, $order);

        if ($row === null) {
            return '';
        }

        foreach ([Individual::RECORD_TYPE, Family::RECORD_TYPE] as $record_type) {
            $element = Registry::elementFactory()->make($record_type . ':' . $row->fact);

            if (!$element instanceof UnknownElement) {
                return $element->label();
            }
        }

        return $row->fact;
    }

    /**
     * @param array<string> $events
     */
    public function firstEventYear(array $events, SortDirection $order): string
    {
        $row = $this->firstEvent($events, $order);

        if ($row === null) {
            return '-';
        }

        if ($row->year < 0) {
            $date = new Date($row->type . ' ' . abs($row->year) . ' B.C.');
        } else {
            $date = new Date($row->type . ' ' . $row->year);
        }

        return $date->display();
    }

    public function isUserLoggedIn(int|null $user_id): bool
    {
        return $user_id !== null && DB::query()
                ->select('session_id')
                ->from('session')
                ->whereEqual('user_id', $user_id)
                ->exists();
    }

    public function latestUserId(): int|null
    {
        $user_id = DB::query()
            ->from('user')
            ->leftJoin('user_setting', ['user.user_id' => 'user_setting.user_id'])
            ->whereEqual('setting_name', UserInterface::PREF_TIMESTAMP_REGISTERED)
            ->orderBy(DB::descending('setting_value'))
            ->value('user.user_id');

        if ($user_id === null) {
            return null;
        }

        return (int) $user_id;
    }

    /**
     * @return array<object{family:Family,child1:Individual,child2:Individual,age:string}>
     */
    public function maximumAgeBetweenSiblings(int $limit): array
    {
        if ($limit === 0) {
            return [];
        }

        return DB::query()
            ->select(
                'link1.l_from AS family',
                'link1.l_to AS child1',
                'link2.l_to AS child2',
                DB::alias(DB::subtract(DB::column('child2.d_julianday2'), DB::column('child1.d_julianday1')), 'age')
            )
            ->distinct()
            ->from('link AS link1')
            ->join('link AS link2', [
                'link2.l_from' => 'link1.l_from',
                'link2.l_type' => 'link1.l_type',
                'link2.l_file' => 'link1.l_file',
            ])
            ->join('dates AS child1', ['child1.d_gid' => 'link1.l_to', 'child1.d_file' => 'link1.l_file'])
            ->join('dates AS child2', ['child2.d_gid' => 'link2.l_to', 'child2.d_file' => 'link2.l_file'])
            ->whereEqual('child1.d_fact', 'BIRT')
            ->whereNotEqual('child1.d_julianday1', 0)
            ->whereEqual('child2.d_fact', 'BIRT')
            ->whereGreaterThan('child2.d_julianday2', DB::column('child1.d_julianday1'))
            ->whereEqual('link1.l_type', 'CHIL')
            ->whereEqual('link1.l_file', $this->tree->id())
            ->orderBy(DB::descending('age'))
            ->limit($limit)
            ->get(in: Collection::class)
            ->map(fn (object $row): object => (object) [
                'family' => Registry::familyFactory()->make($row->family, $this->tree),
                'child1' => Registry::individualFactory()->make($row->child1, $this->tree),
                'child2' => Registry::individualFactory()->make($row->child2, $this->tree),
                'age'    => $this->calculateAge((int) $row->age),
            ])
            ->filter(static fn (object $row): bool => $row->family !== null)
            ->filter(static fn (object $row): bool => $row->child1 !== null)
            ->filter(static fn (object $row): bool => $row->child2 !== null)
            ->array();
    }

    /**
     * @return Collection<Individual>
     */
    public function topTenOldestAliveQuery(Sex|null $sex, int $limit): Collection
    {
        if ($limit === 0) {
            return new Collection();
        }

        $query = DB::query()
            ->select('individuals.*')
            ->from('dates')
            ->join('individuals', ['i_id' => 'd_gid', 'i_file' => 'd_file'])
            ->whereEqual('d_file', $this->tree->id())
            ->whereNotEqual('d_julianday1', 0)
            ->whereEqual('d_fact', 'BIRT')
            ->whereNotLike('i_gedcom', "%\n1 DEAT%")
            ->whereNotLike('i_gedcom', "%\n1 BURI%")
            ->whereNotLike('i_gedcom', "%\n1 CREM%");

        if ($sex !== null) {
            $query = $query->whereEqual('i_sex', $sex->value);
        }

        return $query
            ->groupBy('i_id', 'i_file', 'i_rin', 'i_sex', 'i_gedcom')
            ->orderBy(DB::ascending(DB::min('d_julianday1')))
            ->limit($limit)
            ->get(in: Collection::class)
            ->map(Registry::individualFactory()->mapper($this->tree))
            ->filter(GedcomRecord::accessFilter());
    }

    public function commonSurnamesQuery(string $type, bool $totals, int $threshold, int $limit, string $sort): string
    {
        $surnames = $this->commonSurnames($limit, $threshold, $sort);

        // find a module providing individual lists
        $module = Registry::container()->get(ModuleService::class)
            ->findByComponent(ModuleListInterface::class, $this->tree, Auth::user())
            ->first(static fn (ModuleInterface $module): bool => $module instanceof IndividualListModule);

        if ($type === 'list') {
            return view('lists/surnames-bullet-list', [
                'surnames' => $surnames,
                'module'   => $module,
                'totals'   => $totals,
                'tree'     => $this->tree,
            ]);
        }

        return view('lists/surnames-compact-list', [
            'surnames' => $surnames,
            'module'   => $module,
            'totals'   => $totals,
            'tree'     => $this->tree,
        ]);
    }

    /**
     * @return  array<object{age:float,century:int,sex:string}>
     */
    public function statsAge(): array
    {
        $rows = DB::query()
            ->select(
                DB::alias(
                    DB::divide(
                        DB::avg(DB::subtract(DB::column('death.d_julianday2'), DB::column('birth.d_julianday1'))),
                        DB::value(365.25),
                    ),
                    'age'
                ),
                DB::alias(DB::round(DB::divide(DB::add(DB::column('death.d_year'), DB::value(49)), DB::value(100)), 0), 'century'),
                'i_sex AS sex',
            )
            ->from('individuals')
            ->join('dates AS birth', ['birth.d_file' => 'i_file', 'birth.d_gid' => 'i_id'])
            ->join('dates AS death', ['death.d_file' => 'i_file', 'death.d_gid' => 'i_id'])
            ->whereEqual('i_file', $this->tree->id())
            ->whereEqual('birth.d_fact', 'BIRT')
            ->whereEqual('death.d_fact', 'DEAT')
            ->whereIn('birth.d_type', ['@#DGREGORIAN@', '@#DJULIAN@'])
            ->whereIn('death.d_type', ['@#DGREGORIAN@', '@#DJULIAN@'])
            ->whereGreaterThanOrEqual('death.d_julianday1', DB::column('birth.d_julianday2'))
            ->whereNotEqual('birth.d_julianday2', 0)
            ->groupBy('century', 'sex')
            ->orderBy(
                DB::ascending('century'),
                DB::ascending('sex'),
            )
            ->get();

        return array_map(static fn (object $row): object => (object) [
            'age'     => (float) $row->age,
            'century' => (int) $row->century,
            'sex'     => $row->sex,
        ], $rows);
    }

    /**
     * General query on ages.
     *
     * @return array<object{days:int}>
     */
    public function statsAgeQuery(Sex|null $sex, int $year1, int $year2): array
    {
        $query = $this->birthAndDeathQuery($sex);

        if ($year1 !== 0 && $year2 !== 0) {
            $query = $query
                ->whereIn('birth.d_type', ['@#DGREGORIAN@', '@#DJULIAN@'])
                ->whereIn('death.d_type', ['@#DGREGORIAN@', '@#DJULIAN@'])
                ->whereBetween('death.d_year', $year1, $year2);
        }

        return $query
            ->select(DB::alias(DB::subtract(DB::column('death.d_julianday2'), DB::column('birth.d_julianday1')), 'days'))
            ->orderBy(DB::descending('days'))
            ->get(in: Collection::class)
            ->map(static fn (object $row): object => (object) ['days' => (int) $row->days])
            ->array();
    }

    private function birthAndDeathQuery(Sex|null $sex): QueryBuilder
    {
        $query = DB::query()
            ->from('individuals')
            ->join('dates AS birth', ['birth.d_file' => 'i_file', 'birth.d_gid' => 'i_id'])
            ->join('dates AS death', ['death.d_file' => 'i_file', 'death.d_gid' => 'i_id'])
            ->whereEqual('i_file', $this->tree->id())
            ->whereEqual('birth.d_fact', 'BIRT')
            ->whereEqual('death.d_fact', 'DEAT')
            ->whereGreaterThanOrEqual('death.d_julianday1', DB::column('birth.d_julianday2'))
            ->whereNotEqual('birth.d_julianday2', 0);

        if ($sex !== null) {
            $query = $query->whereEqual('i_sex', $sex->value);
        }

        return $query;
    }

    /**
     * @return object{individual:Individual,days:int}|null
     */
    public function longlifeQuery(Sex|null $sex): object|null
    {
        return $this->birthAndDeathQuery($sex)
            ->select('individuals.*', DB::alias(DB::subtract(DB::column('death.d_julianday2'), DB::column('birth.d_julianday1')), 'days'))
            ->orderBy(DB::descending('days'))
            ->limit(1)
            ->get(in: Collection::class)
            ->map(fn (object $row): object => (object) [
                'individual' => Registry::individualFactory()->mapper($this->tree)($row),
                'days'       => (int) $row->days,
            ])
            ->first();
    }

    /**
     * @return Collection<object{individual:Individual,days:int}&\stdClass>
     */
    public function topTenOldestQuery(Sex|null $sex, int $limit): Collection
    {
        if ($limit === 0) {
            return new Collection();
        }

        return $this->birthAndDeathQuery($sex)
            ->select('individuals.*', DB::alias(DB::max(DB::subtract(DB::column('death.d_julianday2'), DB::column('birth.d_julianday1'))), 'days'))
            ->groupBy('i_id', 'i_file', 'i_rin', 'i_sex', 'i_gedcom')
            ->orderBy(DB::descending('days'))
            ->limit($limit)
            ->get(in: Collection::class)
            ->map(fn (object $row): object => (object) [
                'individual' => Registry::individualFactory()->mapper($this->tree)($row),
                'days'       => (int) $row->days,
            ]);
    }

    /**
     * Match country codes and names in any supported language to world-atlas feature IDs.
     *
     * @return array<string,int>
     */
    private function getCountryToNumericMap(): array
    {
        $country_to_numeric = [];

        $current_language = I18N::languageTag();

        try {
            foreach (I18N::allLanguages() as $language_tag => $endonym) {
                I18N::init($language_tag);

                foreach ($this->getAllCountries() as $numeric_code => $aliases) {
                    foreach ($aliases as $alias) {
                        $country_to_numeric[$alias] = $numeric_code;
                    }
                }
            }
        } finally {
            I18N::init($current_language);
        }

        return $country_to_numeric;
    }

    /**
     * @param array<int,int> $places
     */
    private function createChartData(array $places): GeoChartData
    {
        $countries = $this->getAllCountries();
        $features  = [];

        foreach ($places as $numeric_code => $count) {
            $features[] = [
                'id'    => sprintf('%03d', $numeric_code),
                'label' => $countries[$numeric_code][0],
                'value' => $count,
            ];
        }

        return new GeoChartData($features);
    }

    /**
     * @return array<int,int>
     */
    private function countIndividualsByCountry(Tree $tree): array
    {
        $rows = DB::query()
            ->from('places')
            ->join('placelinks', ['pl_file' => 'p_file', 'pl_p_id' => 'p_id'])
            ->join('individuals', ['pl_file' => 'i_file', 'pl_gid' => 'i_id'])
            ->whereEqual('p_file', $tree->id())
            ->whereEqual('p_parent_id', 0)
            ->groupBy('p_place')
            ->pluck(DB::count(), 'p_place');

        $totals = [];

        $country_to_numeric = $this->getCountryToNumericMap();

        foreach ($rows as $country => $count) {
            $country_code = $country_to_numeric[$country] ?? null;

            if ($country_code !== null) {
                $totals[$country_code] ??= 0;
                $totals[$country_code] += $count;
            }
        }

        return $totals;
    }

    /**
     * @return array<int,int>
     */
    private function countSurnamesByCountry(Tree $tree, string $surname): array
    {
        $rows = DB::query()
            ->from('places')
            ->join('placelinks', ['pl_file' => 'p_file', 'pl_p_id' => 'p_id'])
            ->join('name', ['n_file' => 'pl_file', 'n_id' => 'pl_gid'])
            ->whereEqual('p_file', $tree->id())
            ->whereEqual('p_parent_id', 0)
            ->whereEqual('n_surn', $surname)
            ->groupBy('p_place')
            ->pluck(DB::count(), 'p_place');

        $totals = [];

        $country_to_numeric = $this->getCountryToNumericMap();

        foreach ($rows as $country => $count) {
            $country_code = $country_to_numeric[$country] ?? null;

            if ($country_code !== null) {
                $totals[$country_code] ??= 0;
                $totals[$country_code] += $count;
            }
        }

        return $totals;
    }

    /**
     * @return array<int,int>
     */
    private function countFamilyEventsByCountry(Tree $tree, string $fact): array
    {
        $query = DB::query()
            ->select('p_place AS place', 'f_gedcom AS gedcom')
            ->from('places')
            ->join('placelinks', ['pl_file' => 'p_file', 'pl_p_id' => 'p_id'])
            ->join('families', ['pl_file' => 'f_file', 'pl_gid' => 'f_id'])
            ->whereEqual('p_file', $tree->id())
            ->whereEqual('p_parent_id', 0);

        return $this->filterEventPlaces($query, $fact);
    }

    /**
     * @return array<int,int>
     */
    private function countIndividualEventsByCountry(Tree $tree, string $fact): array
    {
        $query = DB::query()
            ->select('p_place AS place', 'i_gedcom AS gedcom')
            ->from('places')
            ->join('placelinks', ['pl_file' => 'p_file', 'pl_p_id' => 'p_id'])
            ->join('individuals', ['pl_file' => 'i_file', 'pl_gid' => 'i_id'])
            ->whereEqual('p_file', $tree->id())
            ->whereEqual('p_parent_id', 0);

        return $this->filterEventPlaces($query, $fact);
    }

    /**
     * @return array<int,int>
     */
    private function filterEventPlaces(QueryBuilder $query, string $fact): array
    {
        $totals = [];

        $country_to_numeric = $this->getCountryToNumericMap();

        foreach ($query->cursor() as $row) {
            $country_code = $country_to_numeric[$row->place] ?? null;

            if ($country_code !== null) {
                $place_regex = '/\n1 ' . $fact . '(?:\n[2-9].*)*\n2 PLAC.*[, ]' . preg_quote($row->place, '(?:\n|$)/i') . '\n/';

                if (preg_match($place_regex, $row->gedcom) === 1) {
                    $totals[$country_code] = 1 + ($totals[$country_code] ?? 0);
                }
            }
        }

        return $totals;
    }

    /**
     * Create a chart showing where events occurred.
     *
     * @param string $chart_shows The type of chart map to show
     * @param string $chart_type  The type of chart to show
     * @param string $surname     The surname for surname based distribution chart
     */
    public function chartDistribution(
        string $chart_shows = 'world',
        string $chart_type = '',
        string $surname = ''
    ): string {
        switch ($chart_type) {
            case 'surname_distribution_chart':
                $chart_title = I18N::translate('Surname distribution chart') . ': ' . $surname;
                $surnames    = $this->commonSurnames(1, 0, 'count');
                $surname     = I18N::listAnd(array_keys(array_shift($surnames) ?? []));
                $data        = $this->createChartData($this->countSurnamesByCountry($this->tree, $surname));
                break;

            case 'birth_distribution_chart':
                $chart_title = I18N::translate('Birth by country');
                $data        = $this->createChartData($this->countIndividualEventsByCountry($this->tree, 'BIRT'));
                break;

            case 'death_distribution_chart':
                $chart_title = I18N::translate('Death by country');
                $data        = $this->createChartData($this->countIndividualEventsByCountry($this->tree, 'DEAT'));
                break;

            case 'marriage_distribution_chart':
                $chart_title = I18N::translate('Marriage by country');
                $data        = $this->createChartData($this->countFamilyEventsByCountry($this->tree, 'MARR'));
                break;

            case 'indi_distribution_chart':
            default:
                $chart_title = I18N::translate('Individual distribution chart');
                $data        = $this->createChartData($this->countIndividualsByCountry($this->tree));
                break;
        }

        return view('statistics/other/charts/geo', [
            'chart_title'  => $chart_title,
            'chart_color2' => '84beff',
            'chart_color3' => 'c3dfff',
            'region'       => $chart_shows,
            'chart_data'   => $data,
            'language'     => I18N::languageTag(),
        ]);
    }

    /**
     * @return array<array{family:Family,count:int}>
     */
    private function topTenGrandFamilyQuery(int $limit): array
    {
        if ($limit === 0) {
            return [];
        }

        return DB::query()
            ->select('families.*')
            ->from('families')
            ->join('link AS children', ['children.l_from' => 'f_id', 'children.l_file' => 'f_file'])
            ->join('link AS mchildren', ['mchildren.l_file' => 'children.l_file', 'mchildren.l_from' => 'children.l_to'])
            ->join('link AS gchildren', ['gchildren.l_file' => 'mchildren.l_file', 'gchildren.l_from' => 'mchildren.l_to'])
            ->whereEqual('children.l_type', 'CHIL')
            ->whereEqual('mchildren.l_type', 'FAMS')
            ->whereEqual('gchildren.l_type', 'CHIL')
            ->whereEqual('f_file', $this->tree->id())
            ->groupBy('f_id', 'f_file', 'f_husb', 'f_wife', 'f_gedcom', 'f_numchil')
            ->orderBy(DB::descending(DB::count('*')))
            ->limit($limit)
            ->get(in: Collection::class)
            ->map(Registry::familyFactory()->mapper($this->tree))
            ->filter(GedcomRecord::accessFilter())
            ->map(static function (Family $family): array {
                $count = 0;
                foreach ($family->children() as $child) {
                    foreach ($child->spouseFamilies() as $spouse_family) {
                        $count += $spouse_family->children()->count();
                    }
                }

                return [
                    'family' => $family,
                    'count'  => $count,
                ];
            })
            ->array();
    }

    public function topTenLargestGrandFamily(int $limit = 10): string
    {
        return view('statistics/families/top10-nolist-grand', [
            'records' => $this->topTenGrandFamilyQuery($limit),
        ]);
    }

    public function topTenLargestGrandFamilyList(int $limit = 10): string
    {
        return view('statistics/families/top10-list-grand', [
            'records' => $this->topTenGrandFamilyQuery($limit),
        ]);
    }

    public function noChildrenFamiliesList(string $type = 'list'): string
    {
        $families = DB::query()
            ->select('families.*')
            ->from('families')
            ->whereEqual('f_file', $this->tree->id())
            ->whereEqual('f_numchil', 0)
            ->get(in: Collection::class)
            ->map(Registry::familyFactory()->mapper($this->tree))
            ->filter(GedcomRecord::accessFilter());

        $top10 = [];

        foreach ($families as $family) {
            if ($type === 'list') {
                $top10[] = '<li><a href="' . e($family->url()) . '">' . $family->fullName() . '</a></li>';
            } else {
                $top10[] = '<a href="' . e($family->url()) . '">' . $family->fullName() . '</a>';
            }
        }

        if ($type === 'list') {
            $top10 = implode('', $top10);
        } else {
            $top10 = implode('; ', $top10);
        }

        if ($type === 'list') {
            return '<ul>' . $top10 . '</ul>';
        }

        return $top10;
    }

    /**
     * Returns the calculated age the time of event.
     *
     * @param int $age The age from the database record
     */
    private function calculateAge(int $age): string
    {
        if ($age < 31) {
            return I18N::plural('%s day', '%s days', $age, I18N::number($age));
        }

        if ($age < 365) {
            $months = (int) ($age / 30.5);

            return I18N::plural('%s month', '%s months', $months, I18N::number($months));
        }

        $years = (int) ($age / 365.25);

        return I18N::plural('%s year', '%s years', $years, I18N::number($years));
    }

    public function topAgeBetweenSiblings(): string
    {
        $rows = $this->maximumAgeBetweenSiblings(1);

        if ($rows === []) {
            return I18N::translate('This information is not available.');
        }

        return $rows[0]->age;
    }

    public function topAgeBetweenSiblingsFullName(): string
    {
        $rows = $this->maximumAgeBetweenSiblings(1);

        if ($rows === []) {
            return I18N::translate('This information is not available.');
        }

        return view('statistics/families/top10-nolist-age', ['record' => (array) $rows[0]]);
    }

    public function topAgeBetweenSiblingsList(int $limit, bool $unique_families): string
    {
        $rows    = $this->maximumAgeBetweenSiblings($limit);
        $records = [];
        $dist    = [];

        foreach ($rows as $row) {
            if (!$unique_families || !in_array($row->family, $dist, true)) {
                $records[] = [
                    'child1' => $row->child1,
                    'child2' => $row->child2,
                    'family' => $row->family,
                    'age'    => $row->age,
                ];

                $dist[] = $row->family;
            }
        }

        return view('statistics/families/top10-list-age', [
            'records' => $records,
        ]);
    }

    /**
     * @return array<object{f_numchil:int,total:int}>
     */
    public function statsChildrenQuery(int $year1, int $year2): array
    {
        $query = DB::query()
            ->select('f_numchil', DB::alias(DB::count('*'), 'total'))
            ->from('families')
            ->whereEqual('f_file', $this->tree->id())
            ->groupBy('f_numchil');

        if ($year1 !== 0 && $year2 !== 0) {
            $query = $query
                ->join('dates', ['d_file' => 'f_file', 'd_gid' => 'f_id'])
                ->whereEqual('d_fact', 'MARR')
                ->whereIn('d_type', ['@#DGREGORIAN@', '@#DJULIAN@'])
                ->whereBetween('d_year', $year1, $year2);
        }

        return $query->get(in: Collection::class)
            ->map(static fn (object $row): object => (object) [
                'f_numchil' => (int) $row->f_numchil,
                'total'     => (int) $row->total,
            ])
            ->array();
    }

    /**
     * @return array<array{family:Family,count:int}>
     */
    private function topTenFamilyQuery(int $limit): array
    {
        if ($limit === 0) {
            return [];
        }

        return DB::query()
            ->select('*')
            ->from('families')
            ->whereEqual('f_file', $this->tree->id())
            ->orderBy(DB::descending('f_numchil'))
            ->limit($limit)
            ->get(in: Collection::class)
            ->map(Registry::familyFactory()->mapper($this->tree))
            ->filter(GedcomRecord::accessFilter())
            ->map(static fn (Family $family): array => [
                'family' => $family,
                'count'  => $family->numberOfChildren(),
            ])
            ->array();
    }

    public function topTenLargestFamily(int $limit = 10): string
    {
        $records = $this->topTenFamilyQuery($limit);

        return view('statistics/families/top10-nolist', [
            'records' => $records,
        ]);
    }

    public function topTenLargestFamilyList(int $limit = 10): string
    {
        $records = $this->topTenFamilyQuery($limit);

        return view('statistics/families/top10-list', [
            'records' => $records,
        ]);
    }

    public function parentsQuery(string $type, SortDirection $order, Sex $sex, bool $show_years): string
    {
        $sex_field = match ($sex) {
            Sex::Female => 'WIFE',
            default     => 'HUSB',
        };

        $row = DB::query()
            ->select('parentfamily.l_to AS id', DB::alias(DB::subtract(DB::column('childbirth.d_julianday2'), DB::column('birth.d_julianday1')), 'age'))
            ->from('link AS parentfamily')
            ->join('link AS childfamily', ['childfamily.l_file' => 'parentfamily.l_file', 'childfamily.l_from' => 'parentfamily.l_from'])
            ->join('dates AS birth', ['birth.d_file' => 'parentfamily.l_file', 'birth.d_gid' => 'parentfamily.l_to'])
            ->join('dates AS childbirth', ['childbirth.d_file' => 'parentfamily.l_file', 'childbirth.d_gid' => 'childfamily.l_to'])
            ->whereEqual('childfamily.l_type', 'CHIL')
            ->whereEqual('birth.d_fact', 'BIRT')
            ->whereNotEqual('birth.d_julianday1', 0)
            ->whereEqual('childbirth.d_fact', 'BIRT')
            ->whereEqual('childfamily.l_file', $this->tree->id())
            ->whereEqual('parentfamily.l_type', $sex_field)
            ->whereGreaterThan('childbirth.d_julianday2', DB::column('birth.d_julianday1'))
            ->orderBy(DB::order('age', $order))
            ->first();

        if ($row === null) {
            return I18N::translate('This information is not available.');
        }

        $person = Registry::individualFactory()->make($row->id, $this->tree);

        switch ($type) {
            default:
            case 'full':
                if ($person !== null && $person->canShow()) {
                    $result = $person->formatList();
                } else {
                    $result = I18N::translate('This information is private and cannot be shown.');
                }
                break;

            case 'name':
                $result = '<a href="' . e($person->url()) . '">' . $person->fullName() . '</a>';
                break;

            case 'age':
                $age = $row->age;

                if ($show_years) {
                    $result = $this->calculateAge((int) $row->age);
                } else {
                    $result = (string) floor($age / 365.25);
                }

                break;
        }

        return $result;
    }

    /**
     * General query on age at marriage.
     */
    public function ageOfMarriageQuery(string $type, SortDirection $order, int $limit): string
    {
        $hrows = DB::query()
            ->select('f_id AS family', DB::alias(DB::min(DB::subtract(DB::column('husbdeath.d_julianday2'), DB::column('married.d_julianday1'))), 'age'))
            ->from('families')
            ->join('dates AS married', ['married.d_file' => 'f_file', 'married.d_gid' => 'f_id'])
            ->join('dates AS husbdeath', ['husbdeath.d_gid' => 'f_husb', 'husbdeath.d_file' => 'f_file'])
            ->whereEqual('f_file', $this->tree->id())
            ->whereEqual('married.d_fact', 'MARR')
            ->whereNotEqual('married.d_julianday1', 0)
            ->whereEqual('husbdeath.d_fact', 'DEAT')
            ->whereLessThan('married.d_julianday1', DB::column('husbdeath.d_julianday2'))
            ->groupBy('f_id')
            ->get();

        $wrows = DB::query()
            ->select('f_id AS family', DB::alias(DB::min(DB::subtract(DB::column('wifedeath.d_julianday2'), DB::column('married.d_julianday1'))), 'age'))
            ->from('families')
            ->join('dates AS married', ['married.d_file' => 'f_file', 'married.d_gid' => 'f_id'])
            ->join('dates AS wifedeath', ['wifedeath.d_gid' => 'f_wife', 'wifedeath.d_file' => 'f_file'])
            ->whereEqual('f_file', $this->tree->id())
            ->whereEqual('married.d_fact', 'MARR')
            ->whereNotEqual('married.d_julianday1', 0)
            ->whereEqual('wifedeath.d_fact', 'DEAT')
            ->whereLessThan('married.d_julianday1', DB::column('wifedeath.d_julianday2'))
            ->groupBy('f_id')
            ->get();

        $drows = DB::query()
            ->select('f_id AS family', DB::alias(DB::min(DB::subtract(DB::column('divorced.d_julianday2'), DB::column('married.d_julianday1'))), 'age'))
            ->from('families')
            ->join('dates AS married', ['married.d_file' => 'f_file', 'married.d_gid' => 'f_id'])
            ->join('dates AS divorced', ['divorced.d_gid' => 'f_id', 'divorced.d_file' => 'f_file'])
            ->whereEqual('f_file', $this->tree->id())
            ->whereEqual('married.d_fact', 'MARR')
            ->whereNotEqual('married.d_julianday1', 0)
            ->whereIn('divorced.d_fact', ['DIV', 'ANUL', '_SEPR'])
            ->whereLessThan('married.d_julianday1', DB::column('divorced.d_julianday2'))
            ->groupBy('f_id')
            ->get();

        $rows = [];
        foreach ($drows as $family) {
            $rows[$family->family] = $family->age;
        }

        foreach ($hrows as $family) {
            if (!isset($rows[$family->family])) {
                $rows[$family->family] = $family->age;
            }
        }

        foreach ($wrows as $family) {
            if (!isset($rows[$family->family])) {
                $rows[$family->family] = $family->age;
            } elseif ($rows[$family->family] > $family->age) {
                $rows[$family->family] = $family->age;
            }
        }

        if ($order === SortDirection::Descending) {
            arsort($rows);
        } else {
            asort($rows);
        }

        $top10 = [];
        $i     = 0;
        foreach ($rows as $xref => $age) {
            $family = Registry::familyFactory()->make((string) $xref, $this->tree);
            if ($type === 'name') {
                return $family->formatList();
            }

            $age = $this->calculateAge((int) $age);

            if ($type === 'age') {
                return $age;
            }

            $husb = $family->husband();
            $wife = $family->wife();

            if (
                $husb instanceof Individual &&
                $wife instanceof Individual &&
                ($husb->getAllDeathDates() !== [] || !$husb->isDead()) &&
                ($wife->getAllDeathDates() !== [] || !$wife->isDead())
            ) {
                if ($family->canShow()) {
                    if ($type === 'list') {
                        $top10[] = '<li><a href="' . e($family->url()) . '">' . $family->fullName() . '</a> (' . $age . ')' . '</li>';
                    } else {
                        $top10[] = '<a href="' . e($family->url()) . '">' . $family->fullName() . '</a> (' . $age . ')';
                    }
                }
                if (++$i === $limit) {
                    break;
                }
            }
        }

        if ($type === 'list') {
            $top10 = implode('', $top10);
        } else {
            $top10 = implode('; ', $top10);
        }

        if (I18N::textDirection() === TextDirection::RTL) {
            $top10 = str_replace([
                '[',
                ']',
                '(',
                ')',
                '+',
            ], [
                '&rlm;[',
                '&rlm;]',
                '&rlm;(',
                '&rlm;)',
                '&rlm;+',
            ], $top10);
        }

        if ($type === 'list') {
            return '<ul>' . $top10 . '</ul>';
        }

        return $top10;
    }

    /**
     * @return array<array{family:Family,age:string}>
     */
    private function ageBetweenSpousesQuery(SortDirection $order, int $limit): array
    {
        if ($limit === 0) {
            return [];
        }

        $birth_dates = DB::query()
            ->select('d_gid', 'd_file', DB::alias(DB::min('d_julianday1'), 'birth_jd'))
            ->from('dates')
            ->whereEqual('d_file', $this->tree->id())
            ->whereEqual('d_fact', 'BIRT')
            ->whereNotEqual('d_julianday1', 0)
            ->groupBy('d_gid', 'd_file');

        $query = DB::query()
            ->withCte('birth_dates', $birth_dates)
            ->from('families')
            ->join('birth_dates AS wife', ['wife.d_gid' => 'f_wife', 'wife.d_file' => 'f_file'])
            ->join('birth_dates AS husb', ['husb.d_gid' => 'f_husb', 'husb.d_file' => 'f_file'])
            ->whereEqual('f_file', $this->tree->id());

        if ($order === SortDirection::Descending) {
            $query = $query
                ->whereGreaterThanOrEqual('wife.birth_jd', DB::column('husb.birth_jd'));
        } else {
            $query = $query
                ->whereGreaterThanOrEqual('husb.birth_jd', DB::column('wife.birth_jd'));
        }

        $age = match ($order) {
            SortDirection::Descending => DB::subtract(DB::column('wife.birth_jd'), DB::column('husb.birth_jd')),
            SortDirection::Ascending  => DB::subtract(DB::column('husb.birth_jd'), DB::column('wife.birth_jd')),
        };

        return $query
            ->select('families.*', DB::alias($age, 'age'))
            ->orderBy(DB::descending($age))
            ->limit($limit)
            ->get(in: Collection::class)
            ->map(function (object $row): array {
                return [
                    'family' => Registry::familyFactory()->mapper($this->tree)($row),
                    'age'    => $this->calculateAge((int) $row->age),
                ];
            })
            ->filter(static fn (array $record): bool => $record['family']->canShow())
            ->array();
    }

    public function ageBetweenSpousesMF(int $limit = 10): string
    {
        $records = $this->ageBetweenSpousesQuery(SortDirection::Descending, $limit);

        return view('statistics/families/top10-nolist-spouses', [
            'records' => $records,
        ]);
    }

    public function ageBetweenSpousesMFList(int $limit = 10): string
    {
        $records = $this->ageBetweenSpousesQuery(SortDirection::Descending, $limit);

        return view('statistics/families/top10-list-spouses', [
            'records' => $records,
        ]);
    }

    public function ageBetweenSpousesFM(int $limit = 10): string
    {
        return view('statistics/families/top10-nolist-spouses', [
            'records' => $this->ageBetweenSpousesQuery(SortDirection::Ascending, $limit),
        ]);
    }

    public function ageBetweenSpousesFMList(int $limit = 10): string
    {
        return view('statistics/families/top10-list-spouses', [
            'records' => $this->ageBetweenSpousesQuery(SortDirection::Ascending, $limit),
        ]);
    }

    /**
     * @return array<object{f_id:string,d_gid:string,age:int}>
     */
    public function statsMarrAgeQuery(Sex $sex, int $year1, int $year2): array
    {
        $spouse_field = match ($sex) {
            Sex::Female => 'f_wife',
            default     => 'f_husb',
        };

        $query = DB::query()
            ->select('f_id', 'birth.d_gid', DB::alias(DB::subtract(DB::column('married.d_julianday2'), DB::column('birth.d_julianday1')), 'age'))
            ->from('dates AS married')
            ->join('families', ['f_file' => 'married.d_file', 'f_id' => 'married.d_gid'])
            ->join('dates AS birth', ['birth.d_file' => 'married.d_file', 'birth.d_gid' => $spouse_field])
            ->whereNotEqual('birth.d_julianday1', 0)
            ->whereEqual('birth.d_fact', 'BIRT')
            ->whereIn('birth.d_type', ['@#DGREGORIAN@', '@#DJULIAN@'])
            ->whereEqual('married.d_file', $this->tree->id())
            ->whereEqual('married.d_fact', 'MARR')
            ->whereIn('married.d_type', ['@#DGREGORIAN@', '@#DJULIAN@'])
            ->whereGreaterThan('married.d_julianday1', DB::column('birth.d_julianday1'));

        if ($year1 !== 0 && $year2 !== 0) {
            $query = $query->whereBetween('married.d_year', $year1, $year2);
        }

        $rows = $query->get();

        return array_map(static fn (object $row): object => (object) [
            'f_id'  => $row->f_id,
            'd_gid' => $row->d_gid,
            'age'   => (int) $row->age,
        ], $rows);
    }

    /**
     * Query the database for marriage tags.
     *
     * @param string $show "full", "name" or "age"
     */
    public function marriageQuery(string $show, SortDirection $order, Sex $sex, bool $show_years): string
    {
        $sex_field = match ($sex) {
            Sex::Female => 'f_wife',
            default     => 'f_husb',
        };

        $row = DB::query()
            ->select('f_id AS famid', $sex_field, DB::alias(DB::subtract(DB::column('married.d_julianday2'), DB::column('birth.d_julianday1')), 'age'), 'i_id')
            ->from('families')
            ->join('dates AS married', ['married.d_file' => 'f_file', 'married.d_gid' => 'f_id'])
            ->join('individuals', ['i_file' => 'f_file', 'i_id' => $sex_field])
            ->join('dates AS birth', ['birth.d_file' => 'i_file', 'birth.d_gid' => 'i_id'])
            ->whereEqual('married.d_fact', 'MARR')
            ->whereEqual('i_sex', $sex->value)
            ->whereEqual('birth.d_fact', 'BIRT')
            ->whereNotEqual('birth.d_julianday1', 0)
            ->whereEqual('f_file', $this->tree->id())
            ->whereGreaterThan('married.d_julianday2', DB::column('birth.d_julianday1'))
            ->orderBy(DB::order(DB::subtract(DB::column('married.d_julianday2'), DB::column('birth.d_julianday1')), $order))
            ->first();

        if ($row === null) {
            return I18N::translate('This information is not available.');
        }

        $family = Registry::familyFactory()->make($row->famid, $this->tree);
        $person = Registry::individualFactory()->make($row->i_id, $this->tree);

        switch ($show) {
            default:
            case 'full':
                if ($family !== null && $family->canShow()) {
                    $result = $family->formatList();
                } else {
                    $result = I18N::translate('This information is private and cannot be shown.');
                }
                break;

            case 'name':
                $result = '<a href="' . e($family->url()) . '">' . $person->fullName() . '</a>';
                break;

            case 'age':
                $age = $row->age;

                if ($show_years) {
                    $result = $this->calculateAge((int) $row->age);
                } else {
                    $result = I18N::number((int) ($age / 365.25));
                }

                break;
        }

        return $result;
    }

    /**
     * Who is currently logged in?
     *
     * @param string $type "list" or "nolist"
     */
    private function usersLoggedInQuery(string $type): string
    {
        $content   = '';
        $anonymous = 0;
        $logged_in = [];

        foreach ($this->user_service->allLoggedIn() as $user) {
            if (Auth::isAdmin() || $user->getPreference(UserInterface::PREF_IS_VISIBLE_ONLINE) === '1') {
                $logged_in[] = $user;
            } else {
                $anonymous++;
            }
        }

        $count_logged_in = count($logged_in);

        if ($count_logged_in === 0 && $anonymous === 0) {
            $content .= I18N::translate('No signed-in and no anonymous users');
        }

        if ($anonymous > 0) {
            $content .= '<b>' . I18N::plural('%s anonymous signed-in user', '%s anonymous signed-in users', $anonymous, I18N::number($anonymous)) . '</b>';
        }

        if ($count_logged_in > 0) {
            if ($anonymous !== 0) {
                if ($type === 'list') {
                    $content .= '<br><br>';
                } else {
                    $content .= ' ' . I18N::translate('and') . ' ';
                }
            }
            $content .= '<b>' . I18N::plural('%s signed-in user', '%s signed-in users', $count_logged_in, I18N::number($count_logged_in)) . '</b>';
            if ($type === 'list') {
                $content .= '<ul>';
            } else {
                $content .= ': ';
            }
        }

        if (Auth::check()) {
            foreach ($logged_in as $user) {
                if ($type === 'list') {
                    $content .= '<li>';
                }

                $individual = Registry::individualFactory()->make($this->tree->getUserPreference($user, UserInterface::PREF_TREE_ACCOUNT_XREF), $this->tree);

                if ($individual instanceof Individual && $individual->canShow()) {
                    $content .= '<a href="' . e($individual->url()) . '">' . e($user->realName()) . '</a>';
                } else {
                    $content .= e($user->realName());
                }

                $content .= ' - ' . e($user->userName());

                if (ContactMethod::fromUser($user)->isContactable() && Auth::id() !== $user->id()) {
                    $content .= '<a href="' . e(route(Message::class, ['to' => $user->userName(), 'tree' => $this->tree->name()])) . '" class="btn btn-link" title="' . I18N::translate('Send a message') . '">' . view('icons/email') . '</a>';
                }

                if ($type === 'list') {
                    $content .= '</li>';
                }
            }
        }

        if ($type === 'list') {
            $content .= '</ul>';
        }

        return $content;
    }

    public function usersLoggedIn(): string
    {
        return $this->usersLoggedInQuery('nolist');
    }

    public function usersLoggedInList(): string
    {
        return $this->usersLoggedInQuery('list');
    }

    /**
     * Century name, English => 21st, Polish => XXI, etc.
     */
    private function centuryName(int $century): string
    {
        if ($century < 0) {
            return I18N::translate('%s BCE', $this->centuryName(-$century));
        }

        // The current chart engine (Google charts) can't handle <sup></sup> markup
        return match ($century) {
            21      => strip_tags(I18N::translateContext('CENTURY', '21st')),
            20      => strip_tags(I18N::translateContext('CENTURY', '20th')),
            19      => strip_tags(I18N::translateContext('CENTURY', '19th')),
            18      => strip_tags(I18N::translateContext('CENTURY', '18th')),
            17      => strip_tags(I18N::translateContext('CENTURY', '17th')),
            16      => strip_tags(I18N::translateContext('CENTURY', '16th')),
            15      => strip_tags(I18N::translateContext('CENTURY', '15th')),
            14      => strip_tags(I18N::translateContext('CENTURY', '14th')),
            13      => strip_tags(I18N::translateContext('CENTURY', '13th')),
            12      => strip_tags(I18N::translateContext('CENTURY', '12th')),
            11      => strip_tags(I18N::translateContext('CENTURY', '11th')),
            10      => strip_tags(I18N::translateContext('CENTURY', '10th')),
            9       => strip_tags(I18N::translateContext('CENTURY', '9th')),
            8       => strip_tags(I18N::translateContext('CENTURY', '8th')),
            7       => strip_tags(I18N::translateContext('CENTURY', '7th')),
            6       => strip_tags(I18N::translateContext('CENTURY', '6th')),
            5       => strip_tags(I18N::translateContext('CENTURY', '5th')),
            4       => strip_tags(I18N::translateContext('CENTURY', '4th')),
            3       => strip_tags(I18N::translateContext('CENTURY', '3rd')),
            2       => strip_tags(I18N::translateContext('CENTURY', '2nd')),
            1       => strip_tags(I18N::translateContext('CENTURY', '1st')),
            default => ($century - 1) . '01-' . $century . '00',
        };
    }

    /**
     * ISO 3166-1 numeric code => translated chart label, alpha-2 and alpha-3 codes, and other aliases.
     *
     * @return array<int,non-empty-list<string>>
     */
    private function getAllCountries(): array
    {
        return [
            4   => [I18N::translate('Afghanistan'), 'AF', 'AFG'],
            8   => [I18N::translate('Albania'), 'AL', 'ALB'],
            10  => [I18N::translate('Antarctica'), 'AQ', 'ATA'],
            12  => [I18N::translate('Algeria'), 'DZ', 'DZA'],
            16  => [I18N::translate('American Samoa'), 'AS', 'ASM'],
            20  => [I18N::translate('Andorra'), 'AD', 'AND'],
            24  => [I18N::translate('Angola'), 'AO', 'AGO'],
            28  => [I18N::translate('Antigua and Barbuda'), 'AG', 'ATG'],
            31  => [I18N::translate('Azerbaijan'), 'AZ', 'AZE'],
            32  => [I18N::translate('Argentina'), 'AR', 'ARG'],
            36  => [I18N::translate('Australia'), 'AU', 'AUS'],
            40  => [I18N::translate('Austria'), 'AT', 'AUT'],
            44  => [I18N::translate('Bahamas'), 'BS', 'BHS'],
            48  => [I18N::translate('Bahrain'), 'BH', 'BHR'],
            50  => [I18N::translate('Bangladesh'), 'BD', 'BGD'],
            51  => [I18N::translate('Armenia'), 'AM', 'ARM'],
            52  => [I18N::translate('Barbados'), 'BB', 'BRB'],
            56  => [I18N::translate('Belgium'), 'BE', 'BEL'],
            60  => [I18N::translate('Bermuda'), 'BM', 'BMU'],
            64  => [I18N::translate('Bhutan'), 'BT', 'BTN'],
            68  => [I18N::translate('Bolivia'), 'BO', 'BOL'],
            70  => [I18N::translate('Bosnia and Herzegovina'), 'BA', 'BIH'],
            72  => [I18N::translate('Botswana'), 'BW', 'BWA'],
            74  => [I18N::translate('Bouvet Island'), 'BV', 'BVT'],
            76  => [I18N::translate('Brazil'), 'BR', 'BRA'],
            84  => [I18N::translate('Belize'), 'BZ', 'BLZ'],
            86  => [I18N::translate('British Indian Ocean Territory'), 'IO', 'IOT'],
            90  => [I18N::translate('Solomon Islands'), 'SB', 'SLB'],
            92  => [I18N::translate('British Virgin Islands'), 'VG', 'VGB'],
            96  => [I18N::translate('Brunei Darussalam'), 'BN', 'BRN'],
            100 => [I18N::translate('Bulgaria'), 'BG', 'BGR'],
            104 => [I18N::translate('Myanmar'), 'MM', 'MMR'],
            108 => [I18N::translate('Burundi'), 'BI', 'BDI'],
            112 => [I18N::translate('Belarus'), 'BY', 'BLR'],
            116 => [I18N::translate('Cambodia'), 'KH', 'KHM'],
            120 => [I18N::translate('Cameroon'), 'CM', 'CMR'],
            124 => [I18N::translate('Canada'), 'CA', 'CAN'],
            132 => [I18N::translate('Cape Verde'), 'CV', 'CPV'],
            136 => [I18N::translate('Cayman Islands'), 'KY', 'CYM'],
            140 => [I18N::translate('Central African Republic'), 'CF', 'CAF'],
            144 => [I18N::translate('Sri Lanka'), 'LK', 'LKA'],
            148 => [I18N::translate('Chad'), 'TD', 'TCD'],
            152 => [I18N::translate('Chile'), 'CL', 'CHL'],
            156 => [I18N::translate('China'), 'CN', 'CHN'],
            158 => [I18N::translate('Taiwan'), 'TW', 'TWN'],
            162 => [I18N::translate('Christmas Island'), 'CX', 'CXR'],
            166 => [I18N::translate('Cocos (Keeling) Islands'), 'CC', 'CCK'],
            170 => [I18N::translate('Colombia'), 'CO', 'COL'],
            174 => [I18N::translate('Comoros'), 'KM', 'COM'],
            175 => [I18N::translate('Mayotte'), 'YT', 'MYT'],
            178 => [I18N::translate('Republic of the Congo'), 'CG', 'COG'],
            180 => [I18N::translate('Democratic Republic of the Congo'), 'CD', 'COD'],
            184 => [I18N::translate('Cook Islands'), 'CK', 'COK'],
            188 => [I18N::translate('Costa Rica'), 'CR', 'CRI'],
            191 => [I18N::translate('Croatia'), 'HR', 'HRV'],
            192 => [I18N::translate('Cuba'), 'CU', 'CUB'],
            196 => [I18N::translate('Cyprus'), 'CY', 'CYP'],
            203 => [I18N::translate('Czech Republic'), 'CZ', 'CZE'],
            204 => [I18N::translate('Benin'), 'BJ', 'BEN'],
            208 => [I18N::translate('Denmark'), 'DK', 'DNK'],
            212 => [I18N::translate('Dominica'), 'DM', 'DMA'],
            214 => [I18N::translate('Dominican Republic'), 'DO', 'DOM'],
            218 => [I18N::translate('Ecuador'), 'EC', 'ECU'],
            222 => [I18N::translate('El Salvador'), 'SV', 'SLV'],
            226 => [I18N::translate('Equatorial Guinea'), 'GQ', 'GNQ'],
            231 => [I18N::translate('Ethiopia'), 'ET', 'ETH'],
            232 => [I18N::translate('Eritrea'), 'ER', 'ERI'],
            233 => [I18N::translate('Estonia'), 'EE', 'EST'],
            234 => [I18N::translate('Faroe Islands'), 'FO', 'FRO'],
            238 => [I18N::translate('Falkland Islands'), 'FK', 'FLK'],
            239 => [I18N::translate('South Georgia and the South Sandwich Islands'), 'GS', 'SGS'],
            242 => [I18N::translate('Fiji'), 'FJ', 'FJI'],
            246 => [I18N::translate('Finland'), 'FI', 'FIN'],
            248 => [I18N::translate('Åland Islands'), 'AX', 'ALA'],
            250 => [I18N::translate('France'), 'FR', 'FRA'],
            254 => [I18N::translate('French Guiana'), 'GF', 'GUF'],
            258 => [I18N::translate('French Polynesia'), 'PF', 'PYF'],
            260 => [I18N::translate('French Southern Territories'), 'TF', 'ATF'],
            262 => [I18N::translate('Djibouti'), 'DJ', 'DJI'],
            266 => [I18N::translate('Gabon'), 'GA', 'GAB'],
            268 => [I18N::translate('Georgia'), 'GE', 'GEO'],
            270 => [I18N::translate('Gambia'), 'GM', 'GMB'],
            275 => [I18N::translate('Occupied Palestinian Territory'), 'PS', 'PSE'],
            276 => [I18N::translate('Germany'), 'DE', 'DEU'],
            288 => [I18N::translate('Ghana'), 'GH', 'GHA'],
            292 => [I18N::translate('Gibraltar'), 'GI', 'GIB'],
            296 => [I18N::translate('Kiribati'), 'KI', 'KIR'],
            300 => [I18N::translate('Greece'), 'GR', 'GRC'],
            304 => [I18N::translate('Greenland'), 'GL', 'GRL'],
            308 => [I18N::translate('Grenada'), 'GD', 'GRD'],
            312 => [I18N::translate('Guadeloupe'), 'GP', 'GLP'],
            316 => [I18N::translate('Guam'), 'GU', 'GUM'],
            320 => [I18N::translate('Guatemala'), 'GT', 'GTM'],
            324 => [I18N::translate('Guinea'), 'GN', 'GIN'],
            328 => [I18N::translate('Guyana'), 'GY', 'GUY'],
            332 => [I18N::translate('Haiti'), 'HT', 'HTI'],
            334 => [I18N::translate('Heard Island and McDonald Islands'), 'HM', 'HMD'],
            336 => [I18N::translate('Vatican City'), 'VA', 'VAT'],
            340 => [I18N::translate('Honduras'), 'HN', 'HND'],
            344 => [I18N::translate('Hong Kong'), 'HK', 'HKG'],
            348 => [I18N::translate('Hungary'), 'HU', 'HUN'],
            352 => [I18N::translate('Iceland'), 'IS', 'ISL'],
            356 => [I18N::translate('India'), 'IN', 'IND'],
            360 => [I18N::translate('Indonesia'), 'ID', 'IDN'],
            364 => [I18N::translate('Iran'), 'IR', 'IRN'],
            368 => [I18N::translate('Iraq'), 'IQ', 'IRQ'],
            372 => [I18N::translate('Ireland'), 'IE', 'IRL'],
            376 => [I18N::translate('Israel'), 'IL', 'ISR'],
            380 => [I18N::translate('Italy'), 'IT', 'ITA'],
            384 => [I18N::translate('Côte d’Ivoire'), 'CI', 'CIV'],
            388 => [I18N::translate('Jamaica'), 'JM', 'JAM'],
            392 => [I18N::translate('Japan'), 'JP', 'JPN'],
            398 => [I18N::translate('Kazakhstan'), 'KZ', 'KAZ'],
            400 => [I18N::translate('Jordan'), 'JO', 'JOR'],
            404 => [I18N::translate('Kenya'), 'KE', 'KEN'],
            408 => [I18N::translate('North Korea'), 'KP', 'PRK'],
            410 => [I18N::translate('Korea'), 'KR', 'KOR'],
            414 => [I18N::translate('Kuwait'), 'KW', 'KWT'],
            417 => [I18N::translate('Kyrgyzstan'), 'KG', 'KGZ'],
            418 => [I18N::translate('Laos'), 'LA', 'LAO'],
            422 => [I18N::translate('Lebanon'), 'LB', 'LBN'],
            426 => [I18N::translate('Lesotho'), 'LS', 'LSO'],
            428 => [I18N::translate('Latvia'), 'LV', 'LVA'],
            430 => [I18N::translate('Liberia'), 'LR', 'LBR'],
            434 => [I18N::translate('Libya'), 'LY', 'LBY'],
            438 => [I18N::translate('Liechtenstein'), 'LI', 'LIE'],
            440 => [I18N::translate('Lithuania'), 'LT', 'LTU'],
            442 => [I18N::translate('Luxembourg'), 'LU', 'LUX'],
            446 => [I18N::translate('Macau'), 'MO', 'MAC'],
            450 => [I18N::translate('Madagascar'), 'MG', 'MDG'],
            454 => [I18N::translate('Malawi'), 'MW', 'MWI'],
            458 => [I18N::translate('Malaysia'), 'MY', 'MYS'],
            462 => [I18N::translate('Maldives'), 'MV', 'MDV'],
            466 => [I18N::translate('Mali'), 'ML', 'MLI'],
            470 => [I18N::translate('Malta'), 'MT', 'MLT'],
            474 => [I18N::translate('Martinique'), 'MQ', 'MTQ'],
            478 => [I18N::translate('Mauritania'), 'MR', 'MRT'],
            480 => [I18N::translate('Mauritius'), 'MU', 'MUS'],
            484 => [I18N::translate('Mexico'), 'MX', 'MEX'],
            492 => [I18N::translate('Monaco'), 'MC', 'MCO'],
            496 => [I18N::translate('Mongolia'), 'MN', 'MNG'],
            498 => [I18N::translate('Moldova'), 'MD', 'MDA'],
            499 => [I18N::translate('Montenegro'), 'ME', 'MNE'],
            500 => [I18N::translate('Montserrat'), 'MS', 'MSR'],
            504 => [I18N::translate('Morocco'), 'MA', 'MAR'],
            508 => [I18N::translate('Mozambique'), 'MZ', 'MOZ'],
            512 => [I18N::translate('Oman'), 'OM', 'OMN'],
            516 => [I18N::translate('Namibia'), 'NA', 'NAM'],
            520 => [I18N::translate('Nauru'), 'NR', 'NRU'],
            524 => [I18N::translate('Nepal'), 'NP', 'NPL'],
            528 => [I18N::translate('Netherlands'), 'NL', 'NLD'],
            531 => [I18N::translate('Curaçao'), 'CW', 'CUW'],
            533 => [I18N::translate('Aruba'), 'AW', 'ABW'],
            534 => [I18N::translate('Sint Maarten'), 'SX', 'SXM'],
            535 => [I18N::translate('Bonaire, Sint Eustatius and Saba'), 'BQ', 'BES'],
            540 => [I18N::translate('New Caledonia'), 'NC', 'NCL'],
            548 => [I18N::translate('Vanuatu'), 'VU', 'VUT'],
            554 => [I18N::translate('New Zealand'), 'NZ', 'NZL'],
            558 => [I18N::translate('Nicaragua'), 'NI', 'NIC'],
            562 => [I18N::translate('Niger'), 'NE', 'NER'],
            566 => [I18N::translate('Nigeria'), 'NG', 'NGA'],
            570 => [I18N::translate('Niue'), 'NU', 'NIU'],
            574 => [I18N::translate('Norfolk Island'), 'NF', 'NFK'],
            578 => [I18N::translate('Norway'), 'NO', 'NOR'],
            580 => [I18N::translate('Northern Mariana Islands'), 'MP', 'MNP'],
            581 => [I18N::translate('US Minor Outlying Islands'), 'UM', 'UMI'],
            583 => [I18N::translate('Micronesia'), 'FM', 'FSM'],
            584 => [I18N::translate('Marshall Islands'), 'MH', 'MHL'],
            585 => [I18N::translate('Palau'), 'PW', 'PLW'],
            586 => [I18N::translate('Pakistan'), 'PK', 'PAK'],
            591 => [I18N::translate('Panama'), 'PA', 'PAN'],
            598 => [I18N::translate('Papua New Guinea'), 'PG', 'PNG'],
            600 => [I18N::translate('Paraguay'), 'PY', 'PRY'],
            604 => [I18N::translate('Peru'), 'PE', 'PER'],
            608 => [I18N::translate('Philippines'), 'PH', 'PHL'],
            612 => [I18N::translate('Pitcairn'), 'PN', 'PCN'],
            616 => [I18N::translate('Poland'), 'PL', 'POL'],
            620 => [I18N::translate('Portugal'), 'PT', 'PRT'],
            624 => [I18N::translate('Guinea-Bissau'), 'GW', 'GNB'],
            626 => [I18N::translate('Timor-Leste'), 'TL', 'TLS'],
            630 => [I18N::translate('Puerto Rico'), 'PR', 'PRI'],
            634 => [I18N::translate('Qatar'), 'QA', 'QAT'],
            638 => [I18N::translate('Réunion'), 'RE', 'REU'],
            642 => [I18N::translate('Romania'), 'RO', 'ROU'],
            643 => [I18N::translate('Russia'), 'RU', 'RUS'],
            646 => [I18N::translate('Rwanda'), 'RW', 'RWA'],
            652 => [I18N::translate('Saint Barthélemy'), 'BL', 'BLM'],
            654 => [I18N::translate('Saint Helena'), 'SH', 'SHN'],
            659 => [I18N::translate('Saint Kitts and Nevis'), 'KN', 'KNA'],
            660 => [I18N::translate('Anguilla'), 'AI', 'AIA'],
            662 => [I18N::translate('Saint Lucia'), 'LC', 'LCA'],
            663 => [I18N::translate('Saint Martin'), 'MF', 'MAF'],
            666 => [I18N::translate('Saint Pierre and Miquelon'), 'PM', 'SPM'],
            670 => [I18N::translate('Saint Vincent and the Grenadines'), 'VC', 'VCT'],
            674 => [I18N::translate('San Marino'), 'SM', 'SMR'],
            678 => [I18N::translate('Sao Tome and Principe'), 'ST', 'STP'],
            682 => [I18N::translate('Saudi Arabia'), 'SA', 'SAU'],
            686 => [I18N::translate('Senegal'), 'SN', 'SEN'],
            688 => [I18N::translate('Serbia'), 'RS', 'SRB'],
            690 => [I18N::translate('Seychelles'), 'SC', 'SYC'],
            694 => [I18N::translate('Sierra Leone'), 'SL', 'SLE'],
            702 => [I18N::translate('Singapore'), 'SG', 'SGP'],
            703 => [I18N::translate('Slovakia'), 'SK', 'SVK'],
            704 => [I18N::translate('Vietnam'), 'VN', 'VNM'],
            705 => [I18N::translate('Slovenia'), 'SI', 'SVN'],
            706 => [I18N::translate('Somalia'), 'SO', 'SOM'],
            710 => [I18N::translate('South Africa'), 'ZA', 'ZAF'],
            716 => [I18N::translate('Zimbabwe'), 'ZW', 'ZWE'],
            724 => [I18N::translate('Spain'), 'ES', 'ESP'],
            728 => [I18N::translate('South Sudan'), 'SS', 'SSD'],
            729 => [I18N::translate('Sudan'), 'SD', 'SDN'],
            732 => [I18N::translate('Western Sahara'), 'EH', 'ESH'],
            740 => [I18N::translate('Suriname'), 'SR', 'SUR'],
            744 => [I18N::translate('Svalbard and Jan Mayen'), 'SJ', 'SJM'],
            748 => [I18N::translate('Swaziland'), 'SZ', 'SWZ'],
            752 => [I18N::translate('Sweden'), 'SE', 'SWE'],
            756 => [I18N::translate('Switzerland'), 'CH', 'CHE'],
            760 => [I18N::translate('Syria'), 'SY', 'SYR'],
            762 => [I18N::translate('Tajikistan'), 'TJ', 'TJK'],
            764 => [I18N::translate('Thailand'), 'TH', 'THA'],
            768 => [I18N::translate('Togo'), 'TG', 'TGO'],
            772 => [I18N::translate('Tokelau'), 'TK', 'TKL'],
            776 => [I18N::translate('Tonga'), 'TO', 'TON'],
            780 => [I18N::translate('Trinidad and Tobago'), 'TT', 'TTO'],
            784 => [I18N::translate('United Arab Emirates'), 'AE', 'ARE'],
            788 => [I18N::translate('Tunisia'), 'TN', 'TUN'],
            792 => [I18N::translate('Turkey'), 'TR', 'TUR'],
            795 => [I18N::translate('Turkmenistan'), 'TM', 'TKM'],
            796 => [I18N::translate('Turks and Caicos Islands'), 'TC', 'TCA'],
            798 => [I18N::translate('Tuvalu'), 'TV', 'TUV'],
            800 => [I18N::translate('Uganda'), 'UG', 'UGA'],
            804 => [I18N::translate('Ukraine'), 'UA', 'UKR'],
            807 => [I18N::translate('Macedonia'), 'MK', 'MKD'],
            818 => [I18N::translate('Egypt'), 'EG', 'EGY'],
            826 => [
                I18N::translate('United Kingdom'),
                'GB',
                'GBR',
                'ENG',
                'NIR',
                'SCT',
                'WLS',
                I18N::translate('England'),
                I18N::translate('Northern Ireland'),
                I18N::translate('Scotland'),
                I18N::translate('Wales'),
            ],
            831 => [I18N::translate('Guernsey'), 'GG', 'GGY'],
            832 => [I18N::translate('Jersey'), 'JE', 'JEY'],
            833 => [I18N::translate('Isle of Man'), 'IM', 'IMN'],
            834 => [I18N::translate('Tanzania'), 'TZ', 'TZA'],
            840 => [I18N::translate('United States'), 'US', 'USA'],
            850 => [I18N::translate('US Virgin Islands'), 'VI', 'VIR'],
            854 => [I18N::translate('Burkina Faso'), 'BF', 'BFA'],
            858 => [I18N::translate('Uruguay'), 'UY', 'URY'],
            860 => [I18N::translate('Uzbekistan'), 'UZ', 'UZB'],
            862 => [I18N::translate('Venezuela'), 'VE', 'VEN'],
            876 => [I18N::translate('Wallis and Futuna'), 'WF', 'WLF'],
            882 => [I18N::translate('Samoa'), 'WS', 'WSM'],
            887 => [I18N::translate('Yemen'), 'YE', 'YEM'],
            894 => [I18N::translate('Zambia'), 'ZM', 'ZMB'],
        ];
    }
}
