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

namespace Fisharebest\Webtrees\Module;

use Fisharebest\Database\Query\QueryBuilder;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Enums\ChangeStatus;
use Fisharebest\Webtrees\Factories\GedcomRecordFactory;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Location;
use Fisharebest\Webtrees\Media;
use Fisharebest\Webtrees\Note;
use Fisharebest\Webtrees\Repository;
use Fisharebest\Webtrees\Source;
use Fisharebest\Webtrees\Submitter;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Collection\Collection;

use function array_filter;

/**
 * Trait ModuleDataFixTrait - default implementation of ModuleDataFixTrait
 */
trait ModuleDataFixTrait
{
    /**
     * Options form.
     */
    public function fixOptions(Tree $tree): string
    {
        return '';
    }

    /**
     * A list of all records that need examining.  This may include records
     * that do not need updating, if we can't detect this quickly using SQL.
     *
     * @param array<string,string> $params
     *
     * @return Collection<object{xref:string,type:string}>
     */
    public function recordsToFix(Tree $tree, array $params): Collection
    {
        $candidates = array_filter([
            Family::RECORD_TYPE     => $this->familiesToFix($tree, $params),
            Individual::RECORD_TYPE => $this->individualsToFix($tree, $params),
            Location::RECORD_TYPE   => $this->locationsToFix($tree, $params),
            Media::RECORD_TYPE      => $this->mediaToFix($tree, $params),
            Note::RECORD_TYPE       => $this->notesToFix($tree, $params),
            Repository::RECORD_TYPE => $this->repositoriesToFix($tree, $params),
            Source::RECORD_TYPE     => $this->sourcesToFix($tree, $params),
            Submitter::RECORD_TYPE  => $this->submittersToFix($tree, $params),
        ]);

        $records = new Collection();

        if ($candidates === []) {
            return $records;
        }

        $pending = $this->pendingRecordsByType($tree, $params);

        foreach ($candidates as $type => $xrefs) {
            $records = $records->concat($xrefs
                ->concat($pending[$type] ?? [])
                ->uniqueBy(static fn (string $xref): string => $xref)
                ->map(static fn (string $xref): object => (object) ['xref' => $xref, 'type' => $type]));
        }

        return $records->sort(static fn (object $x, object $y) => $x->xref <=> $y->xref);
    }

    /**
     * Does a record need updating?
     *
     * @param array<string,string> $params
     */
    public function doesRecordNeedUpdate(GedcomRecord $record, array $params): bool
    {
        return false;
    }

    /**
     * Show the changes we would make
     *
     * @param array<string,string> $params
     */
    public function previewUpdate(GedcomRecord $record, array $params): string
    {
        return $record->fullName();
    }

    /**
     * Fix a record
     *
     * @param array<string,string> $params
     */
    public function updateRecord(GedcomRecord $record, array $params): void
    {
    }

    /**
     * XREFs of family records that might need fixing.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function familiesToFix(Tree $tree, array $params): Collection|null
    {
        return null;
    }

    /**
     * @param array<string,string> $params
     */
    protected function familiesToFixQuery(Tree $tree, array $params): QueryBuilder
    {
        $query = DB::query()
            ->from('families')
            ->whereEqual('f_file', $tree->id());

        if (isset($params['start'], $params['end'])) {
            $query = $query->whereBetween('f_id', $params['start'], $params['end']);
        }

        return $query;
    }

    /**
     * XREFs of individual records that might need fixing.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function individualsToFix(Tree $tree, array $params): Collection|null
    {
        return null;
    }

    /**
     * @param array<string,string> $params
     */
    protected function individualsToFixQuery(Tree $tree, array $params): QueryBuilder
    {
        $query = DB::query()
            ->from('individuals')
            ->whereEqual('i_file', $tree->id());

        if (isset($params['start'], $params['end'])) {
            $query = $query->whereBetween('i_id', $params['start'], $params['end']);
        }

        return $query;
    }

    /**
     * XREFs of location records that might need fixing.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function locationsToFix(Tree $tree, array $params): Collection|null
    {
        return null;
    }

    /**
     * @param array<string,string> $params
     */
    protected function locationsToFixQuery(Tree $tree, array $params): QueryBuilder
    {
        $query = DB::query()
            ->from('other')
            ->whereEqual('o_type', Location::RECORD_TYPE)
            ->whereEqual('o_file', $tree->id());

        if (isset($params['start'], $params['end'])) {
            $query = $query->whereBetween('o_id', $params['start'], $params['end']);
        }

        return $query;
    }

