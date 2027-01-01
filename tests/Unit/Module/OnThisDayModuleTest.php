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

namespace Fisharebest\Webtrees\Tests\Unit\Module;

use Fisharebest\Webtrees\Date\GregorianDate;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Module\ModuleBlockInterface;
use Fisharebest\Webtrees\Module\OnThisDayModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(OnThisDayModule::class)]
class OnThisDayModuleTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(OnThisDayModule::class));
    }

    public function testNewestFirstSortsByFewestElapsedYears(): void
    {
        self::createDatabase();
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('test', 'Test');
        $today  = new GregorianDate(Registry::timestampFactory()->todayJulianDay());
        $date   = $today->day() . ' ' . $today->gedcomMonth() . ' 1804';
        $import->importRecord("0 @I1@ INDI\n1 NAME Test /Person/\n1 BIRT\n2 DATE " . $date . "\n1 DEAT Y", $tree, true);
        DB::query(table: 'module')->insert(['module_name' => 'todays-events']);
        $block_id = DB::query(table: 'block')->insertGetId([
            'block_order' => 1,
            'module_name' => 'todays-events',
        ], 'block_id');
        $request = self::createRequest('POST', params: [
            'filter'    => '0',
            'infoStyle' => 'table',
            'sortStyle' => 'anniv_desc',
            'events'    => ['BIRT'],
        ]);
        $module = new OnThisDayModule();
        $module->saveBlockConfiguration($request, $block_id);

        $html = $module->getBlock($tree, $block_id, ModuleBlockInterface::CONTEXT_EMBED);

        self::assertStringContainsString('data-order="[[2,&quot;asc&quot;]]"', $html);
    }

    public function testUnknownEventIsRejectedBeforeSaving(): void
    {
        $request = self::createRequest('POST', params: [
            'filter'    => '1',
            'infoStyle' => 'table',
            'sortStyle' => 'alpha',
            'events'    => ['BIRT', 'UNKNOWN'],
        ]);

        $this->expectException(HttpBadRequestException::class);
        (new OnThisDayModule())->saveBlockConfiguration($request, 1);
    }
}
