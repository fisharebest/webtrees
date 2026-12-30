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

namespace Fisharebest\Webtrees\Tests\Unit\Http\Controllers;

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Controllers\MapDataCoordinates;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\PlaceLocation;
use Fisharebest\Webtrees\Services\LeafletJsService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function view;

#[CoversClass(MapDataCoordinates::class)]
class MapDataCoordinatesTest extends TestCase
{
    public function testEditorUsesExistingAncestorWithoutCreatingMissingPlaces(): void
    {
        self::createDatabase();
        DB::query(table: 'place_location')->insert(values: [
            'place'     => 'Country',
            'latitude'  => 45,
            'longitude' => -60,
        ]);
        $leaflet = self::createStub(LeafletJsService::class);
        $leaflet->method('config')->willReturn((object) []);
        $controller = new MapDataCoordinates($leaflet);
        $request    = self::createRequest(query: ['place' => 'A & B, Region, Country']);
        $html       = (string) $controller->get($request)->getBody();

        self::assertStringContainsString('A &amp; B, Region, Country', $html);
        self::assertStringContainsString('data-wt-marker-position="[45,-60]"', $html);
        self::assertStringNotContainsString('name="new_place_name"', $html);
        self::assertSame(1, DB::query(table: 'place_location')->count());
    }

    public function testGuestsDoNotSeeTheEditorButton(): void
    {
        self::assertStringNotContainsString('<button', view('components/edit-coordinates', ['place' => 'Village']));
    }

    public function testInvalidCoordinatesDoNotCreatePlaces(): void
    {
        self::createDatabase();
        $controller = new MapDataCoordinates(self::createStub(LeafletJsService::class));

        foreach ([['91', '1'], ['1', '-181'], ['0', '0'], ['', '1']] as [$latitude, $longitude]) {
            $request = self::createRequest(method: 'POST', params: [
                'place'          => 'Village, Region',
                'new_place_lati' => $latitude,
                'new_place_long' => $longitude,
            ]);
            try {
                $controller->post($request);
                self::fail('Expected invalid coordinates to be rejected.');
            } catch (HttpBadRequestException) {
                self::assertSame(0, DB::query(table: 'place_location')->count());
            }
        }
    }

    public function testSaveCreatesHierarchyAndUpdatesOnlyTheNamedPlace(): void
    {
        self::createDatabase();
        $controller = new MapDataCoordinates(self::createStub(LeafletJsService::class));
        $place      = 'Village, Region, Country';
        foreach (['12', '23.456789'] as $latitude) {
            $request = self::createRequest(method: 'POST', params: [
                'place'          => $place,
                'new_place_name' => 'Other',
                'new_place_lati' => $latitude,
                'new_place_long' => '-45',
            ]);
            self::assertSame(200, $controller->post($request)->getStatusCode());
        }

        $location = new PlaceLocation($place);
        self::assertTrue($location->exists());
        self::assertSame(23.45679, $location->latitude());
        self::assertSame(-45.0, $location->longitude());
        self::assertNull($location->parent()->latitude());
        self::assertSame(3, DB::query(table: 'place_location')->count());
    }
}
