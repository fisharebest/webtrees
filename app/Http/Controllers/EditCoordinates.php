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

use Fisharebest\Webtrees\Services\LeafletJsService;
use Psr\Http\Message\ResponseInterface;

use function response;
use function view;

final class EditCoordinates
{
    public function __construct(private readonly LeafletJsService $leaflet_js_service)
    {
    }

    public function get(): ResponseInterface
    {
        return response(view('modals/map-coordinates', [
            'action'          => null,
            'place'           => '',
            'latitude'        => null,
            'longitude'       => null,
            'map_bounds'      => [[-85.0, -180.0], [85.0, 180.0]],
            'marker_position' => [0.0, 0.0],
            'leaflet_config'  => $this->leaflet_js_service->config(),
        ]));
    }
}
