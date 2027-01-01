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

use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Location;
use Fisharebest\Webtrees\Media;
use Fisharebest\Webtrees\Note;
use Fisharebest\Webtrees\Repository;
use Fisharebest\Webtrees\Source;
use Fisharebest\Webtrees\Submitter;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;

use function e;
use function redirect;
use function route;

final class MergeRecords
{
    use ViewResponseTrait;

    public function get(Tree $tree, GedcomRecord|null $xref1 = null, GedcomRecord|null $xref2 = null): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        $title = I18N::translate('Merge records') . ' — ' . e($tree->title());

        return $this->viewResponse('admin/merge-records-step-1', [
            'individual1' => $xref1 instanceof Individual ? $xref1 : null,
            'individual2' => $xref2 instanceof Individual ? $xref2 : null,
            'family1'     => $xref1 instanceof Family ? $xref1 : null,
            'family2'     => $xref2 instanceof Family ? $xref2 : null,
            'source1'     => $xref1 instanceof Source ? $xref1 : null,
            'source2'     => $xref2 instanceof Source ? $xref2 : null,
            'repository1' => $xref1 instanceof Repository ? $xref1 : null,
            'repository2' => $xref2 instanceof Repository ? $xref2 : null,
            'media1'      => $xref1 instanceof Media ? $xref1 : null,
            'media2'      => $xref2 instanceof Media ? $xref2 : null,
            'note1'       => $xref1 instanceof Note ? $xref1 : null,
            'note2'       => $xref2 instanceof Note ? $xref2 : null,
            'submitter1'  => $xref1 instanceof Submitter ? $xref1 : null,
            'submitter2'  => $xref2 instanceof Submitter ? $xref2 : null,
            'location1'   => $xref1 instanceof Location ? $xref1 : null,
            'location2'   => $xref2 instanceof Location ? $xref2 : null,
            'title'       => $title,
            'tree'        => $tree,
        ]);
    }

    public function post(Tree $tree, GedcomRecord $xref1, GedcomRecord $xref2): ResponseInterface
    {
        $controller = $xref1->canMergeWith($xref2) ? MergeFacts::class : self::class;

        return redirect(route($controller, [
            'tree'  => $tree,
            'xref1' => $xref1,
            'xref2' => $xref2,
        ]));
    }
}
