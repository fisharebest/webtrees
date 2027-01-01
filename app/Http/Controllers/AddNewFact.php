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
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\Exceptions\HttpForbiddenException;
use Fisharebest\Webtrees\Http\LocalUrl;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomEditService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function trim;

final class AddNewFact
{
    use ViewResponseTrait;

    public function __construct(
        private UserInterface $user,
        private GedcomEditService $gedcom_edit_service,
        private Validate $validate,
    ) {
    }

    public function get(
        Tree $tree,
        GedcomRecord $record,
        string $fact,
        LocalUrl|null $url = null,
        bool $include_hidden = false,
    ): ResponseInterface {
        $this->validate->tag($fact, 'fact');

        if ($fact === 'OBJE' && !Auth::canUploadMedia($tree, $this->user)) {
            throw new HttpForbiddenException();
        }

        Auth::checkEditAccess($record);

        $element  = Registry::elementFactory()->make($record->tag() . ':' . $fact);
        $title    = $record->fullName() . ' - ' . $element->label();
        $new_fact = new Fact(trim('1 ' . $fact . ' ' . $element->default($tree)), $record, 'new');
        $gedcom   = $this->gedcom_edit_service->insertMissingFactSubtags($new_fact, true);

        return $this->viewResponse('edit/edit-fact', [
            'can_edit_raw' => false,
            'fact'         => $new_fact,
            'gedcom'       => $gedcom,
            'show_all'     => $include_hidden,
            'title'        => $title,
            'tree'         => $tree,
            'url'          => $url->value ?? $record->url(),
        ]);
    }
}
