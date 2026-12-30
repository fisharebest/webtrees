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
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Location;
use Fisharebest\Webtrees\Media;
use Fisharebest\Webtrees\Note;
use Fisharebest\Webtrees\Repository;
use Fisharebest\Webtrees\Services\DataFixService;
use Fisharebest\Webtrees\Source;
use Fisharebest\Webtrees\Submitter;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Collection\Collection;
use Throwable;

use function addcslashes;
use function array_fill_keys;
use function array_intersect_key;
use function array_key_first;
use function array_keys;
use function asort;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function view;

class FixSearchAndReplace extends AbstractModule implements ModuleDataFixInterface
{
    use ModuleDataFixTrait;

    // A regular expression that never matches.
    private const string INVALID_REGEX = '/(?!)/';

    private DataFixService $data_fix_service;

    public function __construct(DataFixService $data_fix_service)
    {
        $this->data_fix_service = $data_fix_service;
    }

    public function title(): string
    {
        /* I18N: Name of a module */
        return I18N::translate('Search and replace');
    }

    public function description(): string
    {
        /* I18N: Description of a “Data fix” module */
        return I18N::translate('Search and replace text, using simple searches or advanced pattern matching.');
    }

    /**
     * Options form.
     */
    public function fixOptions(Tree $tree): string
    {
        $methods = [
            'exact'     => I18N::translate('Match the exact text, even if it occurs in the middle of a word.'),
            'words'     => I18N::translate('Match the exact text, unless it occurs in the middle of a word.'),
            'wildcards' => I18N::translate('Use a “?” to match a single character, use “*” to match zero or more characters.'),
            /* I18N: https://en.wikipedia.org/wiki/Regular_expression */
            'regex'     => I18N::translate('Regular expression'),
        ];

        $types = [
            Family::RECORD_TYPE     => I18N::translate('Families'),
            Individual::RECORD_TYPE => I18N::translate('Individuals'),
            Location::RECORD_TYPE   => I18N::translate('Locations'),
            Media::RECORD_TYPE      => I18N::translate('Media objects'),
            Note::RECORD_TYPE       => I18N::translate('Notes'),
            Repository::RECORD_TYPE => I18N::translate('Repositories'),
            Source::RECORD_TYPE     => I18N::translate('Sources'),
            Submitter::RECORD_TYPE  => I18N::translate('Submitters'),
        ];

        $types = array_intersect_key($types, $this->availableRecordTypes($tree));
        asort($types);

        if ($types === []) {
            $types = ['' => I18N::translate('No records to display')];
        }

        return view('modules/fix-search-and-replace/options', [
            'default_method' => 'exact',
            'default_type'   => isset($types[Individual::RECORD_TYPE]) ? Individual::RECORD_TYPE : array_key_first($types),
            'methods'        => $methods,
            'types'          => $types,
        ]);
    }

    /**
     * @return array<string,true>
     */
    private function availableRecordTypes(Tree $tree): array
    {
        // Pending versions replace accepted records, including when a deletion is pending.
        $pending = $this->pendingChangesQuery($tree)->select('xref');
        $other   = DB::query()
            ->from('other')
            ->whereEqual('o_file', $tree->id())
            ->whereNotInSubquery('o_id', $pending)
            ->distinct()
            ->pluck('o_type');

        $types = array_fill_keys([...$other, ...array_keys($this->pendingRecordsByType($tree))], true);

        $queries = [
            Family::RECORD_TYPE     => $this->familiesToFixQuery($tree, [])->whereNotInSubquery('f_id', $pending),
            Individual::RECORD_TYPE => $this->individualsToFixQuery($tree, [])->whereNotInSubquery('i_id', $pending),
            Media::RECORD_TYPE      => $this->mediaToFixQuery($tree, [])->whereNotInSubquery('m_id', $pending),
            Source::RECORD_TYPE     => $this->sourcesToFixQuery($tree, [])->whereNotInSubquery('s_id', $pending),
        ];

        foreach ($queries as $type => $query) {
            if (!isset($types[$type]) && $query->select('*')->exists()) {
                $types[$type] = true;
            }
        }

        return $types;
    }

