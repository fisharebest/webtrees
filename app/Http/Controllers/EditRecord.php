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
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Header;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Psr\Http\Message\ResponseInterface;

use function array_key_exists;
use function redirect;

final class EditRecord extends AbstractGedcomEdit
{
    public function get(Tree $tree, GedcomRecord $record, UserInterface $user, bool $include_hidden = false): ResponseInterface
    {
        Auth::checkEditAccess($record);

        $subtags = Registry::elementFactory()->make($record->tag())->subtags();
        $gedcom  = $this->gedcom_edit_service->insertMissingRecordSubtags($record, true);

        return $this->viewResponse('edit/edit-record', [
            'can_edit_raw' => Auth::canEditRawGedcom($tree, $user),
            'gedcom'       => $gedcom,
            'has_chan'     => array_key_exists('CHAN', $subtags),
            'record'       => $record,
            'show_all'     => $include_hidden,
            'title'        => $record->fullName(),
            'tree'         => $tree,
        ]);
    }

    /**
     * @param array<mixed> $levels
     * @param array<mixed> $tags
     * @param array<mixed> $values
     */
    public function post(
        Tree $tree,
        GedcomRecord $record,
        array $levels,
        array $tags,
        array $values,
        bool $keep_chan = false,
    ): ResponseInterface {
        Auth::checkEditAccess($record);

        if ($record->tag() === Header::RECORD_TYPE) {
            $gedcom = '0 ' . $record->tag();
        } else {
            $gedcom = '0 @' . $record->xref() . '@ ' . $record->tag();
        }

        $gedcom .= $this->formGedcom($record::RECORD_TYPE, $levels, $tags, $values);

        $record->updateRecord($gedcom, !$keep_chan);

        return redirect($record->url());
    }
}
