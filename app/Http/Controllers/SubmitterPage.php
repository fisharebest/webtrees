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
use Fisharebest\Webtrees\Submitter;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function redirect;

final class SubmitterPage
{
    use ViewResponseTrait;

    public function __construct(
        private ClipboardService $clipboard_service,
        private LinkedRecordService $linked_record_service,
    ) {
    }

    public function get(ServerRequestInterface $request, Tree $tree, Submitter $submitter): ResponseInterface
    {
        $xref      = $request->getAttribute('submitter');
        $slug      = Validator::attributes($request)->string('slug', '');
        $submitter = Auth::checkSubmitterAccess($submitter, false);

        // Redirect to correct xref/slug
        if ($submitter->xref() !== $xref || Registry::slugFactory()->make($submitter) !== $slug) {
            return redirect($submitter->url(), HttpStatusCode::MovedPermanently);
        }

        return $this->viewResponse('record-page', [
            'clipboard_facts'      => $this->clipboard_service->pastableFacts($submitter),
            'linked_families'      => $this->linked_record_service->linkedFamilies($submitter),
            'linked_individuals'   => $this->linked_record_service->linkedIndividuals($submitter),
            'linked_locations'     => null,
            'linked_media_objects' => null,
            'linked_notes'         => null,
            'linked_repositories'  => null,
            'linked_sources'       => null,
            'linked_submitters'    => null,
            'meta_description'     => '',
            'meta_robots'          => 'index,follow',
            'record'               => $submitter,
            'title'                => $submitter->fullName(),
            'tree'                 => $tree,
        ])->withHeader('Link', '<' . $submitter->url() . '>; rel="canonical"');
    }
}
