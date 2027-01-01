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
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\Http\Parameters\RequestQuery;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ServerRequestInterface;

use const PHP_INT_MAX;

trait EditFavoriteTrait
{
    private function addFavorite(ServerRequestInterface $request, Tree $tree, int|null $user_id): void
    {
        $fields   = new RequestBody($request);
        $type     = $fields->string('type');
        $favorite = [
            'gedcom_id' => $tree->id(),
            'user_id'   => $user_id,
            'note'      => $fields->string('note'),
        ];

        if ($type === 'url') {
            $url   = $fields->string('url');
            $title = $fields->string('title');
            if ($url === '') {
                return;
            }

            $favorite['favorite_type'] = 'URL';
            $favorite['url']           = $url;
            $favorite['title']         = $title !== '' ? $title : $url;
        } else {
            $factory = match ($type) {
                'indi' => Registry::individualFactory(),
                'fam'  => Registry::familyFactory(),
                'sour' => Registry::sourceFactory(),
                'repo' => Registry::repositoryFactory(),
                'obje' => Registry::mediaFactory(),
                default => throw new HttpBadRequestException(),
            };
            $name = $type . '-xref';
            $xref = $fields->string($name, '');
            if ($xref === '') {
                return;
            }

            (new Validate())->xref($xref, $name);
            $record = $factory->make($xref, $tree);
            if (!$record?->canShow()) {
                return;
            }

            $favorite['favorite_type'] = $record->tag();
            $favorite['xref']          = $record->xref();
        }

        DB::query(table: 'favorite')->insert($favorite);
    }

    private function editFavorite(ServerRequestInterface $request, Tree $tree, QueryBuilder $favorites): void
    {
        $query = $favorites
            ->whereEqual('gedcom_id', $tree->id())
            ->whereEqual('favorite_id', $this->favoriteId($request));

        $favorite = $query->select('favorite_type', 'xref')->forUpdate()->first();

        if ($favorite === null) {
            return;
        }

        $fields = new RequestBody($request);
        $note   = $fields->string('note');

        if ($favorite->favorite_type === 'URL') {
            $url   = $fields->string('url');
            $title = $fields->string('title');
            (new Validate())->notEmpty($url, 'url');

            $query->update([
                'url'   => $url,
                'title' => $title !== '' ? $title : $url,
                'note'  => $note,
            ]);
        } elseif (Registry::gedcomRecordFactory()->make($favorite->xref, $tree)?->canShowName()) {
            $query->update(['note' => $note]);
        }
    }

    private function favoriteId(ServerRequestInterface $request): int
    {
        $favorite_id = (new RequestQuery($request))->integer('favorite_id');
        (new Validate())->between($favorite_id, 1, PHP_INT_MAX, 'favorite_id');

        return $favorite_id;
    }

    private function moveFavorite(ServerRequestInterface $request, Tree $tree, QueryBuilder $favorites): void
    {
        $favorite_id = $this->favoriteId($request);
        $direction   = (new RequestBody($request))->string('direction');
        (new Validate())->inArray($direction, ['up', 'down'], 'direction');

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
