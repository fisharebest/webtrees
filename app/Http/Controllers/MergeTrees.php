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

namespace Fisharebest\Webtrees\Http\Controllers;

use Fisharebest\Database\Query\Value;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Header;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Services\AdminService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function redirect;
use function route;

final class MergeTrees
{
    use ViewResponseTrait;

    public function __construct(
        private AdminService $admin_service,
        private TreeService $tree_service,
    ) {
    }

    public function get(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        $tree1_name = Validator::queryParams($request)->string('tree1_name', '');
        $tree2_name = Validator::queryParams($request)->string('tree2_name', '');

        $tree1 = $this->tree_service->all()->get($tree1_name);
        $tree2 = $this->tree_service->all()->get($tree2_name);

        if ($tree1 !== null && $tree2 !== null && $tree1->id() !== $tree2->id()) {
            $xrefs = $this->admin_service->countCommonXrefs($tree1, $tree2);
        } else {
            $xrefs = 0;
        }

        $title = I18N::translate(I18N::translate('Merge family trees'));

        return $this->viewResponse('admin/trees-merge', [
            'tree_list' => $this->tree_service->titles(),
            'tree1'     => $tree1,
            'tree2'     => $tree2,
            'title'     => $title,
            'xrefs'     => $xrefs,
        ]);
    }

    private function mergePlaces(Tree $source, Tree $target): void
    {
        // The implicit root has ID zero in every tree.
        $root = DB::query()
            ->distinct()
            ->select('p_parent_id', 'p_parent_id')
            ->from('places')
            ->whereEqual('p_file', $source->id())
            ->whereEqual('p_parent_id', 0);

        $children = DB::query()
            ->from('place_map')
            ->join('places AS source', ['source.p_parent_id' => 'place_map.source_id'])
            ->whereNotNull('source.p_place')
            ->whereEqual('source.p_file', $source->id());

        $match = [
            'target.p_file'      => new Value($target->id()),
            'target.p_parent_id' => 'place_map.target_id',
            'target.p_place'     => 'source.p_place',
        ];

        $mapped = $children
            ->join('places AS target', $match)
            ->select('source.p_id', 'target.p_id');

        $missing = $children
            ->withRecursiveCte('place_map', $root, $mapped, ['source_id', 'target_id'])
            ->leftJoin('places AS target', $match)
            ->whereNull('target.p_id')
            ->select(
                DB::value($target->id()),
                'place_map.target_id',
                'source.p_place',
                'source.p_std_soundex',
                'source.p_dm_soundex',
            );

        // Each pass makes the newly generated parent IDs available to their children.
        do {
            $inserted = DB::query(table: 'places')->insertFrom([
                'p_file',
                'p_parent_id',
                'p_place',
                'p_std_soundex',
                'p_dm_soundex',
            ], $missing);
        } while ($inserted > 0);

        DB::query(table: 'placelinks')->insertFrom([
            'pl_file',
            'pl_p_id',
            'pl_gid',
        ], DB::query()
            ->withRecursiveCte('place_map', $root, $mapped, ['source_id', 'target_id'])
            ->select(DB::value($target->id()), 'place_map.target_id', 'pl_gid')
            ->from('placelinks')
            ->join('place_map', ['place_map.source_id' => 'pl_p_id'])
            ->whereNotEqual('pl_p_id', 0)
            ->whereEqual('pl_file', $source->id()));
    }

