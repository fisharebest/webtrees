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

final class AddChildToFamily extends AbstractGedcomEdit
{
    public function get(Tree $tree, Family $family, Sex $sex, LocalUrl|null $url = null): ResponseInterface
    {
        Auth::checkEditAccess($family);

        // Name facts.
        $surname_tradition = Registry::surnameTraditionFactory()
            ->make($tree->getPreference('SURNAME_TRADITION'));

        $names = $surname_tradition->newChildNames($family->husband(), $family->wife(), $sex);

        $facts = [
            'i' => $this->gedcom_edit_service->newIndividualFacts($tree, $sex, $names),
        ];

        $title = match ($sex) {
            Sex::Male   => I18N::translate('Add a son'),
            Sex::Female => I18N::translate('Add a daughter'),
            default     => I18N::translate('Add a child'),
        };

        return $this->viewResponse('edit/new-individual', [
            'facts'               => $facts,
            'gedcom_edit_service' => $this->gedcom_edit_service,
            'post_url'            => route(AddChildToFamily::class, ['tree' => $tree, 'family' => $family, 'sex' => $sex]),
            'title'               => $family->fullName() . ' - ' . $title,
            'tree'                => $tree,
            'url'                 => $url->value ?? $family->url(),
        ]);
    }

    /**
     * @param array<mixed> $ilevels
     * @param array<mixed> $itags
     * @param array<mixed> $ivalues
     */
    public function post(
        Tree $tree,
        Family $family,
        array $ilevels,
        array $itags,
        array $ivalues,
        LocalUrl|null $url = null,
    ): ResponseInterface {
        Auth::checkEditAccess($family);

        $gedcom = $this->formGedcom(Individual::RECORD_TYPE, $ilevels, $itags, $ivalues, 'i');

        // Create the new child
        $child = $tree->createIndividual("0 @@ INDI\n1 FAMC @" . $family->xref() . '@' . $gedcom);

        // Link the child to the family
        $before = $this->childFactOfYoungerSibling($family, $child);
        $family->createFact('1 CHIL @' . $child->xref() . '@', true, $before);

        return redirect($url->value ?? $child->url());
    }

    private function childFactOfYoungerSibling(Family $family, Individual $child): Fact | null
    {
        $filter = function (Fact $fact) use ($child): bool {
            return $fact->target() instanceof Individual &&
                Date::compare($child->getBirthDate(), $fact->target()->getBirthDate()) < 0;
        };
        return $family
            ->facts(['CHIL'], false, AccessLevel::Hidden, true)
            ->first($filter);
    }
}
