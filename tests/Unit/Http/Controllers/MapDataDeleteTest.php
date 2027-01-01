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
use Fisharebest\Webtrees\Http\Controllers\MapDataDelete;
use Fisharebest\Webtrees\Http\Controllers\MapDataList;
use Fisharebest\Webtrees\PlaceLocation;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function route;

#[CoversClass(MapDataDelete::class)]
class MapDataDeleteTest extends TestCase
{
    public function testDeleteReturnsToParent(): void
    {
        self::createDatabase();
        $location = new PlaceLocation('Town, Country');
        $id       = $location->id();
        self::assertNotNull($id);
        $response = Registry::container()->get(MapDataDelete::class)->post($id);

        self::assertSame(['Country'], DB::query(table: 'place_location')->pluck('place'));
        self::assertSame(route(MapDataList::class, ['parent_id' => $location->parent()->id()]), $response->getHeaderLine('Location'));
    }
}
