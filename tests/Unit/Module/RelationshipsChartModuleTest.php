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

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Module\ModuleChartInterface;
use Fisharebest\Webtrees\Module\RelationshipsChartModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\RelationshipService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function substr_count;
use function view;

#[CoversClass(RelationshipsChartModule::class)]
class RelationshipsChartModuleTest extends TestCase
{
    public function testAllTreeSettingsAreValidatedBeforeSaving(): void
    {
        self::createDatabase();
        $service = new TreeService(new GedcomImportService());
        $first   = $service->create('first', 'First');
        $second  = $service->create('second', 'Second');
        $first->setPreference('RELATIONSHIP_ANCESTORS', '0');

        $trees = self::createStub(TreeService::class);
        $trees->method('all')->willReturn(new Collection([$first, $second]));
        $module = new RelationshipsChartModule(Registry::container()->get(RelationshipService::class), $trees);
        $request = self::createRequest('POST', params: [
            'relationship-ancestors-' . $first->id()  => '1',
            'relationship-ancestors-' . $second->id() => '2',
        ]);

        $this->expectException(HttpBadRequestException::class);
        try {
            $module->postAdminAction($request);
        } finally {
            self::assertSame('0', $first->getPreference('RELATIONSHIP_ANCESTORS'));
        }
    }

    public function testConnectorDirections(): void
    {
        $directions = ['right', 'up', 'down', 'diagonal-up', 'diagonal-down'];

        foreach ($directions as $direction) {
            $html = view('modules/relationships-chart/connector', [
                'direction' => $direction,
                'label'     => 'mother',
            ]);

            self::assertStringContainsString('wt-relationship-connector-' . $direction, $html);
            self::assertStringContainsString('wt-relationship-connector-label">mother</span>', $html);
            self::assertStringContainsString('wt-relationship-connector-arrow" aria-hidden="true"></span>', $html);
            self::assertStringNotContainsString('fa-arrow-', $html);
            self::assertStringNotContainsString('background:', $html);
        }
    }

    public function testRelationshipPagesOnlyRenderTheirOwnPaths(): void
    {
        self::createDatabase();
        foreach (Registry::container()->get(ModuleService::class)->findByInterface(ModuleChartInterface::class) as $chart) {
            $chart->boot();
        }

        $module = Registry::container()->get(RelationshipsChartModule::class);
        $import = new GedcomImportService();
        $tree   = (new TreeService($import))->create('test', 'Test');
        $first  = "0 @I1@ INDI\n1 DEAT Y";
        $second = "0 @I2@ INDI\n1 DEAT Y";
        for ($index = 10; $index <= 20; ++$index) {
            $first  .= "\n1 FAMC @$index@";
            $second .= "\n1 FAMC @B$index@";
            $import->importRecord("0 @I$index@ INDI\n1 NAME Parent$index /Test/\n1 DEAT Y\n1 FAMS @$index@\n1 FAMS @B$index@", $tree, true);
            $import->importRecord("0 @$index@ FAM\n1 HUSB @I$index@\n1 CHIL @I1@", $tree, true);
            $import->importRecord("0 @B$index@ FAM\n1 HUSB @I$index@\n1 CHIL @I2@", $tree, true);
        }
        $import->importRecord($first, $tree, true);
        $import->importRecord($second, $tree, true);
        $individual1 = Registry::individualFactory()->make('I1', $tree);
        $individual2 = Registry::individualFactory()->make('I2', $tree);
        self::assertNotNull($individual1);
        self::assertNotNull($individual2);

        $first_page  = (string) $module->chart($individual1, $individual2, 1)->getBody();
        $second_page = (string) $module->chart($individual1, $individual2, 1, 2)->getBody();

        self::assertSame(10, substr_count($first_page, '<h3>'));
        self::assertStringContainsString('%2FI1%2FI2', $first_page);
        self::assertStringContainsString('page=2', $first_page);
        self::assertStringNotContainsString('Parent20', $first_page);
        self::assertSame(1, substr_count($second_page, '<h3>'));
        self::assertStringContainsString('Parent20', $second_page);
        self::assertStringNotContainsString('data-wt-more-relationships', $second_page);
    }
}