    /**
     * XREFs of media records that might need fixing.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function mediaToFix(Tree $tree, array $params): Collection|null
    {
        return null;
    }

    /**
     * @param array<string,string> $params
     */
    protected function mediaToFixQuery(Tree $tree, array $params): QueryBuilder
    {
        $query = DB::query()
            ->from('media')
            ->whereEqual('m_file', $tree->id());

        if (isset($params['start'], $params['end'])) {
            $query = $query->whereBetween('m_id', $params['start'], $params['end']);
        }

        return $query;
    }

    /**
     * XREFs of note records that might need fixing.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function notesToFix(Tree $tree, array $params): Collection|null
    {
        return null;
    }

    /**
     * @param array<string,string> $params
     */
    protected function notesToFixQuery(Tree $tree, array $params): QueryBuilder
    {
        $query = DB::query()
            ->from('other')
            ->whereEqual('o_type', Note::RECORD_TYPE)
            ->whereEqual('o_file', $tree->id());

        if (isset($params['start'], $params['end'])) {
            $query = $query->whereBetween('o_id', $params['start'], $params['end']);
        }

        return $query;
    }

    /**
     * XREFs of repository records that might need fixing.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function repositoriesToFix(Tree $tree, array $params): Collection|null
    {
        return null;
    }

    /**
     * @param array<string,string> $params
     */
    protected function repositoriesToFixQuery(Tree $tree, array $params): QueryBuilder
    {
        $query = DB::query()
            ->from('other')
            ->whereEqual('o_type', Repository::RECORD_TYPE)
            ->whereEqual('o_file', $tree->id());

        if (isset($params['start'], $params['end'])) {
            $query = $query->whereBetween('o_id', $params['start'], $params['end']);
        }

        return $query;
    }

    /**
     * XREFs of source records that might need fixing.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function sourcesToFix(Tree $tree, array $params): Collection|null
    {
        return null;
    }

    /**
     * @param array<string,string> $params
     */
    protected function sourcesToFixQuery(Tree $tree, array $params): QueryBuilder
    {
        $query = DB::query()
            ->from('sources')
            ->whereEqual('s_file', $tree->id());

        if (isset($params['start'], $params['end'])) {
            $query = $query->whereBetween('s_id', $params['start'], $params['end']);
        }

        return $query;
    }

    /**
     * XREFs of submitter records that might need fixing.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function submittersToFix(Tree $tree, array $params): Collection|null
    {
        return null;
    }

    /**
     * @param array<string,string> $params
     */
    protected function submittersToFixQuery(Tree $tree, array $params): QueryBuilder
    {
        $query = DB::query()
            ->from('other')
            ->whereEqual('o_type', Submitter::RECORD_TYPE)
            ->whereEqual('o_file', $tree->id());

        if (isset($params['start'], $params['end'])) {
            $query = $query->whereBetween('o_id', $params['start'], $params['end']);
        }

        return $query;
    }

    private function pendingChangesQuery(Tree $tree): QueryBuilder
    {
        return DB::query()
            ->from('change')
            ->whereEqual('gedcom_id', $tree->id())
            ->whereEqual('status', ChangeStatus::Pending->value);
    }

    /**
     * @param array<string,string> $params
     * @return array<string,list<string>> XREFs grouped by record type.
     */
    private function pendingRecordsByType(Tree $tree, array $params = []): array
    {
        $latest = $this->pendingChangesQuery($tree)
            ->select(DB::max('change_id'))
            ->groupBy('xref');

        if (isset($params['start'], $params['end'])) {
            $latest = $latest->whereBetween('xref', $params['start'], $params['end']);
        }

        // The prefix contains the level, a 20-character XREF and a 15-character tag.
        $headers = DB::query()
            ->from('change')
            ->whereInSubquery('change_id', $latest)
            ->whereNotEqual('new_gedcom', '')
            ->pluck(DB::substring('new_gedcom', 1, 40), 'xref');

        $pending = [];
        foreach ($headers as $xref => $header) {
            $pending[GedcomRecordFactory::extractType($header)][] = (string) $xref;
        }

        return $pending;
    }
}
