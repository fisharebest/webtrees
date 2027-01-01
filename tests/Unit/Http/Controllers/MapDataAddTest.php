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

use Fisharebest\Webtrees\Http\Controllers\MapDataAdd;
use Fisharebest\Webtrees\PlaceLocation;
use Fisharebest\Webtrees\Services\LeafletJsService;
use Fisharebest\Webtrees\Services\MapDataService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(MapDataAdd::class)]
class MapDataAddTest extends TestCase
{
    public function testParentIsOptional(): void
    {
        self::createDatabase();
        $leaflet = self::createStub(LeafletJsService::class);
        $leaflet->method('config')->willReturn((object) []);
        $controller = new MapDataAdd($leaflet, new MapDataService());
        $parent_id  = (new PlaceLocation('Country'))->id();
        self::assertNotNull($parent_id);

        self::assertStringContainsString('name="parent_id" value=""', (string) $controller->get()->getBody());
        self::assertStringContainsString('name="parent_id" value="' . $parent_id . '"', (string) $controller->get($parent_id)->getBody());
    }
}
