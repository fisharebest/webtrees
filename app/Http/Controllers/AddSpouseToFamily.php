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
use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Http\LocalUrl;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;

use function redirect;
use function route;

final class AddSpouseToFamily extends AbstractGedcomEdit
{
    public function get(Tree $tree, Family $family, Sex $sex, LocalUrl|null $url = null): ResponseInterface
    {
        Auth::checkEditAccess($family);

        // Name facts.
        $surname_tradition = Registry::surnameTraditionFactory()
            ->make($tree->getPreference('SURNAME_TRADITION'));

        $spouse = $family->spouses()->first();

        if ($spouse instanceof Individual) {
            $names = $surname_tradition->newSpouseNames($spouse, $sex);
        } else {
            $names = ['1 NAME ' . $surname_tradition->defaultName()];
        }

        $facts = [
            'i' => $this->gedcom_edit_service->newIndividualFacts($tree, $sex, $names),
            'f' => $this->gedcom_edit_service->newFamilyFacts($tree),
        ];

        $title = match ($sex) {
            Sex::Female => I18N::translate('Add a wife'),
            Sex::Male   => I18N::translate('Add a husband'),
            default     => I18N::translate('Add a spouse'),
        };

        return $this->viewResponse('edit/new-individual', [
            'facts'               => $facts,
            'gedcom_edit_service' => $this->gedcom_edit_service,
            'post_url'            => route(AddSpouseToFamily::class, ['tree' => $tree, 'family' => $family, 'sex' => $sex]),
            'title'               => $title,
            'tree'                => $tree,
            'url'                 => $url->value ?? $family->url(),
        ]);
    }

    /**
     * @param array<mixed> $ilevels
     * @param array<mixed> $itags
     * @param array<mixed> $ivalues
     * @param array<mixed> $flevels
     * @param array<mixed> $ftags
     * @param array<mixed> $fvalues
     */
    public function post(
        Tree $tree,
        Family $family,
        array $ilevels,
        array $itags,
        array $ivalues,
        array $flevels = [],
        array $ftags = [],
        array $fvalues = [],
        LocalUrl|null $url = null,
    ): ResponseInterface {
        Auth::checkEditAccess($family);

        $gedcom        = $this->formGedcom(Individual::RECORD_TYPE, $ilevels, $itags, $ivalues, 'i');
        $family_gedcom = $this->formGedcom(Family::RECORD_TYPE, $flevels, $ftags, $fvalues, 'f', false);

        // Create the new spouse
        $spouse = $tree->createIndividual("0 @@ INDI\n1 FAMS @" . $family->xref() . '@' . $gedcom);

        // Link the spouse to the family
        $husb = $family->facts(['HUSB'], false, null, true)->first();
        $wife = $family->facts(['WIFE'], false, null, true)->first();

        if ($husb === null && $spouse->sex() === Sex::Male) {
            $link = 'HUSB';
        } elseif ($wife === null && $spouse->sex() === Sex::Female) {
            $link = 'WIFE';
        } elseif ($husb === null) {
            $link = 'HUSB';
        } elseif ($wife === null) {
            $link = 'WIFE';
        } else {
            // Family already has husband and wife
            return redirect($family->url());
        }

        // Link the spouse to the family
        $family->createFact('1 ' . $link . ' @' . $spouse->xref() . '@', false);

        // Add any family facts
        if ($family_gedcom !== '') {
            $family->createFact($family_gedcom, false);
        }

        return redirect($url->value ?? $spouse->url());
    }
}
