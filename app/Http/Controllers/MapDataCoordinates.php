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

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\PlaceLocation;
use Fisharebest\Webtrees\Services\LeafletJsService;
use Fisharebest\Webtrees\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function abs;
use function response;
use function round;
use function route;
use function view;

final class MapDataCoordinates
{
    public function __construct(private readonly LeafletJsService $leaflet_js_service)
    {
    }

    public function get(ServerRequestInterface $request): ResponseInterface
    {
        $place     = Validator::queryParams($request)->isNotEmpty()->string('place');
        $location  = new PlaceLocation($place);
        $bounds    = $location->boundingRectangle();
        $exists    = $location->exists();
        $latitude  = $exists ? $location->latitude() : null;
        $longitude = $exists ? $location->longitude() : null;

        return response(view('modals/map-coordinates', [
            'action'          => route(self::class),
            'place'           => $place,
            'latitude'        => $latitude,
            'longitude'       => $longitude,
            'map_bounds'      => $bounds,
            'marker_position' => [
                $latitude ?? ($bounds[0][0] + $bounds[1][0]) / 2.0,
                $longitude ?? ($bounds[0][1] + $bounds[1][1]) / 2.0,
            ],
            'leaflet_config'  => $this->leaflet_js_service->config(),
        ]));
    }

    public function post(ServerRequestInterface $request): ResponseInterface
    {
        $input     = Validator::parsedBody($request);
        $latitude  = $input->float('new_place_lati');
        $longitude = $input->float('new_place_long');
        $location  = new PlaceLocation($input->isNotEmpty()->string('place'));

        if ($location->locationName() === '' || abs($latitude) > 90 || abs($longitude) > 180) {
            throw new HttpBadRequestException();
        }

        $latitude  = round($latitude, 5);
        $longitude = round($longitude, 5);

        // As in the control panel, only top-level places may be at 0,0.
        if ($latitude === 0.0 && $longitude === 0.0 && $location->parent()->locationName() !== '') {
            throw new HttpBadRequestException();
        }

        DB::query(table: 'place_location')
            ->whereEqual('id', $location->id())
            ->update(['latitude' => $latitude, 'longitude' => $longitude]);

        return response(['saved' => true]);
    }
}
