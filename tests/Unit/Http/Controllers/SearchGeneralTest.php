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

use Fisharebest\Collection\Collection;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Http\Controllers\AbstractMultiTreeSearch;
use Fisharebest\Webtrees\Http\Controllers\SearchGeneral;
use Fisharebest\Webtrees\Http\Controllers\SearchPhonetic;
use Fisharebest\Webtrees\Http\Controllers\SearchReplace;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Middleware\InvokeController;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Location;
use Fisharebest\Webtrees\Note;
use Fisharebest\Webtrees\Repository;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Site;
use Fisharebest\Webtrees\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(AbstractMultiTreeSearch::class)]
#[CoversClass(SearchGeneral::class)]
#[CoversClass(SearchPhonetic::class)]
#[CoversClass(SearchReplace::class)]
class SearchGeneralTest extends TestCase
{
    /**
     * @param class-string $controller
     * @param array<string,mixed> $parameters
     */
    #[TestWith([SearchGeneral::class, ['query' => 'Smith', 'search_trees' => ['unknown']]])]
    #[TestWith([SearchGeneral::class, ['query' => 'Smith', 'search_trees' => [['test']]]])]
    #[TestWith([SearchPhonetic::class, ['firstname' => '', 'lastname' => 'Smith', 'place' => '', 'soundex' => 'unknown']])]
    #[TestWith([SearchReplace::class, ['search' => '', 'replace' => 'Smith', 'context' => 'all']])]
    #[TestWith([SearchReplace::class, ['search' => 'Smith', 'replace' => '', 'context' => 'unknown']])]
    public function testInvalidSearchParameters(string $controller, array $parameters): void
    {
        self::createDatabase();
        $tree    = Registry::container()->get(TreeService::class)->create('test', 'Test');
        $request = self::createRequest('POST', params: $parameters, attributes: ['tree' => $tree])->withAttribute('route', new Route('/', $controller));

        $this->expectException(HttpBadRequestException::class);
        Registry::container()->get(InvokeController::class)->process($request, self::createStub(RequestHandlerInterface::class));
    }

    public function testPhoneticSearchDefaultsToRussellAndTheCurrentTree(): void
    {
        self::createDatabase();
        $tree_service = Registry::container()->get(TreeService::class);
        $tree         = $tree_service->create('first', 'First');
        $other_tree   = $tree_service->create('A&B', 'Second');
        $tree_service = self::createStub(TreeService::class);
        $tree_service->method('all')->willReturn(new Collection(['first' => $tree, 'A&B' => $other_tree]));
        Registry::container()->set(TreeService::class, $tree_service);
        Registry::container()->set(ModuleThemeInterface::class, self::createStub(ModuleThemeInterface::class));
        Site::setPreference('ALLOW_CHANGE_GEDCOM', '1');
        self::createRequest(attributes: ['tree' => $tree]);

        $controller = Registry::container()->get(SearchPhonetic::class);
        $html       = (string) $controller->get($tree)->getBody();
        self::assertStringContainsString('value="Russell" checked', $html);
        self::assertMatchesRegularExpression('/value="first"\s+checked/', $html);

        $html = (string) $controller->get($tree, search_trees: ['A&B'])->getBody();
        self::assertMatchesRegularExpression('/value="A&amp;B"\s+checked/', $html);
        self::assertDoesNotMatchRegularExpression('/value="first"\s+checked/', $html);
    }

    public function testRecordTypeOptionsExistOnlyForTheCurrentTree(): void
    {
        self::createDatabase();

        $tree_service = new TreeService(new GedcomImportService());
        $tree         = $tree_service->create('first', 'First');
        $other_tree   = $tree_service->create('second', 'Second');
        Registry::container()->set(ModuleThemeInterface::class, self::createStub(ModuleThemeInterface::class));
        $controller = Registry::container()->get(SearchGeneral::class);
        self::createRequest(attributes: ['tree' => $tree]);

        DB::query(table: 'other')->insertBatch([
            ['o_id' => 'N1', 'o_file' => $other_tree->id(), 'o_type' => Note::RECORD_TYPE, 'o_gedcom' => '0 @N1@ NOTE Text'],
            ['o_id' => 'L1', 'o_file' => $other_tree->id(), 'o_type' => Location::RECORD_TYPE, 'o_gedcom' => '0 @L1@ _LOC'],
            ['o_id' => 'R1', 'o_file' => $other_tree->id(), 'o_type' => Repository::RECORD_TYPE, 'o_gedcom' => '0 @R1@ REPO'],
        ]);
        DB::query(table: 'sources')->insert([
            's_id' => 'S1', 's_file' => $other_tree->id(), 's_name' => 'Source', 's_gedcom' => '0 @S1@ SOUR',
        ]);

        $empty_html = (string) $controller->get($tree)->getBody();
        self::assertStringNotContainsString('name="search_notes"', $empty_html);
        self::assertStringNotContainsString('name="search_locations"', $empty_html);
        self::assertStringNotContainsString('name="search_repositories"', $empty_html);
        self::assertStringNotContainsString('name="search_sources"', $empty_html);

        DB::query(table: 'other')->insertBatch([
            ['o_id' => 'N1', 'o_file' => $tree->id(), 'o_type' => Note::RECORD_TYPE, 'o_gedcom' => '0 @N1@ NOTE Text'],
            ['o_id' => 'L1', 'o_file' => $tree->id(), 'o_type' => Location::RECORD_TYPE, 'o_gedcom' => '0 @L1@ _LOC'],
            ['o_id' => 'R1', 'o_file' => $tree->id(), 'o_type' => Repository::RECORD_TYPE, 'o_gedcom' => '0 @R1@ REPO'],
        ]);
        DB::query(table: 'sources')->insert([
            's_id' => 'S1', 's_file' => $tree->id(), 's_name' => 'Source', 's_gedcom' => '0 @S1@ SOUR',
        ]);

        $html = (string) $controller->get($tree)->getBody();
        self::assertStringContainsString('name="search_notes"', $html);
        self::assertStringContainsString('name="search_locations"', $html);
        self::assertStringContainsString('name="search_repositories"', $html);
        self::assertStringContainsString('name="search_sources"', $html);
    }
}
