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
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function in_array;
use function redirect;

final class ChangeFamilyMembers
{
    use ViewResponseTrait;

    public function __construct(private Validate $validate)
    {
    }

    private function childFactOfYoungerSibling(Family $family, Individual $child): Fact|null
    {
        $filter = static function (Fact $fact) use ($child): bool {
            return $fact->target() instanceof Individual &&
                Date::compare($child->getBirthDate(), $fact->target()->getBirthDate()) < 0;
        };

        return $family
            ->facts(['CHIL'], false, AccessLevel::Hidden, true)
            ->first($filter);
    }

    private function famsFactOfLaterMarriage(Individual $partner, Family $family): Fact|null
    {
        $filter = static function (Fact $fact) use ($family): bool {
            return $fact->target() instanceof Family &&
                Date::compare($family->getMarriageDate(), $fact->target()->getMarriageDate()) < 0;
        };

        return $partner
            ->facts(['FAMS'], false, AccessLevel::Hidden, true)
            ->first($filter);
    }

    public function get(Tree $tree, Family $family): ResponseInterface
    {
        Auth::checkEditAccess($family);

        $title = I18N::translate('Change family members') . ' – ' . $family->fullName();

        return $this->viewResponse('edit/change-family-members', [
            'tree'   => $tree,
            'title'  => $title,
            'family' => $family,
        ]);
    }

    /** @param array<mixed> $children */
    public function post(
        Tree $tree,
        Family $family,
        Individual|null $husband,
        Individual|null $wife,
        array $children = [],
    ): ResponseInterface {
        Auth::checkEditAccess($family);
        $this->validate->stringList($children, 'children');

        if ($husband !== null && $husband->xref() === $wife?->xref()) {
            throw new HttpBadRequestException();
        }

        $old_parents  = ['HUSB' => $family->husband(), 'WIFE' => $family->wife()];
        $new_parents  = ['HUSB' => $husband, 'WIFE' => $wife];
        $old_children = $family->children();
        $new_children = [];
        foreach ($children as $xref) {
            if ($xref === '') {
                continue;
            }

            $this->validate->xref($xref, 'children');
            if (isset($new_children[$xref]) || $xref === $husband?->xref() || $xref === $wife?->xref()) {
                throw new HttpBadRequestException();
            }

            $new_children[$xref] = Registry::individualFactory()->make($xref, $tree) ?? throw new HttpNotFoundException();
        }

        // Authorize all changed relationships before writing either side of any link.
        foreach ($old_parents as $role => $old_parent) {
            $new_parent = $new_parents[$role];
            if ($old_parent !== $new_parent) {
                if ($old_parent instanceof Individual) {
                    Auth::checkEditAccess($old_parent);
                }
                if ($new_parent instanceof Individual) {
                    Auth::checkEditAccess($new_parent);
                }
            }
        }

        $removed_children = [];
        foreach ($old_children as $old_child) {
            if (!isset($new_children[$old_child->xref()])) {
                Auth::checkEditAccess($old_child);
                $removed_children[] = $old_child;
            }
        }

        $added_children = [];
        foreach ($new_children as $new_child) {
            if (!$old_children->contains($new_child)) {
                Auth::checkEditAccess($new_child);
                $added_children[] = $new_child;
            }
        }

        foreach ($old_parents as $role => $old_parent) {
            $new_parent = $new_parents[$role];
            if ($old_parent === $new_parent) {
                continue;
            }

            // A parent who changes roles keeps the same FAMS link.
            if ($old_parent !== null) {
                if (!in_array($old_parent, $new_parents, true)) {
                    $this->removeLink($old_parent, 'FAMS', $family);
                }
                $this->removeLink($family, $role, $old_parent);
            }

            if ($new_parent !== null) {
                if (!in_array($new_parent, $old_parents, true)) {
                    $before = $this->famsFactOfLaterMarriage($new_parent, $family);
                    $new_parent->createFact('1 FAMS @' . $family->xref() . '@', true, $before);
                }
                $family->createFact('1 ' . $role . ' @' . $new_parent->xref() . '@', true);
            }
        }

        foreach ($removed_children as $old_child) {
            $this->removeLink($old_child, 'FAMC', $family);
            $this->removeLink($family, 'CHIL', $old_child);
        }

        foreach ($added_children as $new_child) {
            // Add new FAMC link
            $new_child->createFact('1 FAMC @' . $family->xref() . '@', true);
            // Add new CHIL link
            $before = $this->childFactOfYoungerSibling($family, $new_child);
            $family->createFact('1 CHIL @' . $new_child->xref() . '@', true, $before);
        }

        return redirect($family->url());
    }

    private function removeLink(GedcomRecord $record, string $tag, GedcomRecord $target): void
    {
        foreach ($record->facts([$tag]) as $fact) {
            if ($fact->target() === $target) {
                $record->deleteFact($fact->id(), true);
            }
        }
    }
}
