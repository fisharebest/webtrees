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
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Http\Controllers\MapDataExportCSV;
use Fisharebest\Webtrees\Services\MapDataService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(MapDataExportCSV::class)]
class MapDataExportCSVTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::createDatabase();
    }

    public function testExportCSV(): void
    {
        $parent_id = DB::query(table: 'place_location')->insertGetId([
            'parent_id' => null,
            'place'     => 'Country',
            'latitude'  => 1,
            'longitude' => 2,
        ], 'id');
        DB::query(table: 'place_location')->insert([
            'parent_id' => $parent_id,
            'place'     => 'Town',
            'latitude'  => 3,
            'longitude' => 4,
        ]);

        $map_data_service = new MapDataService();
        $controller       = new MapDataExportCSV($map_data_service);
        $response         = $controller->get();

        self::assertSame(HttpStatusCode::OK->value, $response->getStatusCode());
        self::assertSame($response->getHeaderLine('content-type'), 'text/csv; charset=UTF-8');
        self::assertStringContainsString('0;Country;;E2;N1;;', (string) $response->getBody());
        self::assertStringContainsString('1;Country;Town;E4;N3;;', (string) $response->getBody());
        self::assertStringContainsString('Country.csv', $controller->get($parent_id)->getHeaderLine('content-disposition'));
    }
}
