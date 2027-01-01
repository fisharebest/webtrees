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

use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\Http\LocalUrl;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;

use function redirect;
use function route;

final class AddUnlinked extends AbstractGedcomEdit
{
    public function get(Tree $tree, LocalUrl|null $url = null): ResponseInterface
    {
        $name = Registry::elementFactory()->make('INDI:NAME')->default($tree);

        $facts = [
            'i' => $this->gedcom_edit_service->newIndividualFacts($tree, Sex::Unknown, ['1 NAME ' . $name]),
        ];

        return $this->viewResponse('edit/new-individual', [
            'facts'               => $facts,
            'gedcom_edit_service' => $this->gedcom_edit_service,
            'post_url'            => route(AddUnlinked::class, ['tree' => $tree]),
            'tree'                => $tree,
            'title'               => I18N::translate('Create an individual'),
            'url'                 => $url->value ?? route(ManageTrees::class, ['tree' => $tree]),
        ]);
    }

    /**
     * @param array<mixed> $ilevels
     * @param array<mixed> $itags
     * @param array<mixed> $ivalues
     */
    public function post(
        Tree $tree,
        array $ilevels,
        array $itags,
        array $ivalues,
        LocalUrl|null $url = null,
    ): ResponseInterface {
        $gedcom     = $this->formGedcom(Individual::RECORD_TYPE, $ilevels, $itags, $ivalues, 'i');
        $individual = $tree->createIndividual('0 @@ INDI' . $gedcom);

        return redirect($url->value ?? $individual->url());
    }
}
