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
use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Surname;
use Fisharebest\Webtrees\SurnameIndexEntry;
use Fisharebest\Webtrees\Tree;

use function array_keys;
use function array_map;
use function array_slice;
use function array_values;
use function arsort;
use function preg_split;
use function uasort;
use function usort;

use const PREG_SPLIT_NO_EMPTY;

class SurnameService
{
    /**
     * @param Collection<Individual> $individuals
     * @return iterable<array{string,string,string}>
     */
    private function compoundNames(Collection $individuals, string $surname): iterable
    {
        foreach ($individuals as $individual) {
            $matching = [];
            $names = $individual->getAllNames();
            foreach ($names as $name) {
                if ($name['type'] === '_MARNM') {
                    continue;
                }

                if (Surname::indexKey($name['surn'], $name['surname']) === $surname) {
                    $matching[$name['name_id']] = true;
                }
            }

            foreach ($names as $name) {
                if ($name['type'] !== '_MARNM' && isset($matching[$name['name_id']])) {
                    yield [$individual->xref(), $name['surn'], $name['surname']];
                }
            }
        }
    }

    /**
     * @param Collection<Individual> $individuals
     * @return array<SurnameIndexEntry>
     */
    public function compoundSurnames(Collection $individuals, string $surname): array
    {
        $index = $this->indexEntries($this->compoundNames($individuals, $surname));
        unset($index[$surname], $index[''], $index[Individual::NOMEN_NESCIO]);

        return $index;
    }

    /**
     * @param Collection<Individual> $individuals
     * @return Collection<Family>
     */
    public function families(Collection $individuals): Collection
    {
        $families = [];
        foreach ($individuals as $individual) {
            foreach ($individual->spouseFamilies() as $family) {
                if ($family->canShow()) {
                    $families[$family->xref()] = $family;
                }
            }
        }

        return new Collection(array_values($families));
    }

    /**
     * @param iterable<array{string,string,string}> $rows Names grouped by individual.
     * @return array<SurnameIndexEntry>
     */
    private function indexEntries(iterable $rows): array
    {
        // Rows for one person are contiguous, so we need no tree-wide set of XREFs.
        $last_xref = [];
        $forms     = [];
        $bases     = [];

        /** @var array<array-key, int> $counts Numeric surnames become integer array keys. */
        $counts = [];

        foreach ($rows as [$xref, $base, $display]) {
            $key = Surname::indexKey($base, $display);
            $forms[$key][$display] = $display;
            $bases[$key][$base] = $base;

            if (($last_xref[$key] ?? null) !== $xref) {
                $last_xref[$key] = $xref;
                $counts[$key] ??= 0;
                ++$counts[$key];
            }
        }

        $index = [];
        foreach ($counts as $key => $count) {
            $names = array_values($forms[$key]);
            usort($names, I18N::compare(...));
            $index[$key] = new SurnameIndexEntry((string) $key, $names, $count, array_values($bases[$key]));
        }

        return $index;
    }

    /** @return iterable<array{string,string,string}> */
    private function indexedNames(QueryBuilder $query): iterable
    {
        foreach ($query->cursor() as $row) {
            yield [$row->n_id, $row->n_surn, $row->n_surname];
        }
    }

    private function namesQuery(Tree $tree, bool $include_married_names): QueryBuilder
    {
        $query = DB::query()
            ->from('name')
            ->whereEqual('n_file', $tree->id())
            ->whereNotNull('n_surn')
            ->whereNotNull('n_surname');

        if (!$include_married_names) {
            $query = $query->whereNotEqual('n_type', '_MARNM');
        }

        return $query;
    }

    /**
     * @param Collection<Individual> $individuals
     * @return Collection<Family>
     */
    public function partnerFamilies(Collection $individuals, string $surname): Collection
    {
        $families = [];
        foreach ($this->partnerships($individuals) as [$family, $partner]) {
            foreach ($partner->getAllNames() as $name) {
                if ($name['type'] === '_MARNM') {
                    continue;
                }

                if (Surname::indexKey($name['surn'], $name['surname']) === $surname) {
                    $families[$family->xref()] = $family;
                    break;
                }
            }
        }

        return new Collection(array_values($families));
    }

    /**
     * @param Collection<Individual> $individuals
     * @return iterable<array{string,string,string}>
     */
    private function partnerNames(Collection $individuals): iterable
    {
        $seen = [];
        foreach ($this->partnerships($individuals) as [, $partner]) {
            if (isset($seen[$partner->xref()])) {
                continue;
            }

            $seen[$partner->xref()] = true;
            foreach ($partner->getAllNames() as $name) {
                if ($name['type'] === '_MARNM') {
                    continue;
                }

                yield [$partner->xref(), $name['surn'], $name['surname']];
            }
        }
    }

    /**
     * @param Collection<Individual> $individuals
     * @return iterable<array{Family,Individual}>
     */
    private function partnerships(Collection $individuals): iterable
    {
        foreach ($individuals as $individual) {
            foreach ($individual->spouseFamilies() as $family) {
                if (!$family->canShow()) {
                    continue;
                }

                $partner = $family->spouse($individual);
                if ($partner !== null && $partner->canShow()) {
                    yield [$family, $partner];
                }
            }
        }
    }