    /**
     * A list of all records that need examining.  This may include records
     * that do not need updating, if we can't detect this quickly using SQL.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function familiesToFix(Tree $tree, array $params): Collection|null
    {
        if ($params['type'] !== Family::RECORD_TYPE || $params['search-for'] === '') {
            return null;
        }

        $query = DB::query()
            ->from('families')
            ->whereEqual('f_file', $tree->id());

        return $this->recordQuery($query, 'f_gedcom', $params)->pluck('f_id', in: Collection::class);
    }

    /**
     * A list of all records that need examining.  This may include records
     * that do not need updating, if we can't detect this quickly using SQL.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function individualsToFix(Tree $tree, array $params): Collection|null
    {
        if ($params['type'] !== Individual::RECORD_TYPE || $params['search-for'] === '') {
            return null;
        }

        $query = DB::query()
            ->from('individuals')
            ->whereEqual('i_file', $tree->id());

        return $this->recordQuery($query, 'i_gedcom', $params)->pluck('i_id', in: Collection::class);
    }

    /**
     * A list of all records that need examining.  This may include records
     * that do not need updating, if we can't detect this quickly using SQL.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function locationsToFix(Tree $tree, array $params): Collection|null
    {
        if ($params['type'] !== Location::RECORD_TYPE || $params['search-for'] === '') {
            return null;
        }

        $query = DB::query()
            ->from('other')
            ->whereEqual('o_file', $tree->id())
            ->whereEqual('o_type', Location::RECORD_TYPE);

        return $this->recordQuery($query, 'o_gedcom', $params)->pluck('o_id', in: Collection::class);
    }

    /**
     * A list of all records that need examining.  This may include records
     * that do not need updating, if we can't detect this quickly using SQL.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function mediaToFix(Tree $tree, array $params): Collection|null
    {
        if ($params['type'] !== Media::RECORD_TYPE || $params['search-for'] === '') {
            return null;
        }

        $query = DB::query()
            ->from('media')
            ->whereEqual('m_file', $tree->id());

        return $this->recordQuery($query, 'm_gedcom', $params)->pluck('m_id', in: Collection::class);
    }

    /**
     * A list of all records that need examining.  This may include records
     * that do not need updating, if we can't detect this quickly using SQL.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function notesToFix(Tree $tree, array $params): Collection|null
    {
        if ($params['type'] !== Note::RECORD_TYPE || $params['search-for'] === '') {
            return null;
        }

        $query = DB::query()
            ->from('other')
            ->whereEqual('o_file', $tree->id())
            ->whereEqual('o_type', Note::RECORD_TYPE);

        return $this->recordQuery($query, 'o_gedcom', $params)->pluck('o_id', in: Collection::class);
    }

    /**
     * A list of all records that need examining.  This may include records
     * that do not need updating, if we can't detect this quickly using SQL.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function repositoriesToFix(Tree $tree, array $params): Collection|null
    {
        if ($params['type'] !== Repository::RECORD_TYPE || $params['search-for'] === '') {
            return null;
        }

        $query = DB::query()
            ->from('other')
            ->whereEqual('o_file', $tree->id())
            ->whereEqual('o_type', Repository::RECORD_TYPE);

        return $this->recordQuery($query, 'o_gedcom', $params)->pluck('o_id', in: Collection::class);
    }

    /**
     * A list of all records that need examining.  This may include records
     * that do not need updating, if we can't detect this quickly using SQL.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function sourcesToFix(Tree $tree, array $params): Collection|null
    {
        if ($params['type'] !== Source::RECORD_TYPE || $params['search-for'] === '') {
            return null;
        }

        $query = $this->sourcesToFixQuery($tree, $params);

        return $this->recordQuery($query, 's_gedcom', $params)->pluck('s_id', in: Collection::class);
    }

    /**
     * A list of all records that need examining.  This may include records
     * that do not need updating, if we can't detect this quickly using SQL.
     *
     * @param array<string,string> $params
     *
     * @return Collection<string>|null
     */
    protected function submittersToFix(Tree $tree, array $params): Collection|null
    {
        if ($params['type'] !== Submitter::RECORD_TYPE || $params['search-for'] === '') {
            return null;
        }

        $query = $this->submittersToFixQuery($tree, $params);

        return $this->recordQuery($query, 'o_gedcom', $params)->pluck('o_id', in: Collection::class);
    }

