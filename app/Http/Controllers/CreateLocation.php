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

use Fisharebest\Webtrees\Html;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function response;
use function strtr;
use function view;

final class CreateLocation
{
    public function __construct(private Validate $validate)
    {
    }

    public function get(Tree $tree): ResponseInterface
    {
        return response(view('modals/create-location', [
            'tree' => $tree,
        ]));
    }

    public function post(Tree $tree, string $location_name): ResponseInterface
    {
        $this->validate->notEmpty($location_name, 'location_name');

        $name = Registry::elementFactory()->make('_LOC:NAME')->canonical($location_name);

        $gedcom = "0 @@ _LOC\n1 NAME " . strtr($name, ["\n" => "\n2 CONT "]);

        $record = $tree->createRecord($gedcom);

        return response([
            'option' => Html::tomSelectOption('@' . $record->xref() . '@', view('selects/location', ['location' => $record])),
            'html'   => view('modals/record-created', [
                'title' => I18N::translate('The location has been created'),
                'name'  => $record->fullName(),
                'url'   => $record->url(),
            ]),
        ]);
    }
}
