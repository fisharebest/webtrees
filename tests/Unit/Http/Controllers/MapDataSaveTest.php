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
use Fisharebest\Webtrees\Http\Controllers\MapDataSave;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(MapDataSave::class)]
class MapDataSaveTest extends TestCase
{
    private function save(string $parent_id, string $latitude = '', string $longitude = '', string $url = 'https://webtrees.test/'): void
    {
        $request = self::createRequest('POST', params: [
            'parent_id'      => $parent_id,
            'place_id'       => '',
            'new_place_lati' => $latitude,
            'new_place_long' => $longitude,
            'new_place_name' => 'Country',
            'url'            => $url,
        ])->withAttribute('route', new Route('/', MapDataSave::class));
        $response = Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
        self::assertSame($url, $response->getHeaderLine('Location'));
    }

    public function testCreatesOnlyNewPlacesUnderEachParent(): void
    {
        self::createDatabase();

        $this->save('');
        $this->save('');

        $parent_id = DB::query(table: 'place_location')->whereEqual('place', 'Country')->value('id');
        self::assertIsInt($parent_id);
        self::assertSame(1, DB::query(table: 'place_location')->count());

        $this->save((string) $parent_id, '0', '0');
        $this->save((string) $parent_id);

        self::assertSame(2, DB::query(table: 'place_location')->count());
        self::assertNull(DB::query(table: 'place_location')->whereEqual('parent_id', $parent_id)->value('latitude'));
    }

    #[TestWith(['invalid', '1'])]
    #[TestWith(['90.000001', '0'])]
    #[TestWith(['0', '-180.1'])]
    #[TestWith(['1', '2', 'https://other.example/'])]
    public function testInvalidInputsDoNotCreateLocations(string $latitude, string $longitude, string $url = 'https://webtrees.test/'): void
    {
        self::createDatabase();
        $this->expectException(HttpBadRequestException::class);
        try {
            $this->save('', $latitude, $longitude, $url);
        } finally {
            self::assertSame(0, DB::query(table: 'place_location')->count());
        }
    }
}
