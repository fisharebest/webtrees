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

namespace Fisharebest\Webtrees\Tests\Unit\Services;

use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\PlaceLocation;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\SurnameMapService;
use Fisharebest\Webtrees\Services\SurnameService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SurnameMapService::class)]
class SurnameMapServiceTest extends TestCase
{
    public function testPopulationUsesNearestMappedLocationWithoutGaps(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('first', 'First');
        $import->importRecord("0 @I5@ INDI\n1 NAME Jo /White/\n1 BIRT\n2 DATE 1810\n2 PLAC York\n3 MAP\n4 LATI N53.96\n4 LONG W1.08\n1 RESI\n2 DATE 1830\n2 PLAC Private\n3 MAP\n4 LATI N55\n4 LONG W2\n2 RESN privacy\n1 RESI\n2 DATE 1850\n2 PLAC Unmapped\n1 CENS\n2 DATE 1861\n2 PLAC Hull\n1 DEAT\n2 DATE 1870\n1 FAMS @F1@", $tree, true);
        $import->importRecord("0 @F1@ FAM\n1 HUSB @I5@\n1 MARR\n2 DATE 1840\n2 PLAC Bath\n3 MAP\n4 LATI N51.38\n4 LONG W2.36", $tree, true);
        DB::query(table: 'place_location')->whereEqual('id', (new PlaceLocation('Hull'))->id())
            ->update(['latitude' => 53.75, 'longitude' => -0.33]);

        $service = new SurnameService();
        $details = $service->surname($tree, 'WHITE');
        self::assertNotNull($details);
        $individuals = $details['individuals'];
        $places = (new SurnameMapService())->allEventsByPlace($individuals, $service->families($individuals), true);

        self::assertSame([
            [1810, 1825, 53.96, -1.08],
            [1826, 1850, 51.38, -2.36],
            [1851, 1870, 53.75, -0.33],
        ], $places['periods']);
    }
}