    /**
     * Does a record need updating?
     *
     * @param array<string,string> $params
     */
    public function doesRecordNeedUpdate(GedcomRecord $record, array $params): bool
    {
        return preg_match($this->createRegex($params), $record->gedcom()) === 1;
    }

    /**
     * Show the changes we would make
     *
     * @param array<string,string> $params
     */
    public function previewUpdate(GedcomRecord $record, array $params): string
    {
        $old = $record->gedcom();
        $new = $this->updateGedcom($record, $params);

        return $this->data_fix_service->gedcomDiff($record->tree(), $old, $new);
    }

    /**
     * Fix a record
     *
     * @param array<string,string> $params
     */
    public function updateRecord(GedcomRecord $record, array $params): void
    {
        $record->updateRecord($this->updateGedcom($record, $params), false);
    }

    /**
     * @param array<string,string> $params
     */
    private function updateGedcom(GedcomRecord $record, array $params): string
    {
        // Allow "\n" to indicate a line-feed in replacement text.
        // Back-references such as $1, $2 are handled automatically.
        $replace = strtr($params['replace-with'], ['\n' => "\n"]);

        $regex = $this->createRegex($params);

        return preg_replace($regex, $replace, $record->gedcom());
    }

    /**
     * Create a regular expression from the search pattern.
     *
     * @param array<string,string> $params
     */
    private function createRegex(array $params): string
    {
        $search = $params['search-for'];
        $method = $params['method'];
        $case   = $params['case'];

        switch ($method) {
            case 'exact':
                return '/' . preg_quote($search, '/') . '/u' . $case;

            case 'words':
                return '/\b' . preg_quote($search, '/') . '\b/u' . $case;

            case 'wildcards':
                return '/\b' . strtr(preg_quote($search, '/'), ['\*' => '.*', '\?' => '.']) . '\b/u' . $case;

            case 'regex':
                $regex = '/' . addcslashes($search, '/') . '/u' . $case;

                try {
                    // A valid regex on an empty string returns zero.
                    // An invalid regex on an empty string returns false and throws a warning.
                    preg_match($regex, '');
                } catch (Throwable) {
                    $regex = self::INVALID_REGEX;
                }

                return $regex;
        }

        throw new HttpNotFoundException();
    }

    /**
     * Create a regular expression from the search pattern.
     *
     * @param array<string,string> $params
     */
    private function recordQuery(QueryBuilder $query, string $column, array $params): QueryBuilder
    {
        $search = $params['search-for'];
        $method = $params['method'];
        $like   = '%' . addcslashes($search, '\\%_') . '%';

        switch ($method) {
            case 'exact':
            case 'words':
                return $params['case'] === 'i'
                    ? $query->whereILike($column, $like)
                    : $query->whereLike($column, $like);

            case 'wildcards':
                $like = strtr($like, ['?' => '_', '*' => '%']);
                return $params['case'] === 'i'
                    ? $query->whereILike($column, $like)
                    : $query->whereLike($column, $like);

            case 'regex':
                // Substituting newlines seems to be necessary on *some* versions
                // of MySQL (e.g. 5.7), and harmless on others (e.g. 8.0).
                $search = strtr($search, ['\n' => "\n"]);

                return $params['case'] === 'i'
                    ? $query->whereIRegex($column, $search)
                    : $query->whereRegex($column, $search);
        }

        return $query;
    }
}
