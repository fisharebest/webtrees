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
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Html;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\RelationshipService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function end;
use function html_entity_decode;
use function response;
use function strip_tags;
use function view;

final class TomSelectRelatives
{
    public function __construct(private RelationshipService $relationship_service)
    {
    }

    public function get(ServerRequestInterface $request, Tree $tree): ResponseInterface
    {
        $xref   = Validator::attributes($request)->isXref()->string('xref');
        $at     = Validator::queryParams($request)->isInArray(['', '@'])->string('at');
        $record = Auth::checkRecordAccess(Registry::gedcomRecordFactory()->make($xref, $tree));
        $people = match (true) {
            $record instanceof Individual => [$record],
            $record instanceof Family     => $record->spouses()->filter(Individual::accessFilter())->values()->array(),
            default                       => [],
        };

        $data = [];
        foreach ($this->relationship_service->closeRelativePaths(...$people) as $path) {
            $relative     = end($path);
            $relationship = $this->relationship_service->nameFromPath($path, I18N::language());
            if ($record instanceof Family) {
                $relationship = html_entity_decode(strip_tags($path[0]->fullName())) . ': ' . $relationship;
            }

            $data[] = Html::tomSelectOption(
                $at . $relative->xref() . $at,
                view('selects/individual', ['individual' => $relative]),
            ) + ['relationship' => $relationship];
        }

        return response(['data' => $data, 'nextUrl' => null]);
    }
}
