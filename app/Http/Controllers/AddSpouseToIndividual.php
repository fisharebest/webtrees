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
use Fisharebest\Webtrees\Date;
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\Enums\Sex;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Http\LocalUrl;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;

use function redirect;
use function route;

final class AddSpouseToIndividual extends AbstractGedcomEdit
{
    public function get(Tree $tree, Individual $individual, LocalUrl|null $url = null): ResponseInterface
    {
        Auth::checkEditAccess($individual);

        $sex = $individual->sex()->opposite();

        // Name facts.
        $surname_tradition = Registry::surnameTraditionFactory()
            ->make($tree->getPreference('SURNAME_TRADITION'));

        $names = $surname_tradition->newSpouseNames($individual, $sex);

        $facts = [
            'i' => $this->gedcom_edit_service->newIndividualFacts($tree, $sex, $names),
            'f' => $this->gedcom_edit_service->newFamilyFacts($tree),
        ];

        $title = match ($sex) {
            Sex::Female => I18N::translate('Add a wife'),
            Sex::Male => I18N::translate('Add a husband'),
            default => I18N::translate('Add a spouse'),
        };

        return $this->viewResponse('edit/new-individual', [
            'facts'               => $facts,
            'gedcom_edit_service' => $this->gedcom_edit_service,
            'post_url'            => route(AddSpouseToIndividual::class, ['tree' => $tree, 'individual' => $individual]),
            'title'               => $individual->fullName() . ' - ' . $title,
            'tree'                => $tree,
            'url'                 => $url->value ?? $individual->url(),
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
        Individual $individual,
        array $ilevels,
        array $itags,
        array $ivalues,
        array $flevels = [],
        array $ftags = [],
        array $fvalues = [],
        LocalUrl|null $url = null,
    ): ResponseInterface {
        Auth::checkEditAccess($individual);

        $gedcom        = $this->formGedcom(Individual::RECORD_TYPE, $ilevels, $itags, $ivalues, 'i');
        $family_gedcom = $this->formGedcom(Family::RECORD_TYPE, $flevels, $ftags, $fvalues, 'f');

        // Create the new spouse
        $spouse = $tree->createIndividual('0 @@ INDI' . $gedcom);

        // Create the new family
        $i_link = "\n1 " . ($individual->sex() === Sex::Female ? 'WIFE' : 'HUSB') . ' @' . $individual->xref() . '@';
        $s_link = "\n1 " . ($individual->sex() !== Sex::Female ? 'WIFE' : 'HUSB') . ' @' . $spouse->xref() . '@';
        $family = $tree->createFamily('0 @@ FAM' . $family_gedcom . $i_link . $s_link);

        // Link the individual to the family
        $before = $this->famsFactOfLaterMarriage($individual, $family);
        $individual->createFact('1 FAMS @' . $family->xref() . '@', false, $before);

        // Link the spouse to the family
        $before = $this->famsFactOfLaterMarriage($spouse, $family);
        $spouse->createFact('1 FAMS @' . $family->xref() . '@', false, $before);

        return redirect($url->value ?? $spouse->url());
    }

    private function famsFactOfLaterMarriage(Individual $partner, Family $family): Fact | null
    {
        $filter = function (Fact $fact) use ($family): bool {
            return $fact->target() instanceof Family &&
                Date::compare($family->getMarriageDate(), $fact->target()->getMarriageDate()) < 0;
        };
        return $partner
            ->facts(['FAMS'], false, AccessLevel::Hidden, true)
            ->first($filter);
    }
}
