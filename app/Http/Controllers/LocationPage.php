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
use Fisharebest\Webtrees\Location;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ClipboardService;
use Fisharebest\Webtrees\Services\LinkedRecordService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function redirect;

final class LocationPage
{
    use ViewResponseTrait;

    public function __construct(
        private ClipboardService $clipboard_service,
        private LinkedRecordService $linked_record_service,
    ) {
    }

    public function get(ServerRequestInterface $request, Tree $tree, Location $location): ResponseInterface
    {
        $xref     = $request->getAttribute('location');
        $slug     = Validator::attributes($request)->string('slug', '');
        $location = Auth::checkLocationAccess($location, false);

        // Redirect to correct xref/slug
        if ($location->xref() !== $xref || Registry::slugFactory()->make($location) !== $slug) {
            return redirect($location->url(), HttpStatusCode::MovedPermanently);
        }

        return $this->viewResponse('record-page', [
            'clipboard_facts'      => $this->clipboard_service->pastableFacts($location),
            'linked_families'      => $this->linked_record_service->linkedFamilies($location),
            'linked_individuals'   => $this->linked_record_service->linkedIndividuals($location),
            'linked_locations'     => $this->linked_record_service->linkedLocations($location),
            'linked_media_objects' => null,
            'linked_notes'         => null,
            'linked_repositories'  => null,
            'linked_sources'       => $this->linked_record_service->linkedSources($location),
            'linked_submitters'    => null,
            'record'               => $location,
            'title'                => $location->fullName(),
            'tree'                 => $tree,
        ]);
    }
}
