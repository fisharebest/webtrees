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
use Fisharebest\Webtrees\Http\LocalUrl;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function array_merge;
use function array_search;
use function implode;
use function redirect;
use function uksort;

final class ReorderChildren
{
    use ViewResponseTrait;

    public function __construct(private Validate $validate)
    {
    }

    public function get(Tree $tree, Family $family, LocalUrl|null $url = null): ResponseInterface
    {
        Auth::checkEditAccess($family);

        $title = $family->fullName() . ' — ' . I18N::translate('Re-order children');

        return $this->viewResponse('edit/reorder-children', [
            'family' => $family,
            'title'  => $title,
            'tree'   => $tree,
            'url'    => $url->value ?? $family->url(),
        ]);
    }

    /** @param array<mixed> $order */
    public function post(Tree $tree, Family $family, array $order = [], LocalUrl|null $url = null): ResponseInterface
    {
        $this->validate->stringList($order, 'order');

        Auth::checkEditAccess($family);

        $fake_facts = ['0 @' . $family->xref() . '@ FAM'];
        $sort_facts = [];
        $keep_facts = [];

        // Split facts into FAMS and other
        foreach ($family->facts() as $fact) {
            if ($fact->tag() === 'FAM:CHIL') {
                $sort_facts[$fact->id()] = $fact->gedcom();
            } else {
                $keep_facts[] = $fact->gedcom();
            }
        }

        // Sort the facts
        $callback = static fn (string $x, string $y): int => array_search($x, $order, true) <=> array_search($y, $order, true);
        uksort($sort_facts, $callback);

        // Merge the facts
        $gedcom = implode("\n", array_merge($fake_facts, $sort_facts, $keep_facts));

        $family->updateRecord($gedcom, false);

        return redirect($url->value ?? $family->url());
    }
}
