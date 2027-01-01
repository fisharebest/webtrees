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

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Log;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Collection\Collection;
use Psr\Http\Message\ResponseInterface;

use function redirect;
use function route;

final class SearchPhonetic extends AbstractMultiTreeSearch
{
    private const array SOUNDEX_OPTIONS = ['DaitchM', 'Russell'];

    /** @param array<mixed> $search_trees */
    public function get(
        Tree $tree,
        string $firstname = '',
        string $lastname = '',
        string $place = '',
        string $soundex = 'Russell',
        array $search_trees = [],
    ): ResponseInterface {
        $this->validate->inArray($soundex, self::SOUNDEX_OPTIONS, 'soundex');
        [$all_trees, $search_trees] = $this->searchTrees($tree, $search_trees);

        $individuals = new Collection();

        if ($lastname !== '' || $firstname !== '' || $place !== '') {
            // Log search requests for visitors
            if (Auth::id() === null) {
                $message = 'Phonetic: first=' . $firstname . ', last=' . $lastname . ', place=' . $place;
                Log::addSearchLog($message, $search_trees->array());
            }

            $individuals = $this->search_service->searchIndividualsPhonetic($soundex, $lastname, $firstname, $place, $search_trees->array());
        }

        $title = I18N::translate('Phonetic search');

        return $this->viewResponse('search-phonetic-page', [
            'all_trees'    => $all_trees,
            'firstname'    => $firstname,
            'individuals'  => $individuals,
            'lastname'     => $lastname,
            'place'        => $place,
            'search_trees' => $search_trees,
            'soundex'      => $soundex,
            'title'        => $title,
            'tree'         => $tree,
        ]);
    }

    /** @param array<mixed> $search_trees */
    public function post(
        Tree $tree,
        string $firstname,
        string $lastname,
        string $place,
        string $soundex,
        array $search_trees = [],
    ): ResponseInterface {
        $this->validate->inArray($soundex, self::SOUNDEX_OPTIONS, 'soundex');
        $this->searchTrees($tree, $search_trees);

        return redirect(route(SearchPhonetic::class, [
            'firstname'    => $firstname,
            'lastname'     => $lastname,
            'place'        => $place,
            'search_trees' => $search_trees,
            'soundex'      => $soundex,
            'tree'         => $tree,
        ]));
    }
}
