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
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Psr\Http\Message\ServerRequestInterface;

trait EditFavoriteTrait
{
    private function editFavorite(ServerRequestInterface $request, Tree $tree, QueryBuilder $favorites): void
    {
        $query = $favorites
            ->whereEqual('gedcom_id', $tree->id())
            ->whereEqual('favorite_id', Validator::queryParams($request)->integer('favorite_id'));

        $favorite = $query->select('favorite_type', 'xref')->forUpdate()->first();

        if ($favorite === null) {
            return;
        }

        $note = Validator::parsedBody($request)->string('note');

        if ($favorite->favorite_type === 'URL') {
            $url   = Validator::parsedBody($request)->isNotEmpty()->string('url');
            $title = Validator::parsedBody($request)->string('title');

            $query->update([
                'url'   => $url,
                'title' => $title !== '' ? $title : $url,
                'note'  => $note,
            ]);
        } elseif (Registry::gedcomRecordFactory()->make($favorite->xref, $tree)?->canShowName()) {
            $query->update(['note' => $note]);
        }
    }

    private function moveFavorite(ServerRequestInterface $request, Tree $tree, QueryBuilder $favorites): void
    {
        $favorite_id = Validator::queryParams($request)->integer('favorite_id');
        $direction   = Validator::parsedBody($request)->isInArray(['up', 'down'])->string('direction');
        $favorites   = $favorites->whereEqual('gedcom_id', $tree->id());

        if ($direction === 'up') {
            $query = $favorites->whereLessThanOrEqual('favorite_id', $favorite_id)->orderBy(DB::descending('favorite_id'));
        } else {
            $query = $favorites->whereGreaterThanOrEqual('favorite_id', $favorite_id)->orderBy(DB::ascending('favorite_id'));
        }

        $rows = $query->select('favorite_id', 'xref', 'favorite_type', 'url', 'title', 'note')
            ->limit(2)
            ->forUpdate()
            ->get();

        if (!isset($rows[1]) || (int) $rows[0]->favorite_id !== $favorite_id) {
            return;
        }

        // The IDs define the positions. Swap only the contents of the two favorites.
        $neighbor_id = $rows[1]->favorite_id;
        unset($rows[0]->favorite_id, $rows[1]->favorite_id);

        $favorites->whereEqual('favorite_id', $favorite_id)->update((array) $rows[1]);
        $favorites->whereEqual('favorite_id', $neighbor_id)->update((array) $rows[0]);
    }
}
