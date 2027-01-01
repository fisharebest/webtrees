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
use Fisharebest\Webtrees\Validate;
use Psr\Http\Message\ResponseInterface;

use function response;
use function round;
use function route;
use function view;

final class MapDataCoordinates
{
    public function __construct(
        private readonly LeafletJsService $leaflet_js_service,
        private readonly Validate $validate,
    ) {
    }

    public function get(string $place): ResponseInterface
    {
        $location = new PlaceLocation($place);
        $this->validate->notEmpty($location->locationName(), 'place');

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

    public function post(string $place, float $new_place_lati, float $new_place_long): ResponseInterface
    {
        $location = new PlaceLocation($place);
        $this->validate->notEmpty($location->locationName(), 'place');
        $this->validate->between($new_place_lati, -90, 90, 'new_place_lati');
        $this->validate->between($new_place_long, -180, 180, 'new_place_long');

        $latitude  = round($new_place_lati, 5);
        $longitude = round($new_place_long, 5);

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
