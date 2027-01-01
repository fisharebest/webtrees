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

use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Http\ViewResponseTrait;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ClipboardService;
use Fisharebest\Webtrees\Services\LinkedRecordService;
use Fisharebest\Webtrees\SharedNote;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function redirect;

final class SharedNotePage
{
    use ViewResponseTrait;

    public function __construct(
        private ClipboardService $clipboard_service,
        private LinkedRecordService $linked_record_service,
    ) {
    }

    public function get(ServerRequestInterface $request, Tree $tree, SharedNote $shared_note): ResponseInterface
    {
        $xref        = $request->getAttribute('shared_note');
        $slug        = Validator::attributes($request)->string('slug', '');
        $shared_note = Auth::checkSharedNoteAccess($shared_note, false);

        // Redirect to correct xref/slug
        if ($shared_note->xref() !== $xref || Registry::slugFactory()->make($shared_note) !== $slug) {
            return redirect($shared_note->url(), HttpStatusCode::MovedPermanently);
        }

        $linked_families     = $this->linked_record_service->linkedFamilies($shared_note);
        $linked_individuals  = $this->linked_record_service->linkedIndividuals($shared_note);
        $linked_locations    = $this->linked_record_service->linkedLocations($shared_note);
        $linked_media        = $this->linked_record_service->linkedMedia($shared_note);
        $linked_repositories = $this->linked_record_service->linkedRepositories($shared_note);
        $linked_sources      = $this->linked_record_service->linkedSources($shared_note);
        $linked_submitters   = $this->linked_record_service->linkedSubmitters($shared_note);

        return $this->viewResponse('shared-note-page', [
            'clipboard_facts'      => $this->clipboard_service->pastableFacts($shared_note),
            'linked_families'      => $linked_families,
            'linked_individuals'   => $linked_individuals,
            'linked_locations'     => $linked_locations->isEmpty() ? null : $linked_locations,
            'linked_media_objects' => $linked_media,
            'linked_repositories'  => $linked_repositories,
            'linked_sources'       => $linked_sources,
            'linked_submitters'    => $linked_submitters,
            'meta_description'     => '',
            'meta_robots'          => 'index,follow',
            'record'               => $shared_note,
            'title'                => $shared_note->fullName(),
            'tree'                 => $tree,
        ]);
    }
}