    public function post(ServerRequestInterface $request): ResponseInterface
    {
        $tree1_name = Validator::parsedBody($request)->string('tree1_name');
        $tree2_name = Validator::parsedBody($request)->string('tree2_name');

        $tree1 = $this->tree_service->all()->get($tree1_name);
        $tree2 = $this->tree_service->all()->get($tree2_name);

        if ($tree1 instanceof Tree && $tree2 instanceof Tree && $tree1 !== $tree2 && $this->admin_service->countCommonXrefs($tree1, $tree2) === 0) {
            DB::query(table: 'individuals')->insertFrom([
                'i_file',
                'i_id',
                'i_rin',
                'i_sex',
                'i_gedcom',
            ], DB::query()
                ->select(DB::value($tree2->id()), 'i_id', 'i_rin', 'i_sex', 'i_gedcom')
                ->from('individuals')
                ->whereEqual('i_file', $tree1->id()));

            DB::query(table: 'families')->insertFrom([
                'f_file',
                'f_id',
                'f_husb',
                'f_wife',
                'f_gedcom',
                'f_numchil',
            ], DB::query()
                ->select(DB::value($tree2->id()), 'f_id', 'f_husb', 'f_wife', 'f_gedcom', 'f_numchil')
                ->from('families')
                ->whereEqual('f_file', $tree1->id()));

            DB::query(table: 'sources')->insertFrom([
                's_file',
                's_id',
                's_name',
                's_gedcom',
            ], DB::query()
                ->select(DB::value($tree2->id()), 's_id', 's_name', 's_gedcom')
                ->from('sources')
                ->whereEqual('s_file', $tree1->id()));

            DB::query(table: 'media')->insertFrom([
                'm_file',
                'm_id',
                'm_gedcom',
            ], DB::query()
                ->select(DB::value($tree2->id()), 'm_id', 'm_gedcom')
                ->from('media')
                ->whereEqual('m_file', $tree1->id()));

            DB::query(table: 'media_file')->insertFrom([
                'm_file',
                'm_id',
                'multimedia_file_refn',
                'multimedia_format',
                'source_media_type',
                'descriptive_title',
            ], DB::query()
                ->select(
                    DB::value($tree2->id()),
                    'm_id',
                    'multimedia_file_refn',
                    'multimedia_format',
                    'source_media_type',
                    'descriptive_title',
                )
                ->from('media_file')
                ->whereEqual('m_file', $tree1->id()));

            DB::query(table: 'other')->insertFrom([
                'o_file',
                'o_id',
                'o_type',
                'o_gedcom',
            ], DB::query()
                ->select(DB::value($tree2->id()), 'o_id', 'o_type', 'o_gedcom')
                ->from('other')
                ->whereNotIn('o_type', [Header::RECORD_TYPE, 'TRLR'])
                ->whereEqual('o_file', $tree1->id()));

            DB::query(table: 'name')->insertFrom([
                'n_file',
                'n_id',
                'n_num',
                'n_type',
                'n_sort',
                'n_full',
                'n_surname',
                'n_surn',
                'n_givn',
                'n_soundex_givn_std',
                'n_soundex_surn_std',
                'n_soundex_givn_dm',
                'n_soundex_surn_dm',
            ], DB::query()
                ->select(
                    DB::value($tree2->id()),
                    'n_id',
                    'n_num',
                    'n_type',
                    'n_sort',
                    'n_full',
                    'n_surname',
                    'n_surn',
                    'n_givn',
                    'n_soundex_givn_std',
                    'n_soundex_surn_std',
                    'n_soundex_givn_dm',
                    'n_soundex_surn_dm',
                )
                ->from('name')
                ->whereEqual('n_file', $tree1->id()));

            DB::query(table: 'dates')->insertFrom([
                'd_file',
                'd_gid',
                'd_day',
                'd_month',
                'd_mon',
                'd_year',
                'd_julianday1',
                'd_julianday2',
                'd_fact',
                'd_type',
            ], DB::query()
                ->select(
                    DB::value($tree2->id()),
                    'd_gid',
                    'd_day',
                    'd_month',
                    'd_mon',
                    'd_year',
                    'd_julianday1',
                    'd_julianday2',
                    'd_fact',
                    'd_type',
                )
                ->from('dates')
                ->whereEqual('d_file', $tree1->id()));

            DB::query(table: 'link')->insertFrom([
                'l_file',
                'l_from',
                'l_type',
                'l_to',
            ], DB::query()
                ->select(DB::value($tree2->id()), 'l_from', 'l_type', 'l_to')
                ->from('link')
                ->whereNotIn('l_from', [Header::RECORD_TYPE, 'TRLR'])
                ->whereEqual('l_file', $tree1->id()));

            $this->mergePlaces($tree1, $tree2);

            FlashMessages::addMessage(I18N::translate('The family trees have been merged successfully.'), 'success');

            $url = route(ManageTrees::class, ['tree' => $tree2->name()]);
        } else {
            $url = route(self::class, [
                'tree1_name' => $tree1->name(),
                'tree2_name' => $tree2->name(),
            ]);
        }

        return redirect($url);
    }
}
