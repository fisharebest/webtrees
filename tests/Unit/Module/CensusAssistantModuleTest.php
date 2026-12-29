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

use Fisharebest\Webtrees\Census\CensusOfEngland1921;
use Fisharebest\Webtrees\Census\CensusOfUnitedStates1790;
use Fisharebest\Webtrees\Enums\HttpRequestMethod;
use Fisharebest\Webtrees\Factories\CacheFactory;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\CensusAssistantModule;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

use function substr_count;

#[CoversClass(CensusAssistantModule::class)]
class CensusAssistantModuleTest extends TestCase
{
    public function testClassExists(): void
    {
        self::assertTrue(class_exists(CensusAssistantModule::class));
    }

    public function testEngland1921ChildAges(): void
    {
        $module  = new CensusAssistantModule();
        $census  = new CensusOfEngland1921();
        $request = self::createRequest(HttpRequestMethod::POST->value)->withParsedBody([
            'census' => $census::class,
        ]);

        $header = (string) $module->postCensusHeaderAction($request)->getBody();
        $row    = $module->censusTableEmptyRow($census);

        self::assertSame('19 JUN 1921', $census->censusDate());
        self::assertStringContainsString('>Children</th>', $header);
        self::assertStringContainsString('>Ages</th>', $header);
        self::assertSame(14, substr_count($row, 'type="text"'));
    }

    public function testPostCensusHeaderAcceptsOfferedCensus(): void
    {
        $request = self::createRequest(HttpRequestMethod::POST->value)->withParsedBody([
            'census' => CensusOfUnitedStates1790::class,
        ]);

        $response = (new CensusAssistantModule())->postCensusHeaderAction($request);

        self::assertStringContainsString('wt-census-assistant-row', (string) $response->getBody());
    }

    public function testPostCensusHeaderRejectsNonCensusClass(): void
    {
        $request = self::createRequest(HttpRequestMethod::POST->value, params: [
            'census' => CacheFactory::class,
        ]);

        $this->expectException(HttpBadRequestException::class);

        (new CensusAssistantModule())->postCensusHeaderAction($request);
    }

    public function testPostCensusHeaderRejectsUnknownClass(): void
    {
        $request = self::createRequest(HttpRequestMethod::POST->value, params: [
            'census' => 'NonexistentCensus',
        ]);

        $this->expectException(HttpBadRequestException::class);

        (new CensusAssistantModule())->postCensusHeaderAction($request);
    }

    public function testPostCensusIndividualAcceptsOfferedCensus(): void
    {
        self::createDatabase();
        $tree = (new TreeService(new GedcomImportService()))->create('test-tree', 'Test tree');
        $request = self::createRequest(HttpRequestMethod::POST->value, params: [
            'census' => CensusOfUnitedStates1790::class,
        ], attributes: ['tree' => $tree]);

        $response = (new CensusAssistantModule())->postCensusIndividualAction($request);

        self::assertStringContainsString('wt-census-assistant-row', (string) $response->getBody());
    }

    public function testPostCensusIndividualRejectsNonCensusClass(): void
    {
        self::createDatabase();
        $tree = (new TreeService(new GedcomImportService()))->create('test-tree', 'Test tree');
        $request = self::createRequest(HttpRequestMethod::POST->value, params: [
            'census' => CacheFactory::class,
        ], attributes: ['tree' => $tree]);

        $this->expectException(HttpBadRequestException::class);

        (new CensusAssistantModule())->postCensusIndividualAction($request);
    }

    public function testUpdateCensusAssistantRejectsNonCensusClass(): void
    {
        $request = self::createRequest(HttpRequestMethod::POST->value)->withParsedBody([
            'ca_title'       => '',
            'ca_place'       => '',
            'ca_citation'    => '',
            'ca_individuals' => ['xref' => []],
            'ca_notes'       => '',
            'ca_census'      => CacheFactory::class,
        ]);

        $this->expectException(HttpBadRequestException::class);

        (new CensusAssistantModule())->updateCensusAssistant($request, self::createStub(Individual::class), '', '', false);
    }
}
