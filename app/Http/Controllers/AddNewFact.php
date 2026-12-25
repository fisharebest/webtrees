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
use Fisharebest\Webtrees\Http\Exceptions\HttpForbiddenException;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomEditService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function route;
use function trim;

final class AddNewFact
{
    use ViewResponseTrait;

    public function __construct(
        private UserInterface $user,
        private GedcomEditService $gedcom_edit_service,
    ) {
    }

    public function get(ServerRequestInterface $request, Tree $tree): ResponseInterface
    {
        $xref   = Validator::attributes($request)->isXref()->string('xref');
        $subtag = Validator::attributes($request)->isTag()->string('fact');

        if ($subtag === 'OBJE' && !Auth::canUploadMedia($tree, $this->user)) {
            throw new HttpForbiddenException();
        }

        $include_hidden = Validator::queryParams($request)->boolean('include_hidden', false);

        $record  = Registry::gedcomRecordFactory()->make($xref, $tree);
        $record  = Auth::checkRecordAccess($record, true);
        $element = Registry::elementFactory()->make($record->tag() . ':' . $subtag);
        $title   = $record->fullName() . ' - ' . $element->label();
        $fact    = new Fact(trim('1 ' . $subtag . ' ' . $element->default($tree)), $record, 'new');
        $gedcom  = $this->gedcom_edit_service->insertMissingFactSubtags($fact, $include_hidden);
        $hidden  = $this->gedcom_edit_service->insertMissingFactSubtags($fact, true);
        $url     = Validator::queryParams($request)->isLocalUrl()->string('url', $record->url());

        if ($gedcom === $hidden) {
            $hidden_url = '';
        } else {
            $hidden_url = route(self::class, [
                'fact'           => $subtag,
                'include_hidden' => true,
                'tree'           => $tree->name(),
                'url'            => $url,
                'xref'           => $xref,
            ]);
        }

        return $this->viewResponse('edit/edit-fact', [
            'can_edit_raw' => false,
            'fact'         => $fact,
            'gedcom'       => $gedcom,
            'hidden_url'   => $hidden_url,
            'title'        => $title,
            'tree'         => $tree,
            'url'          => $url,
        ]);
    }
}