    /**
     * @param Collection<Individual> $individuals
     * @return array<SurnameIndexEntry>
     */
    public function partnerSurnames(Collection $individuals, string $surname): array
    {
        $index = $this->indexEntries($this->partnerNames($individuals));
        unset($index[$surname], $index[''], $index[Individual::NOMEN_NESCIO]);

        return $index;
    }

    /** @return array<SurnameIndexEntry> */
    public function rankedSurnames(Tree $tree): array
    {
        $index = $this->surnameIndex($tree);
        unset($index[''], $index[Individual::NOMEN_NESCIO]);
        uasort($index, static fn (SurnameIndexEntry $x, SurnameIndexEntry $y): int => $y->individuals <=> $x->individuals);

        return $index;
    }

    /**
     * @return array{entry: SurnameIndexEntry, forms: array<array-key,int>, given_names: array<array-key,int>, individuals: Collection<Individual>, married_only: Collection<Individual>}|null
     */
    public function surname(Tree $tree, string $surname): array|null
    {
        // Resolve the index key before filtering so a married-only surname can show zero results.
        $names         = $this->namesQuery($tree, true);
        $spellings     = [];
        $indexed_forms = [];
        foreach ($names->select('n_surn', 'n_surname')->distinct()->cursor() as $row) {
            if (Surname::indexKey($row->n_surn, $row->n_surname) === $surname) {
                $spellings[$row->n_surn] = $row->n_surn;
                $indexed_forms[$row->n_surname] = $row->n_surname;
            }
        }

        if ($spellings === []) {
            return null;
        }

        $matches = $names
            ->select('n_id')
            ->whereIn('n_surn', array_values($spellings));

        $candidates = DB::query()
            ->select('i_id', 'i_gedcom')
            ->from('individuals')
            ->whereEqual('i_file', $tree->id())
            ->whereInSubquery('i_id', $matches)
            ->get(in: Collection::class)
            ->map(Registry::individualFactory()->mapper($tree));

        $individuals  = new Collection();
        $married_only = new Collection();
        $forms        = [];
        $given_names  = [];
        foreach ($candidates as $individual) {
            if (!$individual->canShow()) {
                continue;
            }

            // The matching name itself may be private or have a pending change.
            $married_match    = false;
            $seen             = [];
            $seen_given_names = [];
            foreach ($individual->getAllNames() as $name) {
                $display = $name['surname'];
                if (Surname::indexKey($name['surn'], $display) !== $surname) {
                    continue;
                }

                if ($name['type'] === '_MARNM') {
                    $married_match = true;
                    continue;
                }

                if (!isset($seen[$display])) {
                    $seen[$display] = true;
                    $forms[$display] ??= 0;
                    ++$forms[$display];
                }

                foreach (preg_split('/[\s,]+/u', $name['givn'], -1, PREG_SPLIT_NO_EMPTY) as $given) {
                    if ($given === Individual::PRAENOMEN_NESCIO || isset($seen_given_names[$given])) {
                        continue;
                    }

                    $seen_given_names[$given] = true;
                    $given_names[$given] ??= 0;
                    ++$given_names[$given];
                }
            }

            if ($seen !== []) {
                $individuals->push($individual);
            } elseif ($married_match) {
                $married_only->push($individual);
            }
        }

        // An indexed surname still has a page when none of its individuals are visible.
        $display_names = $forms === [] ? array_values($indexed_forms) : array_map('strval', array_keys($forms));
        usort($display_names, I18N::compare(...));
        arsort($forms);
        arsort($given_names);

        return [
            'entry'        => new SurnameIndexEntry($surname, $display_names, $individuals->count(), array_values($spellings)),
            'forms'        => $forms,
            'given_names'  => $given_names,
            'individuals'  => $individuals,
            'married_only' => $married_only,
        ];
    }

    /**
     * Count each person once per index key, even when several recorded forms match.
     *
     * @return array<SurnameIndexEntry>
     */
    public function surnameIndex(Tree $tree, bool $include_married_names = false, bool $spouses_only = false): array
    {
        $query = $this->namesQuery($tree, $include_married_names)
            ->select('n_id', 'n_surn', 'n_surname')
            ->orderBy(DB::ascending('n_id'));

        if ($spouses_only) {
            $query = $query->whereInSubquery('n_id', DB::query()
                ->select('l_from')
                ->from('link')
                ->whereEqual('l_file', $tree->id())
                ->whereEqual('l_type', 'FAMS'));
        }

        return $this->indexEntries($this->indexedNames($query));
    }

    /**
     * @return array<non-empty-array<int>>
     */
    public function topSurnames(Tree $tree, int $limit, int $threshold = 0): array
    {
        if ($limit <= 0) {
            return [];
        }

        $surnames = [];
        foreach (array_slice($this->rankedSurnames($tree), 0, $limit, true) as $entry) {
            if ($entry->individuals < $threshold) {
                break;
            }

            $surnames[$entry->surname] = [$entry->baseLabel() => $entry->individuals];
        }

        return $surnames;
    }
}
